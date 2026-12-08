// Copies the bundled CSS next to the JS bundle: templates/index.php loads it
// via style(), which expects css/main.css (Vite emits js/main.css).
import { mkdirSync, copyFileSync, existsSync } from 'node:fs'

if (!existsSync('js/main.css')) {
  console.error('postbuild: js/main.css not found — run vite build first')
  process.exit(1)
}
mkdirSync('css', { recursive: true })
copyFileSync('js/main.css', 'css/main.css')
console.log('postbuild: css/main.css written')