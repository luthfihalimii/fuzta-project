import 'package:flutter/material.dart';

import 'shop.dart';

const brand = Color(0xff056a4d),
    forest = Color(0xff163129),
    lime = Color(0xffc4e86b),
    canvas = Color(0xfff4f6f4),
    yellow = Color(0xffffc72c);
const title = TextStyle(
  fontSize: 18,
  fontWeight: FontWeight.w700,
  letterSpacing: -.5,
);
const bold = TextStyle(fontWeight: FontWeight.bold, color: brand);
final panel = BoxDecoration(
  color: Colors.white,
  borderRadius: BorderRadius.circular(22),
);
Widget amount(String name, int price) => Row(
  children: [
    Expanded(child: Text(name)),
    Text(rupiah(price), style: title),
  ],
);
Future<bool> confirm(
  BuildContext context,
  String question,
  String action,
) async =>
    await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(question),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(c, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(c, true),
            child: Text(action),
          ),
        ],
      ),
    ) ??
    false;

class Notice extends StatelessWidget {
  const Notice(this.text, this.label, this.tap, {this.location, super.key});
  final Json? location;
  final String text, label;
  final VoidCallback? tap;
  @override
  Widget build(BuildContext context) => Center(
    child: SingleChildScrollView(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (location case final b?)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(24),
              decoration: BoxDecoration(
                color: forest,
                borderRadius: BorderRadius.circular(28),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Icon(Icons.storefront_outlined, color: lime, size: 38),
                  const SizedBox(height: 28),
                  Text(
                    b['name'],
                    style: title.copyWith(color: Colors.white, fontSize: 26),
                  ),
                  if (b['address'] case final String address) ...[
                    const SizedBox(height: 8),
                    Text(address, style: const TextStyle(color: Colors.white)),
                  ],
                  const SizedBox(height: 16),
                  Text(
                    b['is_closed_all_day'] == true
                        ? 'Tutup hari ini'
                        : "Jam buka  ${b['opens_at']}–${b['closes_at']} WIB",
                    style: bold.copyWith(color: yellow),
                  ),
                ],
              ),
            )
          else
            const Icon(Icons.local_pizza_outlined, color: brand, size: 52),
          const SizedBox(height: 14),
          Text(text, textAlign: TextAlign.center, style: title),
          const SizedBox(height: 18),
          FilledButton(onPressed: tap, child: Text(label)),
        ],
      ),
    ),
  );
}

class Photo extends StatelessWidget {
  const Photo(this.p, {super.key});
  final Json p;
  @override
  Widget build(BuildContext context) {
    final fallback = ColoredBox(
      color: forest,
      child: Center(child: Image.asset('brand.png', width: 60)),
    );
    final path = p['image_url'];
    final source = path is String ? Uri.tryParse(path) : null;
    final url = source == null ? null : Uri.parse(endpoint).resolveUri(source);
    return ClipRRect(
      borderRadius: BorderRadius.circular(18),
      child:
          url == null ||
              path == '' ||
              url.scheme != 'https' ||
              url.host.isEmpty ||
              url.userInfo.isNotEmpty
          ? fallback
          : LayoutBuilder(
              builder: (context, box) {
                final pixels =
                    box.maxWidth * MediaQuery.devicePixelRatioOf(context);
                return Image.network(
                  url.toString(),
                  cacheWidth: pixels <= 256
                      ? 256
                      : pixels <= 512
                      ? 512
                      : 1024,
                  fit: BoxFit.cover,
                  excludeFromSemantics: true,
                  errorBuilder: (_, _, _) => fallback,
                );
              },
            ),
    );
  }
}

class Counter extends StatelessWidget {
  const Counter(this.qty, this.change, {this.minimum = 0, super.key});
  final int qty, minimum;
  final ValueChanged<int> change;
  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      IconButton(
        tooltip: 'Kurangi',
        onPressed: qty > minimum ? () => change(qty - 1) : null,
        icon: const Icon(Icons.remove),
      ),
      Text('$qty', style: bold),
      IconButton(
        tooltip: 'Tambah',
        onPressed: qty < 99 ? () => change(qty + 1) : null,
        icon: const Icon(Icons.add, color: brand),
      ),
    ],
  );
}

int startPrice(Json p) {
  final sizes = rows(p['variants']);
  return sizes.isEmpty
      ? p['base_price']
      : sizes.map<int>((v) => v['price']).reduce((a, b) => a < b ? a : b);
}

class Menu extends StatefulWidget {
  const Menu(
    this.products,
    this.show, {
    required this.full,
    this.readOnly = false,
    super.key,
  });
  final bool full, readOnly;
  final List<Json> products;
  final ValueChanged<Json> show;
  @override
  State<Menu> createState() => _MenuState();
}

