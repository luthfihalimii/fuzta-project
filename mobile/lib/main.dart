import 'dart:async';

import 'package:flutter/services.dart';

import 'updates.dart';
import 'inbox.dart';

import 'package:flutter/material.dart';

import 'dart:convert';

import 'account.dart';
import 'history.dart';
import 'shop.dart';
import 'menu.dart';
import 'checkout.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  PaintingBinding.instance.imageCache.maximumSizeBytes = 48 * 1024 * 1024;
  runApp(PizzaApp(Api()));
}

class PizzaApp extends StatefulWidget {
  const PizzaApp(this.api, {super.key});
  final Api api;
  @override
  State<PizzaApp> createState() => _PizzaAppState();
}

class _PizzaAppState extends State<PizzaApp> {
  late final api = widget.api;
  bool? welcome;
  bool profile = false;
  String? error;
  @override
  void initState() {
    super.initState();
    start();
  }

  Future<void> start() async {
    try {
      await api.restore();
      welcome = await storage.read(key: 'intro-v1') == null;
    } catch (e) {
      error = 'Penyimpanan aman belum tersedia.';
    }
    if (mounted) setState(() {});
  }

  Future<void> finish(bool account) async {
    try {
      await storage.write(key: 'intro-v1', value: 'done');
      if (mounted) {
        setState(() {
          welcome = false;
          profile = account;
        });
      }
    } catch (e) {
      if (mounted) setState(() => error = 'Gagal menyimpan pilihan.');
    }
  }

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<int?>(
    valueListenable: api.identity,
    builder: (context, id, _) => MaterialApp(
      key: ValueKey(id),
      debugShowCheckedModeBanner: false,
      title: 'Pizza Fuzta',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(
          seedColor: brand,
          primary: brand,
          surface: Colors.white,
          onSurface: forest,
        ),
        scaffoldBackgroundColor: canvas,
        appBarTheme: const AppBarTheme(
          backgroundColor: canvas,
          centerTitle: true,
          scrolledUnderElevation: 0,
        ),
        inputDecorationTheme: InputDecorationTheme(
          filled: true,
          fillColor: Colors.white,
          border: OutlineInputBorder(
            borderRadius: BorderRadius.circular(20),
            borderSide: BorderSide.none,
          ),
        ),
        filledButtonTheme: FilledButtonThemeData(
          style: FilledButton.styleFrom(
            minimumSize: const Size(48, 54),
            textStyle: const TextStyle(
              fontSize: 16,
              fontWeight: FontWeight.bold,
            ),
          ),
        ),
        chipTheme: const ChipThemeData(
          selectedColor: lime,
          backgroundColor: Colors.white,
          side: BorderSide.none,
          shape: StadiumBorder(),
        ),
      ),
      home: error != null
          ? Scaffold(
              body: Notice(error!, 'Coba lagi', () {
                setState(() => error = null);
                start();
              }),
            )
          : welcome == null
          ? Scaffold(
              backgroundColor: Colors.white,
              body: Center(child: Image.asset('brand.png', width: 88)),
            )
          : welcome!
          ? Welcome(finish)
          : Store(api, profile: profile || api.expired),
    ),
  );
}

class Store extends StatefulWidget {
  const Store(this.api, {this.profile = false, super.key});
  final bool profile;
  final Api api;
  @override
  State<Store> createState() => _StoreState();
}

class _StoreState extends State<Store> {
  late final orders = Orders(widget.api);
  final cart = <Line>[];
  List<Json> branches = [], products = [];
  Json? branch;
  int? selectedId;
  bool loading = false, restored = false;
  int tab = 0;
  String? error;
  @override
  void initState() {
    super.initState();
    if (widget.profile) tab = 4;
    lifecycle = AppLifecycleListener(
      onResume: () {
        if (offline && !loading) load();
        if (orders.owner != null) widget.api.updates.value++;
      },
    );
    if (orders.owner != null) {
      updates =
          Updates(widget.api, (id) {
              if (mounted) openAlert(context, widget.api, id);
            })
            ..connect()
            ..push();
      widget.api.updates.addListener(sync);
      timer = Timer.periodic(const Duration(seconds: 40), (_) {
        if (WidgetsBinding.instance.lifecycleState ==
            AppLifecycleState.resumed) {
          if (tab == 3 || ModalRoute.of(context)?.isCurrent != true) {
            widget.api.updates.value++;
          } else {
            sync();
          }
        }
      });
      sync();
    }
    load();
  }

