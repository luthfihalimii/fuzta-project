// Satu-satunya tempat membaca env. Hanya nilai persis "true" yang mengaktifkan mock.
export const useMock = import.meta.env.VITE_USE_MOCK === 'true'

if (useMock && import.meta.env.PROD) {
  console.warn('[PizzaFuzta] VITE_USE_MOCK=true pada build production. Data yang tampil adalah data dummy.')
}
