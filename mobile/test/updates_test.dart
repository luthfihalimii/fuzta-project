import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pizza_fruzta/shop.dart';
import 'package:pizza_fruzta/updates.dart';

import 'account_test.dart' show CustomerFixture, Steps;

class Alerts extends CustomerFixture {
  bool read = false, offline = false, paid = false;
  int registrations = 0;
  String? removed;
  @override
  Future<Json> request(
    String path, {
    Json? body,
    String? key,
    String? method,
  }) async {
    if (path == 'me/devices') {
      return {
        'device': {'id': ++registrations},
      };
    }
    if (path.startsWith('me/devices/') && method == 'DELETE') {
      removed = path;
      return {};
    }
    if (path == 'me/notifications/4') {
      if (offline) throw Problem('Koneksi terputus');
      read = true;
      return {'token': 'order4'};
    }
    final order = {
      'order_number': 'PF-004',
      'payment_status': paid ? 'paid' : 'unpaid',
      'status': 'ready',
      'items': [],
      'total': 10000,
      'token': 'order4',
    };
    if (path == 'me/orders/order4') {
      return {
        'order': order,
        'payment_url': 'https://example.test/pay',
        'payment_expires_at': DateTime.now()
            .add(const Duration(minutes: 10))
            .toIso8601String(),
      };
    }
    if (path.startsWith('me/notifications')) {
      return {
        'unread': read ? 0 : 1,
        'last_page': 1,
        'active': order,
        'notifications': [
          {
            'id': 4,
            'title': 'Pesanan siap',
            'order_number': 'PF-004',
            'read': read,
            'created_at': '2026-12-18T01:00:00Z',
          },
        ],
      };
    }
    return super.request(path, body: body, key: key, method: method);
  }
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({'intro-v1': 'done'}));
  testWidgets(
    'notification retry, detail, payment countdown and realtime refresh',
    (t) async {
      final api = Alerts();
      await api.changeSession({'customer': api.customer, 'token': 'fixture'});
      await t.startApp(api);
      expect(find.text('Pesanan PF-004'), findsOneWidget);
      await t.tap(find.byTooltip('Notifikasi'));
      await t.pumpAndSettle();
      api.offline = true;
      await t.tapText('Pesanan siap');
      expect(api.read, isFalse);
      expect(find.text('Koneksi terputus'), findsOneWidget);
      api.offline = false;
      await t.tapText('Pesanan siap');
      expect(api.read, isTrue);
      expect(find.text('PF-004'), findsOneWidget);
      expect(find.textContaining('Sisa waktu bayar'), findsOneWidget);
      api.paid = true;
      api.updates.value++;
      await t.pumpAndSettle();
      expect(find.textContaining('Sisa waktu bayar'), findsNothing);
      expect(find.text('Pembayaran · Lunas'), findsOneWidget);
      await t.pumpWidget(const SizedBox());
    },
  );
  test(
    'token rotation removes old device and ignores stale callbacks',
    () async {
      final api = Alerts();
      await api.changeSession({'customer': api.customer, 'token': 'fixture'});
      final updates = Updates(api, (_) {});
      await updates.register('first');
      await updates.register('new');
      expect(api.removed, 'me/devices/1');
      await api.changeSession(null);
      await updates.register('late');
      expect(api.registrations, 2);
      updates.dispose();
    },
  );
}
