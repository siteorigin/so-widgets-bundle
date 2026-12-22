import { mediaId, record, scalar } from './model.ts';
import type { Settings } from './model.ts';

const hosts = new Set([
	'stock.siteorigin.com',
	'pixabay.com',
	'www.pixabay.com',
	'cdn.pixabay.com',
]);

export function stockAddress(input: unknown): string {
	if (typeof input !== 'string' || input.length > 2048) return '';
	try {
		const url = new URL(input);
		if (
			url.protocol === 'https:' &&
			hosts.has(url.hostname) &&
			!url.username &&
			!url.password &&
			!url.port &&
			!url.hash
		)
			return input;
	} catch {
		// An unusable preview cannot affect the current attachment.
	}
	return '';
}

export function results(input: unknown) {
	const data = record(input);
	const page = Number(mediaId(data.page));
	const pages = Number(mediaId(data.pages));
	if (!Array.isArray(data.items) || !page || page > 1000 || !pages || pages > 1000)
		throw new Error();
	const items = data.items
		.slice(0, 100)
		.map((raw) => {
			const item = record(raw);
			return {
				full: stockAddress(item.full_url),
				thumbnail: stockAddress(item.thumbnail),
				preview: stockAddress(item.preview),
				link: stockAddress(item.url),
				title: scalar(item.title) || scalar(item.tags),
				token: scalar(item.import_signature),
			};
		})
		.filter((item) => item.full && item.token);
	const keywords = Array.isArray(data.keywords)
		? data.keywords.slice(0, 12).map(scalar).filter(Boolean)
		: [];
	return { items, keywords: [...new Set(keywords)], page, pages };
}
export type StockResults = ReturnType<typeof results>;

export function attachment(input: unknown) {
	const item = record(input);
	const id = Number(mediaId(item.attachment_id));
	if (item.error !== false || !id) throw new Error();
	const url = scalar(item.url);
	return { id, url: /^(?:https?:\/\/|\/(?!\/))/i.test(url) ? url : '' };
}

export function stockEndpoint(settings: Settings, location: string) {
	if (!settings.media || !settings.nonces?.images || !settings.ajax) return '';
	try {
		const local = new URL(location);
		const url = new URL(settings.ajax, local);
		if (
			local.origin === url.origin &&
			/^https?:$/.test(url.protocol) &&
			!url.username &&
			!url.password
		)
			return url.href;
	} catch {
		// Use the Media Library if the site has no same-origin AJAX endpoint.
	}
	return '';
}
