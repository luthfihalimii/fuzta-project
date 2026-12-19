import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

typedef Json = Map<String, dynamic>;
List<Json> rows(dynamic value) => (value as List).cast<Json>();
String rupiah(int n) =>
    'Rp${n.toString().replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]}.')}';

const productionApi = 'https://panel.pizzafuzta.biz.id/api/v1';
const endpoint = String.fromEnvironment('API_URL', defaultValue: productionApi);

bool validApi(String value) {
  final url = Uri.tryParse(value);
  if (url == null ||
      url.host.isEmpty ||
      url.userInfo.isNotEmpty ||
      url.hasQuery ||
      url.hasFragment ||
      !url.path.endsWith('/api/v1')) {
    return false;
  }
  return url.scheme == 'https' ||
      (kDebugMode &&
          url.scheme == 'http' &&
          ['10.0.2.2', '127.0.0.1'].contains(url.host));
}

class Problem implements Exception {
  final String message;
  final int status;
  final String? token;
  Problem(this.message, [this.status = 0, this.token]);
}

String explain(Object e) => e is Problem
    ? e.message
    : 'Tidak dapat memuat data. Periksa koneksi lalu coba lagi.';

const storage = FlutterSecureStorage();
const sessionKey = 'session:$endpoint';

class Api {
  @visibleForTesting
  String get baseUrl => endpoint;
  late final _client = HttpClient()
    ..connectionTimeout = const Duration(seconds: 8)
    ..idleTimeout = const Duration(seconds: 20)
    ..maxConnectionsPerHost = 5;
  final _reads = <String, Future<Json>>{};

  final identity = ValueNotifier<int?>(null);
  final updates = ValueNotifier(0);
  final pushError = ValueNotifier(false);
  Json? _session;
  Json? get user => _session?['customer'];
  bool expired = false;

  Future<void> restore() async {
    final data =
        jsonDecode(await storage.read(key: sessionKey) ?? 'null') as Json?;
    if (data == null) return;
    final until = DateTime.tryParse(data['expires_at'] ?? '');
    if (until != null && !until.isAfter(DateTime.now())) {
      await changeSession(null, expired: true);
      return;
    }
    _session = data;
    identity.value = user!['id'];
  }

  Future<void> changeSession(Json? value, {bool expired = false}) async {
    if (value != null &&
        (value['token'] is! String || value['customer']?['id'] is! int)) {
      throw Problem('Data akun tidak lengkap.');
    }
    await storage.write(
      key: sessionKey,
      value: value == null ? null : jsonEncode(value),
    );
    this.expired = expired;
    pushError.value = false;
    _reads.clear();
    _session = value;
    identity.value = user?['id'];
  }

  Future<void> updateProfile(Json customer) async {
    if (_session == null || customer['id'] != identity.value) return;
    await changeSession({..._session!, 'customer': customer});
  }

  Future<void> logout() async {
    try {
      await request('auth/logout', method: 'POST');
    } finally {
      await changeSession(null);
    }
  }

  Future<Json> request(
    String path, {
    Json? body,
    String? key,
    String? method,
  }) async {
    final verb = method ?? (body == null ? 'GET' : 'POST');
    if (verb != 'GET') return _send(path, verb, body, key);
    final existing = _reads[path];
    if (existing != null) return existing;
    final read = _send(path, verb, null, null);
    _reads[path] = read;
    try {
      return await read;
    } finally {
      if (identical(_reads[path], read)) _reads.remove(path);
    }
  }

