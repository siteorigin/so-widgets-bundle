import { context } from 'esbuild';
import { copyFileSync, readdirSync } from 'node:fs';
copyFileSync('node_modules/lottie-web/LICENSE.md', 'assets/lottie-license.txt');
const job = await context({
	entryPoints: [
		'editor/admin.ts',
		'editor/admin.css',
		'editor/editor.tsx',
		'editor/classic-recovery.tsx',
		'editor/click-actions.ts',
		'editor/visibility-schema.ts',
		'editor/editor.css',
		'editor/front.ts',
		'editor/classic-cta.ts',
		'editor/contact-select.ts',
		'editor/lottie.ts',
		'editor/front.css',
		...readdirSync('editor')
			.filter((name) => /^front-[a-z-]+\.css$/.test(name))
			.sort()
			.map((name) => 'editor/' + name),
	],
	outdir: 'assets',
	external: ['./fonts/*', './shapes/*'],
	target: ['firefox109', 'chrome110', 'safari16'],
	bundle: true,
	legalComments: 'eof',
	charset: 'utf8',
	minify: !process.argv.includes('--watch'),
	jsxFactory: 'wp.element.createElement',
	jsxFragment: 'wp.element.Fragment',
	logLevel: 'info',
});
if (process.argv.includes('--watch')) await job.watch();
else {
	try {
		await job.rebuild();
	} finally {
		await job.dispose();
	}
}