  Updates? updates;
  Timer? timer, retry;
  bool offline = false;
  String connectionLabel = 'Koneksi terputus';
  int failures = 0;
  String get cacheKey => 'catalog:v1:$endpoint';
  Future<void> cachedMenu(int? wanted) async {
    try {
      final raw = await storage.read(key: cacheKey);
      if (raw == null) return;
      final cache = jsonDecode(raw) as Json;
      final Json cached = cache['branch'];
      if (wanted != null && cached['id'] != wanted) return;
      final items = rows(cache['products']);
      if (items.isEmpty) return;
      selectedId = cached['id'];
      branch = {...cached, 'is_open': false};
      branches = [branch!];
      products = items;
    } catch (_) {
      // Kerusakan cache katalog tidak boleh menghapus sesi atau pesanan.
    }
  }

  AppLifecycleListener? lifecycle;
  int unread = 0;
  Json? active;
  int revision = 0;
  Future<void> sync() async {
    final current = ++revision;
    try {
      final data = await widget.api.request('me/notifications');
      if (!mounted || revision != current || data['unread'] is! int) return;
      setState(() {
        unread = data['unread'];
        active = data['active'];
      });
    } catch (_) {
      // Daftar notifikasi menampilkan kesalahan beserta tombol coba lagi.
    }
  }

  @override
  void dispose() {
    widget.api.updates.removeListener(sync);
    updates?.dispose();
    timer?.cancel();
    retry?.cancel();
    lifecycle?.dispose();
    super.dispose();
  }

