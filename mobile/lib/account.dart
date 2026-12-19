import 'package:flutter/material.dart';

import 'menu.dart';
import 'shop.dart';
import 'addresses.dart';

class Welcome extends StatelessWidget {
  const Welcome(this.finish, {super.key});
  final ValueChanged<bool> finish;
  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: forest,
    body: SafeArea(
      child: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(26),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Align(
                alignment: Alignment.centerLeft,
                child: CircleAvatar(
                  radius: 44,
                  backgroundColor: Colors.white,
                  child: Image.asset('brand.png', width: 62),
                ),
              ),
              const SizedBox(height: 36),
              const Text(
                'Pizza Fuzta',
                style: TextStyle(
                  fontSize: 36,
                  color: Colors.white,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -1,
                ),
              ),
              const SizedBox(height: 12),
              const Text(
                'Pilih cabang, racik pizza, lalu ambil di gerai atau minta diantar.',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 18,
                  height: 1.45,
                ),
              ),
              const SizedBox(height: 32),
              const Text(
                'Masuk untuk menyimpan alamat dan memesan ulang dari riwayat.',
                style: TextStyle(color: lime, fontSize: 16),
              ),
              const SizedBox(height: 24),
              FilledButton(
                style: FilledButton.styleFrom(
                  backgroundColor: lime,
                  foregroundColor: forest,
                ),
                onPressed: () => finish(false),
                child: const Text('Lihat menu'),
              ),
              TextButton(
                onPressed: () => finish(true),
                child: const Text(
                  'Masuk atau daftar',
                  style: TextStyle(color: Colors.white),
                ),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

class Account extends StatefulWidget {
  const Account(this.api, {super.key});
  final Api api;
  @override
  State<Account> createState() => _AccountState();
}

enum _Mode { login, register, forgot, reset, profile, edit }

class _AccountState extends State<Account> {
  late final api = widget.api;
  late var mode = api.user == null ? _Mode.login : _Mode.profile;
  final form = GlobalKey<FormState>();
  final values = <String, String>{};
  bool busy = false;
  String? error, message;
  @override
  void initState() {
    super.initState();
    if (api.expired) {
      message = 'Sesi berakhir. Masuk kembali dengan akun yang sama.';
    }
    if (mode == _Mode.profile) {
      run(() async {
        final result = await api.request('me');
        if (mounted) await api.updateProfile(result['customer']);
      });
    }
  }

  void switchTo(_Mode next, {String? notice}) {
    setState(() {
      error = null;
      message = notice;
      values.removeWhere((k, _) => k != 'phone' && k != 'email');
      mode = next;
    });
  }

  Future<void> run(Future<void> Function() action) async {
    if (busy) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await action();
    } catch (e) {
      error = explain(e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> send() async {
    if (!form.currentState!.validate()) return;
    form.currentState!.save();
    final data = Map<String, String>.of(values);
    if (mode == _Mode.reset &&
        data['password'] != data['password_confirmation']) {
      setState(() => error = 'Kedua kata sandi harus sama.');
      return;
    }
    await run(() async {
      switch (mode) {
        case _Mode.login:
        case _Mode.register:
          if (mode == _Mode.login) data.remove('email');
          final result = await api.request(
            mode == _Mode.login ? 'auth/login' : 'auth/register',
            body: data,
          );
          await api.changeSession(result);
        case _Mode.forgot:
          await api.request(
            'auth/forgot-password',
            body: {'email': data['email']},
          );
          if (mounted) {
            switchTo(
              _Mode.reset,
              notice:
                  'Jika email terdaftar, kode dikirim dan berlaku 10 menit.',
            );
          }
        case _Mode.reset:
          data.remove('phone');
          await api.request('auth/reset-password', body: data);
          if (mounted) {
            switchTo(
              _Mode.login,
              notice: 'Kata sandi berhasil diubah. Silakan masuk.',
            );
          }
        case _Mode.edit:
          final result = await api.request(
            'me',
            method: 'PATCH',
            body: {'name': data['name']},
          );
          await api.updateProfile(result['customer']);
          if (mounted) switchTo(_Mode.profile, notice: 'Nama diperbarui.');
        case _Mode.profile:
          break;
      }
    });
  }

  Widget field(String key, String label, {TextInputType? type}) {
    final secret = key.startsWith('password');
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        key: ValueKey(key),
        initialValue: values[key],
        enabled: !busy,
        keyboardType: type,
        autocorrect: !secret,
        enableSuggestions: !secret,
        obscureText: secret,
        decoration: InputDecoration(labelText: label),
        onSaved: (s) => values[key] = secret ? s! : s!.trim(),
        validator: (s) {
          if (s == null || s.trim().isEmpty) return 'Isi $label.';
          if (key == 'email' &&
              !RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(s.trim())) {
            return 'Periksa alamat email.';
          }
          if (key == 'code' && !RegExp(r'^\d{6}$').hasMatch(s.trim())) {
            return 'Masukkan enam digit.';
          }
          if (secret && mode != _Mode.login && s.length < 8) {
            return 'Minimal 8 karakter.';
          }
          return null;
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final user = api.user;
    final heading = switch (mode) {
      _Mode.login => 'Masuk',
      _Mode.register => 'Buat akun',
      _Mode.forgot => 'Lupa kata sandi',
      _Mode.reset => 'Kata sandi baru',
      _Mode.edit => 'Edit profil',
      _Mode.profile => user?['name'] ?? 'Profil',
    };
    return SingleChildScrollView(
      padding: const EdgeInsets.all(22),
      child: Form(
        key: form,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Align(
              alignment: Alignment.centerLeft,
              child: Image.asset('brand.png', height: 54),
            ),
            const SizedBox(height: 16),
            Text(heading, style: title.copyWith(fontSize: 28)),
            const SizedBox(height: 18),
            if (message != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 14),
                child: Text(message!, style: bold),
              ),
            if (mode == _Mode.profile && user != null) ...[
              Text(user['phone']),
              if (user['email'] != null) Text(user['email']),
              const SizedBox(height: 18),
              ListTile(
                leading: const Icon(Icons.edit_outlined),
                title: const Text('Edit profil'),
                onTap: busy
                    ? null
                    : () {
                        switchTo(_Mode.edit);
                        values['name'] = user['name'];
                      },
              ),
              ListTile(
                leading: const Icon(Icons.location_on_outlined),
                title: const Text('Alamat tersimpan'),
                onTap: busy
                    ? null
                    : () => Navigator.push(
                        context,
                        MaterialPageRoute(builder: (_) => Addresses(api)),
                      ),
              ),
              ListTile(
                leading: const Icon(Icons.logout),
                title: const Text('Keluar'),
                onTap: busy
                    ? null
                    : () async {
                        if (await confirm(
                              context,
                              'Keluar dari akun ini?',
                              'Keluar',
                            ) &&
                            mounted) {
                          await run(api.logout);
                        }
                      },
              ),
            ] else ...[
              KeyedSubtree(
                key: ValueKey(mode),
                child: Column(
                  children: [
                    if ([_Mode.register, _Mode.edit].contains(mode))
                      field('name', 'Nama'),
                    if ([_Mode.register, _Mode.forgot].contains(mode))
                      field('email', 'Email', type: TextInputType.emailAddress),
                    if ([_Mode.register, _Mode.login].contains(mode))
                      field('phone', 'Nomor HP', type: TextInputType.phone),
                    if (mode == _Mode.reset)
                      field('code', 'Kode OTP', type: TextInputType.number),
                    if (![_Mode.forgot, _Mode.edit].contains(mode))
                      field('password', 'Kata sandi'),
                    if (mode == _Mode.reset)
                      field('password_confirmation', 'Ulangi kata sandi'),
                  ],
                ),
              ),
              if (!busy)
                FilledButton(
                  onPressed: send,
                  child: Text(switch (mode) {
                    _Mode.login => 'Masuk sekarang',
                    _Mode.register => 'Daftar',
                    _Mode.forgot => 'Kirim kode',
                    _ => 'Simpan',
                  }),
                ),
              if (!busy && mode == _Mode.login) ...[
                TextButton(
                  onPressed: () => switchTo(_Mode.forgot),
                  child: const Text('Lupa kata sandi?'),
                ),
                TextButton(
                  onPressed: () => switchTo(_Mode.register),
                  child: const Text('Daftar akun baru'),
                ),
              ] else if (!busy) ...[
                if (mode == _Mode.reset)
                  TextButton(
                    onPressed: () => switchTo(_Mode.forgot),
                    child: const Text('Kirim ulang kode'),
                  ),
                TextButton(
                  onPressed: () =>
                      switchTo(user == null ? _Mode.login : _Mode.profile),
                  child: const Text('Kembali'),
                ),
              ],
            ],
            if (busy) const LinearProgressIndicator(),
            if (error != null)
              Text(
                error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
          ],
        ),
      ),
    );
  }
}
