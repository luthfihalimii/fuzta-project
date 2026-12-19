import 'package:flutter/material.dart';

import 'shop.dart';
import 'menu.dart';
import 'checkout.dart';

Future<void> track(BuildContext context, Api api, String token) async {
  final orders = Orders(api, viewOnly: true)..saved = {'token': token};
  await Navigator.push(
    context,
    MaterialPageRoute<void>(
      builder: (c) => Scaffold(
        appBar: AppBar(title: const Text('Detail pesanan')),
        body: SafeArea(child: OrderStatus(orders, () => Navigator.pop(c))),
      ),
    ),
  );
}

Future<void> openAlert(BuildContext context, Api api, int id) async {
  final owner = api.identity.value;
  if (owner == null) return;
  try {
    final result = await api.request('me/notifications/$id', method: 'PATCH');
    if (!context.mounted || owner != api.identity.value) return;
    api.updates.value++;
    await track(context, api, result['token']);
  } catch (e) {
    if (context.mounted) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(explain(e))));
    }
  }
}

class Inbox extends StatefulWidget {
  const Inbox(this.api, {super.key});
  final Api api;
  @override
  State<Inbox> createState() => _InboxState();
}

class _InboxState extends State<Inbox> {
  final entries = <Json>[];
  int page = 0, last = 1;
  bool busy = false;
  String? error;
  @override
  void initState() {
    super.initState();
    widget.api.updates.addListener(load);
    load();
  }

  @override
  void dispose() {
    widget.api.updates.removeListener(load);
    super.dispose();
  }

  Future<void> load([bool more = false]) async {
    if (busy) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final next = more ? page + 1 : 1;
      final data = await widget.api.request('me/notifications?page=$next');
      final items = rows(data['notifications']);
      if (!more) entries.clear();
      entries.addAll(items);
      page = next;
      last = data['last_page'];
    } catch (e) {
      error = explain(e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Notifikasi')),
    body: SafeArea(
      child: RefreshIndicator(
        onRefresh: load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          children: [
            ValueListenableBuilder(
              valueListenable: widget.api.pushError,
              builder: (_, failed, child) => failed
                  ? const Text(
                      'Notifikasi perangkat belum aktif. Pembaruan pesanan tetap tampil di sini.',
                    )
                  : const SizedBox.shrink(),
            ),
            if (!busy && entries.isEmpty && error == null)
              const Center(child: Text('Belum ada kabar pesanan.')),
            for (final row in entries)
              ListTile(
                leading: Icon(
                  row['read']
                      ? Icons.notifications_none
                      : Icons.notifications_active,
                  color: brand,
                ),
                title: Text(row['title'], style: row['read'] ? null : bold),
                subtitle: Text(
                  "${row['order_number']} · ${DateTime.parse(row['created_at']).toUtc().add(const Duration(hours: 7)).toString().substring(0, 16)} WIB",
                ),
                onTap: () => openAlert(context, widget.api, row['id']),
              ),
            if (busy)
              const LinearProgressIndicator()
            else if (error != null)
              Notice(error!, 'Coba lagi', load)
            else if (page < last)
              TextButton(
                onPressed: () => load(true),
                child: const Text('Muat lebih banyak'),
              ),
          ],
        ),
      ),
    ),
  );
}
