/**
 * Provider smoke test for a disposable local WordPress site. Use one active
 * SEO provider at a time, or Polylang with English, French and Arabic set up.
 */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const token = randomBytes(8).toString('hex');
const provider = process.env.SOWB_TEST_PROVIDER;
const user = process.env.SOWB_TEST_USER;
const password = process.env.SOWB_TEST_PASS;
const base = new URL(process.env.SOWB_TEST_URL || 'http://127.0.0.1:8080');
assert(['127.0.0.1', 'localhost', '[::1]'].includes(base.hostname), 'Use a local installation.');
assert(
	['yoast', 'rankmath', 'aioseo', 'seopress', 'polylang'].includes(provider),
	'Select SOWB_TEST_PROVIDER.',
);
assert(user && password, 'Supply SOWB_TEST_USER and SOWB_TEST_PASS.');

function fixtures(mode) {
	const path = fileURLToPath(new URL('providers.php', import.meta.url));
	const flags = ['--user=' + user];
	if (process.env.SOWB_TEST_PATH) flags.push('--path=' + process.env.SOWB_TEST_PATH);
	return execFileSync(
		process.env.SOWB_TEST_WP || 'wp',
		['eval-file', path, mode, provider, token, ...flags],
		{ encoding: 'utf8' },
	);
}

const browser = await chromium.launch();
const context = await browser.newContext({
	baseURL: base.origin,
	viewport: { width: 1480, height: 1020 },
});
const errors = [];
await context.route('**/*', (route) => {
	const url = new URL(route.request().url());
	if (url.origin === base.origin || ['data:', 'blob:'].includes(url.protocol))
		return route.continue();
	// AIOSEO's optional emoji picker requests a static dictionary on mount.
	if (url.hostname === 'cdn.jsdelivr.net' && url.pathname.includes('/@emoji-mart/data')) {
		return route.fulfill({
			json: { categories: [], emojis: {}, aliases: {}, sheet: { cols: 1, rows: 1 } },
		});
	}
	return route.fulfill({ status: 204 });
});
context.on('page', (page) =>
	page.on('pageerror', (error) => errors.push(error.message.slice(0, 100))),
);
context.on('response', (response) => {
	const next = new URL(response.url());
	if (next.origin === base.origin && response.status() >= 400)
		errors.push(response.status() + ' ' + next.pathname);
});

async function checkFront(fixture, language, translations) {
	const page = await context.newPage();
	const response = await page.goto(fixture.url);
	assert.equal(response.status(), 200);
	const [title, introduction, action, alt] = fixture.text;
	assert.equal(await page.locator('.so-widget-sow-hero h2').innerText(), title);
	assert.equal(await page.locator('.so-widget-sow-editor p').innerText(), introduction);
	assert.equal(await page.locator('.so-widget-sow-button a').innerText(), action);
	assert.equal(
		await page.locator('.so-widget-sow-button a').getAttribute('href'),
		fixture.target,
	);
	assert.equal(await page.locator('.so-widget-sow-image img').getAttribute('alt'), alt);
	assert.equal(await page.locator('link[rel="canonical"]').getAttribute('href'), fixture.url);
	if (provider === 'polylang') {
		assert.equal(
			await page.evaluate(() => document.documentElement.lang.split('-')[0]),
			language,
		);
		assert.equal(
			await page.evaluate(() => getComputedStyle(document.body).direction),
			language === 'ar' ? 'rtl' : 'ltr',
		);
		const alternatives = await page
			.locator('link[hreflang]')
			.evaluateAll((elements) => elements.map((element) => element.href));
		for (const translation of Object.values(translations))
			assert(alternatives.includes(translation.url));
	} else {
		const og = await page.locator('meta[property="og:title"]').getAttribute('content');
		assert(og?.includes(title));
		const description = await page
			.locator('meta[name=description]')
			.first()
			.getAttribute('content', { timeout: 800 })
			.catch(() => null);
		if (provider === 'aioseo' || provider === 'seopress')
			assert(description?.includes(introduction));
		if (description) assert.doesNotMatch(description, /widgetData|Earlier language copy/);
	}
	await page.close();
}

