import 'dart:async';

import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import 'menu.dart';
import 'addresses.dart';
import 'shop.dart';

class Checkout extends StatefulWidget {
  const Checkout(this.orders, this.branch, this.lines, {super.key});
  final Orders orders;
  final Json branch;
  final List<Line> lines;
  @override
  State<Checkout> createState() => _CheckoutState();
}

class _CheckoutState extends State<Checkout> {
  final form = GlobalKey<FormState>();
  String name = '', phone = '', address = '', query = '';
  bool delivery = false, busy = false;
  String? error;
  int? subtotal;
  List<Json> areas = [], rates = [];
  Json? area, rate;
  late final api = widget.orders.api;
  late final user = api.user;
  int addressVersion = 0;
  void useAddress(Json a) {
    addressVersion++;
    address = a['address'];
    query = a['label'];
    area = {'id': a['area_id']};
    areas = [];
    resetQuote();
  }

  Future<void> changeMode(bool enabled) async {
    setState(() {
      delivery = enabled;
      resetQuote();
    });
    if (enabled && user != null && address.isEmpty) {
      await run(() async {
        final list = rows((await api.request('me/addresses'))['addresses']);
        final selected = list.where((a) => a['is_default'] == true).firstOrNull;
        if (selected != null) useAddress(selected);
      });
    }
  }

  Future<void> pickAddress() async {
    final a = await Navigator.push<Json>(
      context,
      MaterialPageRoute(builder: (_) => Addresses(api, pick: true)),
    );
    if (mounted && a != null) setState(() => useAddress(a));
  }

  Json get base => {
    'branch_id': widget.branch['id'],
    'fulfillment': delivery ? 'delivery' : 'pickup',
    'items': widget.lines.map((x) => x.item).toList(),
  };
  void resetQuote() {
    subtotal = null;
    rate = null;
    rates = [];
    error = null;
  }

