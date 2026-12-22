import type { Definition } from './model.ts';

export type Option = [string, string];

export function selectClasses(field: Definition) {
	const classes = new Set<string>();
	for (const string of [field.input_css_classes || []].flat()) {
		if (typeof string !== 'string') continue;
		for (const item of string.split(/\s+/)) {
			if (/^[a-z0-9_-]+$/i.test(item)) classes.add(item);
		}
	}
	if (field.select2) classes.add('sow-select2');
	return Array.from(classes).join(' ') || undefined;
}

function terms(text: string) {
	return text.normalize('NFKD').replace(/\p{M}/gu, '').toLocaleLowerCase().trim();
}

export function matchingChoices(options: Option[], raw: string) {
	const query = terms(raw);
	if (!query) return options;
	const words = query.split(/\s+/);
	return options.filter(([key, title]) => {
		const haystack = terms(title + ' ' + key);
		return words.every((word) => haystack.includes(word));
	});
}

// The browser reports only mounted options. Keep selections outside the
// current search without copying the query into the saved widget.
export function changeVisible(previous: string[], visible: Option[], chosen: string[]) {
	const seen = new Set(visible.map(([key]) => key));
	const selected = new Set(chosen);
	const kept = previous.filter((key) => !seen.has(key) || selected.has(key));
	return [...new Set([...kept, ...chosen])];
}