async function checkEditor(fixture) {
	const page = await context.newPage();
	page.setDefaultTimeout(18000);
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(password);
	await page.locator('#wp-submit').click();
	await page.waitForURL('**/wp-admin/**');
	await page.goto('/wp-admin/post.php?post=' + fixture.id + '&action=edit', {
		waitUntil: 'domcontentloaded',
	});
	await page.waitForFunction(() => {
		const store = window.wp?.data?.select('core/block-editor');
		if (!store?.getBlocks()?.length || !window.SiteOriginWidgets?.analysis) return false;
		const raw = wp.blocks.serialize(store.getBlocks());
		return raw.includes('wp:sowb/') && !SiteOriginWidgets.analysis(raw).includes('wp:sowb/');
	});
	const summary = await page.evaluate(() => {
		const store = wp.data.select('core/block-editor');
		const raw = wp.blocks.serialize(store.getBlocks());
		return {
			visible: SiteOriginWidgets.analysis(raw),
			unchanged: raw === wp.blocks.serialize(store.getBlocks()),
			valid: store.getBlocks()[0].innerBlocks.every((block) => block.isValid),
		};
	});
	assert(summary.valid && summary.unchanged);
	for (const expected of fixture.text) assert.equal(summary.visible.split(expected).length, 2);
	assert.doesNotMatch(summary.visible, /widgetData|Earlier language copy/);
	if (provider === 'yoast' || provider === 'rankmath') {
		await page.waitForFunction(
			(name) =>
				name === 'yoast'
					? window.YoastSEO?.app?.registerModification
					: window.rankMathEditor?.refresh,
			provider,
		);
		await page.evaluate((name) => {
			const observe = (content) => {
				window.providerDocument = content;
				return content;
			};
			if (name === 'yoast') {
				YoastSEO.app.registerPlugin('sowb-observer', { status: 'ready' });
				YoastSEO.app.registerModification('content', observe, 'sowb-observer', 99);
			} else wp.hooks.addFilter('rank_math_content', 'sowb/observer', observe, 99);
		}, provider);
	}
	const updated = 'Morning tide on the salt marsh';
	await page.evaluate((text) => {
		const editor = wp.data.select('core/block-editor').getBlocks()[0].innerBlocks[0];
		wp.data.dispatch('core/block-editor').updateBlockAttributes(editor.clientId, {
			widgetData: { ...editor.attributes.widgetData, text: '<p>' + text + '</p>' },
			fallback: '',
		});
	}, updated);
	await page.waitForFunction((text) => {
		const source = wp.blocks.serialize(wp.data.select('core/block-editor').getBlocks());
		const analyzed = SiteOriginWidgets.analysis(source);
		return !analyzed.includes('wp:sowb/') && analyzed.includes(text);
	}, updated);
	if (provider === 'yoast' || provider === 'rankmath') {
		await page.waitForFunction((text) => window.providerDocument?.includes(text), updated);
		const seen = await page.evaluate(() => window.providerDocument);
		assert.equal(
			seen.split(updated).length,
			2,
			'Analysis should see the edited text exactly once.',
		);
		assert.doesNotMatch(seen, /widgetData|Earlier language copy/);
	}
	await page.evaluate(async () => {
		await wp.data.dispatch('core/editor').savePost();
	});
	await page.waitForFunction(() => !wp.data.select('core/editor').isSavingPost());
	const live = await context.newPage();
	await live.goto(fixture.url);
	assert.equal(await live.locator('.so-widget-sow-editor p').innerText(), updated);
	await live.close();
	await page.close();
}

try {
	const data = JSON.parse(fixtures('seed'));
	console.log(provider, data.version, data.assertions, 'WordPress assertions passed.');
	for (const [language, page] of Object.entries(data.pages))
		await checkFront(page, language, data.pages);
	console.log(
		'Verified public HTML, metadata, canonical URLs and language links where applicable.',
	);
	await checkEditor(data.pages.fr || data.pages.en);
	assert.deepEqual(errors, []);
	console.log('Verified the live editor, content analysis and published changes.');
} finally {
	await browser.close();
	fixtures('cleanup');
}
