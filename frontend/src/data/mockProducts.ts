import type { Product } from '@/types/product'

// imageUrl: null -> kartu menampilkan fallback emoji.
// Taruh foto di public/images/pizza/ lalu isi, mis. '/images/pizza/margherita.jpg'.
export const mockProducts: Product[] = [
  { id: 'pz-01', name: 'Margherita', description: 'Saus tomat, mozzarella, dan daun basil segar.', price: 55000, imageUrl: null },
  { id: 'pz-02', name: 'Pepperoni', description: 'Irisan pepperoni sapi di atas keju berlimpah.', price: 72000, imageUrl: null },
  { id: 'pz-03', name: 'Beef Cheese', description: 'Daging sapi asap dengan mozzarella leleh.', price: 69000, imageUrl: null },
  { id: 'pz-04', name: 'Half & Half', description: 'Dua rasa dalam satu loyang: keju dan sosis ayam.', price: 65000, imageUrl: null },
  { id: 'pz-05', name: 'Double King Cheese', description: 'Keju tebal dua lapis untuk pecinta keju.', price: 79000, imageUrl: null },
  { id: 'pz-06', name: 'Veggie Garden', description: 'Paprika, jamur, zaitun, dan jagung manis.', price: 58000, imageUrl: null },
]