  Future<void> run(Future<void> Function() action) async {
    if (busy) return;
    FocusScope.of(context).unfocus();
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await action();
    } catch (e) {
      if (api.identity.value != widget.orders.owner) return;
      if (widget.orders.pending) {
        if (mounted) Navigator.pop(context, true);
      } else {
        error = explain(e);
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> search() async {
    if (query.length < 2) throw Problem('Ketik minimal dua huruf nama area.');
    final result = await widget.orders.api.request(
      'delivery/areas?query=${Uri.encodeQueryComponent(query)}',
    );
    areas = rows(result['areas']);
    if (areas.isEmpty) throw Problem('Area tidak ditemukan. Coba kata lain.');
  }

  Future<void> review() async {
    if (!form.currentState!.validate()) return;
    if (delivery && area == null) {
      throw Problem('Cari dan pilih area pengiriman.');
    }
    final quote = await widget.orders.api.request(
      'checkout/quote',
      body: {...base, if (delivery) 'destination_area_id': area!['id']},
    );
    rates = rows(quote['options']).toList()
      ..sort((a, b) => (a['fee'] as int).compareTo(b['fee']));
    if (rates.isEmpty) throw Problem('Belum ada layanan untuk tujuan ini.');
    subtotal = quote['subtotal'];
    rate = rates.first;
  }

  Future<void> place() async {
    if (!form.currentState!.validate()) return;
    await widget.orders.submit({
      ...base,
      'customer_name': user?['name'] ?? name,
      'customer_phone': user?['phone'] ?? phone,
      if (delivery) ...{
        'delivery_address': address,
        'delivery_area_id': area!['id'],
        'courier_name': rate!['courier_name'],
        'courier_service': rate!['courier_service'],
      },
    });
    if (mounted) Navigator.pop(context, true);
  }

  @override
  Widget build(BuildContext context) {
    final estimate = widget.lines.fold<int>(0, (n, l) => n + l.price * l.qty);
    final total = subtotal ?? estimate;
    return PopScope(
      canPop: !busy,
      child: Scaffold(
        appBar: AppBar(title: const Text('Periksa pesanan', style: title)),
        body: SafeArea(
          child: AbsorbPointer(
            absorbing: busy,
            child: Form(
              key: form,
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(18),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(widget.branch['name'], style: title),
                    Text(
                      delivery
                          ? 'Diantar ke alamat Anda'
                          : 'Ambil sendiri di cabang',
                      style: bold,
                    ),
                    if (widget.branch['supports_delivery'] == true)
                      SwitchListTile(
                        contentPadding: EdgeInsets.zero,
                        title: const Text('Antar ke alamat saya'),
                        value: delivery,
                        onChanged: changeMode,
                      ),
                    if (user != null)
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: const Icon(Icons.person_outline),
                        title: Text(user!['name']),
                        subtitle: Text(user!['phone']),
                      ),
                    if (!delivery) Text("${widget.branch['address'] ?? ''}"),
                    const SizedBox(height: 16),
                    if (user == null) ...[
                      TextFormField(
                        decoration: const InputDecoration(
                          labelText: 'Nama penerima',
                        ),
                        onChanged: (v) => name = v.trim(),
                        validator: (_) => name.isEmpty || name.length > 255
                            ? 'Masukkan nama penerima.'
                            : null,
                      ),
                      const SizedBox(height: 12),
                      TextFormField(
                        decoration: const InputDecoration(
                          labelText: 'Nomor HP',
                          hintText: '08…',
                        ),
                        keyboardType: TextInputType.phone,
                        onChanged: (v) => phone = v
                            .replaceAll(RegExp(r'[\s-]'), '')
                            .replaceFirst(RegExp(r'^\+?62'), '0'),
                        validator: (_) =>
                            RegExp(r'^08[0-9]{8,13}$').hasMatch(phone)
                            ? null
                            : 'Periksa nomor HP.',
                      ),
                    ],
                    if (delivery) ...[
                      if (user != null)
                        TextButton.icon(
                          onPressed: pickAddress,
                          icon: const Icon(Icons.location_on_outlined),
                          label: const Text('Pilih alamat tersimpan'),
                        ),
                      const SizedBox(height: 12),
                      TextFormField(
                        key: ValueKey('address-$addressVersion'),
                        initialValue: address,
                        decoration: const InputDecoration(
                          labelText: 'Alamat lengkap',
                        ),
                        onChanged: (v) => address = v.trim(),
                        validator: (_) =>
                            address.length < 10 || address.length > 500
                            ? 'Masukkan 10–500 karakter alamat.'
                            : null,
                      ),
                      const SizedBox(height: 12),
                      TextFormField(
                        key: ValueKey('area-$addressVersion'),
                        initialValue: query,
                        decoration: InputDecoration(
                          labelText:
                              addressVersion > 0 &&
                                  area != null &&
                                  areas.isEmpty
                              ? 'Area alamat tersimpan'
                              : 'Kecamatan atau kode pos',
                          suffixIcon: IconButton(
                            tooltip: 'Cari area',
                            onPressed: () => run(search),
                            icon: const Icon(Icons.search),
                          ),
                        ),
                        onChanged: (v) => setState(() {
                          query = v.trim();
                          area = null;
                          areas = [];
                          resetQuote();
                        }),
                        onFieldSubmitted: (_) => run(search),
                      ),
                      for (final a in areas)
                        ListTile(
                          title: Text(
                            [
                              a['name'],
                              a['city'],
                              a['postal_code'],
                            ].nonNulls.join(', '),
                          ),
                          selected: a == area,
                          onTap: () => setState(() {
                            area = a;
                            areas = [a];
                            resetQuote();
                          }),
                        ),
                      for (final r in rates)
                        ListTile(
                          title: Text(
                            "${r['courier_name']} · ${r['courier_service']}",
                          ),
                          subtitle: Text(rupiah(r['fee'])),
                          trailing: r == rate
                              ? const Icon(Icons.check_circle, color: brand)
                              : null,
                          onTap: () => setState(() => rate = r),
                        ),
                    ],
                    const SizedBox(height: 22),
                    const Text('Rincian pesanan', style: bold),
                    const SizedBox(height: 8),
                    for (final l in widget.lines)
                      Text("${l.qty} × ${l.product['name']} ${l.options}"),
                    const Divider(height: 28),
                    if (total != estimate)
                      Text(
                        'Harga menu berubah dari ${rupiah(estimate)}.',
                        style: bold,
                      ),
                    amount('Harga menu', total),
                    if (delivery && rate == null)
                      const Text(
                        'Ongkos kirim belum termasuk. Pilih area lalu tekan Periksa total.',
                      ),
                    if (rate != null) ...[
                      if (delivery) amount('Ongkir', rate!['fee']),
                      const Divider(),
                      amount(
                        subtotal == null ? 'Estimasi total' : 'Total',
                        total + (rate!['fee'] as int),
                      ),
                      const Text(
                        'Pastikan jumlah dan cabang sudah benar sebelum membuat pesanan.',
                      ),
                    ],
                    if (error != null)
                      Semantics(
                        liveRegion: true,
                        child: Text(
                          error!,
                          style: TextStyle(
                            color: Theme.of(context).colorScheme.error,
                          ),
                        ),
                      ),
                    const SizedBox(height: 18),
                    if (busy)
                      const Center(child: CircularProgressIndicator())
                    else
                      FilledButton(
                        onPressed: () => run(rate == null ? review : place),
                        child: Text(
                          rate == null ? 'Periksa total' : 'Buat pesanan',
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class OrderStatus extends StatefulWidget {
  const OrderStatus(this.orders, this.home, {super.key});
  final Orders orders;
  final VoidCallback home;
  @override
  State<OrderStatus> createState() => _OrderStatusState();
}

class _OrderStatusState extends State<OrderStatus> {
  late final orders = widget.orders;
  bool get busy => orders.updating;
  String? error;
  late final AppLifecycleListener listener;
  late final Timer timer;
  @override
  void initState() {
    super.initState();
    listener = AppLifecycleListener(onResume: refresh);
    orders.api.updates.addListener(refresh);
    timer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed &&
          ModalRoute.of(context)?.isCurrent == true) {
        refresh();
      }
    });
    refresh();
  }

  @override
  void dispose() {
    timer.cancel();
    orders.api.updates.removeListener(refresh);
    listener.dispose();
    super.dispose();
  }

  void refresh() {
    if (orders.saved?['token'] != null && !busy && !refreshing) {
      run(orders.refresh, silent: orders.saved?['order'] != null);
    }
  }

  bool refreshing = false;
  Future<void> run(
    Future<void> Function() action, {
    bool silent = false,
  }) async {
    if (busy || refreshing) return;
    setState(() {
      if (silent) {
        refreshing = true;
      } else {
        orders.updating = true;
      }
      error = null;
    });
    try {
      await action();
    } catch (e) {
      error = explain(e);
    } finally {
      if (silent) {
        refreshing = false;
      } else {
        orders.updating = false;
      }
      if (mounted) setState(() {});
    }
  }

  Future<void> pay() async {
    final uri = paymentLink(orders.saved);
    if (uri == null ||
        !await launchUrl(uri, mode: LaunchMode.externalApplication)) {
      throw Problem('Tautan tidak tersedia. Perbarui status pesanan.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final saved = orders.saved;
    if (saved == null) {
      return Notice(
        'Belum ada pesanan di perangkat ini',
        'Pilih menu',
        widget.home,
      );
    }
    final Json? order = saved['order'];
    final canPay =
        order == null ||
        (['unpaid', 'pending'].contains(order['payment_status']) &&
            order['status'] != 'cancelled');
    return PopScope(
      canPop: !busy,
      child: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (order != null)
            Container(
              decoration: panel,
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(order['order_number'], style: title),
                  const SizedBox(height: 12),
                  Text(
                    "Pesanan · ${status[order['status']] ?? order['status']}",
                  ),
                  Text(
                    "Pembayaran · ${status[order['payment_status']] ?? order['payment_status']}",
                  ),
                  const Divider(),
                  Timeline(order),
                  const Divider(),
                  for (final item in rows(order['items']))
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(
                        "${item['quantity']} × ${item['product_name']}",
                      ),
                      subtitle: Text(
                        [
                          item['variant_name'],
                          ...rows(item['modifiers'] ?? [])
                              .map((m) => m['modifier_name']),
                        ].nonNulls.join(' · '),
                      ),
                    ),
                  const SizedBox(height: 16),
                  amount('Total', order['total']),
                ],
              ),
            )
          else if (!busy && !orders.viewOnly)
            const Text(
              'Status belum pasti. Pulihkan pesanan awal sebelum membuat pesanan lain.',
            ),
          const SizedBox(height: 18),
          if (error != null)
            Text(
              error!,
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          if (busy)
            const Center(child: CircularProgressIndicator())
          else ...[
            if (canPay && saved['payment_expires_at'] != null)
              Countdown(saved['payment_expires_at'], () {
                if (mounted) setState(() {});
              }, key: ValueKey(saved['payment_expires_at'])),
            if (canPay && paymentLink(saved) != null)
              FilledButton(
                onPressed: refreshing ? null : () => run(pay),
                child: const Text('Bayar sekarang'),
              )
            else if (canPay && invoice(saved) != null)
              const Text('Tautan pembayaran tidak dikenali. Hubungi cabang.')
            else if (canPay && saved['pay_at_counter'] == true)
              const Text(
                'Sebutkan nomor pesanan dan bayar di kasir saat mengambil pesanan.',
              )
            else if (canPay && saved['body'] != null && !refreshing)
              FilledButton(
                onPressed: () => run(orders.submit),
                child: Text(
                  order == null ? 'Pulihkan pesanan' : 'Coba lagi pembayaran',
                ),
              ),
            if (saved['token'] != null)
              TextButton.icon(
                onPressed: refresh,
                icon: const Icon(Icons.refresh),
                label: const Text('Perbarui status'),
              ),
          ],
        ],
      ),
    );
  }
}

const status = {
  'queued': 'Dalam antrean',
  'accepted': 'Diterima',
  'preparing': 'Sedang disiapkan',
  'ready': 'Siap',
  'completed': 'Selesai',
  'cancelled': 'Dibatalkan',
  'paid': 'Lunas',
  'unpaid': 'Belum dibayar',
  'pending': 'Menunggu pembayaran',
  'voided': 'Dibatalkan',
  'refunded': 'Dikembalikan',
};

String orderState(Json order) =>
    "${status[order['status']] ?? order['status']} · ${status[order['payment_status']] ?? order['payment_status']}";

class Timeline extends StatelessWidget {
  const Timeline(this.order, {super.key});
  final Json order;
  @override
  Widget build(BuildContext context) {
    final delivery = order['delivery_status'];
    final shipping = [
      'picked',
      'in_transit',
      'dropping_off',
      'delivered',
    ].contains(delivery);
    final stages = [
      'queued',
      'accepted',
      'preparing',
      'ready',
      if (order['delivery_address'] != null || shipping) 'shipping',
      'completed',
    ];
    final current = order['status'] == 'completed'
        ? 'completed'
        : shipping
        ? 'shipping'
        : order['status'];
    if (order['status'] == 'cancelled') return const Text('Pesanan dibatalkan');
    if (!stages.contains(current)) {
      return Text(status[order['status']] ?? 'Status belum tersedia');
    }
    return Column(
      children: [
        for (final stage in stages)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 5),
            child: Row(
              children: [
                Icon(
                  stages.indexOf(stage) <= stages.indexOf(current)
                      ? Icons.check_circle
                      : Icons.circle_outlined,
                  size: 19,
                  color: stage == current ? brand : forest,
                ),
                const SizedBox(width: 10),
                Flexible(
                  child: Text(
                    stage == 'shipping' ? 'Dalam pengiriman' : status[stage]!,
                    style: stage == current ? bold : null,
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

class Countdown extends StatefulWidget {
  const Countdown(this.until, this.expired, {super.key});
  final String until;
  final VoidCallback expired;
  @override
  State<Countdown> createState() => _CountdownState();
}

class _CountdownState extends State<Countdown> {
  late final Timer timer;
  int get seconds {
    final remaining =
        DateTime.tryParse(widget.until)
            ?.difference(DateTime.now())
            .inMilliseconds ??
        0;
    return remaining <= 0 ? 0 : (remaining + 999) ~/ 1000;
  }

  @override
  void initState() {
    super.initState();
    timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (seconds <= 0) {
        timer.cancel();
        widget.expired();
      } else {
        setState(() {});
      }
    });
  }

  @override
  void dispose() {
    timer.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final n = seconds;
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Text(
        n <= 0
            ? 'Waktu pembayaran habis. Perbarui status sebelum mencoba lagi.'
            : "Sisa waktu bayar ${n ~/ 60}:${(n % 60).toString().padLeft(2, '0')}",
        style: bold,
      ),
    );
  }
}
