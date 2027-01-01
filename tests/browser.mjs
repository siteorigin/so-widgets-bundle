/**
 * Exercise a local WordPress installation with Chromium. The test creates and
 * removes its own posts. External resources are never requested by the browser.
 */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { chromium, firefox, webkit } from 'playwright';
import { AxeBuilder } from '@axe-core/playwright';
import {
	canvasClipboard,
	canvasKeys,
	canvasPress,
	canvasSelection,
	canvasVisibility,
} from './canvas.mjs';
import { compareAppearance, compareResize } from './appearance.mjs';
import { disclosureChecks } from './disclosure.mjs';
import { clickActions } from './click-actions.mjs';
import { stockSearch } from './stock-search.mjs';
import { mediaSelection } from './media-selection.mjs';
import { searchableFields } from './choice-fields.mjs';
import { summaryRest } from './summary-rest.mjs';
import { modalCommand } from './modal-shortcuts.mjs';
import { richTools } from './rich-tools.mjs';
import { detachWidgets } from './patterns.mjs';
import { videoArticle } from './video-article.mjs';
import { checkMapLocation } from './map-location.mjs';
import { widgetCatalogue } from './admin.mjs';

const url = new URL(process.env.SOWB_TEST_URL || 'http://127.0.0.1:8080');
const user = process.env.SOWB_TEST_USER;
const password = process.env.SOWB_TEST_PASS;
assert(['127.0.0.1', 'localhost', '[::1]'].includes(url.hostname), 'Use a local installation.');
assert(user && password, 'Provide SOWB_TEST_USER and SOWB_TEST_PASS.');
const session = randomBytes(8).toString('hex');
const file = fileURLToPath(new URL('browser-site.php', import.meta.url));
function wp(...args) {
	const flags = ['--user=' + user];
	if (process.env.SOWB_TEST_PATH) flags.push('--path=' + process.env.SOWB_TEST_PATH);
	if (process.env.SOWB_TEST_WP_CLI) {
		if (process.getuid?.() === 0) flags.push('--allow-root');
		return execFileSync(
			process.env.SOWB_TEST_PHP || 'php',
			[
				'-d',
				'memory_limit=512M',
				process.env.SOWB_TEST_WP_CLI,
				'--skip-packages',
				'--no-color',
				'--url=' + url.origin,
				...args,
				...flags,
			],
			{ encoding: 'utf8', cwd: process.env.SOWB_TEST_PATH || process.cwd() },
		);
	}
	return execFileSync(process.env.SOWB_TEST_WP || 'wp', [...args, ...flags], {
		encoding: 'utf8',
	});
}

const engine = process.env.SOWB_TEST_BROWSER || 'chromium';
assert(
	['chromium', 'firefox', 'webkit'].includes(engine),
	'Select a supported Playwright browser.',
);
const browser = await { chromium, firefox, webkit }[engine].launch();
const context = await browser.newContext({
	baseURL: url.href,
	viewport: { width: 1480, height: 1020 },
	hasTouch: process.env.SOWB_TEST_PRESS === '1',
	locale: 'en-US',
});
await context.route('**/*', (route) => {
	const destination = new URL(route.request().url());
	if (destination.origin === url.origin || ['blob:', 'data:'].includes(destination.protocol))
		return route.continue();
	return route.fulfill({ status: 204 });
});
const page = await context.newPage();
await context.route('**/sowb-test-wide.svg', (route) =>
	route.fulfill({
		contentType: 'image/svg+xml',
		body: '<svg width="1024" height="683" xmlns="http://www.w3.org/2000/svg"><rect width="1024" height="683" fill="#eda"/></svg>',
	}),
);
await context.route('**/sowb-test-motion.json', (route) =>
	route.fulfill({
		json: {
			v: '5.10.0',
			fr: 24,
			ip: 0,
			op: 30,
			w: 200,
			h: 120,
			assets: [],
			layers: [
				{
					ty: 1,
					ind: 1,
					sw: 200,
					sh: 120,
					sc: '#125674',
					nm: 'Ocean',
					ks: {
						o: { a: 0, k: 100 },
						p: { a: 0, k: [100, 60] },
						a: { a: 0, k: [100, 60] },
						s: { a: 0, k: [100, 100] },
						r: { a: 0, k: 0 },
					},
					ip: 0,
					op: 30,
					st: 0,
				},
			],
		},
	}),
);
// Generate a short local WebM with the browser's native encoder. No external media fixtures.
const clip = await page.evaluate(async () => {
	const canvas = document.createElement('canvas');
	canvas.width = 64;
	canvas.height = 36;
	const ctx = canvas.getContext('2d');
	const stream = canvas.captureStream(15);
	const recorder = new MediaRecorder(stream, { mimeType: 'video/webm' });
	const data = [];
	recorder.ondataavailable = (event) => data.push(event.data);
	const finished = new Promise((resolve) => {
		recorder.onstop = resolve;
	});
	recorder.start();
	for (const color of ['#164e63', '#0c4a6e', '#076a80']) {
		ctx.fillStyle = color;
		ctx.fillRect(0, 0, 64, 36);
		await new Promise((resolve) => setTimeout(resolve, 90));
	}
	recorder.stop();
	await finished;
	stream.getTracks().forEach((track) => track.stop());
	return Array.from(new Uint8Array(await new Blob(data).arrayBuffer()));
});
await context.route('**/sowb-test-frame.webm', (route) =>
	route.fulfill({ status: 200, contentType: 'video/webm', body: Buffer.from(clip) }),
);
page.setDefaultTimeout(15000);
const navigationTimeout = Number(process.env.SOWB_TEST_NAVIGATION_TIMEOUT || '0');
assert(
	Number.isInteger(navigationTimeout) && navigationTimeout >= 0 && navigationTimeout <= 180000,
	'Provide a navigation timeout in milliseconds, up to 180000.',
);
if (navigationTimeout) {
	page.setDefaultNavigationTimeout(navigationTimeout);
	console.log(
		'Using an explicit navigation timeout of ' +
			navigationTimeout +
			'ms. Interaction waits remain at 15000ms.',
	);
}

