import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:pizza_fruzta/main.dart';
import 'package:pizza_fruzta/menu.dart';
import 'package:pizza_fruzta/shop.dart';

import 'shop_test.dart' show Fixture;

class CustomerFixture extends Fixture {
  Json customer = {
    'id': 2,
    'name': 'Tamu Uji',
    'phone': '081234567890',
    'email': 'uji@example.test',
  };
  final calls = <String, Json?>{};
  List<Json> addresses = [];
  @override
  Future<Json> request(
    String path, {
    Json? body,
    String? key,
    String? method,
  }) async {
    calls[path] = body;
    if (path == 'auth/register' || path == 'auth/login') {
      return {'token': 'fixture', 'customer': customer};
    }
    if (path == 'me') {
      if (method == 'PATCH') customer = {...customer, ...body!};
      return {'customer': customer};
    }
    if (path == 'auth/reset-password' && body?['code'] != '123456') {
      throw Problem('Kode tidak valid', 422);
    }
    if (path.startsWith('auth/')) return {};
    if (path.startsWith('me/addresses')) {
      if (method == 'DELETE') addresses.clear();
      if (body != null) {
        addresses = [
          {...body, 'id': 1, 'is_default': true},
        ];
      }
      return {'addresses': addresses};
    }
    if (path.startsWith('me/orders?')) {
      return {
        'orders': [
          {
            'order_number': 'PF-123',
            'token': 'old',
            'total': 45000,
            'status': 'completed',
            'payment_status': 'paid',
          },
        ],
        'meta': {'last_page': 1},
      };
    }
    if (path.startsWith('me/orders/old/reorder')) {
      return {
        'items': [
          {
            'product_name': 'Margherita',
            'quantity': 1,
            'previous_unit_price': 45000,
            'modifier_names': ['Keju'],
            'current': {
              'product_id': 7,
              'product_name': 'Margherita',
              'unit_price': 55000,
              'line_total': 55000,
              'quantity': 1,
              'variant_id': 4,
              'variant_name': 'M',
              'modifiers': [
                {
                  'modifier_id': 3,
                  'modifier_name': 'Keju',
                  'price_delta': 5000,
                },
              ],
            },
          },
          {
            'product_name': 'Roti',
            'quantity': 1,
            'modifier_names': [],
            'unavailable_reason': 'Stok habis',
            'current': null,
          },
        ],
      };
    }
    return super.request(path, body: body, key: key, method: method);
  }
}

extension Steps on WidgetTester {
  Future<void> tapText(String label) async {
    final target = find.text(label).last;
    await ensureVisible(target);
    await tap(target);
    await pumpAndSettle();
  }

  Future<void> fill(List<String> values) async {
    for (var i = 0; i < values.length; i++) {
      await enterText(find.byType(TextFormField).at(i), values[i]);
    }
  }

