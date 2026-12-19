import 'package:flutter/material.dart';

import 'checkout.dart';
import 'inbox.dart';
import 'menu.dart';
import 'shop.dart';

class History extends StatefulWidget {
  const History(this.orders, this.branch, this.add, {super.key});
  final Orders orders;
  final Json? branch;
  final ValueChanged<List<Line>> add;
  @override
  State<History> createState() => _HistoryState();
}

class _HistoryState extends State<History> {
  final entries = <Json>[];
  int page = 0, last = 1;
  bool busy = false;
  String? error;
  late final api = widget.orders.api;
  @override
  void initState() {
    super.initState();
    api.updates.addListener(reset);
    load();
  }

  void reset() => load(reset: true);
  @override
  void dispose() {
    api.updates.removeListener(reset);
    super.dispose();
  }

  Future<void> load({bool reset = false}) async {
    if (busy) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final next = reset ? 1 : page + 1;
      final data = await api.request('me/orders?page=$next');
      final items = rows(data['orders']);
      if (reset) entries.clear();
      entries.addAll(items);
      page = next;
      last = data['meta']['last_page'];
    } catch (e) {
      error = explain(e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> reorder(Json summary) async {
    if (busy) return;
    final token = Uri.encodeComponent(summary['token']);
    setState(() => busy = true);
    try {
      final data = await api.request(
        'me/orders/$token/reorder?branch_id=${widget.branch!['id']}',
      );
      if (!mounted) return;
      final lines = <Line>[];
      final tiles = <Widget>[];
      for (final item in rows(data['items'])) {
        final Json? current = item['current'];
        if (current != null) lines.add(Line.reorder(current));
        final modifiers = item['modifier_names'] as List;
        final options = [
          item['variant_name'],
          ...modifiers,
        ].nonNulls.join(' · ');
        tiles.add(
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text("${item['quantity']} × ${item['product_name']}"),
            subtitle: Text(
              [
                if (options.isNotEmpty) options,
                if (current == null)
                  item['unavailable_reason'] ?? 'Tidak tersedia',
                if (current != null &&
                    item['previous_unit_price'] != current['unit_price'])
                  "Harga sebelumnya ${rupiah(item['previous_unit_price'])} per item",
              ].join('\n'),
            ),
            trailing: current == null
                ? null
                : Text(rupiah(current['line_total']), style: bold),
          ),
        );
      }
      setState(() => busy = false);
      final approved = await showModalBottomSheet<bool>(
        context: context,
        showDragHandle: true,
        isScrollControlled: true,
        useSafeArea: true,
        builder: (c) => SafeArea(
          child: ListView(
            shrinkWrap: true,
            padding: const EdgeInsets.all(20),
            children: [
              Text('Pesan lagi di ${widget.branch!['name']}', style: title),
              ...tiles,
              if (lines.isNotEmpty) ...[
                amount(
                  'Subtotal saat ini',
                  lines.fold<int>(0, (sum, l) => sum + l.qty * l.price),
                ),
                const SizedBox(height: 14),
                FilledButton(
                  onPressed: () => Navigator.pop(c, true),
                  child: const Text('Tambah yang tersedia'),
                ),
              ],
              TextButton(
                onPressed: () => Navigator.pop(c),
                child: const Text('Tutup'),
              ),
            ],
          ),
        ),
      );
      if (mounted && approved == true) widget.add(lines);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(explain(e))));
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => RefreshIndicator(
    onRefresh: () => load(reset: true),
    child: ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      children: [
        if (widget.orders.saved != null)
          ListTile(
            leading: const Icon(Icons.receipt_long),
            title: Text(
              widget.orders.pending
                  ? 'Pulihkan pesanan'
                  : 'Pesanan terakhir di perangkat',
            ),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => openLatest(context, widget.orders),
          ),
        Row(
          children: [
            const Expanded(child: Text('Riwayat pesanan', style: title)),
            IconButton(
              tooltip: 'Perbarui riwayat',
              onPressed: busy ? null : () => load(reset: true),
              icon: const Icon(Icons.refresh),
            ),
          ],
        ),
        if (entries.isEmpty && !busy && error == null)
          const Text('Belum ada pesanan dari akun ini.'),
        for (final order in entries)
          Container(
            decoration: panel,
            margin: const EdgeInsets.only(bottom: 12),
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(order['order_number'], style: title),
                Text(orderState(order)),
                Text(rupiah(order['total']), style: bold),
                Wrap(
                  children: [
                    TextButton(
                      onPressed: busy
                          ? null
                          : () => track(context, api, order['token']),
                      child: const Text('Detail'),
                    ),
                    TextButton(
                      onPressed: busy || widget.branch == null
                          ? null
                          : () => reorder(order),
                      child: const Text('Pesan lagi'),
                    ),
                  ],
                ),
              ],
            ),
          ),
        if (busy)
          const LinearProgressIndicator()
        else if (error != null)
          Notice(error!, 'Coba lagi', load)
        else if (page < last)
          TextButton(onPressed: load, child: const Text('Muat lebih banyak')),
      ],
    ),
  );
}

Future<void> openLatest(BuildContext context, Orders orders) =>
    Navigator.push<void>(
      context,
      MaterialPageRoute(
        builder: (c) => Scaffold(
          appBar: AppBar(title: const Text('Pesanan terakhir')),
          body: SafeArea(child: OrderStatus(orders, () => Navigator.pop(c))),
        ),
      ),
    );