  Future<Json> _send(String path, String verb, Json? body, String? key) async {
    final token = _session?['token'];
    if (!validApi(baseUrl)) throw Problem('Alamat API tidak valid.', 400);
    final url = Uri.parse('$baseUrl/$path');
    HttpClientRequest? pending;
    try {
      final req = await _client.openUrl(verb, url);
      pending = req;
      req.followRedirects = false;
      final authenticated =
          token != null &&
          (path == 'me' ||
              path.startsWith('me/') ||
              path == 'orders' ||
              path == 'checkout/quote' ||
              path == 'auth/logout');
      if (authenticated) {
        req.headers.set(HttpHeaders.authorizationHeader, 'Bearer $token');
      }
      req.headers.set('Accept', 'application/json');
      if (key != null) req.headers.set('Idempotency-Key', key);
      if (body != null) {
        req.headers.contentType = ContentType.json;
        req.add(utf8.encode(jsonEncode(body)));
      }
      final res = await req.close().timeout(const Duration(seconds: 30));
      if (token != _session?['token']) {
        await res.drain<void>().timeout(const Duration(seconds: 5));
        throw Problem('Sesi berubah.', 401);
      }
      if (res.statusCode == 401 && authenticated) {
        unawaited(res.drain<void>().catchError((Object _) {}));
        await changeSession(null, expired: true);
        throw Problem(
          'Sesi berakhir. Masuk kembali dengan akun yang sama.',
          401,
        );
      }
      if (res.statusCode == 204) {
        await res.drain<void>().timeout(const Duration(seconds: 5));
        return {};
      }
      final content = await res
          .transform(utf8.decoder)
          .join()
          .timeout(const Duration(seconds: 15));
      if (token != _session?['token']) throw Problem('Sesi berubah.', 401);
      final data = jsonDecode(content);
      if (data is! Json) {
        throw Problem('Respons server tidak dapat dibaca.', 502);
      }
      if (res.statusCode < 200 || res.statusCode >= 300) {
        throw Problem(
          res.statusCode >= 500
              ? 'Layanan belum tersedia. Coba lagi.'
              : data['message'] ?? 'Permintaan gagal.',
          res.statusCode,
          data['token'],
        );
      }
      return data;
    } on TimeoutException {
      pending?.abort();
      throw Problem('Koneksi terlalu lambat. Coba lagi.', 408);
    } on IOException {
      throw Problem(
        'Tidak dapat terhubung ke server. Periksa koneksi internet.',
      );
    } on FormatException {
      throw Problem('Respons server tidak dapat dibaca.', 502);
    }
  }
}

class Line {
  Line(this.product, this.variant, this.extras, this.qty);
  final Json product;
  final Json? variant;
  final List<Json> extras;
  int qty;
  Json get snapshot => {
    'product': {
      for (final k in ['id', 'name', 'base_price', 'image_url']) k: product[k],
    },
    'variant': variant,
    'extras': extras,
    'qty': qty,
  };
  factory Line.restore(Json row) =>
      Line(row['product'], row['variant'], rows(row['extras']), row['qty']);
  factory Line.reorder(Json current) {
    final extras = rows(current['modifiers'])
        .map<Json>(
          (m) => {
            'id': m['modifier_id'],
            'name': m['modifier_name'],
            'price_delta': m['price_delta'],
          },
        )
        .toList();
    final base =
        (current['unit_price'] as int) -
        extras.fold<int>(0, (n, m) => n + (m['price_delta'] as int));
    return Line(
      {
        'id': current['product_id'],
        'name': current['product_name'],
        'image_url': current['image_url'],
        'base_price': base,
      },
      current['variant_id'] == null
          ? null
          : {
              'id': current['variant_id'],
              'name': current['variant_name'],
              'price': base,
            },
      extras,
      current['quantity'],
    );
  }

  int get price =>
      ((variant?['price'] ?? product['base_price']) as int) +
      extras.fold<int>(0, (s, x) => s + (x['price_delta'] as int));
  Json get item => {
    'product_id': product['id'],
    if (variant != null) 'variant_id': variant!['id'],
    if (extras.isNotEmpty)
      'modifier_ids': extras.map((x) => x['id']).toList()..sort(),
    'quantity': qty,
  };
  String get options => [
    if (variant != null) variant!['name'],
    for (final e in extras) e['name'],
  ].join(' · ');
}

String newKey() {
  final random = Random.secure();
  final b = List.generate(16, (_) => random.nextInt(256));
  b[6] = b[6] & 15 | 64;
  b[8] = b[8] & 63 | 128;
  return [
    for (var i = 0; i < 16; i++)
      '${[4, 6, 8, 10].contains(i) ? '-' : ''}${b[i].toRadixString(16).padLeft(2, '0')}',
  ].join();
}

Uri? invoice(Json? result) {
  final order = result?['order'];
  if (order == null ||
      !['pending', 'unpaid'].contains(order['payment_status']) ||
      order['status'] == 'cancelled') {
    return null;
  }
  final raw = result?['payment_url'];
  final until = result?['payment_expires_at'];
  if (raw is! String || until is! String || raw.contains(RegExp(r'[\\\s]'))) {
    return null;
  }
  final expiry = DateTime.tryParse(until);
  final url = Uri.tryParse(raw);
  if (expiry == null ||
      !expiry.isAfter(DateTime.now()) ||
      url == null ||
      url.scheme != 'https' ||
      url.port != 443 ||
      url.host.isEmpty ||
      url.userInfo.isNotEmpty) {
    return null;
  }
  return url;
}

