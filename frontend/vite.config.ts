import { fileURLToPath, URL } from 'node:url'

import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'

// The app is served from https://vj.digitalji.in/app/. Every asset URL, the
// router basename, the PWA scope and the service worker follow this value.
const BASE = '/app/'

export default defineConfig({
  base: BASE,
  plugins: [
    react(),
    tailwindcss(),
    VitePWA({
      registerType: 'prompt',
      includeAssets: ['favicon.ico', 'favicon.png', 'apple-touch-icon.png'],
      manifest: {
        id: BASE,
        name: 'Veershaiv Lingayat Matrimony — वधू वर सूचक केंद्र',
        short_name: 'VL Matrimony',
        description: 'वीरशैव लिंगायत समाजातील वधू-वरांसाठी विश्वासार्ह विवाह माध्यम.',
        lang: 'mr',
        dir: 'ltr',
        start_url: BASE,
        scope: BASE,
        display: 'standalone',
        orientation: 'portrait',
        theme_color: '#8B0015',
        background_color: '#FFF8E7',
        categories: ['lifestyle', 'social'],
        icons: [
          { src: 'icons/pwa-192.png', sizes: '192x192', type: 'image/png' },
          { src: 'icons/pwa-512.png', sizes: '512x512', type: 'image/png' },
          {
            src: 'icons/maskable-512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
          },
        ],
      },
      workbox: {
        globPatterns: ['**/*.{js,css,html,svg,png,webp,ico,woff2}'],
        navigateFallback: `${BASE}index.html`,
        // Only the app shell is precached. Authenticated API responses are never
        // cached: they contain private user data and must always hit the network.
        navigateFallbackAllowlist: [/^\/app(\/|$)/],
        navigateFallbackDenylist: [/\/apis?\//],
        cleanupOutdatedCaches: true,
        // Push and notification-click handlers (Web Push, no Firebase).
        importScripts: ['push-sw.js'],
      },
      devOptions: {
        enabled: false,
      },
    }),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    port: 5173,
    host: true,
  },
})
