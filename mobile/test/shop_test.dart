import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:pizza_fruzta/main.dart';
import 'package:pizza_fruzta/shop.dart';

class Fixture extends Api {
  bool available = true, fail = false, delivery = false, second = false;
  Problem? failure;
  final attempts = <Json>[];
  @override
  Future<Json> request(
    String path, {
    Json? body,
    String? key,
    String? method,
  }) async {
    if (path == 'branches') {
      return {
        'branches': [
          {
            'id': 1,
            'name': 'Cabang A',
            'supports_delivery': delivery,
            'is_open': true,
            'opens_at': '08:00',
            'closes_at': '22:00',
          },
          if (second)
            {
              'id': 2,
              'name': 'Cabang B',
              'is_open': false,
              'is_closed_all_day': true,
            },
        ],
      };
    }
    if (path.startsWith('delivery/areas')) {
      return {
        'areas': [
          {'name': 'Kemang', 'id': 'ID10'},
        ],
      };
    }
    if (path.startsWith('products')) {
      return {
        'products': [
          if (available)
            {
              'id': 7,
              'name': 'Margherita',
              'base_price': 40000,
              'variants': [
                {'id': 4, 'name': 'M', 'price': 50000},
              ],
              'modifier_groups': [
                {
                  'name': 'Topping',
                  'modifiers': [
                    {'id': 3, 'name': 'Keju', 'price_delta': 5000},
                  ],
                },
              ],
            },
        ],
      };
    }
    if (path == 'checkout/quote') {
      return {
        'subtotal': 55000,
        'options': [
          if (!delivery)
            {'fee': 0}
          else ...[
            {'fee': 12000, 'courier_name': 'A', 'courier_service': 'Reguler'},
            {'fee': 8000, 'courier_name': 'B', 'courier_service': 'Cepat'},
          ],
        ],
      };
    }
    if (path == 'orders') {
      attempts.add({'key': key, 'payload': body});
      if (failure != null) throw failure!;
      if (fail) throw Problem('Koneksi terputus');
    }
    return {
      'token': 'test',
      'order': {
        'order_number': 'PF-001',
        'total': 55000,
        'items': [],
        'status': 'queued',
        'payment_status': 'unpaid',
      },
    };
  }
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({'intro-v1': 'done'}));
  test('recovery replays a saved snapshot after restart', () async {
    final api = Fixture()..fail = true;
    final body = {'branch_id': 1};
    await expectLater(Orders(api).submit(body), throwsA(isA<Problem>()));
    final restored = Orders(api);
    await restored.restore();
    expect(restored.pending, isTrue);
    api.fail = false;
    await restored.submit();
    expect(api.attempts.last, api.attempts.first);
    expect(restored.pending, isFalse);
  });
  test('invoice requires HTTPS, an active order, and future expiry', () {
    final data = {
      'payment_url': 'https://example.test/pay',
      'payment_expires_at': '2099-01-01T00:00:00Z',
      'order': {'payment_status': 'unpaid'},
    };
    expect(invoice(data), isNotNull);
    expect(invoice({...data, 'payment_url': 'http://example.test'}), isNull);
    expect(invoice({...data, 'payment_expires_at': '2000-01-01'}), isNull);
    expect(
      invoice({
        ...data,
        'order': {'payment_status': 'paid'},
      }),
      isNull,
    );
  });
  testWidgets(
    'empty branch can refresh; customize, validate and order on small screen',
    (t) async {
      t.view.physicalSize = const Size(360, 760);
      t.view.devicePixelRatio = 1;
      addTearDown(t.view.resetPhysicalSize);
      addTearDown(t.view.resetDevicePixelRatio);
      final api = Fixture()..available = false;
      await t.pumpWidget(PizzaApp(api));
      await t.pumpAndSettle();
      expect(find.text('Belum ada menu di cabang ini.'), findsOneWidget);
      api.available = true;
      await t.tap(find.byTooltip('Muat ulang'));
      await t.pumpAndSettle();
      Future<void> tap(String text) async {
        final target = find.text(text).last;
        await t.ensureVisible(target);
        await t.tap(target);
        await t.pumpAndSettle();
      }

      await tap('Margherita');
      await tap('Keju');
      await tap('Tambah · Rp55.000');
      await tap('Lanjut ke checkout');
      expect(find.text('Periksa pesanan'), findsOneWidget);
      await tap('Periksa total');
      expect(find.text('Periksa nomor HP.'), findsOneWidget);
      await t.enterText(find.byType(TextFormField).first, 'Pelanggan');
      await t.enterText(find.byType(TextFormField).last, '081234567890');
      await tap('Periksa total');
      await tap('Buat pesanan');
      expect(find.text('PF-001'), findsOneWidget);
      expect(api.attempts.single['payload']['items'], [
        {
          'product_id': 7,
          'variant_id': 4,
          'quantity': 1,
          'modifier_ids': [3],
        },
      ]);
    },
  );

  test(
    'invoice failure retains the token and original idempotency key',
    () async {
      final api = Fixture()..failure = Problem('Belum tersedia', 502, 'test');
      final orders = Orders(api);
      await expectLater(
        orders.submit({'branch_id': 1}),
        throwsA(isA<Problem>()),
      );
      expect(orders.saved?['token'], 'test');
      await orders.refresh();
      api.failure = null;
      await orders.submit();
      expect(api.attempts.first, api.attempts.last);
      api.failure = Problem('Tutup', 422);
      await expectLater(
        orders.submit({'branch_id': 2}),
        throwsA(isA<Problem>()),
      );
      expect(orders.saved?['token'], 'test');
      expect(orders.pending, isFalse);
    },
  );
  testWidgets(
    'switching branch requires confirmation and a closed branch blocks checkout',
    (t) async {
      await t.pumpWidget(PizzaApp(Fixture()..second = true));
      await t.pumpAndSettle();
      Future<void> tap(String label) async {
        await t.tap(find.text(label).last);
        await t.pumpAndSettle();
      }

      await tap('Margherita');
      await tap('Tambah · Rp50.000');
      await tap('Beranda');
      await tap('Cabang A');
      await tap('Cabang B');
      await tap('Batal');
      expect(find.text('Cabang A'), findsOneWidget);
      await tap('Cabang A');
      await tap('Cabang B');
      await tap('Pindah');
      await tap('Keranjang');
      expect(find.text('Keranjang masih kosong'), findsOneWidget);
      await tap('Beranda');
      await tap('Margherita');
      await tap('Tambah · Rp50.000');
      expect(
        t
            .widget<FilledButton>(
              find.widgetWithText(FilledButton, 'Lanjut ke checkout'),
            )
            .onPressed,
        isNull,
      );
    },
  );
  testWidgets(
    'delivery quote selects cheapest courier and sends no client fee',
    (t) async {
      final api = Fixture()..delivery = true;
      await t.pumpWidget(PizzaApp(api));
      await t.pumpAndSettle();
      Future<void> tap(String label) async {
        final item = find.text(label).last;
        await t.ensureVisible(item);
        await t.tap(item);
        await t.pumpAndSettle();
      }

      await tap('Margherita');
      await tap('Tambah · Rp50.000');
      await tap('Lanjut ke checkout');
      await tap('Antar ke alamat saya');
      final fields = find.byType(TextFormField);
      await t.enterText(fields.at(0), 'Tamu');
      await t.enterText(fields.at(1), '081234567890');
      await t.enterText(fields.at(2), 'Jalan Kemang 1');
      await t.enterText(fields.at(3), 'Kemang');
      await t.tap(find.byTooltip('Cari area'));
      await t.pumpAndSettle();
      await tap('Kemang');
      await tap('Periksa total');
      await t.scrollUntilVisible(
        find.text('Rp63.000'),
        160,
        scrollable: find.byType(Scrollable).first,
        maxScrolls: 8,
      );
      expect(find.text('Rp63.000'), findsOneWidget);
      await tap('Buat pesanan');
      final body = api.attempts.single['payload'] as Json;
      expect(body['courier_name'], 'B');
      expect(body['delivery_area_id'], 'ID10');
      expect(body.containsKey('delivery_fee'), isFalse);
    },
  );
}