class _MenuState extends State<Menu> {
  final search = TextEditingController();
  @override
  void dispose() {
    search.dispose();
    super.dispose();
  }

  String query = '';
  String? category;
  int sort = 0;
  @override
  Widget build(BuildContext context) {
    final categories = <String>{
      for (final p in widget.products)
        if (p['category'] != null) p['category']['name'],
    };
    final filtered = widget.products
        .where(
          (p) =>
              (category == null || p['category']?['name'] == category) &&
              p['name'].toString().toLowerCase().contains(query),
        )
        .toList();
    if (sort != 0) {
      filtered.sort(
        (a, b) => sort == 3
            ? a['name'].toString().compareTo(b['name'])
            : sort * startPrice(a).compareTo(startPrice(b)),
      );
    }
    final feature = widget.products
        .where((p) => p['image_url'] != null)
        .firstOrNull;
    final header = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextField(
          controller: search,
          decoration: InputDecoration(
            suffixIcon: PopupMenuButton<int>(
              tooltip: 'Urutkan menu',
              initialValue: sort,
              icon: Icon(Icons.tune, color: sort == 0 ? forest : brand),
              onSelected: (v) => setState(() => sort = v),
              itemBuilder: (_) => const [
                PopupMenuItem(value: 0, child: Text('Urutan katalog')),
                PopupMenuItem(value: 1, child: Text('Harga terendah')),
                PopupMenuItem(value: -1, child: Text('Harga tertinggi')),
                PopupMenuItem(value: 3, child: Text('Nama A–Z')),
              ],
            ),
            prefixIcon: const Icon(Icons.search),
            labelText: 'Cari menu',
            hintText: 'Pizza, minuman, dan lainnya',
          ),
          onChanged: (v) => setState(() => query = v.trim().toLowerCase()),
        ),
        if (categories.isNotEmpty)
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(vertical: 12),
            child: Row(
              children: [
                for (final name in [null, ...categories])
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(name ?? 'Semua'),
                      selected: name == category,
                      showCheckmark: false,
                      onSelected: (_) => setState(() => category = name),
                    ),
                  ),
              ],
            ),
          ),
        if (!widget.full &&
            sort == 0 &&
            feature != null &&
            query.isEmpty &&
            category == null)
          Material(
            color: brand,
            borderRadius: BorderRadius.circular(28),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: () => widget.show(feature),
              child: Stack(
                children: [
                  Positioned.fill(left: 110, child: Photo(feature)),
                  Positioned.fill(
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          colors: [brand, brand, brand.withValues(alpha: 0)],
                          stops: const [0, .36, .8],
                        ),
                      ),
                    ),
                  ),
                  FractionallySizedBox(
                    widthFactor: .64,
                    child: Padding(
                      padding: const EdgeInsets.all(20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Pilihan cabang',
                            style: TextStyle(
                              color: yellow,
                              fontWeight: FontWeight.bold,
                            ),
                          ),
                          const SizedBox(height: 12),
                          Text(
                            feature['name'],
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 27,
                              height: 1.06,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -.8,
                            ),
                          ),
                          const SizedBox(height: 18),
                          const Text(
                            'Lihat menu  →',
                            style: TextStyle(
                              color: Colors.white,
                              fontWeight: FontWeight.bold,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        const SizedBox(height: 18),
        Text(
          filtered.isEmpty
              ? 'Menu tidak ditemukan'
              : category ?? (widget.full ? 'Semua menu' : 'Menu cabang'),
          style: title,
        ),
        const SizedBox(height: 10),
      ],
    );
    return LayoutBuilder(
      builder: (context, box) {
        final width = box.maxWidth - 32;
        final largeText = MediaQuery.textScalerOf(context).scale(16) > 21;
        final columns = largeText || width < 300
            ? 1
            : width >= 590
            ? 3
            : 2;
        final tileWidth = (width - 12 * (columns - 1)) / columns;
        return ListView.builder(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
          physics: const AlwaysScrollableScrollPhysics(),
          itemCount: 1 + (filtered.length + columns - 1) ~/ columns,
          itemBuilder: (context, index) {
            if (index == 0) return header;
            final start = (index - 1) * columns;
            return Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (final (offset, p)
                      in filtered.skip(start).take(columns).indexed) ...[
                    if (offset > 0) const SizedBox(width: 12),
                    SizedBox(
                      width: tileWidth,
                      child: Material(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(22),
                        child: InkWell(
                          borderRadius: BorderRadius.circular(22),
                          onTap: () => widget.show(p),
                          child: Padding(
                            padding: const EdgeInsets.all(8),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                AspectRatio(aspectRatio: 1.32, child: Photo(p)),
                                Padding(
                                  padding: const EdgeInsets.fromLTRB(
                                    4,
                                    9,
                                    4,
                                    0,
                                  ),
                                  child: Text(
                                    p['name'],
                                    style: const TextStyle(
                                      fontSize: 15,
                                      fontWeight: FontWeight.w600,
                                    ),
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),
                                Row(
                                  children: [
                                    const SizedBox(width: 4),
                                    Expanded(
                                      child: Text(
                                        rupiah(startPrice(p)),
                                        style: bold,
                                      ),
                                    ),
                                    CircleAvatar(
                                      radius: 17,
                                      backgroundColor: brand,
                                      child: Icon(
                                        widget.readOnly
                                            ? Icons.chevron_right
                                            : Icons.add,
                                        color: Colors.white,
                                        size: 20,
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                  ],
                ],
              ),
            );
          },
        );
      },
    );
  }
}

class Detail extends StatefulWidget {
  const Detail(this.product, {this.readOnly = false, super.key});
  final bool readOnly;
  final Json product;
  @override
  State<Detail> createState() => _DetailState();
}

class _DetailState extends State<Detail> {
  late final p = widget.product;
  late Json? variant = rows(p['variants']).firstOrNull;
  final extras = <Json>{};
  int qty = 1;
  @override
  Widget build(BuildContext context) {
    final line = Line(p, variant, extras.toList(), qty);
    return Scaffold(
      body: SafeArea(
        child: ListView(
          children: [
            Stack(
              children: [
                AspectRatio(aspectRatio: 1.2, child: Photo(p)),
                const Positioned(
                  left: 14,
                  top: 14,
                  child: Material(
                    color: Colors.white,
                    shape: CircleBorder(),
                    child: BackButton(),
                  ),
                ),
              ],
            ),
            Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    p['name'],
                    style: const TextStyle(
                      fontSize: 26,
                      fontWeight: FontWeight.w800,
                      letterSpacing: -.8,
                    ),
                  ),
                  Text(rupiah(line.price), style: title.copyWith(color: brand)),
                  const SizedBox(height: 12),
                  Text(p['description'] ?? ''),
                  if (variant != null) ...[
                    const SizedBox(height: 22),
                    const Text('Pilih varian', style: title),
                    Wrap(
                      spacing: 8,
                      children: [
                        for (final v in rows(p['variants']))
                          ChoiceChip(
                            label: Text(v['name']),
                            selected: variant == v,
                            onSelected: (_) => setState(() => variant = v),
                          ),
                      ],
                    ),
                  ],
                  for (final group in rows(p['modifier_groups'])) ...[
                    const SizedBox(height: 18),
                    Text(group['name'], style: title),
                    for (final m in rows(group['modifiers']))
                      CheckboxListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(m['name']),
                        subtitle: Text(rupiah(m['price_delta'])),
                        value: extras.contains(m),
                        onChanged: (v) => setState(() {
                          if (v == true) {
                            extras.add(m);
                          } else {
                            extras.remove(m);
                          }
                        }),
                      ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
      bottomNavigationBar: widget.readOnly
          ? const SafeArea(
              child: Padding(
                padding: EdgeInsets.all(20),
                child: Text(
                  'Sambungkan kembali untuk memesan.',
                  textAlign: TextAlign.center,
                  style: bold,
                ),
              ),
            )
          : SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Row(
                  children: [
                    Counter(qty, (n) => setState(() => qty = n), minimum: 1),
                    Expanded(
                      child: FilledButton(
                        onPressed: () => Navigator.pop(context, line),
                        child: Text(
                          'Tambah · ${rupiah(qty * line.price)}',
                          textAlign: TextAlign.center,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
    );
  }
}

class MenuSkeleton extends StatelessWidget {
  const MenuSkeleton({super.key});
  @override
  Widget build(BuildContext context) => Semantics(
    label: 'Memuat menu',
    child: ListView(
      padding: const EdgeInsets.all(16),
      children: [
        for (final height in [52.0, 44.0, 188.0])
          Container(
            height: height,
            margin: const EdgeInsets.only(bottom: 14),
            decoration: panel,
          ),
        Row(
          children: [
            for (var i = 0; i < 2; i++)
              Expanded(
                child: Container(
                  height: 168,
                  margin: const EdgeInsets.all(4),
                  decoration: panel,
                ),
              ),
          ],
        ),
        const SizedBox(height: 18),
        const LinearProgressIndicator(),
      ],
    ),
  );
}