  Future<void> startApp(CustomerFixture api) async {
    await pumpWidget(PizzaApp(api, key: UniqueKey()));
    await pumpAndSettle();
  }
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({'intro-v1': 'done'}));
  testWidgets(
    'onboarding, register, edit profile, restore session and logout',
    (t) async {
      FlutterSecureStorage.setMockInitialValues({});
      final api = CustomerFixture();
      await t.startApp(api);
      await t.tapText('Masuk atau daftar');
      await t.tapText('Daftar akun baru');
      await t.fill([
        'Tamu Uji',
        'uji@example.test',
        '081234567890',
        'contoh123',
      ]);
      await t.tapText('Daftar');
      expect(api.calls['auth/register']?['email'], 'uji@example.test');
      await t.tapText('Edit profil');
      await t.fill(['Nama Baru']);
      await t.tapText('Simpan');
      expect(find.text('Nama Baru'), findsOneWidget);
      final restored = CustomerFixture()..customer = api.customer;
      await t.startApp(restored);
      expect(restored.user?['name'], 'Nama Baru');
      await t.tapText('Profil');
      await t.tapText('Keluar');
      await t.tapText('Keluar');
      expect(restored.user, isNull);
      expect(await storage.read(key: sessionKey), isNull);
    },
  );
  testWidgets('OTP recovery rejects invalid code and returns to login', (
    t,
  ) async {
    final api = CustomerFixture();
    await t.startApp(api);
    await t.tapText('Profil');
    await t.tapText('Lupa kata sandi?');
    await t.fill(['uji@example.test']);
    await t.tapText('Kirim kode');
    await t.fill(['000000', 'contoh123', 'contoh123']);
    await t.tapText('Simpan');
    expect(find.text('Kode tidak valid'), findsOneWidget);
    await t.fill(['123456']);
    await t.tapText('Simpan');
    expect(api.calls['auth/reset-password']?['email'], 'uji@example.test');
    expect(find.text('Masuk sekarang'), findsOneWidget);
  });
  testWidgets('preview reorder, preserve cart across restart, isolate guest', (
    t,
  ) async {
    final api = CustomerFixture();
    await t.startApp(api);
    await t.tapText('Profil');
    await t.fill(['081234567890', 'contoh123']);
    await t.tapText('Masuk sekarang');
    await t.tapText('Pesanan');
    await t.tapText('Pesan lagi');
    expect(find.text('Stok habis'), findsOneWidget);
    expect(api.calls.containsKey('me/orders/old/reorder?branch_id=1'), isTrue);
    await t.tapText('Tambah yang tersedia');
    expect(find.text('M · Keju'), findsOneWidget);
    expect(find.text('Roti'), findsNothing);
    await t.startApp(CustomerFixture());
    await t.tapText('Keranjang');
    expect(find.text('M · Keju'), findsOneWidget);
    await t.tapText('Profil');
    await t.tapText('Keluar');
    await t.tapText('Keluar');
    await t.tapText('Keranjang');
    expect(find.text('Keranjang masih kosong'), findsOneWidget);
  });
  testWidgets('saved address creation, default checkout, update and deletion', (
    t,
  ) async {
    final api = CustomerFixture()..delivery = true;
    await api.changeSession({'token': 'fixture', 'customer': api.customer});
    await t.startApp(api);
    await t.tapText('Profil');
    await t.tapText('Alamat tersimpan');
    await t.tapText('Tambah alamat');
    await t.fill(['Rumah', 'Tamu Uji', '081234567890', 'Jalan Kemang 12']);
    await t.enterText(find.byType(TextField).last, 'Kemang');
    await t.tap(find.byTooltip('Cari area'));
    await t.pumpAndSettle();
    await t.tapText('Kemang');
    await t.tapText('Simpan alamat');
    expect(api.addresses.single['area_id'], 'ID10');
    await t.tapText('Edit');
    await t.fill(['Kantor']);
    await t.tapText('Simpan alamat');
    expect(find.text('Kantor'), findsOneWidget);
    await t.pageBack();
    await t.pumpAndSettle();
    await t.tapText('Beranda');
    await t.tapText('Margherita');
    await t.tapText('Tambah · Rp50.000');
    await t.tapText('Lanjut ke checkout');
    await t.tapText('Antar ke alamat saya');
    await t.tapText('Periksa total');
    expect(api.calls['checkout/quote']?['destination_area_id'], 'ID10');
    await t.tapText('Buat pesanan');
    expect(api.calls['orders']?['customer_phone'], api.customer['phone']);
    expect(api.calls['orders']?['delivery_address'], 'Jalan Kemang 12');
    expect(find.text('PF-001'), findsOneWidget);
    await t.pageBack();
    await t.pumpAndSettle();
    await t.tapText('Profil');
    await t.tapText('Alamat tersimpan');
    await t.tapText('Hapus');
    await t.tapText('Hapus');
    expect(api.addresses, isEmpty);
  });

  testWidgets(
    'filter, sort by actual variant price and search on compact screen',
    (t) async {
      t.view.physicalSize = const Size(360, 740);
      t.view.devicePixelRatio = 1;
      addTearDown(t.view.resetPhysicalSize);
      addTearDown(t.view.resetDevicePixelRatio);
      final items = <Json>[
        {
          'name': 'Pizza jamur',
          'category': {'name': 'Pizza'},
          'base_price': 1000,
          'variants': [
            {'price': 50000},
          ],
        },
        {
          'name': 'Teh',
          'category': {'name': 'Minuman'},
          'base_price': 10000,
          'variants': [],
        },
      ];
      await t.pumpWidget(
        MaterialApp(home: Scaffold(body: Menu(items, (_) {}, full: true))),
      );
      await t.tap(find.byTooltip('Urutkan menu'));
      await t.pumpAndSettle();
      await t.tapText('Harga terendah');
      expect(
        t.getTopLeft(find.text('Teh')).dx,
        lessThan(t.getTopLeft(find.text('Pizza jamur')).dx),
      );
      await t.tapText('Minuman');
      expect(find.text('Pizza jamur'), findsNothing);
      await t.enterText(find.byType(TextField), 'kopi');
      await t.pumpAndSettle();
      expect(find.text('Menu tidak ditemukan'), findsOneWidget);
    },
  );
  test(
    'expired session clears credentials and stale checkout cannot run as guest',
    () async {
      final api = CustomerFixture();
      await api.changeSession({
        'customer': api.customer,
        'token': 'fixture',
        'expires_at': '2020-01-01T00:00:00Z',
      });
      final old = Orders(api);
      await api.restore();
      expect(api.user, isNull);
      expect(await storage.read(key: sessionKey), isNull);
      await expectLater(old.submit({'branch_id': 1}), throwsA(isA<Problem>()));
      expect(api.attempts, isEmpty);
      expect(old.pending, isFalse);
    },
  );
}
