import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:pizza_fruzta/shop.dart';

class LocalApi extends Api {
  LocalApi(this.baseUrl);
  @override
  final String baseUrl;
}

void main() {
  test('parallel reads share a request, server errors never replay a write and 401 clears only the authenticated session', () async {
    FlutterSecureStorage.setMockInitialValues({});
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    addTearDown(() => server.close(force: true));
    final api = LocalApi('http://127.0.0.1:${server.port}/api/v1');
    final calls = <String>[];
    server.listen((request) async {
      final path = request.uri.pathSegments.last;
      calls.add(path);
      await request.drain<void>();
      final response = request.response;
      response.statusCode = switch (path) {
        'branches' => 200,
        'orders' => 503,
        _ => 401,
      };
      response.write(path == 'branches' ? '{"branches":[]}' : '{}');
      await response.close();
    });
    await api.changeSession({
      'token': 'fixture',
      'customer': {'id': 7},
    });
    final results = await Future.wait([
      api.request('branches'),
      api.request('branches'),
    ]);
    expect(results.first['branches'], isEmpty);
    expect(calls, ['branches']);
    await expectLater(
      api.request('orders', body: {'branch_id': 1}),
      throwsA(isA<Problem>().having((e) => e.status, 'status', 503)),
    );
    expect(calls, ['branches', 'orders']);
    await expectLater(api.request('products'), throwsA(isA<Problem>()));
    expect(api.identity.value, 7);
    await expectLater(api.request('me'), throwsA(isA<Problem>()));
    expect(api.identity.value, isNull);
    expect(await storage.read(key: sessionKey), isNull);
  });
}
