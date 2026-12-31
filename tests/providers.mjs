/**
 * Provider smoke test for a disposable local WordPress site. Use one active
 * builder or SEO provider at a time, or Polylang with English, French and Arabic.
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
	[
		'yoast',
		'rankmath',
		'aioseo',
		'seopress',
		'polylang',
		'beaver',
		'elementor',
		'woo',
		'amp',
		'livemesh',
	].includes(provider),
	'Select SOWB_TEST_PROVIDER.',
);
assert(user && password, 'Supply SOWB_TEST_USER and SOWB_TEST_PASS.');

function fixtures(mode) {
	const path = fileURLToPath(new URL('providers.php', import.meta.url));
	const flags = ['--user=' + user];
	if (mode === 'without' && provider === 'livemesh')
		flags.push('--skip-plugins=livemesh-siteorigin-widgets');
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

async function authenticatedPage() {
	const page = await context.newPage();
	page.setDefaultTimeout(18000);
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(password);
	await page.locator('#wp-submit').click();
	await page.waitForURL('**/wp-admin/**');
	return page;
}

async function checkArchive(fixture) {
	const page = await context.newPage();
	page.setDefaultTimeout(15000);
	const response = await page.goto(fixture.url);
	assert.equal(response.status(), 200);
	assert.equal(await page.locator('.so-widget-sow-hero').count(), 1);
	assert.equal(await page.locator('.so-widget-sow-button a').innerText(), 'Plan a visit');
	assert.equal(
		await page.locator('script[src*="so-widgets-bundle/assets/editor.js"]').count(),
		0,
	);
	const hero = page.locator('.so-widget-sow-hero');
	const active = hero.locator('.sow-current h2');
	assert.equal(await active.innerText(), 'Open house at the garden');
	await hero.locator('[data-action=next]').click();
	await active.filter({ hasText: 'The stone footpath' }).waitFor();
	await page.locator('.sow-tabs [role=tab]').last().click();
	assert.equal(
		await page.locator('.sow-tabs [role=tabpanel]:visible').innerText(),
		'Closing at dusk',
	);
	if (provider === 'woo') {
		assert.equal(await page.locator('.page-description .so-widget-sow-hero').count(), 1);
		console.log('Verified the shop archive on', fixture.theme);
	} else {
		const document = await context.request.get(fixture.amp, { maxRedirects: 0 });
		assert.equal(document.status(), 200);
		const markup = await document.text();
		assert.match(markup, /<html\b[^>]*(?:\bamp\b|⚡)/i);
		assert.doesNotMatch(markup, /data-sow-slides=|so-widgets-bundle\/assets\/front.js/);
		const details = await page.evaluate((source) => {
			const doc = new DOMParser().parseFromString(source, 'text/html');
			return {
				canonical: doc.querySelector('link[rel=canonical]')?.href,
				contact: doc.querySelector('.so-widget-sow-contact-form a')?.href,
				text: doc.body.textContent,
				titles: Array.from(
					doc.querySelectorAll('.so-widget-sow-hero h2'),
					(item) => item.textContent,
				),
				nav: doc.querySelectorAll('[role=tab],.sow-slide-controls').length,
			};
		}, markup);
		assert.equal(details.canonical, fixture.url);
		// AMP may add its noamp query parameter to prevent a mobile redirect.
		const link = new URL(details.contact);
		assert.equal(link.origin, base.origin);
		link.searchParams.delete('noamp');
		assert.equal(link.href, fixture.url);
		const form = await context.request.get(details.contact, { maxRedirects: 0 });
		assert.equal(form.status(), 200);
		assert.match(await form.text(), /<form[^>]+sow-contact-form/);
		assert.deepEqual(details.titles, ['Open house at the garden', 'The stone footpath']);
		assert.equal(details.nav, 0);
		assert.equal(details.text.split('Closing at dusk').length, 3);
		console.log(
			'Verified the paired AMP document, visible slide order, panel text and contact link.',
		);
	}
	await page.close();
}

async function checkBuilder(fixture) {
	const page = await authenticatedPage();
	const elementor = provider === 'elementor';
	const updated = 'Roses, herbs & baker’s bread';
	const contentSelector = '.so-widget-sow-button a';
	const canvas = page.frameLocator(
		elementor ? 'iframe#elementor-preview-iframe' : 'iframe.fl-builder-ui-iframe',
	);
	const field = page.locator('.sowb-mount').getByLabel('Button Text', { exact: true });
	const checkbox = page
		.locator('.sowb-mount')
		.getByLabel('Open in a new window', { exact: true });
	const button = (label) =>
		page.getByText(label, { exact: true }).filter({ visible: true }).first();
	async function open(expected) {
		await page.goto(fixture.edit, { waitUntil: 'domcontentloaded' });
		await page.waitForFunction(() => window.SiteOriginWidgets?.Fields !== undefined);
		const anchor = canvas.locator(contentSelector);
		await anchor.waitFor({ state: 'visible' });
		assert((await anchor.innerText()).includes(expected));
		await page.waitForLoadState('load');
		// Both builders activate their overlays after their first canvas render.
		await page.waitForTimeout(1750);
		if (!elementor && (await button('No Thanks').isVisible()))
			await button('No Thanks').click();
		if (elementor) {
			await page.waitForFunction(() => window.elementor?.loaded);
			await anchor.click();
		} else {
			const box = await anchor.boundingBox();
			assert(box);
			// The canvas swaps in an edit overlay when a module is hovered.
			await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
			await page.waitForTimeout(260);
			await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
		}
		await field.waitFor({ state: 'visible' });
		if (!elementor) await page.waitForFunction(() => !!window.FLBuilder?.preview?.nodeId);
		assert.equal(await field.inputValue(), expected);
		assert(
			await page
				.locator('.sowb-mount')
				.first()
				.evaluate((host) => host.scrollWidth <= host.clientWidth + 1),
			'Inputs fit the builder panel.',
		);
		return anchor;
	}
	const preview = await open(fixture.text);
	await field.fill(updated);
	await preview.filter({ hasText: updated }).waitFor({ state: 'visible' });
	await checkbox.check();
	await preview.and(canvas.locator('[target="_blank"]')).waitFor({ state: 'visible' });
	if (elementor) await button('Apply').click();
	else {
		await button('Save').click();
		await field.waitFor({ state: 'hidden' });
		await button('Done').click();
	}
	await button('Publish').click();
	const live = await context.newPage();
	let saved = false;
	for (let attempt = 0; attempt < 16 && !saved; attempt++) {
		await live.goto(fixture.url);
		saved = (await live.locator(contentSelector).allTextContents()).some((label) =>
			label.includes(updated),
		);
		if (!saved) await live.waitForTimeout(200);
	}
	assert(saved, 'The published builder document should retain the changed widget.');
	const published = live.locator(contentSelector);
	assert.equal(await published.getAttribute('target'), '_blank');
	assert.equal(await published.getAttribute('href'), fixture.link);
	assert.equal(
		await published.evaluate((link) => getComputedStyle(link).backgroundColor),
		'rgb(11, 98, 65)',
	);
	assert.equal(
		await live.locator('script[src*="so-widgets-bundle/assets/editor.js"]').count(),
		0,
	);
	await live.close();
	await open(updated);
	assert(await checkbox.isChecked(), 'The checkbox remains selected on reopening the editor.');
	await page.close();
	console.log('Verified builder sidebar, preview, publish, saved appearance and reload.');
}

async function checkLivemesh(fixture) {
	const live = await context.newPage();
	live.setDefaultTimeout(12000);
	await live.goto(fixture.url);
	const buttons = live.locator('.so-widget-lsow-button a.lsow-button');
	assert.equal(await buttons.count(), 2);
	assert.equal(await buttons.first().getAttribute('href'), fixture.target);
	assert.equal(await buttons.first().textContent(), 'Visit the herb garden');
	const colors = () =>
		buttons.evaluateAll((nodes) => nodes.map((el) => getComputedStyle(el).backgroundColor));
	assert.deepEqual(await colors(), ['rgb(9, 88, 90)', 'rgb(112, 72, 21)']);
	const spacing = () =>
		live
			.locator('.lsow-carousel-item')
			.first()
			.evaluate((el) => getComputedStyle(el).paddingLeft);
	const verifyLayout = async () => {
		await live.setViewportSize({ width: 1280, height: 940 });
		const read = (selector, property) =>
			live
				.locator(selector)
				.first()
				.evaluate((el, prop) => getComputedStyle(el)[prop], property);
		const icon = '.lsow-icon-list [data-sow-icon]';
		const service = '.lsow-services [data-sow-icon]';
		assert.match(await read('.so-widget-lsow-heading .lsow-title', 'fontFamily'), /^Georgia/);
		assert.match(await read('.lsow-standard-header .lsow-heading', 'fontFamily'), /^Arial/);
		assert.equal(await read(icon, 'fontSize'), '29px');
		assert.equal(await read(service, 'fontSize'), fixture.legacy ? '96px' : '39px');
		assert.equal(await read(service, 'color'), 'rgb(99, 37, 73)');
		assert.equal(await read(icon, 'color'), 'rgb(114, 67, 25)');
		if (fixture.legacy) {
			assert.equal((await live.locator(icon).first().boundingBox()).height, 29);
			assert.equal((await live.locator(service).first().boundingBox()).height, 96);
		}
		await live.locator(icon).first().hover();
		await live.waitForFunction(
			(selector) =>
				getComputedStyle(document.querySelector(selector)).color === 'rgb(54, 83, 36)',
			icon,
		);
		await live.getByText('Summer', { exact: true }).click();
		await live.getByText('Fields in bloom.', { exact: true }).waitFor();
		await live.getByText('Perennials return.', { exact: true }).waitFor({ state: 'hidden' });
		for (const [width, gutter, top, bottom] of [
			[1280, '18px', '94px', '106px'],
			[760, '11px', '58px', '67px'],
			[420, '6px', '33px', '39px'],
		]) {
			await live.setViewportSize({ width, height: 940 });
			assert.equal(await spacing(), gutter);
			assert.equal(await read('.lsow-hero-header', 'paddingTop'), top);
			assert.equal(await read('.lsow-hero-header', 'paddingBottom'), bottom);
		}
	};
	await verifyLayout();
	const page = await authenticatedPage();
	const edit = '/wp-admin/post.php?post=' + fixture.id + '&action=edit';
	await page.goto(edit, { waitUntil: 'domcontentloaded' });
	await page.waitForFunction(
		(count) =>
			window.SiteOriginWidgets &&
			window.wp?.data?.select('core/block-editor')?.getBlocks()?.length === count,
		fixture.blocks,
	);
	const welcome = page
		.getByRole('dialog')
		.getByRole('button', { name: /^close$/i })
		.last();
	if (await welcome.isVisible()) await welcome.click();
	const status = await page.evaluate(() => {
		const blocks = wp.data.select('core/block-editor').getBlocks();
		const valid = blocks.every((block) => block.isValid && block.name.startsWith('sowb/lsow-'));
		const clean = !wp.data.select('core/editor').isEditedPostDirty();
		wp.data.dispatch('core/block-editor').selectBlock(blocks[0].clientId);
		wp.data.dispatch('core/interface')?.enableComplementaryArea?.('core', 'edit-post/block');
		return {
			valid,
			clean,
			count: Object.keys(SiteOriginWidgets.widgets).filter((name) => name.startsWith('LSOW_'))
				.length,
		};
	});
	assert.deepEqual(status, { valid: true, clean: true, count: fixture.count });
	await page.locator('.sowb-inspector').getByRole('button', { name: 'Open full editor' }).click();
	const form = page.locator('.sowb-workspace-modal .sowb-side');
	const field = (name) => form.locator('[data-field="' + name + '"]');
	const text = 'Garden visits in bloom';
	await field('text').locator('input').fill(text);
	assert.equal(await field('icon').count(), 0);
	await field('icon_type').locator('select').selectOption('icon');
	await field('icon').waitFor();
	assert.equal(await field('icon_image').count(), 0);
	await field('icon_type').locator('select').selectOption('none');
	await form
		.locator('summary')
		.filter({ hasText: /^Settings$/ })
		.click();
	await field('color').locator('select').selectOption('green');
	assert.equal(await field('custom_color').count(), 0);
	await field('color').locator('select').selectOption('custom');
	const custom = field('custom_color').locator('input[type=text]');
	assert.equal(await custom.inputValue(), '#09585a');
	await custom.fill('#164157');
	await page.locator('.sowb-workbar').getByRole('button', { name: 'Done' }).click();
	await page.evaluate(async () => wp.data.dispatch('core/editor').savePost());
	await page.waitForFunction(() => !wp.data.select('core/editor').isSavingPost());
	await page.reload({ waitUntil: 'domcontentloaded' });
	await page.waitForFunction(
		(next) =>
			window.wp?.data?.select('core/block-editor')?.getBlocks()?.[0]?.attributes?.widgetData
				?.text === next,
		text,
	);
	await live.reload();
	await verifyLayout();
	assert.equal(await buttons.first().textContent(), text);
	assert.equal(await buttons.last().textContent(), 'Meet the gardeners');
	assert.deepEqual(await colors(), ['rgb(22, 65, 87)', 'rgb(112, 72, 21)']);
	console.log(
		'Verified Livemesh editing, scoped colors, responsive gutters, hero padding, typography, icon sizing and tab switching.',
	);
	await live.close();
	await page.close();
}

async function checkSitemap(fixture) {
	const path = provider === 'seopress' ? '/page-sitemap1.xml' : '/page-sitemap.xml';
	const response = await context.request.get(path, { maxRedirects: 0 });
	assert.equal(response.status(), 200);
	const page = await context.newPage();
	const rows = await page.evaluate(
		(text) => {
			const xml = new DOMParser().parseFromString(text, 'application/xml');
			if (xml.querySelector('parsererror')) throw Error('Invalid XML');
			return Object.fromEntries(
				Array.from(xml.querySelectorAll('url'), (row) => [
					row.querySelector('loc').textContent,
					Array.from(
						row.getElementsByTagNameNS(
							'http://www.google.com/schemas/sitemap-image/1.1',
							'loc',
						),
						(item) => item.textContent.trim(),
					),
				]),
			);
		},
		await response.text(),
	);
	await page.close();
	for (const [name, url] of Object.entries(fixture.sitemaps)) {
		const images = rows[url];
		assert(images, name + ' page must be present in ' + path);
		const ordinary = images.filter((src) => src.endsWith('/images/media/default.png'));
		assert.equal(
			ordinary.length,
			name === 'document' ? 0 : 1,
			name + ' page has ' + ordinary.length + ' matching images.',
		);
		assert(
			!images.some((src) => src.includes('/images/media/audio.png')),
			name + ' contains an old or restricted image.',
		);
		if (name === 'media-widget' || name === 'media-shared') {
			assert.equal(
				images.filter((src) => src.endsWith('-source-photo.png')).length,
				name === 'media-shared' ? 1 : 0,
				'Respect current source visibility and a separately authored core image.',
			);
		}
		if (name === 'synced' || name === 'mixed-synced') {
			assert.equal(
				images.filter((src) => src.endsWith('/images/media/video.png')).length,
				1,
				'Keep the native image from a synced pattern.',
			);
			if (name === 'mixed-synced')
				assert.equal(
					images.filter((src) => src.endsWith('/images/media/archive.png')).length,
					1,
					'Keep Page Builder images in mixed synced patterns.',
				);
		}
		if (name === 'variants') {
			// AIOSEO 5.0.7 HTML-escapes this separator inside its CDATA wrapper.
			const query = provider === 'aioseo' ? 'lang=en&amp;view=narrow' : 'lang=en&view=narrow';
			const variants = images.filter((src) =>
				src.endsWith('/images/media/default.png?' + query),
			);
			assert.equal(variants.length, 1, 'Keep a distinct query string in the final XML.');
		}
	}
	console.log(
		'Verified visitor-facing sitemap XML for ' +
			Object.keys(fixture.sitemaps).length +
			' pages.',
	);
}

async function checkPattern(id) {
	const page = await context.newPage();
	page.setDefaultTimeout(20000);
	await page.goto('/wp-admin/post.php?post=' + id + '&action=edit&block-editor=1', {
		waitUntil: 'domcontentloaded',
	});
	await page.waitForFunction(() => {
		const store = window.wp?.data?.select('core/block-editor');
		const nodes = store?.getBlocks?.() ?? [];
		if (nodes.length !== 8 || !window.SiteOriginWidgets?.analysis) return false;
		const nested = store.getBlocks(nodes[6].clientId)?.[1];
		return (
			nested?.name === 'core/block' &&
			[nodes[1], nodes[3], nodes[5], nested].every(
				(node) => store.getBlocks(node.clientId)?.length === 2,
			)
		);
	});
	const canLock = await page.evaluate(() => {
		const post = wp.data.select('core/editor');
		const read = () => {
			const raw = post.getEditedPostContent();
			const html = SiteOriginWidgets.analysis(raw);
			return { html, raw, unchanged: raw === post.getEditedPostContent() };
		};
		window.readSowbPattern = read;
		return !!(
			post.getCurrentTemplateId?.() &&
			post.getRenderingMode &&
			wp.data.dispatch('core/editor').setRenderingMode &&
			wp.data.select('core/block-editor').getBlocksByName
		);
	});
	if (provider === 'yoast') {
		await page.waitForFunction(() => window.YoastSEO?.app?.registerModification);
		await page.evaluate(() => {
			YoastSEO.app.registerPlugin('sowb-pattern-observer', { status: 'ready' });
			YoastSEO.app.registerModification(
				'content',
				(value) => {
					window.sowbPatternAnalysis = value;
					return value;
				},
				'sowb-pattern-observer',
				99,
			);
		});
	}
	// Let the provider finish its initial analysis. A template can retain
	// open preloads even after WordPress has read all the part records.
	await page.waitForLoadState('networkidle');
	for (const mode of canLock ? ['post-only', 'template-locked', 'post-only'] : ['post-only']) {
		if (canLock) {
			await page.evaluate((mode) => {
				const post = wp.data.select('core/editor');
				if (post.getRenderingMode() !== mode)
					wp.data.dispatch('core/editor').setRenderingMode(mode);
			}, mode);
			await page.waitForFunction((mode) => {
				const store = wp.data.select('core/block-editor');
				const contentSlots = store.getBlocksByName('core/post-content');
				if (wp.data.select('core/editor').getRenderingMode() !== mode) return false;
				if (mode === 'post-only') return !contentSlots.length;
				if (!contentSlots.length) return false;
				const data = wp.data.select('core');
				return store.getBlocksByName('core/template-part').every((id) => {
					const { theme, slug } = store.getBlockAttributes(id);
					if (!theme || !slug || store.getBlocks(id).length) return true;
					return data.hasFinishedResolution('getEntityRecord', [
						'postType',
						'wp_template_part',
						theme + '//' + slug,
					]);
				});
			}, mode);
		}
		await page.waitForFunction(() => {
			const { html } = window.readSowbPattern();
			return (
				html.includes('Download the trail guide') &&
				html.includes('Take a break at the lake')
			);
		});
		if (provider === 'yoast') {
			await page.evaluate(() => {
				window.sowbPatternAnalysis = '';
				YoastSEO.app.refresh();
			});
			await page.waitForFunction(() =>
				window.sowbPatternAnalysis?.includes('Take a break at the lake'),
			);
		}
		const result = await page.evaluate((provider) => {
			const { raw, html, unchanged } = window.readSowbPattern();
			const labels = (source) => {
				const template = document.createElement('template');
				template.innerHTML = source;
				return template.content.textContent;
			};
			const observed =
				provider === 'yoast'
					? window.sowbPatternAnalysis
					: provider === 'rankmath'
						? wp.hooks.applyFilters('rank_math_content', raw)
						: html;
			return { unchanged, direct: labels(html), observed: labels(observed) };
		}, provider);
		assert(result.unchanged);
		for (const text of [result.direct, result.observed]) {
			for (const marker of [
				'The first lookout',
				'Bay crossing',
				'Take a break at the lake',
				'Clifftop path',
				'Public boardwalk',
				'The final lookout',
			]) {
				assert.equal(
					text.split(marker).length - 1,
					1,
					'The provider should count ' + marker + ' once in ' + text,
				);
			}
			assert.equal(
				text.split('Download the trail guide').length - 1,
				2,
				'Preserve each visible occurrence of the synced widget.',
			);
			assert.doesNotMatch(
				text,
				/Private entrance|Original trail|Earlier language copy|Staff only boardwalk|Subscribers route guide/,
			);
		}
	}
	const pending = await page.evaluate(async () => {
		const first = wp.data.select('core/block-editor').getBlocks()[1];
		const key = ['postType', 'wp_block', first.attributes.ref];
		const change = (edits) => wp.data.dispatch('core').editEntityRecord(...key, edits);
		const samples = [];
		for (const edits of [
			{ status: 'draft' },
			{ status: 'publish', password: '0' },
			{ status: 'publish', password: '' },
		]) {
			await change(edits);
			const { html, unchanged } = window.readSowbPattern();
			const template = document.createElement('template');
			template.innerHTML = html;
			const text = template.content.textContent;
			samples.push({
				unchanged,
				widgets: text.split('Download the trail guide').length - 1,
				adjacent: text.split('Public boardwalk').length - 1,
			});
		}
		return samples;
	});
	assert.deepEqual(
		pending,
		[0, 0, 2].map((widgets) => ({ unchanged: true, widgets, adjacent: 1 })),
		'Pending publication and password changes exclude only their own synced occurrences.',
	);
	if (canLock)
		console.log(
			'Verified synced widget counts while showing the template and returning to the post.',
		);
	await page.close();
}
async function checkEditor(fixture) {
	const page = await authenticatedPage();
	await page.goto('/wp-admin/post.php?post=' + fixture.id + '&action=edit', {
		waitUntil: 'domcontentloaded',
	});
	await page.waitForFunction((copy) => {
		const store = window.wp?.data?.select('core/block-editor');
		if (!store?.getBlocks()?.length || !window.SiteOriginWidgets?.analysis) return false;
		const raw = wp.blocks.serialize(store.getBlocks());
		const visible = SiteOriginWidgets.analysis(raw);
		return (
			raw.includes('wp:sowb/') &&
			!visible.includes('wp:sowb/') &&
			copy.every((text) => visible.includes(text))
		);
	}, fixture.text);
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
	const restrictedPreview = page.waitForResponse((response) => {
		if (!response.url().includes('sowb/v2/preview') || response.request().method() !== 'POST')
			return false;
		return response.request().postDataJSON()?.audiences?.[0]?.disable_logged_out === true;
	});
	const restrict = (hidden) =>
		page.evaluate((hidden) => {
			const store = wp.data.select('core/block-editor');
			const group = store.getBlocks()[0];
			wp.data.dispatch('core/block-editor').updateBlockAttributes(group.clientId, {
				siteoriginPremium: hidden ? { disable_logged_out: true } : undefined,
			});
			return SiteOriginWidgets.analysis(wp.blocks.serialize(store.getBlocks()));
		}, hidden);
	const pending = await restrict(true);
	assert.doesNotMatch(pending, /widgetData|Earlier language copy/);
	for (const expected of fixture.text) assert(!pending.includes(expected));
	assert.equal((await (await restrictedPreview).json()).fallback, '');
	await restrict(false);
	await page.waitForFunction((copy) => {
		const raw = wp.blocks.serialize(wp.data.select('core/block-editor').getBlocks());
		const text = SiteOriginWidgets.analysis(raw);
		return copy.every((value) => text.includes(value));
	}, fixture.text);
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
	if (provider === 'woo') fixtures('refresh');
	console.log(provider, data.version, data.assertions, 'WordPress assertions passed.');
	if (provider === 'livemesh') {
		await checkLivemesh(data);
		assert.equal(JSON.parse(fixtures('without')).assertions, 9);
		console.log(
			'Verified readable content and an unchanged post when Livemesh is unavailable.',
		);
	} else if (provider === 'amp' || provider === 'woo') {
		await checkArchive(data);
		if (provider === 'woo') {
			fixtures('shop-pattern');
			await checkArchive(data);
			for (const mode of ['shop-hidden', 'shop-password']) {
				fixtures(mode);
				const reader = await context.request.get(data.url);
				assert.equal(reader.status(), 200, 'The public product catalog still loads.');
				const content = await reader.text();
				for (const marker of [
					'Plan a visit',
					'Open house at the garden',
					'Orchard opening hours',
				])
					assert(
						!content.includes(marker),
						mode + ' withheld ' + marker + ' throughout the response.',
					);
			}
			console.log(
				'Verified direct and nested pattern descriptions, document visibility and password protection.',
			);
		}
	} else if (provider === 'beaver' || provider === 'elementor') {
		await checkBuilder(data);
	} else {
		for (const [language, page] of Object.entries(data.pages))
			await checkFront(page, language, data.pages);
		console.log(
			'Verified public HTML, metadata, canonical URLs and language links where applicable.',
		);
		if (data.pages.en.sitemaps) await checkSitemap(data.pages.en);
		await checkEditor(data.pages.fr || data.pages.en);
		console.log('Verified the live editor, content analysis and published changes.');
		if (data.pages.en.pattern) {
			await checkPattern(data.pages.en.pattern);
			console.log(
				'Verified independent synced pattern overrides and two public widget occurrences.',
			);
		}
	}
	assert.deepEqual(errors, []);
} catch (error) {
	const target = process.env.SOWB_TEST_SCREEN;
	if (target) await context.pages()[0]?.screenshot({ path: target });
	throw error;
} finally {
	await browser.close();
	fixtures('cleanup');
	if (provider === 'woo') fixtures('refresh');
}
