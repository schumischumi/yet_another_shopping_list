// Generates l10n/{lang}.js wrappers from the l10n/{lang}.json source files.
//
// Why: Nextcloud's .htaccess only serves a fixed list of static extensions
// (css, js, mjs, ...) — `.json` is NOT in it, so a frontend fetch of
// l10n/de.json is rewritten to index.php and 404s. The mechanism that works
// is l10n/{lang}.js calling OC.L10N.register(appId, {...}, pluralForm);
// the page includes it via translation($app) in templates/index.php
// (Util::addTranslations -> JSResourceLocator). de.json stays the source of
// truth; this script derives the .js from it on every build.
//
// Output format mirrors the core apps' l10n/*.js files.
import { readFileSync, writeFileSync, readdirSync } from 'node:fs'
import { join } from 'node:path'

const APP_ID = 'yet_another_shopping_list'
const L10N_DIR = 'l10n'

const jsonFiles = readdirSync(L10N_DIR).filter((f) => f.endsWith('.json'))
if (jsonFiles.length === 0) {
	console.error(`build-l10n: no ${L10N_DIR}/*.json files found`)
	process.exit(1)
}

let written = 0
for (const file of jsonFiles) {
	const lang = file.replace(/\.json$/, '')
	const bundle = JSON.parse(readFileSync(join(L10N_DIR, file), 'utf8'))

	if (typeof bundle.translations !== 'object' || bundle.translations === null || Array.isArray(bundle.translations)) {
		console.error(`build-l10n: ${file} has no "translations" object (envelope required)`)
		process.exit(1)
	}
	const pluralForm = typeof bundle.pluralForm === 'string' && bundle.pluralForm !== ''
		? bundle.pluralForm
		: 'nplurals=2; plural=(n != 1);'

	const entries = Object.entries(bundle.translations)
	const body = entries
		.map(([key, value]) => `    ${JSON.stringify(key)} : ${JSON.stringify(value)}`)
		.join(',\n')

	const out = [
		`OC.L10N.register(`,
		`    ${JSON.stringify(APP_ID)},`,
		`    {`,
		body,
		`},`,
		`${JSON.stringify(pluralForm)});`,
		'',
	].join('\n')

	writeFileSync(join(L10N_DIR, `${lang}.js`), out)
	console.log(`build-l10n: ${L10N_DIR}/${lang}.js written (${entries.length} strings)`)
	written++
}
console.log(`build-l10n: ${written} language file(s) generated`)