Uri? paymentLink(Json? result) {
  final uri = invoice(result);
  if (uri == null) return null;
  const domain = String.fromEnvironment(
    'PAYMENT_DOMAIN',
    defaultValue: 'doku.com',
  );
  return uri.host == domain || uri.host.endsWith('.$domain') ? uri : null;
}

class Orders {
  Orders(this.api, {this.viewOnly = false}) : owner = api.identity.value;
  final int? owner;
  final bool viewOnly;
  final Api api;
  String get slot =>
      owner == null ? 'checkout:$endpoint' : 'checkout:$endpoint:$owner';
  Json? saved;
  bool updating = false;
  bool get pending => saved?['body'] != null && saved?['order'] == null;
  Future<void> restore() async {
    saved = jsonDecode(await storage.read(key: slot) ?? 'null') as Json?;
  }

  Future<void> save(Json? value) async {
    await storage.write(
      key: slot,
      value: value == null ? null : jsonEncode(value),
    );
    saved = value;
  }

  String? cartRevision;
  final cartWrites = CartWrites();
  String get cartKey => 'cart:$slot';
  Future<void> saveCart(int? branch, List<Line> lines) => cartWrites.write(
    cartKey,
    lines.isEmpty
        ? null
        : jsonEncode({
            'revision': cartRevision = newKey(),
            'branch': branch,
            'lines': lines.map((l) => l.snapshot).toList(),
          }),
  );
  bool _sending = false;
  Future<void> submit([Json? body]) async {
    if (_sending || viewOnly) {
      throw Problem('Tidak dapat mengirim ulang pesanan ini.');
    }
    _sending = true;
    try {
      await _submit(body);
    } finally {
      _sending = false;
    }
  }

  Future<void> _submit(Json? body) async {
    if (api.identity.value != owner) {
      throw Problem('Masuk kembali dengan akun yang sama.');
    }
    if (body != null) {
      if (pending) throw Problem('Pulihkan pesanan sebelumnya dahulu.');
      await save({
        'key': newKey(),
        'body': body,
        'cartRevision': cartRevision,
        'previous': saved,
      });
    }
    if (api.identity.value != owner) {
      throw Problem('Masuk kembali dengan akun yang sama.');
    }
    if (saved?['key'] is! String || saved?['body'] is! Json) {
      throw Problem('Data pemulihan tidak lengkap.');
    }
    final attempt = saved!;
    try {
      final result = await api.request(
        'orders',
        body: attempt['body'],
        key: attempt['key'],
      );
      if (saved != attempt) return;
      if (result['token'] == null || result['order'] == null) {
        throw Problem('Status pesanan belum diketahui.');
      }
      await save({
        'cartRevision': attempt['cartRevision'],
        'key': attempt['key'],
        'body': attempt['body'],
        ...result,
      });
    } on Problem catch (e) {
      if (saved != attempt) rethrow;
      if (e.status == 502 && e.token != null) {
        await save({
          'cartRevision': attempt['cartRevision'],
          'key': attempt['key'],
          'body': attempt['body'],
          'token': e.token,
        });
      } else if (e.status == 422 && attempt['token'] == null) {
        await save(attempt['previous']);
      }
      rethrow;
    }
  }

  Future<void> refresh() async {
    if (owner != api.identity.value) throw Problem('Sesi berubah.');
    final current = saved!;
    final data = await api.request(
      "${viewOnly ? 'me/' : ''}orders/${Uri.encodeComponent(current['token'])}",
    );
    if (saved != current || owner != api.identity.value) return;
    if (viewOnly) {
      saved = {...data, 'token': current['token']};
      return;
    }
    final order = data['order'] as Json;
    final done =
        order['payment_status'] == 'paid' || order['status'] == 'cancelled';
    if ((!done || current['body'] == null) &&
        jsonEncode(order) == jsonEncode(current['order'])) {
      return;
    }
    await save({
      if (!done) ...current,
      'token': current['token'],
      'order': order,
    });
  }
}

class CartWrites {
  Future<void> _last = Future.value();
  Future<void> write(String key, String? value) {
    final next = _last.then((_) => storage.write(key: key, value: value));
    _last = next.catchError((Object _) {});
    return next;
  }
}
