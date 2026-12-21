/** Merge colors without changing the order of an earlier palette. */
export function swatches(global: string[] | false = [], local: string[] | false = []) {
	if (global === false || local === false) return [];
	const options = new Map<string, string>();
	for (const value of [
		...(Array.isArray(global) ? global : []),
		...(Array.isArray(local) ? local : []),
	]) {
		if (typeof value === 'string' && value && !options.has(value.toLowerCase()))
			options.set(value.toLowerCase(), value);
	}
	return Array.from(options.values());
}

/** Native color inputs need six hex digits. Reading a field never rewrites the saved string. */
export function editableColor(original: string) {
	const value = original.trim();
	const hex = /^#([a-f0-9]{3,4}|[a-f0-9]{6}|[a-f0-9]{8})$/i.exec(value)?.[1];
	if (hex) {
		const digits = hex.length < 5 ? [...hex].map((part) => part + part).join('') : hex;
		return {
			base: '#' + digits.slice(0, 6),
			opacity: parseInt(digits.slice(6) || 'ff', 16) / 255,
		};
	}
	const components =
		/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)(?:\s*,\s*(\d*\.?\d+))?\s*\)$/i.exec(value);
	if (!components) return null;
	const channels = components.slice(1, 4).map(Number);
	const opacity = Number(components[4] ?? 1);
	if (channels.some((channel) => channel > 255) || opacity > 1) return null;
	return {
		base: '#' + channels.map((channel) => channel.toString(16).padStart(2, '0')).join(''),
		opacity,
	};
}
export function withOpacity(base: string, value: number) {
	const channel = Math.round(Math.max(0, Math.min(1, value)) * 255);
	return base + (channel === 255 ? '' : channel.toString(16).padStart(2, '0'));
}
