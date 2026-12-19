import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pizza_fruzta/main.dart';
import 'package:pizza_fruzta/menu.dart';
import 'package:pizza_fruzta/shop.dart';

import 'shop_test.dart' show Fixture;

class Intermittent extends Fixture {
  bool disconnected = false;
  int reads = 0;
  @override
  Future<Json> request(
    String path, {
    Json? body,
    String? key,
    String? method,
  }) async {
    if (path == 'branches') {
      reads++;
      if (disconnected) throw TimeoutException('offline');
    }
    return super.request(path, body: body, key: key, method: method);
  }
}

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({'intro-v1': 'done'}));
  testWidgets(
    'offline menu survives restart, stays read-only, then reconnects without checkout',
    (t) async {
      final api = Intermittent();
      t.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await t.pumpWidget(PizzaApp(api));
      await t.pumpAndSettle();
      api.disconnected = true;
      await t.pumpWidget(PizzaApp(api, key: UniqueKey()));
      await t.pumpAndSettle();
      expect(find.text('Menu tersimpan'), findsOneWidget);
      await t.tap(find.text('Margherita'));
      await t.pumpAndSettle();
      expect(find.text('Sambungkan kembali untuk memesan.'), findsOneWidget);
      expect(find.textContaining('Tambah ·'), findsNothing);
      await t.pageBack();
      await t.pumpAndSettle();
      api.disconnected = false;
      await t.pump(const Duration(seconds: 6));
      await t.pumpAndSettle();
      expect(find.text('Menu tersimpan'), findsNothing);
      expect(find.text('Margherita'), findsOneWidget);
      expect(api.reads, 3);
      expect(api.attempts, isEmpty);
    },
  );
  testWidgets('cache from a different branch cannot replace the cart branch', (
    t,
  ) async {
    final api = Intermittent();
    await t.pumpWidget(PizzaApp(api));
    await t.pumpAndSettle();
    await Orders(api).saveCart(2, [
      Line({'id': 8, 'name': 'Air', 'base_price': 5000}, null, [], 1),
    ]);
    api.disconnected = true;
    await t.pumpWidget(PizzaApp(api, key: UniqueKey()));
    await t.pumpAndSettle();
    expect(find.text('Margherita'), findsNothing);
    await t.tap(find.text('Keranjang').last);
    await t.pumpAndSettle();
    expect(find.text('Air'), findsOneWidget);
    expect(
      t
          .widget<FilledButton>(
            find.widgetWithText(FilledButton, 'Lanjut ke checkout'),
          )
          .onPressed,
      isNull,
    );
    await t.pumpWidget(const SizedBox());
  });
  test('simultaneous checkouts only submit once', () async {
    final api = Fixture();
    final orders = Orders(api);
    final a = orders.submit({'branch_id': 1});
    await expectLater(orders.submit({'branch_id': 1}), throwsA(isA<Problem>()));
    await a;
    expect(api.attempts, hasLength(1));
  });
  test('only active invoices from the configured payment domain open', () {
    Uri? parse(String url) => paymentLink({
      'order': {'status': 'queued', 'payment_status': 'unpaid'},
      'payment_url': url,
      'payment_expires_at': '2099-01-01T00:00:00Z',
    });
    expect(parse('https://sandbox.doku.com/pay'), isNotNull);
    for (final url in [
      'https://doku.com.example.test',
      'https://notdoku.com',
      'https://user@doku.com',
      'http://doku.com',
      'https://doku.com:8443',
      'https://localhost',
    ]) {
      expect(parse(url), isNull);
    }
    expect(validApi('https://staging.example.test/api/v1'), isTrue);
    expect(validApi('http://staging.example.test/api/v1'), isFalse);
    expect(validApi('https://user@example.test/api/v1'), isFalse);
  });
  for (final width in [320.0, 900.0]) {
    testWidgets('lazy menu at width $width and enlarged text', (t) async {
      t.view.physicalSize = Size(width, 740);
      t.view.devicePixelRatio = 1;
      addTearDown(t.view.resetPhysicalSize);
      addTearDown(t.view.resetDevicePixelRatio);
      final products = List<Json>.generate(
        200,
        (i) => {
          'name': 'Pizza cabang $i',
          'base_price': 105000,
          'variants': [],
        },
      );
      await t.pumpWidget(
        MaterialApp(
          home: MediaQuery(
            data: MediaQueryData(
              textScaler: TextScaler.linear(width < 400 ? 1.6 : 1),
            ),
            child: Scaffold(body: Menu(products, (_) {}, full: true)),
          ),
        ),
      );
      expect(find.text('Pizza cabang 0'), findsOneWidget);
      expect(find.text('Pizza cabang 199'), findsNothing);
      if (width > 800) {
        expect(
          t.getTopLeft(find.text('Pizza cabang 2')).dy,
          t.getTopLeft(find.text('Pizza cabang 0')).dy,
        );
      }
      expect(t.takeException(), isNull);
    });
  }
}
