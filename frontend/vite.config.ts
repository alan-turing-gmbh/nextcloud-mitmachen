import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'

// Zwei Ziele:
//  - Nextcloud-App (`npm run build:nextcloud`): feste Dateinamen in nextcloud/mitmachen/oeffentlich/.
//    Die Seite drumherum (mit dem Sicherheits-Nonce der Nextcloud) liefert die App selbst.
//  - eigenständig (`npm run build`): nach dist/ oder BUILD_OUT_DIR, für die frühere Elixir-App
//    (Phoenix, dort priv/static). In der Entwicklung leitet Vite /api an sie weiter (Port 4400).
export default defineConfig(({ mode }) => {
  const nextcloud = mode === 'nextcloud'
  return {
    plugins: [react()],
    // favicon.svg und robots.txt braucht nur die Elixir-App
    publicDir: nextcloud ? false : 'public',
    server: {
      port: 5373,
      strictPort: true,
      // Im LAN erreichbar; außer localhost nur die Hostnamen aus GEMEINDE_ALLOWED_HOSTS
      // (durch Kommas getrennt), als Schutz vor DNS-Rebinding.
      host: true,
      allowedHosts: (process.env.GEMEINDE_ALLOWED_HOSTS ?? '').split(',').filter(Boolean),
      proxy: {
        '/api': process.env.API_TARGET ?? 'http://localhost:4400',
        '/dev': process.env.API_TARGET ?? 'http://localhost:4400',
      },
    },
    build: nextcloud
      ? {
          outDir: '../nextcloud/mitmachen/oeffentlich',
          emptyOutDir: true,
          modulePreload: false,
          rollupOptions: {
            input: 'src/main.tsx',
            output: {
              entryFileNames: 'mitmachen.js',
              chunkFileNames: 'mitmachen-[name].js',
              assetFileNames: 'mitmachen[extname]',
            },
          },
        }
      : {
          outDir: process.env.BUILD_OUT_DIR ?? 'dist',
          emptyOutDir: true,
        },
    test: {
      environment: 'jsdom',
      setupFiles: ['./src/test/setup.ts'],
      css: false,
    },
  }
})