  Future<void> load([Json? target]) async {
    if (!mounted || loading) return;
    retry?.cancel();
    final requested = target?['id'] as int?;
    if (requested != null) {
      selectedId = requested;
      branch = target;
    }
    setState(() {
      loading = true;
      if (!offline || requested != null) {
        error = null;
        products = [];
      }
    });
    try {
      if (!restored) {
        await orders.restore();
        final raw = await storage.read(key: orders.cartKey);
        if (raw != null) {
          final data = jsonDecode(raw) as Json;
          if (data['revision'] != orders.saved?['cartRevision']) {
            selectedId = data['branch'];
            cart.addAll(rows(data['lines']).map(Line.restore).toList());
            orders.cartRevision = data['revision'];
          }
        }
        restored = true;
        if (orders.pending) tab = 3;
      }
      final latest = rows((await widget.api.request('branches'))['branches']);
      branches = latest;
      final id = selectedId;
      branch = id == null
          ? branches.where((b) => b['is_open'] == true).firstOrNull ??
                branches.firstOrNull
          : branches.where((b) => b['id'] == id).firstOrNull;
      if (branch == null) {
        throw Problem(
          'Cabang belum tersedia. Pilih cabang lain atau muat ulang.',
          404,
        );
      }
      selectedId = branch!['id'];
      products = rows(
        (await widget.api.request(
          'products?branch_id=${branch!['id']}',
        ))['products'],
      );
      offline = false;
      failures = 0;
      error = null;
      if (!mounted) return;
      try {
        await storage.write(
          key: cacheKey,
          value: jsonEncode({'branch': branch, 'products': products}),
        );
      } catch (_) {
        // Menu online tetap bisa dipakai saat cache tidak dapat ditulis.
      }
    } catch (e) {
      if (!mounted) return;
      error = explain(e);
      connectionLabel = e is Problem && e.status >= 500
          ? 'Layanan terganggu'
          : 'Koneksi terputus';
      products = [];
      offline =
          restored &&
          (e is TimeoutException ||
              e is Problem &&
                  (e.status == 0 || e.status == 408 || e.status >= 500));
      if (offline) {
        await cachedMenu(selectedId);
        if (!mounted) return;
        final delay = [5, 10, 20, 40, 60][failures.clamp(0, 4)];
        failures++;
        retry = Timer(Duration(seconds: delay), () {
          if (mounted &&
              WidgetsBinding.instance.lifecycleState ==
                  AppLifecycleState.resumed) {
            load();
          }
        });
      }
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> persist() async {
    try {
      await orders.saveCart(selectedId, cart);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Keranjang belum tersimpan di perangkat.'),
          ),
        );
      }
    }
  }

  void add(List<Line> items) {
    if (cart.length + items.length > 100) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Maksimal 100 baris dalam keranjang.')),
      );
      return;
    }
    HapticFeedback.lightImpact();
    setState(() {
      cart.addAll(items);
      tab = 2;
    });
    persist();
  }

  Future<void> choose() async {
    final next = await showModalBottomSheet<Json>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          children: [
            for (final b in branches)
              ListTile(
                title: Text(b['name']),
                subtitle: Text(hours(b)),
                trailing: b == branch
                    ? const Icon(Icons.check_circle, color: brand)
                    : null,
                onTap: () => Navigator.pop(context, b),
              ),
          ],
        ),
      ),
    );
    if (!mounted || next == null || next == branch) return;
    if (cart.isNotEmpty &&
        !await confirm(
          context,
          'Pindah cabang dan kosongkan keranjang?',
          'Pindah',
        )) {
      return;
    }
    if (!mounted) return;
    cart.clear();
    await persist();
    await load(next);
  }

  Future<void> details(Json p) async {
    final item = await Navigator.push<Line>(
      context,
      MaterialPageRoute(builder: (_) => Detail(p, readOnly: offline)),
    );
    if (!mounted || item == null || offline) return;
    add([item]);
  }

  Future<void> checkout() async {
    if (widget.api.user == null &&
        orders.saved?['token'] != null &&
        !await confirm(
          context,
          'Hanya pesanan terbaru yang bisa dilacak di perangkat ini. Lanjutkan?',
          'Lanjutkan',
        )) {
      return;
    }
    if (!mounted ||
        loading ||
        offline ||
        error != null ||
        branch?['is_open'] != true) {
      return;
    }
    final placed = await Navigator.push<bool>(
      context,
      MaterialPageRoute(builder: (_) => Checkout(orders, branch!, cart)),
    );
    if (!mounted) return;
    if (placed == true || orders.pending) {
      setState(() {
        cart.clear();
        tab = 3;
      });
      await persist();
      if (mounted && widget.api.user != null && tab == 3) {
        sync();
        await openLatest(context, orders);
        if (mounted) sync();
      }
    } else {
      load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final count = cart.fold<int>(0, (n, line) => n + line.qty);
    final total = cart.fold<int>(0, (n, line) => n + line.qty * line.price);
    final canChoose =
        branches.isNotEmpty && (branch == null || branches.length > 1);
    final open = !loading && error == null && branch?['is_open'] == true;
    return Scaffold(
      appBar: AppBar(
        toolbarHeight: 72,
        title: tab <= 1
            ? Row(
                children: [
                  Image.asset('brand.png', width: 44),
                  const SizedBox(width: 10),
                  Expanded(
                    child: InkWell(
                      onTap: loading || branches.isEmpty ? null : choose,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            offline
                                ? connectionLabel
                                : branch == null
                                ? 'Pilih cabang'
                                : hours(branch!),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 12, color: brand),
                          ),
                          Row(
                            children: [
                              Flexible(
                                child: Text(
                                  branch?['name'] ?? 'Pizza Fuzta',
                                  overflow: TextOverflow.ellipsis,
                                  style: title,
                                ),
                              ),
                              const Icon(Icons.expand_more),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              )
            : Text(
                [
                  '',
                  '',
                  'Keranjang',
                  widget.api.user == null ? 'Pesanan terakhir' : 'Pesanan saya',
                  'Profil',
                ][tab],
                style: title,
              ),
        actions: [
          if (tab == 0 && orders.owner != null)
            IconButton(
              tooltip: 'Notifikasi',
              icon: Badge.count(
                count: unread,
                isLabelVisible: unread > 0,
                child: const Icon(Icons.notifications_outlined),
              ),
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => Inbox(widget.api)),
              ),
            ),
          if (tab == 2 && cart.isNotEmpty)
            IconButton(
              tooltip: 'Kosongkan keranjang',
              icon: const Icon(Icons.delete_outline),
              onPressed: () async {
                if (await confirm(
                      context,
                      'Kosongkan keranjang?',
                      'Kosongkan',
                    ) &&
                    mounted) {
                  setState(cart.clear);
                  await persist();
                }
              },
            ),
          if (tab <= 2)
            IconButton(
              tooltip: 'Muat ulang',
              onPressed: loading ? null : () => load(),
              icon: const Icon(Icons.refresh),
            ),
        ],
      ),
      body: SafeArea(
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 650),
            child: AnimatedSwitcher(
              duration: MediaQuery.disableAnimationsOf(context)
                  ? Duration.zero
                  : const Duration(milliseconds: 220),
              transitionBuilder: (child, anim) => FadeTransition(
                opacity: anim,
                child: SlideTransition(
                  position: Tween<Offset>(
                    begin: const Offset(.035, 0),
                    end: Offset.zero,
                  ).animate(anim),
                  child: child,
                ),
              ),
              child: KeyedSubtree(
                key: ValueKey(tab),
                child: switch (tab) {
                  0 || 1 => Column(
                    children: [
                      if (offline && products.isNotEmpty)
                        Semantics(
                          liveRegion: true,
                          child: ListTile(
                            leading: const Icon(Icons.cloud_off_outlined),
                            title: const Text('Menu tersimpan', style: bold),
                            subtitle: const Text(
                              'Harga dan stok perlu diperbarui sebelum checkout.',
                            ),
                            trailing: loading
                                ? const SizedBox.square(
                                    dimension: 20,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                    ),
                                  )
                                : TextButton(
                                    onPressed: () => load(),
                                    child: const Text('Coba lagi'),
                                  ),
                          ),
                        ),
                      if (tab == 0 && active != null)
                        ListTile(
                          tileColor: lime,
                          leading: const Icon(Icons.receipt_long),
                          title: Text(
                            "Pesanan ${active!['order_number']}",
                            style: bold,
                          ),
                          subtitle: Text(orderState(active!)),
                          trailing: const Icon(Icons.chevron_right),
                          onTap: () =>
                              track(context, widget.api, active!['token']),
                        ),
                      Expanded(
                        child: RefreshIndicator(
                          onRefresh: () async {
                            if (!loading) await load();
                            if (mounted && orders.owner != null) await sync();
                          },
                          child: loading && products.isEmpty
                              ? const MenuSkeleton()
                              : products.isEmpty
                              ? Notice(
                                  error ?? 'Belum ada menu di cabang ini.',
                                  canChoose ? 'Ganti cabang' : 'Muat ulang',
                                  canChoose ? choose : () => load(),
                                  location: error == null ? branch : null,
                                )
                              : Menu(
                                  products,
                                  details,
                                  full: tab == 1,
                                  readOnly: offline,
                                  key: ValueKey(selectedId),
                                ),
                        ),
                      ),
                    ],
                  ),
                  2 =>
                    cart.isEmpty
                        ? Notice(
                            'Keranjang masih kosong',
                            'Lihat menu',
                            () => setState(() => tab = 0),
                          )
                        : Column(
                            children: [
                              Expanded(
                                child: ListView(
                                  padding: const EdgeInsets.all(16),
                                  children: [
                                    Text(
                                      branch?['name'] ??
                                          'Cabang tidak tersedia',
                                      style: title,
                                    ),
                                    for (final line in cart)
                                      Dismissible(
                                        key: ObjectKey(line),
                                        direction: DismissDirection.endToStart,
                                        background: Container(
                                          alignment: Alignment.centerRight,
                                          padding: const EdgeInsets.all(22),
                                          child: Icon(
                                            Icons.delete_outline,
                                            color: Theme.of(context)
                                                .colorScheme
                                                .error,
                                          ),
                                        ),
                                        confirmDismiss: (_) => confirm(
                                          context,
                                          "Hapus ${line.product['name']}?",
                                          'Hapus',
                                        ),
                                        onDismissed: (_) {
                                          setState(() => cart.remove(line));
                                          persist();
                                        },
                                        child: Container(
                                          margin: const EdgeInsets.only(
                                            top: 12,
                                          ),
                                          padding: const EdgeInsets.all(10),
                                          decoration: panel,
                                          child: Row(
                                            children: [
                                              SizedBox(
                                                width: 82,
                                                height: 98,
                                                child: Photo(line.product),
                                              ),
                                              const SizedBox(width: 12),
                                              Expanded(
                                                child: Column(
                                                  crossAxisAlignment:
                                                      CrossAxisAlignment.start,
                                                  children: [
                                                    Text(
                                                      line.product['name'],
                                                      style: title,
                                                    ),
                                                    if (line.options.isNotEmpty)
                                                      Text(line.options),
                                                    Wrap(
                                                      crossAxisAlignment:
                                                          WrapCrossAlignment
                                                              .center,
                                                      spacing: 6,
                                                      children: [
                                                        Text(
                                                          rupiah(
                                                            line.price *
                                                                line.qty,
                                                          ),
                                                          style: bold,
                                                        ),
                                                        Counter(line.qty, (
                                                          v,
                                                        ) async {
                                                          if (v == 0 &&
                                                              !await confirm(
                                                                context,
                                                                'Hapus ${line.product['name']}?',
                                                                'Hapus',
                                                              )) {
                                                            return;
                                                          }
                                                          if (mounted) {
                                                            setState(() {
                                                              if (v == 0) {
                                                                cart.remove(
                                                                  line,
                                                                );
                                                              } else {
                                                                line.qty = v;
                                                              }
                                                            });
                                                            await persist();
                                                          }
                                                        }),
                                                      ],
                                                    ),
                                                  ],
                                                ),
                                              ),
                                            ],
                                          ),
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                              Padding(
                                padding: const EdgeInsets.all(16),
                                child: Column(
                                  crossAxisAlignment:
                                      CrossAxisAlignment.stretch,
                                  children: [
                                    if (branch != null)
                                      Text(
                                        "${branch!['name']} · $count item",
                                        style: bold,
                                      ),
                                    amount('Harga menu', total),
                                    if (!open)
                                      Text(
                                        error ??
                                            (loading
                                                ? 'Memeriksa cabang…'
                                                : branch == null
                                                ? 'Pilih cabang lain'
                                                : hours(branch!)),
                                      ),
                                    const SizedBox(height: 12),
                                    FilledButton(
                                      onPressed: orders.pending
                                          ? () => setState(() => tab = 3)
                                          : open
                                          ? checkout
                                          : null,
                                      child: Text(
                                        orders.pending
                                            ? 'Pulihkan pesanan'
                                            : 'Lanjut ke checkout',
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ],
                          ),
                  4 => Account(widget.api),
                  _ =>
                    !restored
                        ? Notice(
                            'Penyimpanan belum siap',
                            'Coba lagi',
                            loading ? null : () => load(),
                          )
                        : widget.api.user != null
                        ? History(orders, branch, add)
                        : OrderStatus(orders, () => setState(() => tab = 0)),
                },
              ),
            ),
          ),
        ),
      ),
      bottomNavigationBar: NavigationBar(
        height: 72,
        labelBehavior:
            MediaQuery.sizeOf(context).width < 390 ||
                MediaQuery.textScalerOf(context).scale(14) > 16
            ? NavigationDestinationLabelBehavior.onlyShowSelected
            : NavigationDestinationLabelBehavior.alwaysShow,
        selectedIndex: tab,
        onDestinationSelected: (i) {
          if (!orders.updating && restored) setState(() => tab = i);
        },
        backgroundColor: Colors.white,
        indicatorColor: lime,
        destinations: [
          const NavigationDestination(
            icon: Icon(Icons.home_outlined),
            label: 'Beranda',
          ),
          const NavigationDestination(icon: Icon(Icons.search), label: 'Menu'),
          NavigationDestination(
            icon: TweenAnimationBuilder<double>(
              key: ValueKey(count),
              duration: Duration(
                milliseconds: MediaQuery.disableAnimationsOf(context) ? 0 : 280,
              ),
              tween: Tween(begin: count > 0 ? 1.4 : 1, end: 1),
              curve: Curves.easeOutBack,
              builder: (_, scale, child) =>
                  Transform.scale(scale: scale, child: child),
              child: Badge.count(
                count: count,
                isLabelVisible: count > 0,
                backgroundColor: brand,
                child: const Icon(Icons.shopping_bag_outlined),
              ),
            ),
            label: 'Keranjang',
          ),
          const NavigationDestination(
            icon: Icon(Icons.receipt_long_outlined),
            label: 'Pesanan',
          ),
          const NavigationDestination(
            icon: Icon(Icons.person_outline),
            label: 'Profil',
          ),
        ],
      ),
    );
  }
}

String hours(Json b) => b['is_closed_all_day'] == true
    ? 'Tutup hari ini'
    : '${b['is_open'] ? 'Buka' : 'Tutup'} · ${b['opens_at']}–${b['closes_at']} WIB';