async function restoreCopies(copySource, original) {
	const restore = page
		.getByRole('table', { name: 'Restore original documents' })
		.getByRole('button', { name: /^Restore original/ });
	const start = Date.now();
	const requests = [];
	const observe = (response) => {
		if (response.request().isNavigationRequest()) {
			requests.push([
				new URL(response.url()).pathname,
				response.status(),
				Date.now() - start,
			]);
		}
	};
	page.on('response', observe);
	let complete = false;
	try {
		await restore.click();
		await page.waitForURL(/completed=2/);
		complete = true;
	} finally {
		page.off('response', observe);
		if (!complete || navigationTimeout) {
			const elapsed = Date.now() - start;
			const state = await page
				.locator('body')
				.evaluate(
					() => ({
						document: document.readyState,
						count: new URL(location.href).searchParams.get('completed'),
						success: !!document.querySelector('.wrap .notice-success'),
						error: !!document.querySelector('.wp-die-message'),
						login: !!document.getElementById('loginform'),
					}),
					undefined,
					{ timeout: 3000 },
				)
				.catch(() => null);
			let unchanged;
			try {
				unchanged = copySource() === original;
			} catch {
				unchanged = null;
			}
			console.log(
				'Copy restore diagnostic',
				JSON.stringify({ elapsed, requests, state, unchanged }),
			);
		}
	}
	assert.equal(copySource(), original);
}
const failures = [];
// The provider fixture tags its two mocked requests before fulfilling them.
// A real 503 at the same endpoint or on a retry must still fail the suite.
const outages = new Set();
const previews = new Set();
let contributorReads = [];
page.on('pageerror', (error) => failures.push(error.message.slice(0, 140)));
page.on('console', (message) => {
	if (
		message.type() === 'error' &&
		/block validation|invalid block|uncaught|react-dom/i.test(message.text())
	)
		failures.push(message.text().slice(0, 120));
});
function widgetPreview(address) {
	return (
		address.pathname.endsWith('/sowb/v2/preview') ||
		address.searchParams.get('rest_route') === '/sowb/v2/preview'
	);
}
page.on('response', (response) => {
	const address = new URL(response.url());
	if (address.origin !== url.origin) return;
	if (address.pathname.includes('/so-widgets-bundle/base/inc/installer/'))
		failures.push('Current administration screens requested the outgoing Installer.');
	if (response.status() === 503 && outages.delete(response.request())) return;
	if (
		contributorReads.length &&
		response.status() === 403 &&
		response.request().method() === 'GET'
	) {
		const route =
			address.searchParams.get('rest_route') || address.pathname.replace(/^\/wp-json\//, '/');
		if (contributorReads.includes(route)) return;
	}
	if (response.status() >= 400) failures.push(response.status() + ' ' + address.pathname);
	if (widgetPreview(address)) {
		const payload = response.request().postDataJSON();
		if (response.ok()) previews.add(payload.widgetClass);
	}
});
let fixtures;
const inspector = page.locator('.sowb-inspector');
const side = page.locator('.sowb-workspace-modal .sowb-side');
function field(parent, name) {
	return parent.locator('[data-field="' + name + '"]').first();
}
async function openGroup(parent, label) {
	const group = parent
		.locator('details')
		.filter({ has: page.locator(':scope > summary').filter({ hasText: label }) })
		.first();
	if ((await group.getAttribute('open')) === null)
		await group.locator(':scope > summary').click();
	return group;
}
async function login(account = user, pass = password) {
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(account);
	await page.locator('#user_pass').fill(pass);
	await page.locator('#wp-submit').click();
	await page.waitForURL('**/wp-admin/**');
}
async function contributor() {
	const draft = JSON.parse(wp('eval-file', file, 'contributor', session));
	contributorReads = draft.denied_reads;
	await login(draft.user, draft.password);
	await load(draft, 3);
	// A companion may supply wp.media and an optional multi-file field.
	// Their presence alone must not authorize access to the media library.
	assert.equal(
		await page.evaluate((widgetClass) => {
			wp.media ||= () => {
				throw Error('Unexpected request for a media frame.');
			};
			window.sowbConfig.widgets[widgetClass].fields.images_from_library = {
				type: 'multiple_media',
				label: 'Choose more pictures',
				repeater: { field: 'images', setting: 'image' },
			};
			return window.sowbConfig.media;
		}, fixtures.classes['image-grid']),
		false,
	);
	async function picture(parent, label) {
		const image = field(parent, 'image').locator('.sowb-media input');
		await image.waitFor();
		assert.equal(await image.getAttribute('placeholder'), 'Media #' + fixtures.media);
		assert.equal(
			await parent
				.getByRole('button', {
					name: /^(Media Library|Image Search|Choose more pictures)$/,
				})
				.count(),
			0,
		);
		await field(parent, 'alt').locator('input').fill(label);
	}
	await expand('image');
	await picture(side, 'Trail entrance');
	await close();
	await expand('image-grid');
	await side.locator('.sowb-item-title').first().click();
	await picture(side, 'Boardwalk');
	await close();
	await expand('editor');
	await side.locator('.sowb-visual').first().waitFor();
	assert.equal(await side.getByRole('button', { name: /^Add media$/i }).count(), 0);
	assert.equal(await side.locator('.sowb-media-tools, .insert-media').count(), 0);
	await close();
	await save();
	await load(draft, 3);
	const image = await value('image');
	const [row] = (await value('image-grid')).images;
	assert.deepEqual([image.alt, row.alt], ['Trail entrance', 'Boardwalk']);
	assert.deepEqual([Number(image.image), Number(row.image)], [fixtures.media, fixtures.media]);
	assert.equal((await value('editor')).text, 'Continue past the marker.');
	console.log(
		'A contributor could update alt text, retain both images and reopen a saved draft without media pickers.',
	);
}
async function linkedPreview() {
	const link = '.sowb-editable .sowb-result a[href="/walk/"]';
	await page.waitForFunction((selector) => {
		const canvas =
			document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
		return canvas.querySelector(selector);
	}, link);
	const frame = page.frames().find((item) => item.name() === 'editor-canvas') || page.mainFrame();
	const original = await page.evaluate(() => {
		const editor = wp.data.select('core/block-editor');
		const [block] = editor.getBlocks();
		if (editor.getSelectedBlockClientId())
			wp.data.dispatch('core/block-editor').clearSelectedBlock();
		return block.clientId;
	});
	const anchor = frame.locator(link);
	await anchor.scrollIntoViewIfNeeded();
	const navigations = [];
	const watch = (request) => {
		if (request.isNavigationRequest() && new URL(request.url()).pathname === '/walk/')
			navigations.push(request.url());
	};
	page.on('request', watch);
	try {
		assert.equal(
			await anchor.evaluate((node) => {
				node.focus();
				return node.ownerDocument.activeElement === node;
			}),
			false,
			'The preview link cannot receive keyboard focus.',
		);
		// The link has no action target in edit mode. Use a real pointer
		// at its visible center, including when the canvas is an iframe.
		const bounds = await anchor.boundingBox();
		assert(bounds && bounds.width > 0 && bounds.height > 0);
		await page.mouse.click(bounds.x + bounds.width / 2, bounds.y + bounds.height / 2);
		await page.waitForFunction(
			(id) => wp.data.select('core/block-editor').getSelectedBlockClientId() === id,
			original,
		);
		await frame.locator('.sowb-editable .sowb-block-bar button').waitFor();
		assert.equal(frame.isDetached(), false, 'The current editor document stays mounted.');
		assert.equal(await anchor.count(), 1);
		assert.equal(
			await page.evaluate(() => wp.data.select('core/editor').isEditedPostDirty()),
			false,
		);
		assert.deepEqual(navigations, [], 'Selecting a linked preview never navigates.');
		await canvasVisibility(page);
		await canvasClipboard(page);
		await canvasKeys(page);
	} finally {
		page.off('request', watch);
	}
}

async function previewRequests() {
	const requests = [];
	const record = (request) => {
		const address = new URL(request.url());
		if (address.origin !== url.origin || !widgetPreview(address) || request.method() !== 'POST')
			return;
		const body = request.postDataJSON();
		requests.push(body.widgetData?.text);
	};
	const visible = ({ count, text }) => {
		const frame =
			document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
		const results = frame.querySelectorAll('.sowb-editable .sowb-result');
		return results.length === count && (!text || results[0].textContent.includes(text));
	};
	page.on('request', record);
	try {
		await load(fixtures.posts.static, 20);
		await page.waitForFunction(visible, { count: 20 });
		assert.equal(
			await page.evaluate(() => wp.data.select('core/editor').isEditedPostDirty()),
			false,
		);
		assert.deepEqual(
			[...requests].sort(),
			Array.from({ length: 10 }, (_, i) => [
				'Trail guide ' + (i + 1),
				'Trail notes ' + (i + 1),
			])
				.flat()
				.sort(),
		);
		requests.length = 0;
		await load(fixtures.posts.single, 1);
		await page.waitForFunction(visible, { count: 1, text: 'Trail guide 1' });
		await linkedPreview();
		assert.deepEqual(requests, ['Trail guide 1']);
		assert.equal(
			await page.evaluate(() => wp.data.select('core/editor').isEditedPostDirty()),
			false,
		);

		// Hold a real, completed WordPress response while a later edit renders.
		// The superseded request must not overwrite the new content on release.
		await page.evaluate(() => {
			wp.apiFetch.use(async (options, next) => {
				const result = await next(options);
				if (options.data?.widgetData?.text === 'Delayed guide') {
					await new Promise((resolve) => {
						document.addEventListener('sowb-release-preview', resolve, { once: true });
						document.documentElement.dataset.waitingForPreview = 'yes';
					});
				}
				return result;
			});
		});
		const change = (labels) =>
			page.evaluate(async (labels) => {
				const [block] = wp.data.select('core/block-editor').getBlocks();
				const editor = wp.data.dispatch('core/block-editor');
				for (const text of labels) {
					editor.updateBlockAttributes(block.clientId, {
						widgetData: { ...block.attributes.widgetData, text },
					});
					await new Promise((resolve) => requestAnimationFrame(resolve));
				}
			}, labels);
		await change(['Delayed guide']);
		await page.waitForFunction(
			() => document.documentElement.dataset.waitingForPreview === 'yes',
		);
		await change(['Quay', 'Quay to', 'Quay to pier']);
		await page.waitForFunction(visible, { count: 1, text: 'Quay to pier' });
		await page.evaluate(async () => {
			document.dispatchEvent(new Event('sowb-release-preview'));
			await new Promise((resolve) =>
				requestAnimationFrame(() => requestAnimationFrame(resolve)),
			);
		});
		assert.equal(await page.evaluate(visible, { count: 1, text: 'Quay to pier' }), true);
		await change(['Trail guide 1']);
		await page.waitForFunction(visible, { count: 1, text: 'Trail guide 1' });
		assert.deepEqual(requests, [
			'Trail guide 1',
			'Delayed guide',
			'Quay to pier',
			'Trail guide 1',
		]);
		console.log(
			'Verified one initial preview per block, coalesced edits and a delayed response.',
		);
	} finally {
		page.off('request', record);
	}
}
async function filteredQueryFields() {
	const result = await page.evaluate(async () => {
		const host = document.createElement('div');
		document.body.append(host);
		const root = wp.element.createRoot(host);
		const posts =
			'?post_type=post&amp;order=ASC&amp;posts_per_page=2&amp;orderby=post__in&amp;additional=offset%3D2%26amp%3Bs%3DR%2526D&amp;other=%2b';
		const changes = [];
		const wait = () =>
			new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
		try {
			root.render(
				wp.element.createElement(window.SiteOriginWidgets.Fields, {
					schema: {
						posts: {
							type: 'posts',
							label: 'Filtered choices',
							show_count: false,
							query_fields: { post__in: { remove: true } },
						},
					},
					value: { posts },
					onChange: (next) => changes.push(next.posts),
				}),
			);
			await wait();
			const query = host.querySelector('.sowb-query');
			query.open = true;
			for (let i = 0; i < 10 && !query.querySelector('select'); i++) await wait();
			const read = (key) => query.querySelector('[aria-labelledby$="-' + key + '-label"]');
			const order = read('order');
			const inputs = [
				order.value,
				read('posts_per_page').value,
				read('orderby').value,
				read('additional').value,
			];
			order.value = 'DESC';
			order.dispatchEvent(new Event('change', { bubbles: true }));
			await wait();
			return {
				inputs,
				changes,
				expected: posts.replace('&amp;order=ASC', '') + '&amp;order=DESC',
			};
		} finally {
			root.unmount();
			host.remove();
		}
	});
	assert.deepEqual(result.inputs, ['ASC', '2', 'post__in', 'offset=2&s=R%26D']);
	assert.deepEqual(result.changes, [result.expected]);
	console.log(
		'Kept filtered post selectors and untouched encoded parameters while changing sort order.',
	);
}
async function extensionQueryFields() {
	const result = await page.evaluate(async () => {
		const host = document.createElement('div');
		document.body.append(host);
		const root = wp.element.createRoot(host);
		const value = {
			posts: {
				tax_query_relation: 'OR',
				tax_query: { relation: 'AND', first: { taxonomy: 'category', terms: [3, 6] } },
				date_type: 'relative',
				date_query_relative: { after: { value: '5', unit: 'days' } },
				orderby: 'saved',
				post__in: [3, 41],
			},
			vendor: { keep: true },
		};
		const changes = [];
		const fields = {
			tax_query_relation: { label: 'Related terms', options: { OR: 'ANY', AND: 'ALL' } },
			orderby: {
				label: 'Story sort',
				options: { date: 'By publication', title: 'Alphabetically' },
			},
		};
		for (const key of [
			'post_type',
			'post__in',
			'tax_query',
			'date_type',
			'date_query',
			'date_query_relative',
		])
			fields[key] = { remove: true, label: 'Hidden ' + key };
		const wait = () =>
			new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
		try {
			root.render(
				wp.element.createElement(window.SiteOriginWidgets.Fields, {
					schema: {
						posts: {
							type: 'posts',
							label: 'Related items',
							show_count: false,
							query_fields: fields,
						},
					},
					value,
					onChange: (next) => changes.push(next),
				}),
			);
			await wait();
			const query = host.querySelector('.sowb-query');
			query.open = true;
			for (let i = 0; i < 10 && !query.querySelector('select'); i++) await wait();
			const labels = [...query.querySelectorAll('.sowb-label')];
			const select = (text) =>
				labels
					.find((node) => node.textContent === text)
					.parentElement.querySelector('select');
			const choice = select('Related terms');
			const options = (target) =>
				[...target.options].map((option) => [option.value, option.text]);
			const info = {
				choices: options(choice),
				sorts: options(select('Story sort')),
				counts: query.querySelectorAll('.sowb-query-total').length,
				hidden: labels
					.map((node) => node.textContent)
					.filter((text) => text.includes('Hidden') || text === 'Date range'),
				expected: { ...value, posts: { ...value.posts, tax_query_relation: 'AND' } },
			};
			choice.value = 'AND';
			choice.dispatchEvent(new Event('change', { bubbles: true }));
			await wait();
			return { ...info, changes };
		} finally {
			root.unmount();
			host.remove();
		}
	});
	assert.deepEqual(result.choices, [
		['OR', 'ANY'],
		['AND', 'ALL'],
	]);
	assert.deepEqual(result.sorts, [
		['saved', 'saved'],
		['date', 'By publication'],
		['title', 'Alphabetically'],
	]);
	assert.equal(result.counts, 0);
	assert.deepEqual(result.hidden, []);
	assert.deepEqual(result.changes, [result.expected]);
	console.log('Preserved hidden query rules while selecting extension-defined matching options.');
}
async function extensionDateField() {
	const result = await page.evaluate(async () => {
		const el = document.createElement('div');
		document.body.append(el);
		const root = wp.element.createRoot(el);
		const changes = [];
		const input = {
			date_output_format: 'default',
			date_format: 'Y-m-d',
			direction: 'backward',
			vendor: { untouched: true },
		};
		const render = async (value) => {
			root.render(
				wp.element.createElement(window.SiteOriginWidgets.Fields, {
					schema: {
						date_output_format: {
							type: 'select',
							label: 'Display date',
							options: { '': 'Site date', 'Y-m-d': 'Year first' },
							default: 'default',
						},
						direction: {
							type: 'select',
							label: 'Playback direction',
							options: { 1: 'Forwards', '-1': 'Backwards' },
							value_aliases: { forward: '1', backward: '-1' },
						},
						other: { type: 'select', label: 'External choices', options: {} },
					},
					value,
					onChange: (next) => changes.push(next),
				}),
			);
			await new Promise((resolve) =>
				requestAnimationFrame(() => requestAnimationFrame(resolve)),
			);
			return el.querySelector('[data-field=date_output_format] select');
		};
		try {
			const sentinel = await render(input);
			const first = [
				sentinel.value,
				sentinel.selectedOptions[0]?.text,
				sentinel.options.length,
			];
			const direction = el.querySelector('[data-field=direction] select');
			const playback = [direction.value, direction.options.length];
			const other = [...el.querySelectorAll('[data-field=other] option')].map((o) => o.value);
			const alias = await render({ date_format: 'Y-m-d' });
			const previous = alias.value;
			await render({ ...input, date_output_format: 'Y-m-d' });
			const date = el.querySelector('[data-field=date_output_format] select');
			date.value = '';
			date.dispatchEvent(new Event('change', { bubbles: true }));
			return { first, other, previous, changes, playback };
		} finally {
			root.unmount();
			el.remove();
		}
	});
	assert.deepEqual(result.first, ['', 'Site date', 2]);
	assert.deepEqual(result.playback, ['-1', 2]);
	assert.deepEqual(result.other, ['']);
	assert.equal(result.previous, 'Y-m-d');
	assert.deepEqual(result.changes, [
		{
			date_output_format: '',
			date_format: 'Y-m-d',
			direction: 'backward',
			vendor: { untouched: true },
		},
	]);
}
async function load(post, expected) {
	const start = Date.now();
	const pending = new Map();
	const timing = {};
	const begin = (request) => pending.set(request, request.resourceType());
	const finish = (request) => pending.delete(request);
	const ready = () => {
		timing.dom = Date.now() - start;
	};
	const main = (response) => {
		if (response.request().isNavigationRequest() && response.frame() === page.mainFrame()) {
			timing.status = response.status();
			timing.headers = Date.now() - start;
		}
	};
	page.on('request', begin);
	page.on('response', main);
	page.on('requestfinished', finish);
	page.on('requestfailed', finish);
	page.on('domcontentloaded', ready);
	try {
		await page.goto('/wp-admin/post.php?post=' + post.id + '&action=edit');
	} catch (error) {
		// Record aggregate timing and resource types only, without URLs, nonces or bodies.
		const waiting = {};
		for (const type of pending.values()) waiting[type] = (waiting[type] || 0) + 1;
		console.error('Editor navigation failed', {
			expected,
			...timing,
			waiting,
			elapsed: Date.now() - start,
		});
		throw error;
	} finally {
		page.off('request', begin);
		page.off('response', main);
		page.off('requestfinished', finish);
		page.off('requestfailed', finish);
		page.off('domcontentloaded', ready);
	}
	await page.waitForFunction(
		() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0,
	);
	const welcome = page
		.getByRole('dialog')
		.getByRole('button', { name: /^close$/i })
		.last();
	if (await welcome.isVisible()) {
		await welcome.click();
		// Core animates the dismissed welcome guide over the canvas. Its
		// overlay still catches a pointer until the closing dialog unmounts.
		await page.waitForFunction(
			() => !document.querySelector('.components-modal__screen-overlay.is-animating-out'),
		);
	}
	const status = await page.evaluate(() => {
		const blocks = wp.data.select('core/block-editor').getBlocks();
		const widgets = blocks.filter((block) => block.name.startsWith('sowb/'));
		return {
			length: widgets.length,
			invalid: blocks
				.filter((block) => !block.isValid || block.name === 'core/missing')
				.map((block) => block.name),
			dirty: wp.data.select('core/editor').isEditedPostDirty(),
			portable: widgets.filter((block) => block.attributes.fallback).length,
		};
	});
	assert.equal(status.length, expected, 'Saved widgets reopen as editable blocks.');
	assert.deepEqual(status.invalid, []);
	assert.equal(status.dirty, false, 'Opening an existing page leaves it unchanged.');
	return status;
}
async function select(slug) {
	await page.evaluate((name) => {
		const editor = wp.data.select('core/block-editor');
		const block = editor.getBlocks().find((b) => b.attributes.widgetClass === name);
		if (!block) throw Error('Expected block ' + name);
		wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
		const ui = wp.data.dispatch('core/interface');
		if (ui?.enableComplementaryArea) ui.enableComplementaryArea('core', 'edit-post/block');
	}, fixtures.classes[slug]);
	await inspector.getByRole('button', { name: 'Open full editor' }).waitFor();
	await page.waitForFunction((name) => {
		const selected = wp.data.select('core/block-editor').getSelectedBlock();
		const widget = window.sowbConfig.widgets[name];
		return (
			selected?.attributes?.widgetClass === name &&
			document
				.querySelector('.sowb-inspector')
				?.closest('.components-panel__body')
				?.textContent.includes(widget.name)
		);
	}, fixtures.classes[slug]);
}
async function expand(slug) {
	await select(slug);
	await inspector.getByRole('button', { name: 'Open full editor' }).click();
	await side.waitFor();
}
async function close() {
	await page.locator('.sowb-workbar').getByRole('button', { name: 'Done' }).click();
	await side.waitFor({ state: 'detached' });
}
async function save() {
	const error = await page.evaluate(async () => {
		await wp.data.dispatch('core/editor').savePost();
		return wp.data.select('core/editor').didPostSaveRequestFail();
	});
	assert.equal(error, false, 'WordPress accepted the edited document.');
}
async function value(slug) {
	return page.evaluate(
		(name) =>
			wp.data
				.select('core/block-editor')
				.getBlocks()
				.find((b) => b.attributes.widgetClass === name)?.attributes.widgetData,
		fixtures.classes[slug],
	);
}
async function accessible(selector, target = page) {
	const result = await new AxeBuilder({ page: target })
		.include(selector)
		.withTags(['wcag2a', 'wcag2aa', 'wcag21aa'])
		.analyze();
	const issues = result.violations.flatMap((item) =>
		item.nodes.map((node) => item.id + ' ' + node.target.join(' ') + ' ' + node.failureSummary),
	);
	assert.deepEqual(issues, [], 'Editor accessibility rules');
}

async function bakeryParameter() {
	await page.evaluate((markup) => {
		const panel = document.createElement('div');
		panel.id = 'sowb-parameter';
		panel.style.cssText =
			'position:fixed;inset:80px auto auto 40px;z-index:100000;background:white;width:340px;padding:20px';
		panel.innerHTML = markup;
		document.body.append(panel);
	}, fixtures.bakery);
	const panel = page.locator('#sowb-parameter');
	const text = panel.getByLabel('Button Text', { exact: true });
	await text.waitFor();
	assert.equal(await text.inputValue(), 'First &amp; last [1]');
	const next = 'Anne & Jo [open "today"]';
	await text.fill(next);
	const selector = panel.getByLabel('Choose a widget');
	const hidden = panel.locator('.wpb_vc_param_value');
	const stored = await hidden.inputValue();
	await selector.selectOption(fixtures.classes.editor);
	await panel.getByRole('button', { name: 'Cancel', exact: true }).click();
	assert.equal(await hidden.inputValue(), stored);
	await selector.selectOption(fixtures.classes.editor);
	await panel.getByRole('button', { name: 'Switch widget' }).click();
	await selector.selectOption(fixtures.classes.button);
	await panel.getByRole('button', { name: 'Switch widget' }).click();
	assert.equal(await text.inputValue(), next);
	const updated = await hidden.inputValue();
	assert.doesNotMatch(updated, /[\[\]"]/);
	const result = JSON.parse(wp('eval-file', file, 'bakery', session, updated));
	assert.equal(result.data.text, next);
	assert.equal(result.data.design.button_color, '#24734f');
	assert(result.html.includes('Anne &amp; Jo [open'));
	await panel.evaluate((element) => element.remove());
	console.log('Verified the WPBakery parameter form and shortcode round trip.');
}

async function fontSettings(form, original) {
	const enabled = form.locator('input[name=load_google_fonts][type=checkbox]');
	assert.equal(await enabled.isChecked(), original);
	const requests = [];
	const observe = (request) => {
		const target = new URL(request.url());
		if (
			target.hostname === 'fonts.googleapis.com' &&
			target.searchParams.get('family')?.startsWith('Lato')
		) {
			requests.push(target);
		}
	};
	page.on('request', observe);
	try {
		for (const allowed of [true, false]) {
			await enabled.setChecked(allowed);
			await Promise.all([
				page.waitForNavigation(),
				form.locator('.sowb-admin-actions input[type=submit]').click(),
			]);
			assert.equal(await enabled.isChecked(), allowed);
			requests.length = 0;
			await page.goto(fixtures.posts.fonts.url);
			const style = await page
				.locator('.ow-button-base .sowb-button')
				.first()
				.evaluate((button) => {
					const css = getComputedStyle(button);
					return [css.fontFamily, css.fontWeight, css.fontStyle];
				});
			assert.deepEqual(style, ['Lato', '700', 'italic']);
			assert.equal(requests.length, allowed ? 1 : 0);
			if (allowed) {
				assert.equal(requests[0].searchParams.get('family'), 'Lato:700i,300');
				assert.equal(requests[0].searchParams.get('display'), 'swap');
			}
			requests.length = 0;
			await load(fixtures.posts.fonts, 3);
			assert.equal(await page.evaluate(() => sowbConfig.fonts.length), 6);
			await select('button');
			if (allowed) {
				await page.waitForFunction(() => {
					const docs = [
						document,
						...Array.from(
							document.querySelectorAll('iframe'),
							(frame) => frame.contentDocument,
						),
					];
					return docs.some((doc) =>
						doc?.querySelector('link[data-sowb-preview-font][href*="Lato"]'),
					);
				});
				assert(requests.length > 0);
			} else {
				await inspector.locator('.sowb-font-notice').first().waitFor();
				assert.equal(requests.length, 0);
			}
			await expand('button');
			await openGroup(side, /Design and Layout/);
			const picker = field(side, 'font');
			const input = picker.locator('input');
			assert.equal(await input.inputValue(), 'Lato:700italic');
			await picker.locator('option[value="Lato:700italic"]').waitFor({ state: 'attached' });
			assert.equal(await picker.locator('.sowb-font-notice').count(), allowed ? 0 : 1);
			await input.fill('Work Sans');
			await picker
				.locator('option[value="Work Sans:700italic"]')
				.waitFor({ state: 'attached' });
			await input.fill('Lato:700italic');
			await close();
			if (!allowed) assert.equal(requests.length, 0);
			await page.goto('/wp-admin/plugins.php?page=so-widgets-plugins');
		}
		console.log(
			'Verified search, imported fonts, batched weights, editor previews and external font opt-out.',
		);
	} finally {
		page.off('request', observe);
	}
}
async function slideSizing() {
	const post = fixtures.posts['slide-sizing'];
	const front = await context.newPage();
	try {
		await front.setViewportSize({ width: 1100, height: 900 });
		await front.goto(post.url);
		const hero = front.locator('.so-widget-sow-hero .sow-slider-base');
		const layout = front.locator('.so-widget-sow-layout-slider .sow-slider-base');
		const slider = front.locator('.so-widget-sow-slider .sow-slider-base');
		const measure = async (widget) =>
			widget.evaluate((root) => {
				const container = root.querySelector('.sow-slider-image-container');
				const wrapper = root.querySelector('.sow-slider-image-wrapper');
				const child = root.querySelector('.sow-slider-image');
				const top = (element) => element.getBoundingClientRect().top;
				const classic = root.classList.contains('sow-slider-classic');
				const inner = getComputedStyle(wrapper);
				return {
					classic,
					centered: inner.display === 'flex' && inner.justifyContent === 'center',
					frame: Math.round(child.getBoundingClientRect().height),
					padding: classic ? inner.paddingTop : getComputedStyle(container).paddingTop,
					offset: Math.round(top(wrapper) - top(container)),
					width: getComputedStyle(wrapper).maxWidth,
					side: getComputedStyle(wrapper).paddingLeft,
				};
			});
		await front.locator('.so-widget-sow-slider .sow-slider-base[data-ready]').waitFor();
		const background = slider.locator('.sow-slider-background-image');
		await background.evaluate((image) => image.decode());
		assert.equal(await background.evaluate((image) => image.naturalWidth), 1024);
		const wide = await measure(hero);
		assert.equal(wide.frame, 340);
		assert.equal(wide.offset, wide.classic ? 0 : 19);
		assert.equal(wide.padding, '19px');
		assert.equal(wide.width, '81%');
		const fonts = await hero.locator('h2,p').evaluateAll((els) =>
			els.map((node) => {
				const s = getComputedStyle(node);
				return [s.fontWeight, s.fontStyle, s.fontSize];
			}),
		);
		assert.deepEqual(fonts, [
			['700', 'italic', wide.classic ? '20.4px' : '24px'],
			['300', 'normal', '16px'],
		]);
		const frame = await measure(layout);
		assert.equal(frame.frame, 320);
		assert.equal(frame.padding, '21px');
		assert(
			frame.classic ? frame.centered : frame.offset > 100,
			'Vertically aligned layout is centered.',
		);
		assert.equal(frame.side, frame.classic ? '10px' : '20px');
		for (const [width, small] of [
			[781, false],
			[780, true],
			[390, true],
			[920, false],
		]) {
			await front.setViewportSize({ width, height: 900 });
			await front.waitForFunction(
				(isSmall) =>
					[...document.querySelectorAll('.sow-slider-base')].every(
						(node) => node.dataset.small === (isSmall ? '1' : '0'),
					),
				small,
			);
			assert.equal((await measure(hero)).frame, small ? 230 : 340);
			const aligned = await measure(layout);
			assert.equal(aligned.frame, 320);
			assert.equal(aligned.padding, small ? '13px' : '21px');
			assert.equal(aligned.side, small ? '0px' : frame.side);
			if (small) assert.equal((await measure(slider)).frame, 114);
			else {
				const natural = await background.evaluate(
					(image) => (image.clientWidth * image.naturalHeight) / image.naturalWidth,
				);
				assert(
					Math.abs((await measure(slider)).frame - natural) <= 1,
					'The larger view keeps the background aspect ratio.',
				);
			}
		}
		const transitions = (target) =>
			layout.evaluate((host, to) => {
				const changes = [];
				const listen = (event) => {
					const { index, previous, duration } = event.detail;
					const active = Array.from(host.querySelectorAll('.sow-slider-image')).findIndex(
						(element) => element.classList.contains('sow-current'),
					);
					changes.push([event.type, previous, index, duration, active]);
				};
				for (const event of ['sowb:before-slide', 'sowb:slide'])
					host.addEventListener(event, listen);
				for (const index of [to, to])
					host.dispatchEvent(new CustomEvent('sowb:goto', { detail: { index } }));
				for (const event of ['sowb:before-slide', 'sowb:slide'])
					host.removeEventListener(event, listen);
				return changes;
			}, target);
		await front.emulateMedia({ reducedMotion: 'no-preference' });
		assert.deepEqual(await transitions(1), [
			['sowb:before-slide', 0, 1, 175, 0],
			['sowb:slide', 0, 1, 175, 1],
		]);
		await front.waitForFunction(() => {
			const strip = document.querySelector('.so-widget-sow-layout-slider .sow-slider-images');
			return Math.abs(strip.scrollLeft) >= strip.clientWidth - 1;
		});
		await front.emulateMedia({ reducedMotion: 'reduce' });
		assert.deepEqual(await transitions(0), [
			['sowb:before-slide', 1, 0, 0, 1],
			['sowb:slide', 1, 0, 0, 0],
		]);
		await load(post, 3);
		assert.equal((await value('hero')).layout, undefined);
		await expand('hero');
		const settings = await openGroup(side, /^Layout$/);
		const desktop = await openGroup(settings, /^Desktop$/);
		assert.equal(await field(desktop, 'width').locator('input').inputValue(), '81%');
		assert.equal(
			await field(desktop, 'padding_extra_top').locator('input').inputValue(),
			'7px',
		);
		const height = field(desktop, 'height');
		assert.equal(await height.locator('input').inputValue(), '340px');
		const units = await height
			.locator('select option')
			.evaluateAll((items) => items.map((option) => option.value));
		assert(units.includes('vh') && units.includes('vmax') && !units.includes('%'));
		const bar = page.locator('.sowb-workbar');
		const preview = page.locator('.sowb-canvas .sow-slider-image');
		await preview.first().waitFor();
		await bar.getByRole('button', { name: 'Phone' }).click();
		await page.waitForFunction(
			() =>
				getComputedStyle(document.querySelector('.sowb-canvas .sow-slider-image'))
					.minHeight === '230px',
		);
		await bar.getByRole('button', { name: 'Desktop' }).click();
		await page.waitForFunction(
			() =>
				getComputedStyle(document.querySelector('.sowb-canvas .sow-slider-image'))
					.minHeight === '340px',
		);
		await height.locator('input').fill('361px');
		const phone = await openGroup(settings, /^Mobile$/);
		assert.equal(
			await field(phone, 'height_responsive').locator('input').inputValue(),
			'230px',
		);
		await field(phone, 'height_responsive').locator('input').fill('');
		await close();
		await save();
		await load(post, 3);
		const saved = (await value('hero')).layout;
		assert.equal(saved.desktop.height, '361px');
		assert.equal(saved.desktop.width, '81%');
		assert.equal(saved.desktop.padding_extra_top, '7px');
		assert.equal(saved.mobile.height_responsive, '');
		await front.setViewportSize({ width: 390, height: 860 });
		await front.reload();
		assert.equal((await measure(hero)).frame, 361);
		console.log(
			'Verified historical slider sizes, fonts, padding, custom unit choices, vertical alignment and mobile inheritance.',
		);
	} finally {
		await front.close();
	}
}
async function contactOptions(front) {
	await front.goto(fixtures.posts['contact-options'].url);
	const forms = front.locator('form.sow-contact-form');
	assert.equal(await forms.count(), 5);
	const first = forms.first();
	const submit = first.locator('.sow-submit');
	const rendered = (node) =>
		node.evaluate((target) => {
			const style = getComputedStyle(target);
			return [style.backgroundImage, style.boxShadow, style.color, style.borderColor];
		});
	await front.mouse.move(1, 1);
	const [shade, highlight] = await rendered(submit);
	assert.equal(shade, 'linear-gradient(rgb(23, 139, 208), rgb(11, 65, 98))');
	assert.match(highlight, /rgba\(255, 255, 255, 0\.6\).*inset/);
	await submit.hover();
	const [hover, , color, edge] = await rendered(submit);
	assert.equal(hover, 'linear-gradient(rgb(62, 210, 156), rgb(28, 120, 87))');
	assert.equal(color, 'rgb(255, 255, 255)');
	assert.equal(edge, 'rgb(33, 50, 67)');
	const flat = forms.nth(1).locator('.sow-submit');
	assert.deepEqual((await rendered(flat)).slice(0, 2), ['none', 'none']);
	const themed = forms.nth(2).locator('.sow-submit');
	assert.equal(await themed.evaluate((node) => node.style.length), 0);
	await front.addStyleTag({
		content: '.sow-contact-form .sow-submit:hover{color:#114433;border-color:#009933}',
	});
	await themed.hover();
	assert.deepEqual((await rendered(themed)).slice(2), ['rgb(17, 68, 51)', 'rgb(0, 153, 51)']);
	for (const [width, direction] of [
		[779, 'column'],
		[780, 'row'],
		[781, 'row'],
	]) {
		await front.setViewportSize({ width, height: 840 });
		const maximum = await first
			.locator('.sow-text-field')
			.evaluate((input) => getComputedStyle(input).maxWidth);
		assert.equal(maximum, width < 780 ? '100%' : '170px');
		assert.equal(
			await first
				.locator('.sow-form-field')
				.first()
				.evaluate((node) => getComputedStyle(node).flexDirection),
			direction,
		);
	}
	const checkboxes = first.locator('.sow-choice > input');
	const link = first.locator('.sow-choice > label a');
	assert.equal(await link.getAttribute('href'), '/terms/');
	assert.equal(await link.getAttribute('target'), '_blank');
	assert.match(await link.getAttribute('rel'), /\bnoopener\b/);
	assert.match(
		await checkboxes.first().inputValue(),
		/<a href="\/terms\/" target="_blank">conditions<\/a>/,
	);
	await first.locator('.sow-choice > label strong').click();
	await first.getByText('Acacia & Pine', { exact: true }).click();
	assert.equal(await first.locator('input:checked').count(), 2);
	// Leave the second required group empty. Do not deliver any mail.
	await submit.click();
	const summary = first.locator('.sow-form-errors');
	await summary.waitFor();
	assert.match(await summary.textContent(), /Choose transport/);
	assert.doesNotMatch(await summary.textContent(), /available options/);
	assert.equal(await forms.locator('.sow-form-errors').count(), 1);
	assert.equal(await first.locator('input:checked').count(), 2);
	assert.equal(await link.textContent(), 'conditions');
	const duplicate = forms.last();
	assert.equal(await duplicate.locator('input:checked').count(), 0);
	await duplicate.getByText('Acacia & Pine', { exact: true }).click();
	await duplicate.locator('.sow-submit').click();
	await duplicate.locator('.sow-form-errors').waitFor();
	assert.equal(await forms.locator('.sow-form-errors').count(), 1);
	assert.equal(await duplicate.locator('input:checked').count(), 1);
	assert.equal(await first.locator('input:checked').count(), 0);
	const selection = forms.nth(3);
	const choices = selection.locator('select[multiple]');
	const field = selection.getByRole('combobox', { name: 'Routes' });
	const list = selection.getByRole('listbox', { name: 'Routes' });
	const chosen = () => selection.evaluate((form) => new FormData(form).getAll('routes-1[]'));
	await field.waitFor();
	assert.equal(await choices.isVisible(), false);
	assert.equal(await selection.locator('.sow-submit').textContent(), 'Contact Us');
	assert(
		await selection
			.locator('.sow-submit')
			.evaluate((node) => parseFloat(getComputedStyle(node).fontSize) > 0),
	);
	assert.equal(
		await selection
			.locator('label[for]')
			.first()
			.evaluate((node) => getComputedStyle(node.querySelector('strong') || node).fontSize),
		'18px',
	);
	assert.equal(await field.evaluate((input) => input.checkValidity()), false);
	await field.fill('zzz');
	assert.match(await selection.getByRole('status').textContent(), /No matching choices/);
	assert.deepEqual(await chosen(), []);
	assert.equal(await field.evaluate((input) => input.checkValidity()), false);
	await field.press('Escape');
	assert.equal(await list.isVisible(), false);
	assert.equal(await field.inputValue(), '');
	await field.fill('rock');
	await field.press('Enter');
	assert.deepEqual(await chosen(), ['Rock pool']);
	assert.equal(await field.evaluate((input) => input.checkValidity()), true);
	await field.press('Backspace');
	assert.deepEqual(await chosen(), []);
	await field.press('ArrowDown');
	await field.press('ArrowDown');
	await field.press('Enter');
	assert.deepEqual(await chosen(), ['0']);
	await field.click();
	await accessible('.sow-choice-picker', front);
	await list.getByRole('option', { name: 'Acacia & Pine' }).click();
	assert.deepEqual(await chosen(), ['0', 'Acacia & Pine']);
	await selection.getByRole('button', { name: 'Remove 0' }).click();
	assert.deepEqual(await chosen(), ['Acacia & Pine']);
	await selection.evaluate((form) => form.reset());
	assert.deepEqual(await chosen(), []);
	assert.equal(await selection.locator('.sow-choice-values button').count(), 0);
	assert.equal(await field.evaluate((input) => input.checkValidity()), false);
	await field.fill('pine');
	await field.press('Enter');
	await field.fill('0');
	await field.press('Enter');
	// Submission uses the native select order, including a valid zero value.
	assert.deepEqual(await chosen(), ['0', 'Acacia & Pine']);
	await selection.locator('.sow-submit').click();
	await selection.locator('.sow-form-errors').waitFor();
	assert.match(await selection.locator('.sow-form-errors').textContent(), /Select a service/);
	assert.equal(await forms.locator('.sow-form-errors').count(), 1);
	await selection.getByRole('button', { name: 'Remove 0' }).waitFor();
	assert.deepEqual(await chosen(), ['0', 'Acacia & Pine']);
	assert.equal(await selection.locator('.sow-choice-values button').count(), 2);
	// The original named field remains available when enhancement does not load.
	const unavailable = '**/assets/contact-select.js*';
	await front.route(unavailable, (route) => route.fulfill({ status: 204 }));
	try {
		await front.goto(fixtures.posts['contact-options'].url);
		assert.equal(await choices.isVisible(), true);
		assert.equal(await field.count(), 0);
		assert.equal(await choices.evaluate((node) => node.required), true);
		await choices.selectOption(['Rock pool', 'Cove']);
		assert.deepEqual(await chosen(), ['Rock pool', 'Cove']);
	} finally {
		await front.unroute(unavailable);
	}
	await front.setViewportSize({ width: 1480, height: 1020 });
	console.log(
		'Verified linked consent, searchable choices, restored answers, contact styles, theme hover and the 780px boundary.',
	);
}
async function typography() {
	wp('eval-file', file, 'responsive', session);
	const post = fixtures.posts.typography;
	const front = await context.newPage();
	const properties = async (selector, props) =>
		front
			.locator(selector)
			.first()
			.evaluate((node, names) => {
				const style = getComputedStyle(node);
				return names.map((name) => style[name]);
			}, props);
	const layout = async (width, columns, narrow) => {
		await front.setViewportSize({ width, height: 940 });
		const actual = await front.evaluate(() => {
			const css = (selector) => getComputedStyle(document.querySelector(selector));
			const reviews = Array.from(
				document.querySelectorAll('.sow-testimonials > .sow-testimonial-wrapper'),
				(node) => node.getBoundingClientRect().top,
			);
			const texts = Array.from(
				document.querySelectorAll('.sow-testimonial-text'),
				(el) => el.clientHeight,
			);
			const features = Array.from(
				document.querySelectorAll('.sow-features-feature'),
				(el) => el.offsetTop,
			);
			return {
				headline: css('.sow-headline').textAlign,
				secondary: css('.sow-sub-headline').textAlign,
				decoration: css('.decoration').textAlign,
				author: css('.sow-author-box').textAlign,
				reviewColumns: reviews.filter((top) => top === reviews[0]).length,
				reviewFlow: css('.sow-testimonial').flexDirection,
				equalRows: texts[0] === texts[1],
				featureColumns: features.filter((top) => top === features[0]).length,
				avatar: css('.sow-testimonial-user img').height,
				avatarWidth: parseFloat(css('.sow-testimonial-user img').width),
				profileWidth: parseFloat(css('.sow-testimonial-user .sow-text').width),
				classic: Boolean(document.querySelector('.sow-testimonials-classic')),
			};
		});
		assert.equal(actual.headline, narrow ? 'right' : 'left', 'Headline at ' + width);
		assert.equal(actual.secondary, narrow ? 'center' : 'right');
		assert.equal(actual.decoration, narrow ? 'right' : 'left');
		assert.equal(actual.author, narrow ? 'center' : 'right');
		assert.equal(actual.reviewColumns, columns, 'Review columns at ' + width);
		assert.equal(actual.reviewFlow, columns === 1 ? 'column' : 'row');
		if (columns > 1) assert(actual.equalRows);
		assert.equal(actual.featureColumns, narrow ? 1 : 3, 'Feature columns at ' + width);
		const expected = { 1: 33, 2: 45, 3: 54 }[columns];
		assert.equal(actual.avatar, expected + 'px');
		// Classic portrait frames keep their height and fit a narrow byline.
		const available = actual.classic ? Math.min(expected, actual.profileWidth) : expected;
		assert(Math.abs(actual.avatarWidth - available) < 1, 'Portrait width at ' + width);
	};
	try {
		await front.goto(post.url);
		await layout(1370, 3, false);
		assert.deepEqual(await properties('.sow-headline', ['lineHeight', 'marginBottom']), [
			'42px',
			'12px',
		]);
		assert.deepEqual(await properties('.decoration', ['marginTop', 'marginBottom']), [
			'11px',
			'11px',
		]);
		assert.deepEqual(await properties('.sow-author-box-title-wrapper', ['marginBottom']), [
			'17px',
		]);
		assert.deepEqual(await properties('.sow-author-box-title a', ['color']), [
			'rgb(18, 67, 103)',
		]);
		// Exercise the upgraded selector even when this test installation
		// was created in Modern mode. The heading rule arrives after ours.
		const linked = await front.evaluate(() => {
			const original = document.querySelector('.sow-author-box');
			const scope = document.createElement('section');
			scope.className = 'sowb-heading-test';
			const rule = document.createElement('style');
			rule.textContent = '.sowb-heading-test :is(h1,h2,h3,h4,h5,h6) a {color:#321654}';
			const author = original.cloneNode(true);
			author.classList.add('sow-author-classic');
			author.style.setProperty('--sow-name-color', '#365ab6');
			scope.append(rule, author);
			original.after(scope);
			const link = author.querySelector('.sow-author-box-title a');
			const colors = [getComputedStyle(link).color];
			author.style.removeProperty('--sow-name-color');
			colors.push(getComputedStyle(link).color);
			scope.remove();
			return colors;
		});
		assert.deepEqual(linked, ['rgb(54, 90, 182)', 'rgb(50, 22, 84)']);
		assert.deepEqual(await properties('.sow-author-box-author-all', ['color', 'margin']), [
			'rgb(168, 67, 35)',
			'7px 0px 18px',
		]);
		assert.deepEqual(await properties('.sow-author-box-avatar img', ['borderRadius']), [
			'16px',
		]);
		assert.deepEqual(await properties('.sow-icon-container .sow-icon-image', ['width']), [
			'32px',
		]);
		await front.locator('.sow-author-box-title a').first().hover();
		assert.deepEqual(await properties('.sow-author-box-title a', ['color']), [
			'rgb(17, 153, 68)',
		]);
		await layout(781, 3, false);
		await layout(780, 2, false);
		await layout(636, 2, false);
		await layout(635, 2, true);
		await layout(461, 2, true);
		await layout(460, 1, true);
		await layout(390, 1, true);

		await load(post, 4);
		await expand('headline');
		const bar = page.locator('.sowb-workbar');
		const heading = page.locator('.sowb-canvas .sow-headline');
		await heading.waitFor();
		await bar.getByRole('button', { name: 'Phone' }).click();
		await page.waitForFunction(
			() =>
				getComputedStyle(document.querySelector('.sowb-canvas .sow-headline')).textAlign ===
				'right',
		);
		await bar.getByRole('button', { name: 'Desktop' }).click();
		await page.waitForFunction(
			() =>
				getComputedStyle(document.querySelector('.sowb-canvas .sow-headline')).textAlign ===
				'left',
		);
		const group = await openGroup(side, /^Headline$/);
		await field(group, 'text').locator('input,textarea').first().fill('Hillside trails');
		await close();
		await save();
		await load(post, 4);
		const title = (await value('headline')).headline;
		assert.equal(title.text, 'Hillside trails');
		assert.match(String(title.line_height), /^42(px)?$/);
		await front.reload();
		await layout(750, 2, false);
		assert.deepEqual(await properties('.sow-headline', ['lineHeight']), ['42px']);
		console.log(
			'Verified responsive headings, authors, features and testimonials across saved breakpoints and preview sizes.',
		);
	} finally {
		await front.close();
		await page.goto('/wp-admin/plugins.php?page=so-widgets-plugins');
	}
}
async function compareBlogAppearance(preview, mode) {
	await preview.goto(fixtures.posts.layouts.url);
	const sample = preview.locator('.sow-blog-layout-standard article').first();
	const measurements = await sample.evaluate(async (card) => {
		const image = card.querySelector('.sow-entry-thumbnail img');
		image.loading = 'eager';
		await image.decode();
		const rect = image.getBoundingClientRect();
		const outer = card.getBoundingClientRect();
		const wrapper = card.querySelector('.sow-blog-content-wrapper');
		return {
			natural: image.naturalWidth,
			width: rect.width,
			slot: image.closest('.sow-entry-thumbnail').getBoundingClientRect().width,
			center: Math.abs(rect.x + rect.width / 2 - outer.x - outer.width / 2),
			border: getComputedStyle(wrapper).borderTopWidth,
			padding: getComputedStyle(wrapper).paddingTop,
			classic: !!document.querySelector('[id^=sowb-front-classic-blog-]'),
		};
	});
	assert.equal(measurements.classic, mode === 'legacy');
	assert.equal(measurements.padding, '25px');
	if (mode === 'legacy') {
		assert.equal(measurements.width, measurements.natural);
		assert(measurements.center < 1);
		assert.equal(measurements.border, '1px');
	} else {
		assert(measurements.width > measurements.natural);
		assert(Math.abs(measurements.width - measurements.slot) < 1);
	}
}

async function preferences() {
	const before = JSON.parse(wp('eval-file', file, 'settings', session));
	try {
		await page.goto('/wp-admin/plugins.php?page=so-widgets-plugins');
		await widgetCatalogue(page, accessible);
		const form = page.locator('.sowb-admin form');
		const installer = form.locator('input.installer_status[type=checkbox]');
		assert.equal(await installer.count(), before.visible ? 1 : 0);
		const cssChoice = form.locator('select[name=siteorigin_css_mode]');
		assert.equal(await cssChoice.count(), before.css_control ? 1 : 0);
		if (before.css_control) {
			assert.equal(await cssChoice.inputValue(), before.css_choice);
			const preview = await context.newPage();
			preview.on('pageerror', (error) => failures.push(error.message.slice(0, 140)));
			try {
				for (const mode of ['legacy', 'modern', before.css_choice]) {
					await cssChoice.selectOption(mode);
					await form.locator('.sowb-admin-actions input[type=submit]').click();
					await page.waitForURL(/saved=1/);
					await page.reload();
					assert.equal(await cssChoice.inputValue(), mode);
					if (mode === 'auto') continue;
					await preview.goto(fixtures.posts.upgrade.url);
					const sample = preview.locator('.so-widget-sow-button').first();
					assert.equal(
						await sample.evaluate((el) => el.classList.contains('sowb-legacy')),
						mode === 'legacy',
					);
					await compareBlogAppearance(preview, mode);
					await compareAppearance(preview, fixtures.posts.appearance.url, mode);
				}
			} finally {
				await preview.close();
			}
			console.log(
				'Switched site styles, confirmed the public result and restored the original choice.',
			);
		}
		await fontSettings(form, before.fonts);
		await typography();
		if (!before.visible) return;
		assert.equal(await installer.isChecked(), before.enabled);
		assert(await installer.getAttribute('data-nonce'));
		const buttons = form.locator('input[name="active[]"][value=button]');
		const unaffected = form.locator('input[name="active[]"][value=image]');
		const original = await unaffected.isChecked();
		await form.locator('input[type=search]').fill('Button');
		await form.locator('[data-enable="0"]').click();
		assert.equal(await buttons.isChecked(), false);
		assert.equal(await installer.isChecked(), before.enabled);
		await form.locator('[data-enable="1"]').click();
		assert.equal(await buttons.isChecked(), true);
		assert.equal(await installer.isChecked(), before.enabled);
		for (const enabled of [!before.enabled, before.enabled]) {
			await installer.setChecked(enabled);
			await form.locator('.sowb-admin-actions input[type=submit]').click();
			await page.waitForURL(/saved=1/);
			await page.reload();
			assert.equal(await installer.isChecked(), enabled);
			assert.equal(await buttons.isChecked(), true);
		}
		assert.equal(await unaffected.isChecked(), original);
		console.log('Verified installer visibility, filtered bulk actions and saved preferences.');
	} finally {
		wp('eval-file', file, 'restore', session);
	}
}
async function editImageDimensions() {
	const post = fixtures.posts.appearance;
	await load(post, fixtures.appearance_count);
	assert.deepEqual((await value('image')).size, [640, 420]);
	await expand('image');
	const image = field(side, 'size');
	assert.equal(await image.getByLabel('Width').inputValue(), '640');
	await image.getByLabel('Width').fill('75');
	assert.equal(await image.getByLabel('Height').inputValue(), '420');
	await image.getByLabel('Height').fill('40');
	await close();
	assert.equal((await value('image')).size, 'custom_size');
	await expand('image-grid');
	const display = await openGroup(side, /^Settings$/);
	const size = field(display, 'attachment_size');
	await size.locator('select').selectOption('custom_size');
	await size.getByLabel('Width').fill('58');
	await size.getByLabel('Height').fill('52');
	assert.equal(await field(display, 'max_width').count(), 0);
	await close();
	await save();
	await load(post, fixtures.appearance_count);
	const saved = await value('image');
	assert.equal(saved.size, 'custom_size');
	assert.deepEqual([Number(saved.size_width), Number(saved.size_height)], [75, 40]);
	const grid = (await value('image-grid')).display;
	assert.equal(grid.attachment_size, 'custom_size');
	assert.deepEqual(
		[Number(grid.attachment_size_width), Number(grid.attachment_size_height)],
		[58, 52],
	);
	console.log(
		'Reopened imported custom dimensions and changed the Image and Image Grid controls independently.',
	);
}

async function historyInsideDialog(input) {
	const order = () =>
		page.evaluate(() =>
			wp.data
				.select('core/block-editor')
				.getBlocks()
				.map((item) => item.clientId),
		);
	const original = await order();
	const label = await input.inputValue();
	const stable = async (expected) => {
		assert.deepEqual(
			await order(),
			original,
			'An editing shortcut must not add or remove a Gutenberg block.',
		);
		assert.equal(await input.inputValue(), expected);
	};
	await input.evaluate((node) => {
		node.focus();
		node.setSelectionRange(node.value.length, node.value.length);
	});
	await input.press('x');
	await stable(label + 'x');
	if (await modalCommand(page, input))
		console.log('Command palette stayed closed in the active widget dialog.');
	for (const [key, expected] of [
		['ControlOrMeta+z', label],
		['ControlOrMeta+Shift+z', label + 'x'],
		['ControlOrMeta+z', label],
	]) {
		await page.keyboard.press(key);
		await stable(expected);
	}
}

async function measurementEdit() {
	await expand('button');
	await openGroup(side, /Design and Layout/);
	const size = field(side, 'font_size');
	const number = size.locator('input');
	const unit = size.locator('select');
	assert.equal(await unit.inputValue(), 'em');
	await number.fill('1.25');
	assert.equal(await unit.inputValue(), 'em');
	assert.equal((await value('button')).design.font_size, '1.25em');
	await unit.selectOption('rem');
	await number.fill('');
	await number.pressSequentially('1.75');
	await close();
	assert.equal((await value('button')).design.font_size, '1.75rem');
	await save();
	await load(fixtures.posts.single, 1);
	await expand('button');
	await openGroup(side, /Design and Layout/);
	assert.equal(await number.inputValue(), '1.75rem');
	assert.equal(await unit.inputValue(), 'rem');
	await number.fill('');
	const width = field(side, 'width');
	await width.locator('input').fill('');
	await width.locator('select').selectOption('%');
	await width.locator('input').fill('0');
	await close();
	const changed = await value('button');
	assert.equal(changed.design.width, '0%');
	assert.equal(changed.design.font_size, '');
	assert.equal(changed.url, '/walk/');
}

async function reorderedAccounts() {
	const slug = 'social-media-buttons';
	await load(fixtures.posts.accounts, 1);
	await expand(slug);
	const rows = side.locator('.sowb-repeater').first().locator(':scope > .sowb-item');
	assert.equal(await rows.count(), 3);
	await rows
		.nth(1)
		.getByRole('button', { name: /^Remove / })
		.click();
	await rows
		.nth(1)
		.getByRole('button', { name: /^Move .* up$/ })
		.click();
	for (const [index, color] of ['#111177', '#446644'].entries()) {
		const row = rows.nth(index);
		await row.locator('.sowb-item-title').click();
		await field(row, 'icon_color').locator('input[type=text]').fill(color);
	}
	await close();
	await save();
	await load(fixtures.posts.accounts, 1);
	const saved = (await value(slug)).networks;
	assert.deepEqual(
		saved.map(({ url, icon_color, provider_data }) => [url, icon_color, provider_data]),
		[
			['https://example.org/routes', '#111177', { list: '013', visible: false }],
			['https://example.org/trails', '#446644', { list: '002', visible: true }],
		],
	);
}

// Description references must be unique across repeated controls and still
// resolve in this document after React moves a row or changes an editor mode.
async function helpFor(control) {
	return control.evaluate((input) => {
		const id = input.getAttribute('aria-describedby');
		if (!id) return '';
		const help = input.ownerDocument.getElementById(id);
		return help?.textContent.trim();
	});
}
async function fieldGuidance() {
	const mount = await page.evaluateHandle(() => {
		const panel = document.createElement('div');
		panel.id = 'sowb-guidance';
		panel.style.cssText =
			'position:fixed;inset:64px 10% 10%;z-index:130000;overflow:auto;background:white';
		document.body.append(panel);
		const root = wp.element.createRoot(panel);
		const schema = {
			tracks: {
				type: 'repeater',
				label: 'Coast routes',
				description: 'Sort routes in walking order.',
				fields: {
					title: {
						type: 'text',
						label: 'Trail',
						description: 'Enter a <strong>short</strong> name.',
					},
				},
			},
			opened: { type: 'toggle', fields: {}, label: 'Open', description: 'Activate listing.' },
			width: {
				type: 'measurement',
				label: 'Width',
				description: 'Choose a length and unit.',
			},
			target: { type: 'link', label: 'Download', description: 'Choose the guide.' },
			image: { type: 'media', label: 'Photo', description: 'Pick an image.' },
			body: { type: 'textarea', label: 'Notes', description: 'Leave a note.' },
			post: {
				type: 'posts',
				label: 'Listings',
				description: 'Choose articles.',
				show_count: false,
				query_fields: {
					posts_per_page: {
						label: 'Entries per page',
						description: 'Enter a page size.',
					},
					post__in: {
						label: 'Selected entries',
						description: 'Search the available posts.',
					},
					order: { label: 'Direction', description: 'Sort by first or last.' },
				},
			},
			empty: { type: 'text', label: 'Unhinted' },
		};
		const render = (value) =>
			root.render(
				wp.element.createElement(window.SiteOriginWidgets.Fields, {
					schema,
					value,
					onChange: render,
				}),
			);
		render({ tracks: [{ title: 'Headland' }, { title: 'Estuary' }] });
		return () => {
			root.unmount();
			panel.remove();
		};
	});
	try {
		const host = page.locator('#sowb-guidance');
		const titles = host.getByRole('textbox', { name: 'Trail', exact: true });
		await host.locator('.sowb-item-title').first().click();
		await host.locator('.sowb-item-title').last().click();
		assert.equal(await titles.count(), 2);
		assert.equal(await helpFor(titles.first()), 'Enter a short name.');
		assert.equal(await helpFor(titles.last()), 'Enter a short name.');
		assert.notEqual(
			await titles.first().getAttribute('aria-describedby'),
			await titles.last().getAttribute('aria-describedby'),
		);
		await host
			.locator('.sowb-item')
			.last()
			.getByRole('button', { name: /^Move .* up$/ })
			.click();
		assert.equal(await titles.first().inputValue(), 'Estuary');
		assert.equal(await helpFor(titles.first()), 'Enter a short name.');
		assert.equal(
			await helpFor(host.getByRole('group', { name: 'Coast routes' })),
			'Sort routes in walking order.',
		);
		assert.equal(
			await helpFor(host.getByRole('checkbox', { name: 'Open' })),
			'Activate listing.',
		);
		for (const [name, description] of [
			['width', 'Choose a length and unit.'],
			['target', 'Choose the guide.'],
			['body', 'Leave a note.'],
			['image', 'Pick an image.'],
			['empty', ''],
		]) {
			assert.equal(
				await helpFor(
					host
						.locator(
							'[data-field="' +
								name +
								'"] input,[data-field="' +
								name +
								'"] textarea',
						)
						.first(),
				),
				description,
			);
		}
		const listings = host.locator('.sowb-query summary');
		assert.equal(await helpFor(listings), 'Choose articles.');
		await listings.click();
		assert.equal(
			await helpFor(host.getByRole('spinbutton', { name: 'Entries per page', exact: true })),
			'Enter a page size.',
		);
		assert.equal(
			await helpFor(host.getByRole('combobox', { name: 'Direction', exact: true })),
			'Sort by first or last.',
		);
		assert.equal(
			await helpFor(host.getByRole('combobox', { name: 'Selected entries', exact: true })),
			'Search the available posts.',
		);
	} finally {
		await mount.evaluate((destroy) => destroy());
		await mount.dispose();
	}
}

// A host may render unrelated form changes while it is still applying a
// visual editor onChange. That render must not write stale HTML back.
async function deferredVisualEdit() {
	await fieldGuidance();
	const form = await page.evaluateHandle((widgetClass) => {
		const panel = document.createElement('div');
		panel.id = 'sowb-delayed-visual';
		panel.style.cssText =
			'position:fixed;inset:64px 8% 8%;z-index:130000;overflow:auto;background:white';
		document.body.append(panel);
		const root = wp.element.createRoot(panel);
		let draft;
		const fields = window.sowbConfig.widgets[widgetClass].fields;
		const refresh = async (title, text = '<p>Inside the bay</p>', mode = 'tinymce') => {
			root.render(
				wp.element.createElement(window.SiteOriginWidgets.Fields, {
					widgetClass,
					schema: {
						...fields,
						text: { ...fields.text, description: 'Help for ' + title },
					},
					value: { title, text, text_selected_editor: mode },
					onChange: (next) => {
						draft = next;
					},
				}),
			);
			await new Promise((resolve) =>
				requestAnimationFrame(() => requestAnimationFrame(resolve)),
			);
		};
		return {
			panel,
			refresh,
			latest: () => draft,
			dispose: () => {
				root.unmount();
				panel.remove();
			},
		};
	}, fixtures.classes.editor);
	try {
		await form.evaluate((app) => app.refresh('First render'));
		const body = page
			.frameLocator('#sowb-delayed-visual .sowb-visual:not([aria-busy]) iframe')
			.locator('body');
		await body.getByText('Inside the bay').waitFor();
		const frame = page.locator('#sowb-delayed-visual .sowb-visual iframe');
		assert.equal(await helpFor(frame), 'Help for First render');
		await body.click();
		await body.press('End');
		await page.keyboard.insertText(' at sunset');
		assert.match(await form.evaluate((app) => app.latest().text), /at sunset/);
		await form.evaluate((app) => app.refresh('Updated title'));
		assert.match(
			await body.innerText(),
			/at sunset/,
			'A pending user edit stays in the same iframe.',
		);
		const snapshot = await form.evaluate((app) =>
			window.sowbForms.getWidgetFormSnapshot(app.panel),
		);
		assert.match(snapshot.text, /at sunset/);
		assert.equal(snapshot.title, 'Updated title');
		await form.evaluate((app) => app.refresh('Accepted', '<p>Outside the bay</p>'));
		await body.getByText('Outside the bay').waitFor();
		assert.equal(await helpFor(frame), 'Help for Accepted');
		assert.doesNotMatch(await body.innerText(), /at sunset/);
		await form.evaluate((app) => app.refresh('Source', '<p>Outside the bay</p>', 'html'));
		assert.equal(
			await helpFor(page.locator('#sowb-delayed-visual [data-field="text"] textarea')),
			'Help for Source',
		);
	} finally {
		await form.evaluate((app) => app.dispose());
		await form.dispose();
	}
}

async function editorShortcuts() {
	await load(fixtures.posts.single, 1);
	await linkedPreview();
	await canvasSelection(page);
	await extensionVariables();
	await extensionLinkField();
	await expand('button');
	await historyInsideDialog(field(side, 'text').locator('input'));
	assert.equal((await value('button')).text, 'Trail guide 1');
	await openGroup(side, /^Icon$/);
	await side.getByRole('button', { name: /^(Choose|Replace) icon$/ }).click();
	const modal = page.locator('.sowb-icon-modal');
	const search = modal.getByRole('searchbox', { name: 'Search icons' });
	await historyInsideDialog(search);
	const family = modal.getByRole('combobox', { name: 'Icon family' });
	await family.selectOption('materialicons');
	await search.fill('anchor');
	await modal.getByRole('combobox', { name: 'Icon style' }).selectOption('sowm-outlined');
	await modal.getByRole('button', { name: 'Anchor · Outlined', exact: true }).waitFor();
	await family.selectOption('fontawesome');
	await modal.getByRole('button', { name: 'Anchor · Solid', exact: true }).waitFor();
	await search.focus();
	await page.keyboard.press('Escape');
	await modal.waitFor({ state: 'hidden' });
	await close();
	assert.equal((await value('button')).text, 'Trail guide 1');
	await measurementEdit();
	await reorderedAccounts();
	await deferredVisualEdit();
	assert.deepEqual(failures, [], 'Editor shortcut checks completed without browser errors.');
	console.log(
		'Linked preview, dialog history, unit edits, link search and extension data passed in ' +
			engine +
			'.',
	);
}

async function unavailablePanelSource() {
	const state = await page.evaluate(async (widgetClass) => {
		const host = document.createElement('div');
		document.body.append(host);
		const root = wp.element.createRoot(host);
		const value = {
			content_type: 'layout',
			content_layout: { widgets: [{ text: 'Hidden layout' }] },
			content_text: 'Previous notes',
		};
		let writes = 0;
		try {
			const capture = () => {
				writes++;
			};
			const form = wp.element.createElement(window.SiteOriginWidgets.Fields, {
				widgetClass,
				value,
				onChange: capture,
				schema: { content_text: { type: 'tinymce', label: 'Notes' } },
			});
			root.render(form);
			for (let i = 0; i < 30 && !host.querySelector('[role="status"]'); i++)
				await new Promise((resolve) => requestAnimationFrame(resolve));
			return {
				text: host.textContent,
				visible: !!host.querySelector('textarea,iframe,input'),
				writes,
			};
		} finally {
			root.unmount();
			host.remove();
		}
	}, fixtures.classes.accordion);
	assert.match(state.text, /This item uses a saved layout/);
	assert.doesNotMatch(state.text, /Previous notes|Hidden layout/);
	assert.equal(state.visible, false);
	assert.equal(state.writes, 0);
}

async function extensionLinkField() {
	await unavailablePanelSource();
	const selected = fixtures.posts.conversion;
	await page.evaluate((html) => {
		const host = document.createElement('section');
		host.id = 'sowb-link-check';
		host.style.cssText =
			'position:fixed;inset:80px 10% 10%;padding:20px;z-index:130000;background:white;overflow:auto';
		const native = document.createElement('div');
		native.className = 'sowb-native';
		const php = document.createElement('div');
		php.className = 'sowb-server';
		php.innerHTML = html;
		host.append(native, php);
		document.body.append(host);
		const root = wp.element.createRoot(native);
		const field = {
			type: 'link',
			label: 'Page',
			readonly: true,
			single: true,
			post_types: ['page'],
			published_only: true,
		};
		const schema = { page: field };
		function Test() {
			const [value, setValue] = wp.element.useState({ page: '/saved-page/' });
			return wp.element.createElement(window.SiteOriginWidgets.Fields, {
				value,
				schema,
				onChange: setValue,
			});
		}
		root.render(wp.element.createElement(Test));
		host.dispose = () => {
			root.unmount();
			host.remove();
		};
		php.dataset.changes = '0';
		php.querySelector('.sowb-value').addEventListener('change', () => {
			php.dataset.changes = String(Number(php.dataset.changes) + 1);
		});
	}, fixtures.link);
	const check = page.locator('#sowb-link-check');
	try {
		for (const name of ['.sowb-server', '.sowb-native']) {
			const form = check.locator(name);
			const target = form.locator('input[readonly]');
			await form.locator('summary').waitFor();
			if (name === '.sowb-server') {
				await form.getByText('SiteOrigin browser test blank', { exact: true }).waitFor();
				assert.equal(await target.inputValue(), String(fixtures.posts.blank.id));
			} else assert.equal(await target.inputValue(), '/saved-page/');
			await form.locator('summary').click();
			const request = page.waitForRequest(
				(req) => req.url().includes('links') && req.url().includes('conversion'),
			);
			await form
				.getByRole('searchbox', { name: 'Page title' })
				.fill('SiteOrigin browser test conversion');
			const params = new URL((await request).url()).searchParams;
			assert.equal(params.get('publishedOnly'), 'true');
			assert.equal(params.get('postTypes'), 'page');
			await form
				.getByRole('button', { name: 'SiteOrigin browser test conversion', exact: true })
				.first()
				.click();
			assert.equal(await target.inputValue(), 'post: ' + selected.id);
			assert.equal(
				await form
					.locator('summary')
					.evaluate((node) => node === node.ownerDocument.activeElement),
				true,
			);
			await form.getByRole('button', { name: 'Remove', exact: true }).click();
			assert.equal(await target.inputValue(), '');
		}
		assert.equal(await check.locator('.sowb-server').getAttribute('data-changes'), '2');
	} finally {
		await check.evaluate((node) => node.dispose());
	}
}

async function extensionVariables() {
	let loads = 0;
	const count = (request) => {
		if (
			request.url().includes('admin-ajax.php') &&
			new URLSearchParams(request.postData() || '').get('action') ===
				'sow_get_javascript_variables'
		)
			++loads;
	};
	page.on('request', count);
	try {
		const observed = await page.evaluate(async () => {
			const name = 'SiteOrigin_Widget_SocialMediaButtons_Widget';
			const api = window.sowbForms;
			const read = (key) =>
				new Promise((resolve) => api.fetchWidgetVariable(key, name, resolve));
			const alreadyLoaded = !!window.sowVars?.[name];
			const [networks, missing] = await Promise.all([read('networks'), read('unavailable')]);
			let reused = false;
			api.fetchWidgetVariable('networks', name, (value) => {
				reused = !!value && value === networks;
			});
			const form = document.createElement('section');
			document.body.append(form);
			try {
				let dismissed = false;
				api.displayNotice(form, 'Island', 'Walking route', [
					{
						label: 'Dismiss',
						callback: (notice) => {
							(notice[0] || notice).remove();
							dismissed = true;
						},
					},
				]);
				const button = form.querySelector('button');
				const notice = button?.closest('[role="status"]')?.textContent;
				button?.click();
				return {
					alreadyLoaded,
					networks: !!networks?.facebook,
					missing: missing === undefined,
					reused,
					dismissed: dismissed && !form.firstChild,
					notice,
				};
			} finally {
				form.remove();
			}
		});
		assert.equal(loads, observed.alreadyLoaded ? 0 : 1);
		assert.equal(observed.networks, true);
		assert.equal(observed.missing, true);
		assert.equal(observed.reused, true);
		assert.equal(observed.dismissed, true);
		assert.equal(observed.notice, 'IslandDismissWalking route');
	} finally {
		page.off('request', count);
	}
}

async function reviewShortcodes() {
	const id = fixtures.posts['bakery-review'].id;
	const after = String(id - 1);
	const scan = JSON.parse(
		wp(
			'siteorigin-widgets',
			'copies',
			'--shortcodes',
			'--format=json',
			'--after=' + after,
			'--limit=1',
		),
	);
	assert.deepEqual(scan, { items: [id], next_after: id });
	const link = page.getByRole('link', { name: 'Review WPBakery shortcodes' });
	const address = new URL(await link.getAttribute('href'));
	address.searchParams.set('after', after);
	await page.goto(address.href);
	const summary = page.locator('#sowb-shortcode-review');
	await summary.waitFor();
	const entry = summary.getByRole('link', { name: 'Document #' + id, exact: true });
	assert.equal(new URL(await entry.getAttribute('href')).searchParams.get('post'), String(id));
	assert.doesNotMatch(await summary.innerHTML(), /sowb-synthetic-review|so_widget_data|<form/);
	await accessible('#sowb-shortcode-review');
	assert.match(wp('post', 'get', String(id), '--field=post_content'), /sowb-synthetic-review/);
	console.log('Reviewed WPBakery references without printing parameters or modifying the draft.');
}

async function reviewCopies() {
	const copies = fixtures.posts.copies;
	const copyTarget = String(copies.id);
	const copySource = () => wp('post', 'get', copyTarget, '--field=post_content');
	const historical = copySource();
	assert.doesNotMatch(historical, /sowFallbackHash/);
	const review = JSON.parse(
		wp(
			'siteorigin-widgets',
			'copies',
			'--after=' + (copies.id - 1),
			'--limit=1',
			'--format=json',
		),
	);
	assert.equal(review.items.length, 1);
	assert.equal(Number(review.items[0].target), Number(copies.id));
	assert.equal(review.items[0].protected, 1);
	assert.equal(review.items[0].changed, 2);
	assert.equal(review.items[0].applied, false);
	const tool = '/wp-admin/tools.php?page=sowb-copies&post_id=' + copyTarget;
	await page.goto(tool);
	await reviewShortcodes();
	await page.goto(tool);
	const reviewTable = page.getByRole('table', { name: 'Review missing copies' });
	await reviewTable.waitFor();
	await accessible('table[aria-labelledby="sowb-copies-title"]');
	assert.deepEqual(
		(await reviewTable.locator('tbody td').allTextContents()).slice(0, 4).map((v) => v.trim()),
		['2', '0', '1', '0'],
	);
	assert.equal(
		await reviewTable.locator('input[name="check"]').inputValue(),
		review.items[0].check,
	);
	assert.equal(copySource(), historical);
	await reviewTable.getByRole('button', { name: /^Prepare saved copies/ }).click();
	await page.waitForURL(/completed=2/);
	assert.match(
		await page.locator('.wrap .notice-success').first().innerText(),
		/Updated 2 widget blocks/,
	);
	const withCopies = copySource();
	assert.equal(withCopies.match(/sowFallbackHash/g)?.length, 2);
	assert.equal(withCopies.match(/Protected shore/g)?.length, 1);
	await page.getByRole('link', { name: 'Review snapshots', exact: true }).click();
	await restoreCopies(copySource, historical);
	const prepared = JSON.parse(
		wp(
			'siteorigin-widgets',
			'copies',
			copyTarget,
			'--format=json',
			'--apply',
			'--check=' + review.items[0].check,
		),
	);
	assert.equal(prepared[0].applied, true);
	assert.equal(copySource(), withCopies);
	console.log(
		'Reviewed, prepared and reversed a pair of historical widget blocks with a protected sibling.',
	);
	return { copyTarget, copySource, historical };
}
function undoCopies({ copyTarget, copySource, historical }) {
	const originals = JSON.parse(
		wp('siteorigin-widgets', 'copies', copyTarget, '--restore', '--apply', '--format=json'),
	);
	assert.equal(originals[0].applied, true);
	assert.equal(copySource(), historical);
}
async function galleryEditor() {
	const state = await load(fixtures.posts['gallery-copy'], 1);
	assert.equal(state.portable, 1);
	// Wait for the real preview before deactivating its REST provider.
	await page.waitForFunction(() => {
		const canvas =
			document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
		return canvas.querySelector(
			'.sowb-screen[aria-busy="false"] .sowb-result .trail-copy table.times',
		);
	});
	const original = await page.evaluate(
		() => wp.data.select('core/block-editor').getBlocks()[0].attributes.widgetData.text,
	);
	assert.match(original, /\[gallery link="file" ids="\d+,\d+"\]/);
	assert.match(original, /\[caption id="attachment_\d+"/);
	assert.match(
		original,
		/<table class="times"><tr><td>Noon<\/td><\/tr><\/table><ul><li>East<li>West<\/ul>/,
	);
}
async function galleryPage(visitor) {
	await visitor.goto(fixtures.posts['gallery-copy'].url);
	const scope = visitor.locator('.trail-copy');
	assert.equal(await scope.locator('img').count(), 2);
	assert.equal(await scope.locator('[src*="sheltered"],[alt*="sheltered"]').count(), 0);
	assert.equal(await scope.locator('a[href="/turn/"] img[alt="Route symbol"]').count(), 1);
	assert.equal(await scope.locator('a img[alt="Turn at the blue marker"]').count(), 1);
	assert.match(await scope.innerText(), /Blue route/);
	assert.doesNotMatch(await scope.innerText(), /\[(?:gallery|caption)/);
	assert.equal(await scope.locator('table.times > tbody > tr > td').innerText(), 'Noon');
	assert.deepEqual(await scope.locator('ul > li').allTextContents(), ['East', 'West']);
	console.log(
		'Opened a valid Editor gallery with a table and list, retaining only public images after deactivation.',
	);
}
async function run() {
	if (process.env.SOWB_TEST_CATALOGUE === '1') {
		wp('eval-file', file, 'settings', session);
		await login();
		await page.goto('/wp-admin/plugins.php?page=so-widgets-plugins');
		return widgetCatalogue(page, accessible);
	}
	if (process.env.SOWB_TEST_VIDEO_FORMAT === '1') {
		await login();
		return videoArticle({ wp, session, page, load, save });
	}
	if (process.env.SOWB_TEST_RESIZE === '1') {
		wp('eval-file', file, 'settings', session);
		fixtures = JSON.parse(wp('eval-file', file, 'seed', session));
		for (const mode of ['legacy', 'modern']) {
			wp('option', 'update', 'siteorigin_css_mode', mode);
			await compareResize(page, fixtures.posts.appearance.url, mode);
		}
		console.log('Verified Classic and Modern breakpoints, slide heights and image geometry.');
		return;
	}
	await summaryRest(url, (action) => wp('eval-file', file, action, session));
	fixtures = JSON.parse(wp('eval-file', file, 'seed', session));
	if (process.env.SOWB_TEST_CONTRIBUTOR === '1') return contributor();
	await login();
	if (process.env.SOWB_TEST_GALLERY === '1') {
		await galleryEditor();
		if (process.env.SOWB_TEST_TOGGLE !== '1') return;
		await page.goto('about:blank');
		wp('plugin', 'deactivate', 'so-widgets-bundle');
		try {
			const visitor = await browser.newPage();
			await visitor.route('**/*', (route) =>
				new URL(route.request().url()).origin === url.origin
					? route.continue()
					: route.fulfill({ status: 204 }),
			);
			await galleryPage(visitor);
			await visitor.close();
		} finally {
			wp('plugin', 'activate', 'so-widgets-bundle');
		}
		return galleryEditor();
	}
	if (process.env.SOWB_TEST_TYPOGRAPHY === '1') {
		wp('eval-file', file, 'settings', session);
		return typography();
	}
	if (process.env.SOWB_TEST_CHOICES === '1') {
		await load(fixtures.posts.single, 1);
		await searchableFields(page);
		return mediaSelection(page, fixtures.media);
	}
	if (process.env.SOWB_TEST_COPIES === '1') {
		undoCopies(await reviewCopies());
		return;
	}
	if (process.env.SOWB_TEST_DISCLOSURE === '1') {
		await page.goto(fixtures.posts.controls.url);
		return disclosureChecks(page);
	}
	if (process.env.SOWB_TEST_DETACH === '1') {
		await load(fixtures.posts.single, 1);
		await detachWidgets(page, fixtures.posts.single, load, save);
		assert.deepEqual(failures, []);
		return;
	}
	if (process.env.SOWB_TEST_PRESS === '1') {
		await canvasPress(page, fixtures.posts.single, load, save, close);
		assert.deepEqual(failures, []);
		console.log(
			'The first narrow canvas tap and mouse click opened the widget in ' + engine + '.',
		);
		return;
	}
	if (process.env.SOWB_TEST_CANVAS === '1') {
		await load(fixtures.posts.single, 1);
		await linkedPreview();
		await canvasSelection(page);
		assert.deepEqual(failures, []);
		console.log(
			'Verified linked preview, clipboard, keyboard and multi-selection in ' + engine + '.',
		);
		return;
	}
	if (process.env.SOWB_TEST_RICH_TOOLS === '1') {
		await load(fixtures.posts.single, 1);
		return richTools(page, wp);
	}
	if (process.env.SOWB_TEST_SHORTCUTS === '1') return editorShortcuts();
	if (process.env.SOWB_TEST_STOCK === '1') {
		await load(fixtures.posts.single, 1);
		return stockSearch(page, outages);
	}
	if (process.env.SOWB_TEST_ACTIONS === '1') {
		await load(fixtures.posts.single, 1);
		return clickActions(page);
	}
	await previewRequests();
	await canvasSelection(page);
	await measurementEdit();
	await reorderedAccounts();
	await deferredVisualEdit();
	await slideSizing();
	if (process.env.SOWB_TEST_TOGGLE === '1') await preferences();
	await editImageDimensions();
	const { upgrade, conversion } = fixtures.posts;
	const initial = await load(upgrade, 28);
	await extensionVariables();
	await extensionLinkField();
	await extensionDateField();
	await richTools(page, wp);
	await searchableFields(page);
	await mediaSelection(page, fixtures.media);
	await extensionQueryFields();
	await filteredQueryFields();
	await clickActions(page);
	await stockSearch(page, outages);
	assert.equal(initial.portable, 0);
	console.log('Opened 28 previously saved widgets with both block formats.');
	await bakeryParameter();
	const beforeEditor = (await value('editor')).text;
	await expand('editor');
	const rich = field(side, 'text');
	const visual = rich.frameLocator('.sowb-visual:not([aria-busy]) iframe').locator('body');
	await visual.waitFor();
	assert.equal((await value('editor')).text, beforeEditor);
	assert.equal(
		await page.evaluate(() => wp.data.select('core/editor').isEditedPostDirty()),
		false,
	);
	const whileStarting = await rich.evaluate(async (field) => {
		const host = field.closest('.sowb-form');
		const api = window.sowbForms;
		const input = field.querySelector('.sowb-visual textarea');
		const editor = window.tinymce.get(input.id);
		const original = editor.getContent;
		const ready = editor.initialized;
		const reader = window._widgetFieldFlushers.tinymce;
		let reads = 0;
		try {
			editor.initialized = false;
			editor.getContent = () => {
				++reads;
				return '';
			};
			const pending = api.getWidgetFormSnapshot(host);
			const snapshot = await pending;
			const frame = document.querySelector('iframe[name="editor-canvas"]')?.contentWindow;
			return {
				reads,
				text: snapshot.text,
				reader: typeof reader,
				shared: !frame || typeof frame.sowbForms?.getWidgetFormSnapshot === 'function',
			};
		} finally {
			editor.initialized = ready;
			editor.getContent = original;
		}
	});
	assert.deepEqual(whileStarting, {
		reads: 0,
		text: beforeEditor,
		reader: 'function',
		shared: true,
	});
	for (let cycle = 0; cycle < 3; cycle++) {
		await rich.getByRole('button', { name: 'HTML', exact: true }).click();
		assert.equal(await rich.locator('textarea').inputValue(), beforeEditor);
		await rich.getByRole('button', { name: 'Visual', exact: true }).click();
		await visual.waitFor();
		assert.equal(
			await rich.evaluate((field) => {
				const input = field.querySelector('.sowb-visual textarea');
				return Boolean(input && window.tinymce.get(input.id)?.initialized);
			}),
			true,
			'Visible editors are ready to receive input.',
		);
	}
	await visual.click();
	await visual.press('End');
	await page.keyboard.insertText(' Bring a map.');
	await close();
	assert.match((await value('editor')).text, /Bring a map\./);
	assert.equal((await value('editor')).text_selected_editor, 'tinymce');
	await expand('editor');
	await rich.getByRole('button', { name: 'HTML', exact: true }).click();
	const sourceView = rich.locator('textarea');
	assert.match(await sourceView.inputValue(), /Bring a map\./);
	const addMedia = async () => {
		await rich.getByRole('button', { name: 'Add media' }).click();
		const modal = page.locator('.media-modal').last();
		const library = modal.getByRole('tab', { name: 'Media Library' });
		if (await library.isVisible()) await library.click();
		await modal
			.locator('.attachment[data-id="' + fixtures.media + '"]')
			.first()
			.click();
		await modal.locator('.media-button-select').last().click();
		await modal.waitFor({ state: 'hidden' });
	};
	await addMedia();
	assert.match(await sourceView.inputValue(), /alt="Turn at the blue marker"/);
	await rich.getByRole('button', { name: 'Visual', exact: true }).click();
	await visual.waitFor();
	await visual.click();
	await visual.press('End');
	await addMedia();
	await page.waitForFunction(
		(id) =>
			document
				.querySelector('.sowb-workspace-modal .sowb-visual iframe')
				?.contentDocument?.body.querySelectorAll('img.wp-image-' + id).length === 2,
		fixtures.media,
	);
	await rich.getByRole('button', { name: 'HTML', exact: true }).click();
	assert.equal((await sourceView.inputValue()).match(/wp-image-/g)?.length, 2);
	await sourceView.fill(beforeEditor + '\n<p>Bring a map. [route_note]</p>');
	await close();
	assert.equal((await value('editor')).text_selected_editor, 'html');
	console.log(
		'Preserved visual editor input on immediate close and switched to exact HTML mode.',
	);
	await page.evaluate(() => {
		wp.hooks.addFilter(
			'siteorigin.widgets.fieldVisible',
			'sowb-tests/dependency',
			(visible, details) => {
				if (
					details.slug === 'button' &&
					details.field.type === 'checkbox' &&
					details.path.join('.') === 'download'
				) {
					return details.sibling('text') === 'A day on the bay';
				}
				return visible;
			},
		);
	});
	await expand('button');
	assert.equal(await field(side, 'download').count(), 0);
	await field(side, 'text').locator('input').fill('A day on the bay');
	await field(side, 'download').waitFor();
	await page.evaluate(() =>
		wp.hooks.removeFilter('siteorigin.widgets.fieldVisible', 'sowb-tests/dependency'),
	);
	await openGroup(side, /^Icon$/);
	await side.getByRole('button', { name: 'Replace icon' }).click();
	const picker = page.locator('.sowb-icon-modal');
	await picker.getByRole('searchbox', { name: 'Search icons' }).fill('anchor');
	await picker.locator('.sowb-glyphs button').first().click();
	assert.match((await value('button')).button_icon.icon_selected, /anchor/);
	await openGroup(side, /Design and Layout/);
	const background = field(side, 'button_color');
	const firstSwatch = background.locator('.sowb-palette button').first();
	await firstSwatch.click();
	assert.equal(
		(await value('button')).design.button_color,
		await firstSwatch.getAttribute('title'),
	);
	assert.equal(await firstSwatch.getAttribute('aria-pressed'), 'true');
	await background.locator('input[type="text"]').fill('#047857');
	const hover = field(side, 'hover').locator('input');
	await hover.check();
	const hoverColor = field(side, 'hover_text_color').locator('input[type="text"]');
	await hoverColor.fill('#7a3418');
	await hover.uncheck();
	assert.equal(await hoverColor.count(), 0);
	await hover.check();
	assert.equal(await hoverColor.inputValue(), '#7a3418');
	await page.locator('.sowb-workbar').getByRole('button', { name: 'Phone' }).click();
	assert.equal(await page.locator('.sowb-canvas').evaluate((el) => el.style.maxWidth), '375px');
	await accessible('.sowb-workspace-modal .sowb-side');
	await close();
	console.log('Edited button design and an icon in nested editor dialogs.');
	await expand('image');
	const size = field(side, 'size');
	await size.locator('select').selectOption('custom_size');
	await size.getByLabel('Width').fill('362');
	await size.getByLabel('Height').fill('258');
	await size.getByLabel('Enforce both dimensions').check();
	await openGroup(side, /^Image Shape$/);
	await field(side, 'enable').locator('input').check();
	await field(side, 'shape').locator('select').selectOption('hexagon');
	await accessible('.sowb-workspace-modal .sowb-side');
	await close();
	console.log('Set custom image dimensions and a non-default shape.');
	if (fixtures.motion.length) {
		assert.deepEqual(
			fixtures.motion.map((file) => file.type),
			['text/plain', 'application/json'],
		);
		await expand('lottie-player');
		const media = field(side, 'file');
		for (const attachment of fixtures.motion) {
			await media.getByRole('button', { name: 'Media Library' }).click();
			const modal = page.locator('.media-modal').last();
			const library = modal.getByRole('tab', { name: 'Media Library' });
			if (await library.isVisible()) await library.click();
			await modal
				.locator('.attachment[data-id="' + attachment.id + '"]')
				.first()
				.click();
			await modal.locator('.media-button-select').last().click();
			await modal.waitFor({ state: 'hidden' });
			assert.equal(Number((await value('lottie-player')).file), attachment.id);
		}
		await close();
		console.log(
			'Selected both generations of Lottie attachments through the WordPress media library.',
		);
	}
	await expand('accordion');
	const panels = side.locator('.sowb-item');
	assert.equal(await panels.count(), 2);
	await panels
		.first()
		.getByRole('button', { name: /^Duplicate / })
		.click();
	const copy = panels.nth(1);
	await field(copy, 'title').locator('input').fill('Sunset route');
	await copy.getByRole('button', { name: /^Move .* up$/ }).click();
	await panels.first().getByRole('button', { name: 'Remove Sunset route', exact: true }).click();
	await side.getByRole('button', { name: 'Undo removal', exact: true }).click();
	assert.equal((await value('accordion')).panels[0].title, 'Sunset route');
	await close();
	console.log('Duplicated, moved, removed and restored a repeated item.');
	await expand('anything-carousel');
	const motion = await openGroup(side, /^Settings$/);
	const responsive = await openGroup(side, /^Responsive$/);
	const desktopStrip = await openGroup(responsive, /^Desktop$/);
	const showDots = field(motion, 'dots').locator('input');
	const localDots = field(desktopStrip, 'navigation_dots').locator('input');
	assert.equal(await localDots.isChecked(), true);
	await localDots.uncheck();
	await showDots.uncheck();
	await localDots.waitFor({ state: 'hidden' });
	await showDots.check();
	assert.equal(await localDots.isChecked(), false);
	const itemCount = field(desktopStrip, 'slides_to_show').locator('input');
	assert.equal(await itemCount.getAttribute('placeholder'), '3');
	await itemCount.fill('2');
	await close();
	await expand('contact');
	const settings = await openGroup(side, /^Settings$/);
	const from = field(settings, 'from');
	const savedAddresses = (await value('contact')).settings;
	const bridgeUpdate = await from.evaluate(async (element) => {
		const root = element.closest('.sowb-form');
		const api = window.sowbForms;
		const previous = window._widgetFieldFlushers.text;
		const visits = [];
		try {
			api.registerFieldFlusher('text', async (control, options) => {
				const node = control[0];
				if (node !== element) return;
				await Promise.resolve();
				visits.push(options.operation);
				api.setWidgetFormValues(
					root,
					{ settings: { from: 'editor@example.test', to: 'Editor@example.test' } },
					true,
					true,
				);
			});
			const result = await api.getWidgetFormSnapshot(root, { operation: 'review' });
			return { visits, from: result.settings.from, to: result.settings.to };
		} finally {
			if (previous) window._widgetFieldFlushers.text = previous;
			else delete window._widgetFieldFlushers.text;
		}
	});
	assert.deepEqual(bridgeUpdate, {
		visits: ['review'],
		from: 'editor@example.test',
		to: 'Editor@example.test',
	});
	await from.getByRole('status').waitFor();
	await from.locator('input').fill(savedAddresses.from || '');
	await field(settings, 'to')
		.locator('input')
		.fill(savedAddresses.to || '');
	await from.getByRole('status').waitFor({ state: 'hidden' });
	const fields = side.locator('.sowb-repeater').first();
	await fields.getByRole('button', { name: 'Add Field' }).click();
	const last = fields.locator(':scope > .sowb-item').last();
	await field(last, 'type').locator('select').selectOption('select');
	await field(last, 'label').locator('input').fill('Places');
	await field(last, 'multiple_select').locator('input').check();
	await last.getByRole('button', { name: 'Add Option' }).click();
	await field(last, 'value').locator('input').fill('River mouth');
	assert.equal(await field(last, 'default').count(), 0);
	await field(last, 'type').locator('select').selectOption('checkboxes');
	assert.equal(await field(last, 'multiple_select').count(), 0);
	await field(last, 'default').locator('input').check();
	await field(last, 'type').locator('select').selectOption('text');
	assert.equal(await field(last, 'value').count(), 0);
	await field(last, 'type').locator('select').selectOption('select');
	const savedField = (await value('contact')).fields.at(-1);
	assert.equal(savedField.options[0].value, 'River mouth');
	assert.equal(savedField.options[0].default, true);
	assert.equal(savedField.multiple_select, true);
	const validation = await side.evaluate(async (el) => {
		const $ = window.jQuery;
		const forms = window.sowbForms;
		const events = [];
		const target = $(document);
		const dialog = (name) => {
			const event = $.Event('close_dialog_validation');
			target.triggerHandler(event, [{}, name, 'contact', { el, $el: $(el) }]);
			return event.isDefaultPrevented();
		};
		const hook = 'sow_validate_widget_data.sowbFixture';
		target.on(hook, (event, valid, form, id) => {
			const data = forms.getWidgetFormValues(form);
			events.push([valid, id, forms.getWidgetIdBase(form), data.fields.at(-1).label]);
			data.fields.at(-1).label = 'Detached value';
			event.preventDefault();
			return true;
		});
		try {
			const own = dialog('SiteOrigin_Widgets_ContactForm_Widget');
			const unrelated = dialog('WP_Widget_Text');
			const read = await forms.getWidgetFormSnapshot($(el));
			return { own, unrelated, events, saved: read.fields.at(-1).label };
		} finally {
			target.off(hook);
		}
	});
	assert.deepEqual(validation, {
		own: true,
		unrelated: false,
		events: [[true, 'sow-contact-form', 'sow-contact-form', 'Places']],
		saved: 'Places',
	});
	await close();
	await expand('blog');
	const earlierTemplate = await field(side, 'template').locator('select').inputValue();
	await field(side, 'template').locator('select').selectOption('portfolio');
	await side.getByRole('button', { name: 'Undo preset', exact: true }).click();
	assert.equal(await field(side, 'template').locator('select').inputValue(), earlierTemplate);
	await field(side, 'template').locator('select').selectOption('portfolio');
	const blogSettings = await openGroup(side, /^Settings$/);
	assert.equal(await field(blogSettings, 'content').count(), 0);
	await field(blogSettings, 'filter_categories').locator('input').check();
	const query = await openGroup(side, /Posts Query|Posts query|Post Query|^Posts$/);
	await query.getByLabel('Number of posts').fill('6');
	await query.getByLabel('Order by').selectOption('modified');
	const include = query.getByRole('combobox', { name: 'Include posts' });
	const pick = async (name, text) => {
		const input = query.getByRole('combobox', { name, exact: true });
		await input.fill(text);
		await query.getByRole('option').filter({ hasText: text }).first().click();
		await input.press('Escape');
		await input.blur();
	};
	await query.locator('input[value="page"]').check();
	await query.locator('input[value="post"]').uncheck();
	await include.fill('Trail North');
	await query.getByText('No matches', { exact: true }).waitFor();
	await query.locator('input[value="post"]').check();
	await query.locator('input[value="page"]').uncheck();
	await include.focus();
	await query.getByRole('option').filter({ hasText: 'Trail North' }).waitFor();
	await include.press('ArrowDown');
	await include.press('Enter');
	await include.press('Escape');
	await pick('Include posts', 'Trail East');
	await query.getByRole('button', { name: 'Move Trail East earlier' }).click();
	await pick('Exclude posts', 'Trail North');
	await pick('Categories and tags', fixtures.category);
	await pick('Authors', fixtures.author);
	await query.getByLabel('Match terms').selectOption('AND');
	await query.getByLabel('Date range').selectOption('specific');
	await query.getByLabel('From date').fill('2008-04-09');
	await query.getByLabel('Through date').fill('2008-04-10');
	await query.getByText('0 matching posts', { exact: true }).waitFor();
	await query.getByRole('button', { name: 'Clear dates' }).click();
	await query.getByLabel('Date range').selectOption('relative');
	await query.getByLabel('Start amount').fill('2');
	await query.getByLabel('Start unit').selectOption('weeks');
	await query.getByLabel('End amount').fill('0');
	await query.getByText('1 matching post', { exact: true }).waitFor();
	if (process.env.SOWB_TEST_QUERY_SCREEN)
		await side.screenshot({ path: process.env.SOWB_TEST_QUERY_SCREEN });
	await close();
	console.log('Edited a multiple-selection contact field and portfolio query.');
	await expand('hero');
	const frame = side.locator('.sowb-item').first();
	await frame.locator('.sowb-item-title').first().click();
	const child = frame.locator('.sowb-item').first();
	await child.locator('.sowb-item-title').first().click();
	await openGroup(child, /^Button$/);
	await field(child, 'text').locator('input').fill('Pack a picnic');
	await close();
	await save();
	const restored = await load(upgrade, 28);
	assert(restored.portable >= 23, 'Newly saved widgets retain a portable representation.');
	assert.equal((await value('button')).text, 'A day on the bay');
	await expand('editor');
	assert.equal(
		await sourceView.inputValue(),
		beforeEditor + '\n<p>Bring a map. [route_note]</p>',
	);
	assert.equal((await value('editor')).text_selected_editor, 'html');
	await close();
	assert.match((await value('button')).button_icon.icon_selected, /anchor/);
	assert.equal((await value('button')).design.button_color, '#047857');
	assert.equal(Number((await value('image')).size_width), 362);
	assert.equal(Number((await value('image')).size_height), 258);
	assert.equal((await value('image')).size_enforce, true);
	assert.equal((await value('image')).image_shape.shape, 'hexagon');
	assert.equal((await value('accordion')).panels[0].title, 'Sunset route');
	assert.equal((await value('contact')).fields.at(-1).options[0].value, 'River mouth');
	assert.equal((await value('contact')).fields.at(-1).multiple_select, true);
	assert.equal((await value('blog')).settings.columns, 3);
	assert.equal(new URLSearchParams((await value('blog')).posts).get('posts_per_page'), '6');
	const storedQuery = new URLSearchParams((await value('blog')).posts);
	assert.equal(storedQuery.get('date_type'), 'relative');
	assert.equal(storedQuery.get('date_query_relative[from][unit]'), 'weeks');
	assert.equal(storedQuery.get('date_query_relative[to][value]'), '0');
	assert.equal(storedQuery.has('date_query[after]'), false);
	assert.equal(
		storedQuery.get('post__in'),
		[fixtures.articles[1], fixtures.articles[0]].join(','),
	);
	assert.equal(storedQuery.get('post__not_in'), String(fixtures.articles[0]));
	assert.equal(storedQuery.get('tax_query_relation'), 'AND');
	assert.match(storedQuery.get('tax_query'), /^category:/);
	await expand('blog');
	const reopenedQuery = await openGroup(side, /Posts Query|Posts query|Post Query|^Posts$/);
	await reopenedQuery.getByRole('button', { name: 'Move Trail East earlier' }).waitFor();
	await reopenedQuery.getByRole('button', { name: 'Remove ' + fixtures.category }).waitFor();
	await reopenedQuery.getByText('1 matching post', { exact: true }).waitFor();
	assert.equal(await reopenedQuery.getByLabel('Start amount').inputValue(), '2');
	await close();
	await expand('recent-posts');
	const recentQuery = await openGroup(side, /Posts Query|Posts query|Post Query|^Posts$/);
	await recentQuery.getByLabel('Number of posts').waitFor();
	assert.equal(await recentQuery.getByLabel('Include posts').count(), 0);
	await close();
	await expand('anything-carousel');
	const reopenedStrip = await openGroup(await openGroup(side, /^Responsive$/), /^Desktop$/);
	assert.equal(await field(reopenedStrip, 'navigation_dots').locator('input').isChecked(), false);
	assert.equal(await field(reopenedStrip, 'slides_to_show').locator('input').inputValue(), '2');
	await close();
	console.log(
		'Saved a device-specific item count and retained dot choices across global toggles.',
	);
	await expand('post-carousel');
	const carouselQuery = await openGroup(side, /Posts Query|Posts query|Post Query|^Posts$/);
	assert.equal(await carouselQuery.getByLabel('Posts Per Load').inputValue(), '1');
	assert.equal(await carouselQuery.getByLabel('Maximum posts').inputValue(), '3');
	await close();
	console.log(
		'Reopened ordered posts, date limits and author and term selections with the current match count.',
	);
	assert.equal((await value('hero')).frames[0].buttons[0].button.text, 'Pack a picnic');
	assert.equal(previews.size, 28, 'Server previews succeeded for all 28 widget types.');
	console.log('Saved all 28 blocks and verified non-default settings after reload.');
	await load(fixtures.posts.controls, 6);
	for (const [slug, title] of [
		['accordion', 'Coastal sites'],
		['tabs', 'Trailheads'],
	]) {
		await expand(slug);
		await field(side, 'title').locator('input').fill(title);
		await close();
	}
	await save();
	await load(fixtures.posts.controls, 6);
	assert.equal((await value('accordion')).title, 'Coastal sites');
	assert.equal((await value('tabs')).title, 'Trailheads');
	assert.equal((await value('accordion')).design.heading.border_width, '3px 4px 2px 1px');
	assert.equal((await value('tabs')).design.tabs.border_hover_width, '5px 6px 7px 8px');
	const front = await context.newPage();
	const styles = () =>
		front
			.locator(':is(link,style)[id^="sowb-front"], :is(link,style)[id^="sowb-canvas"]')
			.evaluateAll((nodes) =>
				nodes.map((node) => node.id.replace(/(?:-inline)?-css$/, '')).sort(),
			);
	await front.goto(fixtures.posts.ordinary.url);
	assert.deepEqual(await styles(), [], 'Ordinary WordPress text does not enqueue widget styles.');
	await front.goto(fixtures.posts.static.url);
	assert.deepEqual(await styles(), ['sowb-front', 'sowb-front-button']);
	assert.equal(
		await front.locator('#sowb-front-js').count(),
		0,
		'No interaction script for static content.',
	);
	const guides = front.locator('.ow-button-base .sowb-button');
	assert.equal(await guides.count(), 10);
	assert.equal(await front.locator('.siteorigin-widget-tinymce').count(), 10);
	const classic = (await front.locator('.sow-button-classic').count()) > 0;
	assert.equal(
		await guides.last().evaluate((el) => getComputedStyle(el).display),
		classic ? 'inline-block' : 'inline-flex',
	);
	console.log(
		'Only base and button styles for 20 static widgets. No bundle styles for ordinary paragraphs.',
	);
	// A deterministic cross-origin player fixture receives public player
	// commands from the script, entirely inside the local browser.
	await front.route('https://www.youtube-nocookie.com/embed/ACoastalWay**', (route) =>
		route.fulfill({
			status: 200,
			contentType: 'text/html',
			body: '<!doctype html><html><body><output></output><script>window.addEventListener("message",e=>{if(e.source!==parent)return;const d=JSON.parse(e.data);if(d.event==="command")document.querySelector("output").textContent+=d.func+" "});</script></body></html>',
		}),
	);
	await front.addInitScript(() => {
		document.addEventListener('sowb:lottie', (event) => {
			const { player, play, signal } = event.detail;
			if (signal.aborted || typeof player.goToAndStop !== 'function') return;
			play(true);
			const started = !player.isPaused;
			play(false);
			if (started && player.isPaused) event.target.dataset.sowbTest = 'ready';
		});
	});
	await front.setViewportSize({ width: 390, height: 840 });
	await front.goto(fixtures.posts.blank.url);
	const picture = front.locator('.sow-image-container img');
	await picture.evaluate((img) => img.decode());
	assert.equal(await picture.getAttribute('title'), 'The trail');
	assert.equal(await picture.evaluate((el) => el.naturalWidth), 1024);
	const imageWidth = await picture.evaluate((el) => ({
		actual: el.clientWidth,
		parent: el.parentElement.clientWidth,
		limit: getComputedStyle(el).maxWidth,
		unbound: el.classList.contains('sow-unbound'),
	}));
	assert.equal(imageWidth.unbound, classic);
	// A block saved with Bound unchecked depended on the theme to constrain
	// wide images in 1.x. Vantage does so, and Ipsum leaves the natural imageWidth.
	if (classic && imageWidth.limit === 'none') assert.equal(imageWidth.actual, 1024);
	else assert(imageWidth.actual <= imageWidth.parent && imageWidth.actual <= 390);
	assert.equal(await front.locator('.so-widget-sow-image').innerText(), '');
	assert.deepEqual(
		await front
			.locator('.sow-headline, .sow-sub-headline')
			.evaluateAll((nodes) => nodes.map((el) => getComputedStyle(el).textAlign)),
		[
			classic
				? await front
						.locator('.sow-headline-container')
						.evaluate((node) => getComputedStyle(node).textAlign)
				: 'center',
			'center',
		],
	);
	assert.deepEqual(
		await front
			.locator('.sow-accordion details')
			.evaluateAll((nodes) => nodes.map((el) => el.open)),
		[true, false, true],
	);
	await front.locator('.sow-accordion summary').first().click();
	assert.equal(await front.locator('.sow-accordion-panel-content').first().isVisible(), false);
	await front.evaluate(() => {
		location.hash = 'conditions-東京';
	});
	await front.locator('.sow-accordion details:nth-of-type(2)[open]').waitFor();
	await front.evaluate(() =>
		history.replaceState(history.state, '', location.pathname + location.search),
	);
	await front.setViewportSize({ width: 1480, height: 1020 });
	console.log(
		'Checked wide images, caption visibility and blank heading and accordion settings.',
	);
	const form = front.locator('form.sow-contact-form');
	const alignment = () =>
		form
			.locator('.sow-form-field')
			.first()
			.evaluate((node) => getComputedStyle(node).flexDirection);
	assert.equal(await alignment(), 'row');
	await front.setViewportSize({ width: 730, height: 820 });
	assert.equal(await alignment(), 'column');
	const questions = form.getByLabel('متى', { exact: true });
	await questions.nth(0).fill('السبت [09]  صباحا');
	await questions.nth(1).fill('الأحد');
	// Deliberately omit the required checkbox group. No mail is delivered.
	await form.locator('.sow-submit').click();
	const summary = form.locator('.sow-form-errors');
	await summary.waitFor();
	await front.waitForFunction(() =>
		document.activeElement?.classList.contains('sow-form-errors'),
	);
	assert.match(await summary.textContent(), /Select a trail/);
	assert.equal(await questions.nth(0).inputValue(), 'السبت [09]  صباحا');
	assert.equal(await questions.nth(1).inputValue(), 'الأحد');
	assert.equal(await form.locator('input[type="checkbox"]').getAttribute('aria-invalid'), 'true');
	await front.setViewportSize({ width: 1480, height: 1020 });
	console.log(
		'Submitted two Arabic labels and checked preserved answers, validation focus and the form breakpoint.',
	);
	await contactOptions(front);
	const archiveUrl = new URL(fixtures.posts.archive.url);
	archiveUrl.searchParams.set('trail-language', 'fr');
	await front.goto(archiveUrl.toString());
	const archives = front.locator('.sow-blog-layout-standard');
	const archiveIndexes = async () =>
		archives.evaluateAll((widgets) =>
			widgets.map((host) => ({
				page: host.querySelector('.page-numbers.current')?.textContent.trim(),
				title: host.querySelector('.sow-entry-title')?.textContent.trim(),
			})),
		);
	const first = { page: '1', title: 'Trail East' };
	const second = { page: '2', title: 'Trail West' };
	assert.deepEqual(await archiveIndexes(), [first, first]);
	const archiveLinks = archives.locator('.sow-blog-pagination .next');
	const pageKeys = await archiveLinks.evaluateAll((links) =>
		links.map((link) =>
			Array.from(new URL(link.href).searchParams.keys()).filter((key) =>
				key.startsWith('sow-'),
			),
		),
	);
	assert.deepEqual(
		pageKeys.map((keys) => keys.length),
		[1, 1],
	);
	assert.notEqual(pageKeys[0][0], pageKeys[1][0]);
	// The release used a style key shared by duplicate listings. Its old URL
	// still opens both, while each new link addresses a single listing.
	const previousKey = pageKeys[0][0].match(/^sow-[a-f0-9]{12}(?=-)/)?.[0];
	assert.ok(previousKey, pageKeys[0][0]);
	const previousUrl = new URL(archiveUrl);
	previousUrl.searchParams.set(previousKey, '2');
	await front.goto(previousUrl.href);
	assert.deepEqual(await archiveIndexes(), [second, second]);
	await front.goto(archiveUrl.href);
	assert.equal(
		await archives
			.first()
			.locator('.page-numbers.current')
			.evaluate((node) => getComputedStyle(node).borderRadius),
		'12px',
	);
	await archiveLinks.nth(1).click();
	await front.waitForURL((url) => url.searchParams.get(pageKeys[1][0]) === '2');
	assert.equal(new URL(front.url()).searchParams.get('trail-language'), 'fr');
	assert.deepEqual(await archiveIndexes(), [first, second]);
	await front.waitForFunction(() => document.activeElement?.matches('[data-sow-blog-scroll]'));
	assert.equal(
		await front.locator(':focus').getAttribute('data-sow-blog-scroll'),
		pageKeys[1][0],
	);
	await archiveLinks.first().click();
	await front.waitForURL((url) => url.searchParams.get(pageKeys[0][0]) === '2');
	assert.equal(new URL(front.url()).searchParams.has(pageKeys[1][0]), false);
	assert.deepEqual(await archiveIndexes(), [second, first]);
	await archiveLinks.first().click();
	await front.waitForURL((url) => url.searchParams.get(pageKeys[0][0]) === '3');
	assert.deepEqual(await archiveIndexes(), [{ page: '3', title: 'Trail South' }, first]);
	assert.equal(await archives.first().locator('.sow-blog-pagination .next').count(), 0);
	console.log(
		'Followed independent Blog links with the same style, an offset, keyboard focus and a retained language parameter.',
	);
	const portfolio = front.locator('.sow-blog-layout-portfolio');
	const filters = portfolio.getByRole('group', { name: 'Filter posts by category' });
	await filters.waitFor();
	const cliff = filters.getByRole('button', { name: /Cliff paths/ });
	assert.equal(
		await filters.getByRole('button', { name: /Forest paths/ }).count(),
		0,
		'A category assigned only to page two stays off page one.',
	);
	await cliff.focus();
	await front.keyboard.press('Space');
	assert.equal(await cliff.getAttribute('aria-pressed'), 'true');
	// Empty thumbnail slots in Classic keep their link but occupy no height
	// until keyboard focus. A category filter removes a post via hidden.
	const displayed = () =>
		portfolio.locator('article:not([hidden]) .sow-entry-title').allTextContents();
	assert.deepEqual(await displayed(), ['Trail East']);
	assert.deepEqual(await archiveIndexes(), [{ page: '3', title: 'Trail South' }, first]);
	await filters.getByRole('button', { name: /Marsh walks/ }).click();
	assert.equal(await cliff.getAttribute('aria-pressed'), 'false');
	assert.deepEqual(await displayed(), ['Trail West']);
	// A paged view replaces an entire menu. A clone may retain its state or
	// deliberately select another term synchronously when the replacement mounts.
	const replaceMenu = async (change) => {
		await filters.evaluate((old, choose) => {
			const menu = old.cloneNode(true);
			menu.removeAttribute('data-test-ready');
			menu.addEventListener(
				'sowb:ready',
				() => {
					if (choose) {
						const other = Array.from(menu.querySelectorAll('button')).find((item) =>
							item.textContent.includes('Cliff'),
						);
						other.click();
					}
					menu.dataset.testReady = 'true';
				},
				{ once: true },
			);
			old.replaceWith(menu);
		}, change);
		await portfolio.locator('[data-test-ready="true"]').waitFor();
	};
	await replaceMenu(false);
	assert.deepEqual(await displayed(), ['Trail West']);
	await replaceMenu(true);
	assert.deepEqual(await displayed(), ['Trail East']);
	assert.equal(await cliff.getAttribute('aria-pressed'), 'true');
	await filters.getByRole('button', { name: 'All', exact: true }).click();
	assert.deepEqual(await displayed(), ['Trail North', 'Trail East', 'Trail West']);
	const gardenPage = await portfolio.locator('.sow-blog-pagination .next').getAttribute('href');
	await front.goto(gardenPage);
	await filters.getByRole('button', { name: /Forest paths/ }).waitFor();
	assert.equal(await cliff.count(), 0);
	assert.deepEqual(await displayed(), ['Trail South']);
	console.log(
		'Verified page-specific portfolio categories, keyboard activation and independent neighboring widgets.',
	);
	await front.goto(fixtures.posts.layouts.url);
	const layouts = front.locator('.sow-blog');
	assert.equal(await layouts.count(), 6);
	const layoutMetrics = () =>
		layouts.evaluateAll((items) =>
			items.map((host) => {
				const posts = host.querySelector('.sow-blog-posts');
				const first = posts.querySelector('article');
				const style = getComputedStyle(posts);
				const entry = getComputedStyle(first);
				const columns = () => {
					if (style.display === 'grid')
						return style.gridTemplateColumns.split(' ').length;
					if (style.display === 'flex')
						return Math.round(
							posts.getBoundingClientRect().width /
								first.getBoundingClientRect().width,
						);
					return style.columnCount === 'auto' ? 1 : Number(style.columnCount);
				};
				return {
					entries: posts.querySelectorAll('article').length,
					title: getComputedStyle(
						first.querySelector('h4.sow-entry-title a') ||
							first.querySelector('h4.sow-entry-title'),
					).fontSize,
					published: first.querySelector('time.published')?.checkVisibility(),
					updated: first.querySelector('time.updated')?.checkVisibility(),
					columns: columns(),
					offset:
						entry.display === 'flex'
							? entry.flexDirection === 'row'
								? 2
								: 1
							: entry.gridTemplateColumns.split(' ').length,
					direction: getComputedStyle(first).flexDirection,
					// Original masonry and portfolio tracks use negative outer gutters.
					overflow:
						host.scrollWidth -
						host.clientWidth +
						Math.min(0, parseFloat(style.marginRight)),
				};
			}),
		);
	const wideLayouts = await layoutMetrics();
	assert.deepEqual(
		wideLayouts.map((item) => item.columns),
		[1, 2, 1, 1, 2, 2],
	);
	assert.equal(wideLayouts[2].direction, 'row');
	assert.equal(wideLayouts[3].offset, 2);
	for (const [index, item] of wideLayouts.entries()) {
		assert.equal(item.entries, 2);
		assert.equal(item.title, '21px');
		if (index !== 5) {
			assert.equal(item.published, true);
			assert.equal(item.updated, classic && index === 3);
		}
	}
	await front.setViewportSize({ width: 374, height: 800 });
	// Wait for the masonry ResizeObserver to reposition the second track.
	if (classic)
		await front.waitForFunction(() => {
			const list = document.querySelector('.sow-blog-layout-masonry .sow-blog-posts');
			return list && list.scrollWidth <= list.clientWidth + 1;
		});
	const narrowLayouts = await layoutMetrics();
	assert.deepEqual(
		narrowLayouts.map((item) => item.columns),
		[1, 1, 1, 1, 1, classic ? 2 : 1],
	);
	assert.equal(narrowLayouts[2].direction, 'column');
	assert.equal(narrowLayouts[3].offset, 1);
	assert.ok(
		narrowLayouts.every((item) => item.overflow <= 1),
		JSON.stringify(narrowLayouts),
	);
	await front.setViewportSize({ width: 1480, height: 1020 });
	console.log(
		'Measured all six Blog layouts at desktop and phone widths with both featured and text-only posts.',
	);
	await front.goto(fixtures.posts.controls.url);
	const width = (selector) =>
		front
			.locator(selector)
			.first()
			.evaluate((node) => getComputedStyle(node).borderWidth);
	assert.equal(await width('.sow-accordion-panel-header-container'), '3px 4px 2px 1px');
	assert.equal(await width('.sow-accordion-panel-border'), '1px 3px 2px 4px');
	assert.equal(await width('.sow-tabs-tab-container'), '2px 4px 3px 1px');
	const grouped = await front.locator('.sow-tabs[data-spacing=legacy]').count();
	assert.equal(
		await width(grouped ? '.sow-tabs-panel-container' : '.sow-tabs-panel'),
		'8px 4px 6px 2px',
	);
	if (grouped) assert.equal(await width('.sow-tabs-panel'), '0px');
	const secondTab = '.sow-tabs-tab:nth-child(2)';
	await front.mouse.move(0, 0);
	assert.equal(await width(secondTab), '1px 2px 3px 4px');
	await front.locator(secondTab).hover();
	assert.equal(await width(secondTab), '5px 6px 7px 8px');
	const hovered = await front.locator(secondTab).evaluate(async (node) => {
		await Promise.all(node.getAnimations().map((animation) => animation.finished));
		return getComputedStyle(node).borderTopColor;
	});
	assert.equal(hovered, 'rgb(18, 68, 136)');
	await front.evaluate(() => {
		location.hash = 'hilltop-東京';
	});
	await front.locator(secondTab + '[aria-selected="true"]').waitFor();
	assert.equal(await front.locator('.sow-tabs-panel:not([hidden])').innerText(), 'Trail');
	await front.evaluate(() =>
		history.replaceState(history.state, '', location.pathname + location.search),
	);
	await disclosureChecks(front);
	console.log('Verified individual panel border widths, hover styles and Unicode navigation.');
	const controlsView = () =>
		front.evaluate(() => {
			const host = document.querySelector('.sow-buttons-grid');
			const cta = document.querySelector('.sow-cta-wrapper');
			const social = document.querySelector('.social-media-button-container');
			const cells = [...document.querySelectorAll('.ow-button-base')].slice(0, 3);
			return {
				columns: getComputedStyle(host).gridTemplateColumns.split(' ').length,
				gap: getComputedStyle(host).gap,
				align: cells.map((item) => getComputedStyle(item).textAlign),
				width: cells.map((item) => {
					const width = item.querySelector('a').getBoundingClientRect().width;
					return Math.abs(width - item.clientWidth) < 1 ? 'full' : Math.round(width);
				}),
				social: getComputedStyle(social).textAlign,
				order: getComputedStyle(cta).flexDirection,
				overflow: [host, cta, social].map((item) => item.scrollWidth - item.clientWidth),
			};
		});
	const controlWide = await controlsView();
	assert.equal(controlWide.columns, 2);
	assert.equal(controlWide.gap, '20px 14px');
	assert.deepEqual(
		controlWide.align,
		classic ? ['right', 'right', 'start'] : ['right', 'justify', 'center'],
	);
	assert.equal(controlWide.width[1], classic ? 120 : 'full');
	assert.notEqual(controlWide.width[2], 'full');
	assert.equal(controlWide.social, 'center');
	assert.equal(controlWide.order, 'row-reverse');
	const heading = await front.locator('.sow-cta-text h2').evaluate((item) => {
		const view = getComputedStyle(item);
		return [view.fontSize, view.fontStyle, view.fontWeight];
	});
	assert.deepEqual(heading, ['22px', 'italic', '700']);
	const phone = front.locator('.sow-social-media-button-phone-1');
	assert.equal(await phone.getAttribute('aria-label'), 'Call again');
	assert.equal(await phone.getAttribute('target'), null);
	assert.equal(await phone.getAttribute('href'), 'tel:+27212345');
	assert.equal(
		await front.locator('.sow-social-media-button-envelope-0').getAttribute('href'),
		'mailto:trails@example.test',
	);
	const colors = () =>
		phone.evaluate((button) => {
			const style = getComputedStyle(button);
			return [style.color, style.backgroundColor, style.borderTopColor];
		});
	await front.mouse.move(0, 0);
	assert.deepEqual(await colors(), [
		classic ? 'rgb(254, 252, 254)' : 'rgb(131, 18, 52)',
		classic ? 'rgba(0, 0, 0, 0)' : 'rgb(254, 252, 254)',
		'rgb(209, 21, 67)',
	]);
	await phone.hover();
	await phone.evaluate((button) =>
		Promise.all(button.getAnimations().map((animation) => animation.finished)),
	);
	assert.deepEqual(await colors(), ['rgb(34, 137, 51)', 'rgb(238, 51, 68)', 'rgb(86, 120, 171)']);
	await front.setViewportSize({ width: 374, height: 800 });
	const controlNarrow = await controlsView();
	assert.equal(controlNarrow.columns, 1);
	assert.equal(controlNarrow.gap, '8px 4px');
	assert.deepEqual(
		controlNarrow.align,
		classic ? ['right', 'right', 'start'] : ['left', 'center', 'justify'],
	);
	assert.equal(controlNarrow.width[1], 120);
	assert.equal(controlNarrow.width[2], classic ? controlWide.width[2] : 'full');
	assert.equal(controlNarrow.social, 'right');
	assert.equal(controlNarrow.order, 'column');
	assert.ok(
		controlNarrow.overflow.every((width) => width <= 1),
		JSON.stringify(controlNarrow),
	);
	await front.setViewportSize({ width: 1480, height: 1020 });
	console.log(
		'Verified Button Grid inheritance, full width, CTA layout, repeated social icons and wire-theme hover colors.',
	);
	await front.goto(upgrade.url);
	assert.equal(
		await front.locator('#visit-the-bay.route-link .sowb-button').innerText(),
		'A day on the bay',
	);
	assert.equal(await front.getByText('Sunset route', { exact: true }).count(), 1);
	const mask = await front
		.locator('.sow-image-container[data-shape="hexagon"] img')
		.evaluate((el) => getComputedStyle(el).maskImage);
	assert.match(mask, /hexagon\.svg/);
	const animation = front.locator('.sow-lottie-player');
	if (fixtures.motion.length)
		assert.equal(await animation.getAttribute('data-src'), fixtures.motion.at(-1).url);
	await animation.scrollIntoViewIfNeeded();
	await front.locator('.sow-lottie-player[data-sowb-test=ready] svg').waitFor();
	assert.equal(
		await animation.locator('.sow-motion-toggle').getAttribute('aria-pressed'),
		'false',
	);
	// Use the public Maps constructor contract. The test never calls a remote API.
	await front.evaluate(() => {
		class MapStub {
			constructor(node, settings) {
				this.settings = settings;
				this.mapTypes = new Map();
			}
			setCenter(point) {
				this.center = point;
			}
			setMapTypeId(id) {
				this.style = this.mapTypes.get(id);
			}
			setZoom(zoom) {
				this.settings.zoom = zoom;
			}
		}
		window.google = {
			maps: {
				Map: MapStub,
				Marker: class {
					constructor(options) {
						this.position = options.position;
					}
					setPosition(point) {
						this.position = point;
					}
					setMap(map) {
						this.map = map;
					}
				},
				StyledMapType: class {
					constructor(rules, options) {
						this.name = options.name;
						this.rules = rules;
					}
				},
			},
		};
		const map = document.createElement('div');
		map.className = 'sow-google-map-canvas';
		map.style.height = '120px';
		map.innerHTML =
			'<div class="sow-map-fallback">Map</div><div class="sow-map-consent"><button type="button" class="sow-map-load">Show garden map</button></div>';
		map.dataset.options = JSON.stringify({
			address: '1, 2',
			apiKey: 'local',
			styledMapName: 'Greenways',
			mapStyles: [{ featureType: 'road' }],
			markerAtCenter: true,
			markerPositions: [],
			zoom: 6,
			mobileZoom: 5,
			breakpoint: 780,
		});
		document.addEventListener(
			'sowb:map',
			(event) => {
				if (
					event.detail.map instanceof MapStub &&
					event.detail.centerMarker?.position?.lat === 1 &&
					event.detail.recenter({ lat: 3, lng: 4 }) === true &&
					event.detail.map.center.lng === 4 &&
					event.detail.centerMarker.position.lat === 3 &&
					event.detail.recenter({ lat: 91, lng: 0 }) === false &&
					event.detail.map.style.name === 'Greenways' &&
					event.detail.map.style.rules[0].featureType === 'road' &&
					!event.detail.signal.aborted
				)
					event.target.dataset.sowbTest = 'ready';
			},
			{ once: true },
		);
		map.id = 'sowb-map-fixture';
		document.body.append(map);
		map.scrollIntoView();
	});
	const consent = front.getByRole('button', { name: 'Show garden map' });
	await consent.waitFor();
	assert.equal(await front.locator('#sowb-map-fixture .sow-map-live').count(), 0);
	await consent.click();
	await front.locator('#sowb-map-fixture[data-sowb-test=ready]').waitFor();
	assert.equal(await consent.isVisible(), false);
	await checkMapLocation(front);
	await front.locator('#sowb-map-fixture').evaluate((node) => {
		class Pin {
			constructor(settings) {
				this.map = settings.map;
				this.position = settings.position;
			}
		}
		window.google.maps.importLibrary = async (name) =>
			name === 'marker' ? { AdvancedMarkerElement: Pin } : undefined;
		const advanced = document.createElement('div');
		const settings = JSON.parse(node.dataset.options);
		settings.mapId = 'local-test-map';
		advanced.id = 'sowb-advanced-marker';
		advanced.className = node.className;
		advanced.style.height = '120px';
		advanced.dataset.options = JSON.stringify(settings);
		advanced.addEventListener('sowb:map', (event) => {
			const { map, centerMarker, recenter, signal } = event.detail;
			if (
				centerMarker instanceof Pin &&
				recenter({ lat: -2, lng: 1 }) &&
				centerMarker.position.lat === -2 &&
				map.center.lng === 1
			)
				advanced.dataset.sowbTest = 'advanced';
			signal.addEventListener('abort', () => {
				if (centerMarker.map === null && !recenter({ lat: 1, lng: 1 }))
					document.body.dataset.sowbDetached = 'yes';
			});
		});
		node.replaceWith(advanced);
		advanced.scrollIntoView();
	});
	await front.locator('#sowb-advanced-marker[data-sowb-test=advanced]').waitFor();
	await front.locator('#sowb-advanced-marker').evaluate((node) => node.remove());
	await front.waitForFunction(() => document.body.dataset.sowbDetached === 'yes');
	let staticRequests = 0;
	await front.route('**/sowb-consent-static.svg', (route) => {
		++staticRequests;
		return route.fulfill({
			contentType: 'image/svg+xml',
			body: '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="96"><rect width="100%" height="100%" fill="#abc"/></svg>',
		});
	});
	await front.evaluate(() => {
		const map = document.createElement('div');
		map.id = 'sowb-consent-static';
		map.className = 'sow-google-map-canvas';
		map.style.height = '120px';
		map.innerHTML =
			'<div class="sow-map-fallback"><a href="/garden/">Garden bridge</a></div><div class="sow-map-consent"><button type="button" class="sow-map-load">Display static map</button></div>';
		map.dataset.options = JSON.stringify({
			address: 'Garden bridge',
			static: true,
			staticSource: '/sowb-consent-static.svg',
			markerPositions: [],
			zoom: 3,
			mobileZoom: 5,
			breakpoint: 640,
		});
		document.body.append(map);
		map.scrollIntoView();
	});
	const staticConsent = front.getByRole('button', { name: 'Display static map' });
	await staticConsent.waitFor();
	assert.equal(staticRequests, 0);
	await staticConsent.click();
	await front.locator('#sowb-consent-static a[href="/garden/"] img').waitFor();
	assert.equal(staticRequests, 1);
	assert.equal(await staticConsent.isVisible(), false);
	assert.equal(await front.locator('#sowb-consent-static a').innerText(), 'Garden bridge');
	await front.locator('#sowb-consent-static').evaluate((node) => node.remove());
	await front.unroute('**/sowb-consent-static.svg');
	console.log('Verified the Lottie player, static consent and local Maps extension fixtures.');
	const recent = front.locator('ul.sow-recent-posts .sow-recent-posts-item');
	await recent.scrollIntoViewIfNeeded();
	assert.equal(await recent.count(), 1);
	assert.equal(await recent.locator('.sow-recent-posts-title a').innerText(), 'Trail North');
	const indicator = recent.locator('.sow-recent-posts-indicator');
	assert.equal(await indicator.locator('img').getAttribute('alt'), '');
	assert.equal(await indicator.evaluate((el) => getComputedStyle(el).maxWidth), '22px');
	assert.equal(await indicator.evaluate((el) => getComputedStyle(el).marginInlineEnd), '13px');
	const thumb = recent.locator('.sow-recent-posts-thumbnail');
	const text = recent.locator('.sow-recent-posts-item-hgroup');
	const thumbnailBounds = await thumb.boundingBox();
	const copyBounds = await text.boundingBox();
	assert.equal(Math.round(thumbnailBounds.y - copyBounds.y - copyBounds.height), 11);
	const follow = recent.getByRole('link', { name: 'See the trail' });
	assert.equal(await follow.getAttribute('target'), '_blank');
	assert.equal(await follow.evaluate((el) => getComputedStyle(el).color), 'rgb(51, 68, 85)');
	await follow.hover();
	await front.waitForFunction(
		() =>
			getComputedStyle(document.querySelector('.sow-recent-posts-read-more')).color ===
			'rgb(51, 85, 153)',
	);
	console.log(
		'Verified the custom list indicator, below-text thumbnail, gutter, and hover styling of a Recent Posts link.',
	);
	const carousel = front.locator('.so-widget-sow-post-carousel .sow-carousel-container');
	const more = carousel.getByRole('button', { name: 'Load more posts' });
	// Moving the page beneath a stationary pointer can start the zoom transition.
	await front.mouse.move(0, 0);
	await carousel.scrollIntoViewIfNeeded();
	const carouselImage = carousel.locator('.sow-carousel-thumbnail img').first();
	const carouselTitle = carousel.locator('h6.sow-carousel-item-title a').first();
	assert.equal(
		await carouselTitle.evaluate((el) => getComputedStyle(el).color),
		'rgb(35, 99, 137)',
	);
	assert.match(await carouselTitle.evaluate((el) => getComputedStyle(el).fontFamily), /^Georgia/);
	assert.equal(await carouselTitle.evaluate((el) => getComputedStyle(el).fontSize), '24px');
	await front.waitForFunction(() => {
		const image = document.querySelector(
			'.so-widget-sow-post-carousel .sow-carousel-thumbnail img',
		);
		return (
			image?.complete &&
			image.naturalWidth > 0 &&
			getComputedStyle(image).transform === 'none'
		);
	});
	const normal = await carouselImage.boundingBox();
	assert.ok(
		Math.abs(normal.width - 244.8) < 1 && Math.abs(normal.height - 163.8) < 1,
		JSON.stringify({
			normal,
			crop: await carousel.evaluate((el) => ({
				width: getComputedStyle(el).getPropertyValue('--sow-thumbnail-width'),
				ratio: getComputedStyle(el).getPropertyValue('--sow-thumbnail-ratio'),
				container: el.clientWidth,
			})),
		}),
	);
	await carouselImage.hover();
	await front.waitForFunction(() => {
		const image = document.querySelector(
			'.so-widget-sow-post-carousel .sow-carousel-thumbnail img',
		);
		return (
			image &&
			Math.abs(image.getBoundingClientRect().width - 272) < 1 &&
			parseFloat(getComputedStyle(image.parentElement, '::after').opacity) === 0.3
		);
	});
	await front.mouse.move(0, 0);
	for (const name of ['Trail East', 'Trail West']) {
		await more.click();
		await carousel.getByText(name, { exact: true }).waitFor();
	}
	assert.equal(await carousel.locator('.sow-carousel-item').count(), 3);
	assert.equal(await more.count(), 0);
	assert.equal(await carousel.getByText('Trail South').count(), 0);
	assert.equal(
		await carousel
			.locator('h6.sow-carousel-item-title a')
			.last()
			.evaluate((el) => getComputedStyle(el).color),
		'rgb(35, 99, 137)',
	);
	const stripTrack = carousel.locator('.sow-carousel-items');
	const stripLast = carousel.locator('.sow-carousel-item').last();
	await stripTrack.press('End');
	await front.waitForFunction(() => {
		const strip = document.querySelector('.so-widget-sow-post-carousel .sow-carousel-items');
		return (
			strip &&
			strip.lastElementChild?.classList.contains('sow-current') &&
			strip.scrollWidth - Math.abs(strip.scrollLeft) <= strip.clientWidth + 1
		);
	});
	assert.equal(await stripLast.evaluate((el) => el.inert), false);
	await carousel.evaluate((el) => (el.style.width = '177px'));
	await front.waitForFunction(() => {
		const section = document.querySelector('.so-widget-sow-post-carousel .sow-carousel-items');
		const image = section?.querySelector('.sow-carousel-thumbnail');
		return (
			section &&
			image &&
			section.clientWidth <= 177 &&
			image.getBoundingClientRect().width <= section.clientWidth
		);
	});
	await stripTrack.press('Home');
	await front.waitForFunction(
		() =>
			Math.abs(
				document.querySelector('.so-widget-sow-post-carousel .sow-carousel-items')
					.scrollLeft,
			) < 1,
	);
	await carousel.evaluate((el) => el.style.removeProperty('width'));
	console.log(
		'Checked a post thumbnail, hover zoom, title link, AJAX page limit, keyboard navigation and a narrow column.',
	);
	const hiddenControls = front.getByRole('button', { name: 'Play or pause video' });
	await hiddenControls.scrollIntoViewIfNeeded();
	const player = front.locator('video[data-toggle-playback]');
	await accessible('.sow-video-wrapper', front);
	assert.equal(await player.evaluate((video) => video.controls), false);
	for (const trigger of ['Enter', 'Space', 'click', 'click']) {
		const wasPlaying = (await hiddenControls.getAttribute('aria-pressed')) === 'true';
		if (trigger === 'click') await hiddenControls.click();
		else await hiddenControls.press(trigger);
		await front
			.locator('button.sow-video-toggle[aria-pressed="' + String(!wasPlaying) + '"]')
			.waitFor();
		assert.equal(await player.evaluate((video) => video.paused), wasPlaying);
	}
	console.log(
		'Used Enter, Space and pointer controls to play and pause a video with its controls hidden.',
	);
	const layoutSlider = front.locator('.so-widget-sow-layout-slider .sow-slider-base');
	await layoutSlider.scrollIntoViewIfNeeded();
	const nestedMovie = layoutSlider.locator('.sow-video-wrapper video');
	await nestedMovie.scrollIntoViewIfNeeded();
	await front.waitForFunction(
		() =>
			!!document.querySelector('.so-widget-sow-layout-slider .sow-video-wrapper video')
				?.currentSrc,
	);
	await nestedMovie.evaluate((node) => {
		node.muted = true;
		node.play().catch(() => {});
	});
	await front.waitForFunction(
		() =>
			document.querySelector('.so-widget-sow-layout-slider .sow-video-wrapper video')
				?.paused === false,
	);
	assert.equal(await nestedMovie.evaluate((node) => node.paused), false);
	await layoutSlider.evaluate((node) =>
		node.dispatchEvent(new CustomEvent('sowb:goto', { detail: { index: 1 } })),
	);
	assert.equal(await nestedMovie.evaluate((node) => node.paused), true);
	console.log('A video nested inside a saved layout stopped when the slider moved away.');
	const hero = front.locator('.so-widget-sow-hero .sow-slider-base');
	await hero.scrollIntoViewIfNeeded();
	const movie = hero.locator('iframe.sow-slider-background-video');
	const src = new URL(await movie.getAttribute('src'));
	assert.equal(src.origin, 'https://www.youtube-nocookie.com');
	assert.equal(src.searchParams.get('origin'), url.origin);
	assert.equal(src.searchParams.get('autoplay'), '0');
	assert.equal(src.searchParams.get('playlist'), 'ACoastalWay');
	assert.equal(await movie.evaluate((frame) => frame.style.opacity), '0.65');
	const commands = movie.contentFrame().locator('output');
	await movie
		.contentFrame()
		.getByText(/mute playVideo/)
		.waitFor();
	await hero.getByRole('button', { name: 'Sound' }).click();
	await movie
		.contentFrame()
		.getByText(/unMute playVideo/)
		.waitFor();
	await hero.evaluate((node) =>
		node.dispatchEvent(new CustomEvent('sowb:goto', { detail: { index: 1 } })),
	);
	await movie
		.contentFrame()
		.getByText(/unMute playVideo pauseVideo/)
		.waitFor({ state: 'attached' });
	assert.match(await commands.textContent(), /pauseVideo\s*$/);
	await front.emulateMedia({ reducedMotion: 'reduce' });
	await hero.evaluate((node) =>
		node.dispatchEvent(new CustomEvent('sowb:goto', { detail: { index: 0 } })),
	);
	assert.match(await commands.textContent(), /pauseVideo\s*$/);
	await front.emulateMedia({ reducedMotion: 'no-preference' });
	console.log(
		'A background provider fixture received sound, play and pause at the correct slide transitions.',
	);
	const slider = front.locator('.so-widget-sow-slider .sow-slider-base');
	await slider.scrollIntoViewIfNeeded();
	const media = slider.locator('video');
	const volume = slider.getByRole('button', { name: 'Sound', exact: true });
	assert.equal(await media.evaluate((video) => video.muted), true);
	await volume.click();
	assert.equal(await media.evaluate((video) => video.muted), false);
	assert.equal(await volume.getAttribute('aria-pressed'), 'true');
	await volume.click();
	assert.equal(await media.evaluate((video) => video.muted), true);
	const changes = await slider.evaluate((host) => {
		const changes = [];
		host.addEventListener('sowb:slide', (event) => changes.push(event.detail.index));
		for (const index of [0, 1, 1, 0])
			host.dispatchEvent(new CustomEvent('sowb:goto', { detail: { index } }));
		return changes;
	});
	assert.deepEqual(changes, [1, 0]);
	await slider.getByRole('button', { name: 'Next slide' }).click();
	await slider.locator('.sow-current .sow-slider-foreground-image').waitFor();
	await slider.getByRole('button', { name: 'Previous slide' }).click();
	await volume.waitFor();
	await front.setViewportSize({ width: 390, height: 844 });
	await slider.locator('video').waitFor({ state: 'hidden' });
	assert.equal(await volume.count(), 0);
	assert.equal(await media.evaluate((video) => video.paused), true);
	console.log('Verified slider events, arrow controls and responsive media playback.');
	await front.close();
	await load(conversion, 3);
	await select('editor');
	await page.getByRole('button', { name: 'Convert widget', exact: true }).click();
	await page.getByRole('button', { name: 'Convert to WordPress blocks' }).click();
	await save();
	await load(conversion, 2);
	const converted = await page.evaluate(() =>
		wp.blocks.serialize(wp.data.select('core/block-editor').getBlocks()),
	);
	assert.match(converted, /On the trail above the sea/);
	assert.match(converted, /wp:(?:paragraph|html|group)/);
	console.log('Converted a widget to native WordPress blocks, then reopened the document.');
	const target = String(conversion.id);
	const source = () => wp('post', 'get', target, '--field=post_content');
	const beforePreparation = source();
	const preview = JSON.parse(wp('siteorigin-widgets', 'rollback', target, '--format=json'));
	assert.equal(Number(preview[0].changed), 2);
	assert.equal(preview[0].action, 'preview prepare');
	assert.equal(source(), beforePreparation);
	const prepare = async (restore) => {
		await page.goto(
			'/wp-admin/tools.php?page=sowb-rollback&after=' +
				(Number(target) - 1) +
				'&restore=' +
				Number(restore),
		);
		const form = page
			.locator('form')
			.filter({ has: page.locator('input[name=target][value="' + target + '"]') });
		await form
			.getByRole('button', { name: restore ? 'Restore snapshot' : 'Prepare for downgrade' })
			.click();
		await page.waitForURL(/updated=1/);
		assert.match(
			await page.locator('.wrap .notice-success').first().textContent(),
			/selected content has been updated/,
		);
	};
	await prepare(false);
	assert.doesNotMatch(source(), /<!-- \/wp:sowb\//);
	assert.match(source(), /On the trail above the sea/);
	assert.match(source(), /"widgetData"/);
	await prepare(true);
	assert.equal(source(), beforePreparation);
	await load(conversion, 2);
	console.log('Previewed, prepared and restored a mixed document in the rollback dashboard.');
	const { copyTarget, copySource, historical } = await reviewCopies();
	const mediaReview = fixtures.posts['media-review'];
	const reviewId = String(mediaReview.id);
	const mediaWarning = () =>
		JSON.parse(wp('siteorigin-widgets', 'copies', reviewId, '--format=json'))[0];
	const previousMedia = wp('post', 'get', reviewId, '--field=post_content');
	assert.equal(mediaWarning().restricted_media, 1);
	await page.goto('/wp-admin/tools.php?page=sowb-copies&post_id=' + reviewId);
	await page.getByText('Restricted media in saved copies', { exact: true }).waitFor();
	assert.equal(wp('post', 'get', reviewId, '--field=post_content'), previousMedia);
	wp('post', 'update', reviewId, '--post_content=' + previousMedia);
	assert.equal(mediaWarning().restricted_media, 0);
	const refreshedMedia = wp('post', 'get', reviewId, '--field=post_content');
	assert.match(refreshedMedia, /sheltered\.png/);
	const publicBody = refreshedMedia.replace(/<!--[\s\S]*?-->/g, '');
	assert.doesNotMatch(publicBody, /sheltered/i);
	assert.match(publicBody, /The open path is still available/);
	console.log(
		'Flagged an old media copy and refreshed it without dropping the attachment source.',
	);
	await galleryEditor();
	const audience = fixtures.posts.audience;
	await load(audience, 1);
	const schemas = await page.evaluate(() => {
		const { createBlock, getBlockType, parse, serialize } = wp.blocks;
		const keys = ['core/group', 'core/columns', 'core/column', 'core/cover', 'core/paragraph'];
		const missing = keys.filter((key) => {
			const type = getBlockType(key);
			return [type, ...(type.deprecated || [])].some(
				(schema) => !schema.attributes?.siteoriginPremium,
			);
		});
		const original = createBlock(
			'core/group',
			{ siteoriginPremium: { disable_logged_in: true } },
			[createBlock('core/paragraph', { content: 'Visible sibling' })],
		);
		const [reopened] = parse(serialize([original]));
		return { missing, rule: reopened.attributes.siteoriginPremium, valid: reopened.isValid };
	});
	assert.deepEqual(schemas, { missing: [], rule: { disable_logged_in: true }, valid: true });
	const audienceFixtures = await page.evaluate((buttonClass) => {
		const { createBlock, getBlockType } = wp.blocks;
		const editor = wp.data.select('core/block-editor');
		const original = editor.getBlocks()[0];
		const named = getBlockType('sowb/' + buttonClass.toLowerCase().replaceAll('_', '-'));
		if (!named || !getBlockType('core/group')?.attributes?.siteoriginPremium) return null;
		const button = (text, siteoriginPremium) =>
			createBlock(named.name, {
				widgetClass: buttonClass,
				widgetData: { text, url: '/routes' },
				siteoriginPremium,
			});
		const group = createBlock(
			'core/group',
			{ siteoriginPremium: { disable_logged_in: true } },
			[
				button('Group-only trail'),
				createBlock('core/paragraph', { content: 'Inside trail group' }),
			],
		);
		const dispatch = wp.data.dispatch('core/block-editor');
		dispatch.updateBlockAttributes(original.clientId, {
			widgetData: { ...original.attributes.widgetData, text: 'Restricted trail' },
		});
		dispatch.insertBlocks([
			button('Late trail', { toggle_scheduling_toggle_date_from: '2030-04-06' }),
			group,
			createBlock('core/paragraph', { content: 'Outside trail group' }),
			button('Available trail', { disable_tablet: true }),
		]);
		return original.attributes.siteoriginPremium;
	}, fixtures.classes.button);
	const records = { map: { 0: 'a' }, list: ['a'], empty: {}, none: [] };
	assert.deepEqual(audienceFixtures, { disable_logged_out: true, records });
	await save();
	await load(audience, 3);
	assert.deepEqual(
		(await value('button')).optional_extension,
		records,
		'An unavailable extension retains JSON objects distinct from lists.',
	);
	const restoredAudience = await page.evaluate(() =>
		wp.data
			.select('core/block-editor')
			.getBlocks()
			.map((item) => item.attributes.siteoriginPremium ?? null),
	);
	assert.deepEqual(restoredAudience, [
		{ disable_logged_out: true, records },
		{ toggle_scheduling_toggle_date_from: '2030-04-06' },
		{ disable_logged_in: true },
		null,
		{ disable_tablet: true },
	]);
	await select('button');
	const convertWidget = page.getByRole('button', { name: 'Convert widget', exact: true });
	assert.equal(
		await convertWidget.count(),
		0,
		'A conditional widget cannot be flattened into public blocks.',
	);
	await page.evaluate(() => {
		const deviceOnly = wp.data.select('core/block-editor').getBlocks().at(-1);
		wp.data.dispatch('core/block-editor').selectBlock(deviceOnly.clientId);
	});
	await convertWidget.click();
	await page.getByRole('button', { name: 'Convert to WordPress blocks' }).click();
	await save();
	await load(audience, 2);
	assert.deepEqual(
		await page.evaluate(() => {
			const last = wp.data.select('core/block-editor').getBlocks().at(-1);
			return [last.name, last.attributes.siteoriginPremium];
		}),
		['core/group', { disable_tablet: true }],
	);
	const visibleCopy = async (visitor, innerVisible) => {
		await visitor.goto(audience.url);
		const copy = await visitor.locator('body').innerText();
		assert.doesNotMatch(copy, /Restricted trail|Late trail|Group-only trail/);
		if (innerVisible) assert.match(copy, /Inside trail group/);
		else assert.doesNotMatch(copy, /Inside trail group/);
		assert.match(copy, /Outside trail group/);
		assert.match(copy, /Available trail/);
	};
	const loggedIn = await context.newPage();
	if (fixtures.visibility) {
		await loggedIn.goto(audience.url);
		const copy = await loggedIn.locator('body').innerText();
		assert.match(copy, /Restricted trail/);
		assert.doesNotMatch(copy, /Late trail|Group-only trail|Inside trail group/);
		assert.match(copy, /Outside trail group/);
		assert.match(copy, /Available trail/);
	} else {
		await visibleCopy(loggedIn, false);
	}
	await loggedIn.close();
	console.log(
		'Retained Premium rules on legacy and named blocks and a parent Group, showing only the content for this visitor.',
	);
	if (process.env.SOWB_TEST_TOGGLE === '1') {
		await page.goto('about:blank');
		let inactive = false;
		try {
			wp('plugin', 'deactivate', 'so-widgets-bundle');
			inactive = true;
			const visitor = await browser.newPage();
			await visitor.route('**/*', (route) =>
				new URL(route.request().url()).origin === url.origin
					? route.continue()
					: route.fulfill({ status: 204 }),
			);
			await visitor.route('**/sowb-test-frame.webm', (route) =>
				route.fulfill({
					status: 200,
					contentType: 'video/webm',
					body: Buffer.from(clip),
				}),
			);
			// Read the remaining hooks after deactivation. Either companion can
			// withhold the Group when Toggle Visibility has no active provider.
			const guard = JSON.parse(wp('eval-file', file, 'inactive-audience', session));
			console.log('Audience hooks after deactivation', guard);
			await visibleCopy(visitor, guard.visibility || (!guard.panels && !guard.premium));
			await galleryPage(visitor);
			await visitor.goto(mediaReview.url);
			await visitor.getByAltText('The open path is still available').waitFor();
			assert.equal(
				await visitor.locator('img[src*="sheltered"], img[alt*="sheltered"]').count(),
				0,
			);
			await visitor.goto(fixtures.posts.copies.url);
			assert.equal(
				await visitor
					.getByRole('link', { name: 'Waves at high tide' })
					.getAttribute('href'),
				'/high-tide/',
			);
			assert.equal(
				await visitor
					.getByRole('link', { name: 'The public estuary' })
					.getAttribute('href'),
				'/high-tide/',
			);
			assert.doesNotMatch(
				await visitor.locator('body').innerText(),
				/Protected shore|Out of date label/,
			);
			await visitor.goto(upgrade.url);
			const fallback = visitor
				.locator('video.sow-video-widget[controls][src$="sowb-test-frame.webm"]')
				.first();
			await fallback.waitFor();
			await fallback.evaluate((node) => {
				node.muted = true;
				node.play().catch(() => {});
			});
			await visitor.waitForFunction(
				() =>
					document.querySelector(
						'video.sow-video-widget[controls][src$="sowb-test-frame.webm"]',
					)?.paused === false,
			);
			assert.equal(await visitor.locator('iframe.sow-slider-background-video').count(), 0);
			assert(
				(await visitor
					.locator('a[href*="youtube-nocookie.com/embed/ACoastalWay"]')
					.count()) > 0,
			);
			console.log(
				'Verified local playback and a provider link in the portable page without the widget runtime.',
			);
			const content = await visitor.locator('body').textContent();
			for (const phrase of [
				'A day on the bay',
				'Sunset route',
				'On the trail above the sea',
				'South of the bay',
			])
				assert(content.includes(phrase), 'Portable content remained visible: ' + phrase);
			assert.equal(
				await visitor
					.locator('.so-widget-sow-button, #sowb-front-css, #sowb-front-js')
					.count(),
				0,
			);
			assert.equal(
				await visitor.locator('#visit-the-bay.route-link a').getAttribute('href'),
				'/coast/',
			);
			await visitor.close();
		} finally {
			if (inactive) wp('plugin', 'activate', 'so-widgets-bundle');
		}
		await load(upgrade, 28);
		console.log(
			'Verified portable content with the plugin disabled and restored editing afterward.',
		);
	}
	undoCopies({ copyTarget, copySource, historical });
}
try {
	await run();
	assert.deepEqual(failures, [], 'Browser and local HTTP errors');
} catch (error) {
	if (process.env.SOWB_TEST_SCREEN && !page.isClosed()) {
		// A browser under load can miss the diagnostic screenshot. Report
		// the original assertion or navigation error in that case.
		await page
			.screenshot({ path: process.env.SOWB_TEST_SCREEN, timeout: 5000 })
			.catch(() => {});
		console.error(
			'Editor controls:',
			(await side.allInnerTexts()).join(' ').slice(0, 340).replaceAll(/\s+/g, ' '),
		);
		console.error('Local failures:', failures);
	}
	throw error;
} finally {
	await browser.close();
	if (process.env.SOWB_TEST_VIDEO_FORMAT !== '1') wp('eval-file', file, 'cleanup', session);
}
