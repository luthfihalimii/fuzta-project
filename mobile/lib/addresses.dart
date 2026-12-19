import 'package:flutter/material.dart';

import 'menu.dart';
import 'shop.dart';

class Addresses extends StatefulWidget {
  const Addresses(this.api, {this.pick = false, super.key});
  final Api api;
  final bool pick;
  @override
  State<Addresses> createState() => _AddressesState();
}

class _AddressesState extends State<Addresses> {
  List<Json> list = [];
  bool busy = false;
  String? error;
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load({Json? remove}) async {
    setState(() {
      busy = true;
      error = null;
    });
    try {
      if (remove != null) {
        await widget.api.request(
          "me/addresses/${remove['id']}",
          method: 'DELETE',
        );
      }
      list = rows((await widget.api.request('me/addresses'))['addresses']);
    } catch (e) {
      error = explain(e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> edit([Json? address]) async {
    final changed = await Navigator.push<bool>(
      context,
      MaterialPageRoute(builder: (_) => AddressEditor(widget.api, address)),
    );
    if (changed == true && mounted) await load();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text(
        widget.pick ? 'Pilih alamat' : 'Alamat tersimpan',
        style: title,
      ),
    ),
    body: SafeArea(
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (busy)
            const LinearProgressIndicator()
          else if (error != null)
            Notice(error!, 'Muat ulang', load)
          else ...[
            if (list.isEmpty)
              const Padding(
                padding: EdgeInsets.all(20),
                child: Text('Belum ada alamat tersimpan.'),
              ),
            for (final a in list)
              Container(
                margin: const EdgeInsets.only(bottom: 14),
                decoration: panel,
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(a['label'], style: title),
                    if (a['is_default'] == true)
                      const Text('Alamat utama', style: bold),
                    Text("${a['recipient_name']} · ${a['phone']}"),
                    Text(a['address']),
                    Wrap(
                      children: [
                        if (widget.pick)
                          TextButton(
                            onPressed: () => Navigator.pop(context, a),
                            child: const Text('Pakai alamat'),
                          ),
                        TextButton(
                          onPressed: () => edit(a),
                          child: const Text('Edit'),
                        ),
                        TextButton(
                          onPressed: () async {
                            if (await confirm(
                                  context,
                                  'Hapus alamat ini?',
                                  'Hapus',
                                ) &&
                                mounted) {
                              await load(remove: a);
                            }
                          },
                          child: const Text('Hapus'),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            if (list.length < 10)
              FilledButton.icon(
                onPressed: edit,
                icon: const Icon(Icons.add),
                label: const Text('Tambah alamat'),
              ),
          ],
        ],
      ),
    ),
  );
}

class AddressEditor extends StatefulWidget {
  const AddressEditor(this.api, this.address, {super.key});
  final Api api;
  final Json? address;
  @override
  State<AddressEditor> createState() => _AddressEditorState();
}

class _AddressEditorState extends State<AddressEditor> {
  final form = GlobalKey<FormState>();
  late final Json data =
      widget.address == null
            ? {
                'recipient_name': widget.api.user!['name'],
                'phone': widget.api.user!['phone'],
                'is_default': false,
              }
            : {...widget.address!}
        ..remove('id');
  String query = '';
  List<Json> results = [];
  bool busy = false;
  String? error;
  Future<void> submit({bool search = false}) async {
    if (busy) return;
    FocusScope.of(context).unfocus();
    if (!search && !form.currentState!.validate()) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      if (search) {
        if (query.length < 2) throw Problem('Masukkan minimal dua huruf.');
        results = rows(
          (await widget.api.request(
            'delivery/areas?query=${Uri.encodeQueryComponent(query)}',
          ))['areas'],
        );
        if (results.isEmpty) throw Problem('Area tidak ditemukan.');
      } else {
        if (data['area_id'] == null) {
          throw Problem('Cari dan pilih area pengiriman.');
        }
        form.currentState!.save();
        final id = widget.address?['id'];
        await widget.api.request(
          id == null ? 'me/addresses' : 'me/addresses/$id',
          method: id == null ? 'POST' : 'PATCH',
          body: data,
        );
        if (mounted) Navigator.pop(context, true);
      }
    } catch (e) {
      error = explain(e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text(
        widget.address == null ? 'Tambah alamat' : 'Edit alamat',
        style: title,
      ),
    ),
    body: SafeArea(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(18),
        child: Form(
          key: form,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final f in {
                'label': 'Label alamat',
                'recipient_name': 'Nama penerima',
                'phone': 'Nomor HP',
                'address': 'Alamat lengkap',
                'notes': 'Catatan (opsional)',
              }.entries)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: TextFormField(
                    enabled: !busy,
                    initialValue: data[f.key],
                    decoration: InputDecoration(labelText: f.value),
                    keyboardType: f.key == 'phone'
                        ? TextInputType.phone
                        : TextInputType.text,
                    validator: (s) => f.key != 'notes' && s!.trim().isEmpty
                        ? 'Wajib diisi'
                        : null,
                    onSaved: (s) => data[f.key] = s!.trim(),
                  ),
                ),
              TextField(
                enabled: !busy,
                decoration: InputDecoration(
                  labelText: 'Kecamatan atau kode pos',
                  suffixIcon: IconButton(
                    tooltip: 'Cari area',
                    onPressed: () => submit(search: true),
                    icon: const Icon(Icons.search),
                  ),
                ),
                onChanged: (v) => setState(() {
                  query = v.trim();
                  results = [];
                  data.remove('area_id');
                }),
                onSubmitted: (_) => submit(search: true),
              ),
              if (data['area_id'] != null && results.isEmpty)
                const Text('Menggunakan area tersimpan.', style: bold),
              for (final a in results)
                ListTile(
                  title: Text(
                    [
                      a['name'],
                      a['city'],
                      a['postal_code'],
                    ].nonNulls.join(', '),
                  ),
                  selected: data['area_id'] == a['id'],
                  trailing: data['area_id'] == a['id']
                      ? const Icon(Icons.check_circle)
                      : null,
                  onTap: busy
                      ? null
                      : () => setState(() => data['area_id'] = a['id']),
                ),
              SwitchListTile(
                title: const Text('Alamat utama'),
                value: data['is_default'] == true,
                onChanged: busy || widget.address?['is_default'] == true
                    ? null
                    : (v) => setState(() => data['is_default'] = v),
              ),
              if (error != null)
                Text(
                  error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              if (busy)
                const LinearProgressIndicator()
              else
                FilledButton(
                  onPressed: submit,
                  child: const Text('Simpan alamat'),
                ),
            ],
          ),
        ),
      ),
    ),
  );
}
