import type { Config } from 'tailwindcss'

export default {
  content: ['./index.html', './src/**/*.{vue,ts}'],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', 'system-ui', 'sans-serif'],
        /** Grotesque tebal & rapat untuk judul — meniru tipografi referensi. */
        display: ['Archivo', 'Inter', 'system-ui', 'sans-serif'],
        /** Halaman Tentang Kami (Design PRD v1.0): judul editorial, isi, dan angka. */
        editorial: ['"Playfair Display"', 'Georgia', 'serif'],
        about: ['Raleway', 'Inter', 'system-ui', 'sans-serif'],
        figure: ['"Red Hat Mono"', 'ui-monospace', 'monospace'],
      },
      colors: {
        /** Latar hangat ala kertas roti, bukan putih dingin. */
        cream: '#FDFBF6',
        crust: '#F6EEDF',
        ink: '#1C1917',
        tomato: '#DC4B26',
      },
      borderRadius: {
        card: '1.75rem',
        'card-sm': '1.25rem',
        'card-lg': '2.25rem',
      },
      boxShadow: {
        soft: '0 1px 2px rgba(28,25,23,0.04), 0 12px 32px -20px rgba(28,25,23,0.25)',
        lift: '0 2px 4px rgba(28,25,23,0.05), 0 24px 48px -24px rgba(6,78,59,0.35)',
        glow: '0 0 0 1px rgba(6,78,59,0.06), 0 18px 40px -18px rgba(6,78,59,0.45)',
        inset: 'inset 0 1px 0 rgba(255,255,255,0.6)',
      },
      backgroundImage: {
        'basil-glow':
          'radial-gradient(120% 120% at 15% 0%, #065F46 0%, #064E3B 45%, #022C22 100%)',
        'amber-glow':
          'radial-gradient(120% 120% at 85% 10%, #FCD34D 0%, #FBBF24 45%, #F59E0B 100%)',
        /** Tekstur halus agar permukaan tidak terasa datar. */
        grain:
          "url(\"data:image/svg+xml,%3Csvg viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.035'/%3E%3C/svg%3E\")",
      },
      keyframes: {
        'pop-in': {
          '0%': { opacity: '0', transform: 'scale(0.9)' },
          '60%': { transform: 'scale(1.03)' },
          '100%': { opacity: '1', transform: 'scale(1)' },
        },
        'fade-up': {
          '0%': { opacity: '0', transform: 'translateY(14px)' },
          '100%': { opacity: '1', transform: 'translateY(0)' },
        },
        float: {
          '0%, 100%': { transform: 'translateY(0) rotate(-6deg)' },
          '50%': { transform: 'translateY(-8px) rotate(-3deg)' },
        },
        'slide-up': {
          '0%': { opacity: '0', transform: 'translateY(100%)' },
          '100%': { opacity: '1', transform: 'translateY(0)' },
        },
        shimmer: {
          '0%': { backgroundPosition: '-200% 0' },
          '100%': { backgroundPosition: '200% 0' },
        },
      },
      animation: {
        'pop-in': 'pop-in 0.32s ease-out both',
        'fade-up': 'fade-up 0.45s ease-out both',
        float: 'float 6s ease-in-out infinite',
        'slide-up': 'slide-up 0.28s ease-out both',
        shimmer: 'shimmer 1.6s linear infinite',
      },
    },
  },
  plugins: [],
} satisfies Config
