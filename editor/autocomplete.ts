/** The classic picker lets a provider enrich the search, while the widget
 * editor owns the action, selected language, request destination and nonce. */
import type { Definition } from './model.ts';
import { mediaId, record, scalar } from './model.ts';

export type Suggestion = { label: string; value: string; type: string };

export function lookupOptions(field: Definition) {
	const params = new URLSearchParams();
	for (const [name, value] of Object.entries(record(field.ajax_data))) {
		if (
			/^[a-z][a-z0-9_-]{0,63}$/i.test(name) &&
			!/^(?:action|postid|posttypes|query|term|language|nonce|prototype|constructor)$/i.test(
				name,
			) &&
			['string', 'number', 'boolean'].includes(typeof value)
		)
			params.set(name, String(value));
	}
	return params.toString();
}

export function lookupRows(source: string, data: unknown): Suggestion[] {
	// Some installed filters keep the original numeric keys when they remove rows.
	const rows = Array.isArray(data) ? data : Object.values(record(data));
	const kept = new Map<string, Suggestion>();
	for (const item of rows) {
		const { value, label, type } = record(item);
		const id = source === 'terms' ? scalar(value) : mediaId(value);
		if (!id || id.includes(',') || kept.has(id)) continue;
		kept.set(id, { value: id, label: scalar(label), type: scalar(type) });
	}
	return Array.from(kept.values());
}

export async function lookup(
	source: string,
	params: string,
	query: string,
	postTypes: string,
	postId: number,
	signal: AbortSignal,
) {
	const { ajax, nonces } = window.sowbConfig;
	const nonce = nonces?.widgets;
	const url = ajax && new URL(ajax, window.location.href);
	if (
		!url ||
		!nonce ||
		url.origin !== window.location.origin ||
		!['posts', 'terms'].includes(source)
	) {
		throw new Error('Unavailable widget search');
	}
	const body = new URLSearchParams(params);
	body.set('action', 'so_widgets_search_' + source);
	body.set('_widgets_nonce', nonce);
	body.set('postId', String(postId));
	body.set('postTypes', postTypes);
	// The old layout provider reads only this public search parameter from
	// the URL. Keep the nonce, document ID and extension data in POST.
	if (source === 'posts' && body.has('so_premium_custom_layouts'))
		url.searchParams.set('query', query);
	else body.set(source === 'terms' ? 'term' : 'query', query);
	const locale = (window as Window & { icl_this_lang?: string }).icl_this_lang;
	if (typeof locale === 'string' && /^[a-z0-9_-]+$/i.test(locale)) body.set('language', locale);
	const response = await fetch(url, {
		method: 'POST',
		credentials: 'same-origin',
		mode: 'same-origin',
		redirect: 'error',
		body,
		signal,
	});
	if (!response.ok) throw new Error('Widget search failed');
	const data: unknown = await response.json();
	if (!data || typeof data !== 'object' || 'success' in data)
		throw new Error('Invalid widget search result');
	return lookupRows(source, data);
}
