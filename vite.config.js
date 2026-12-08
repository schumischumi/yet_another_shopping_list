import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// Builds to js/main.js + js/main.css, loaded via script()/style() in templates/index.php.
// Single IIFE bundle so the classic <script> tag works; assets are inlined.
export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  build: {
    outDir: 'js',
    emptyOutDir: true,
    cssCodeSplit: false,
    assetsInlineLimit: 100000000,
    rollupOptions: {
      input: { main: 'src/main.js' },
      output: {
        format: 'iife',
        entryFileNames: '[name].js',
        // style() in templates/index.php loads js/main.css
        assetFileNames: (info) => (info.name && info.name.endsWith('.css') ? 'main.css' : '[name][extname]'),
        inlineDynamicImports: true,
      },
    },
  },
})