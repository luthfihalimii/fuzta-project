/**
 * Konten halaman Tentang Kami.
 *
 * aboutPhotoUrl: taruh foto pizzaiolo menguleni adonan di public/images/about/
 * lalu isi, mis. '/images/about/pizzaiolo.jpg'. Selama null, halaman menampilkan
 * panggung ilustrasi bawaan (sama seperti kartu menu tanpa foto).
 */
export const aboutPhotoUrl: string | null = null

export interface Pillar {
  id: string
  title: string
  body: string
  icon: string
}

export const pillars: Pillar[] = [
  { id: 'fresh', title: 'Bahan segar', body: 'Adonan dibuat segar, mozzarella dan topping dipilih ketat. Tidak ada stok semalaman.', icon: '🌿' },
  { id: 'handcrafted', title: 'Dibuat dengan tangan', body: 'Setiap loyang diuleni, ditata, dan dipanggang setelah pesanan Anda masuk.', icon: '🤲' },
  { id: 'passion', title: 'Cinta pada makanan', body: 'Kami makan apa yang kami jual. Rasa yang kami sendiri mau habiskan, itu standarnya.', icon: '🔥' },
  { id: 'guest', title: 'Kepuasan pelanggan', body: 'Halal bersertifikat, dikemas rapi, diantar panas. Ada yang kurang? Kami perbaiki.', icon: '😋' },
]
