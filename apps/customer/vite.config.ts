/// <reference types="vitest/config" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['icon.svg'],
      manifest: {
        name: 'HoneyCake — Pesan dari Meja',
        short_name: 'HoneyCake',
        description: 'Pesan menu HoneyCake langsung dari meja Anda.',
        theme_color: '#6b4f3a',
        background_color: '#faf6ef',
        display: 'standalone',
        start_url: '/menu',
        icons: [{ src: 'icon.svg', sizes: 'any', type: 'image/svg+xml', purpose: 'any maskable' }],
      },
      workbox: {
        navigateFallback: '/index.html',
        // Halaman milik server (Swagger), jangan diganti dengan aplikasi pelanggan.
        navigateFallbackDenylist: [/^\/api\//, /^\/docs/],
        // Data API selalu diambil dari jaringan (tidak di-cache).
        runtimeCaching: [],
      },
    }),
  ],
  server: { port: 5173 },
  test: {
    environment: 'jsdom',
    globals: true,
    setupFiles: ['./src/test-setup.ts'],
    css: false,
  },
});
