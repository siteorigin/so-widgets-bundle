/**
 * Compatibility for existing widgets. This bundle has no provider imports.
 * A missing provider or a failed call must leave native navigation and form
 * submission alone, even when an old action requested "return false".
 */
type InstalledProviders = {
	PUM?: { open(id: number): void };
	Calendly?: { initPopupWidget(options: { url: string }): void };
	ga?: (command: 'send', type: 'event', category: string, action: string, label?: string) => void;
	gtag?: (command: 'event', event: string, details?: Record<string, string>) => void;
	fbq?: (command: 'track', event: string) => void;
	dataLayer?: { event: string }[];
};

const label = (value: unknown): value is string =>
	typeof value === 'string' && /^[a-zA-Z0-9_ .:&/+-]{1,128}$/.test(value);
const eventName = (value: unknown): value is string =>
	typeof value === 'string' && /^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/.test(value);

function details(value: unknown): value is Record<string, string> {
	if (typeof value !== 'object' || !value || Array.isArray(value)) return false;
	const fields = Object.entries(value);
	return (
		fields.length > 0 &&
		fields.every(
			([key, text]) => (key === 'event_category' || key === 'event_label') && label(text),
		)
	);
}

/** The only possible calls are listed explicitly. Never resolve a name from the DOM. */
export function shouldCancel(raw: string, providers: InstalledProviders): boolean {
	if (!raw || raw.length > 1024) return false;
	try {
		const action: unknown = JSON.parse(raw);
		if (!Array.isArray(action) || typeof action[1] !== 'boolean') return false;
		const [kind, stop, first, second, third] = action;
		switch (kind) {
			case 'popup':
				if (
					action.length !== 3 ||
					!Number.isInteger(first) ||
					first < 1 ||
					first > 999999999 ||
					typeof providers.PUM?.open !== 'function'
				)
					return false;
				providers.PUM.open(first);
				break;
			case 'calendar':
				if (
					action.length !== 3 ||
					!label(first) ||
					!/^https:\/\/calendly\.com\/[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)?\/?$/.test(
						first,
					) ||
					typeof providers.Calendly?.initPopupWidget !== 'function'
				)
					return false;
				providers.Calendly.initPopupWidget({ url: first });
				break;
			case 'analytics':
				if (!label(first) || !label(second) || typeof providers.ga !== 'function')
					return false;
				if (action.length === 5 && label(third))
					providers.ga('send', 'event', first, second, third);
				else if (action.length === 4) providers.ga('send', 'event', first, second);
				else return false;
				break;
			case 'tag':
				if (!eventName(first) || typeof providers.gtag !== 'function') return false;
				if (action.length === 4 && details(second)) providers.gtag('event', first, second);
				else if (action.length === 3) providers.gtag('event', first);
				else return false;
				break;
			case 'pixel':
				if (action.length !== 3 || !eventName(first) || typeof providers.fbq !== 'function')
					return false;
				providers.fbq('track', first);
				break;
			case 'layer':
				if (action.length !== 3 || !eventName(first) || !Array.isArray(providers.dataLayer))
					return false;
				providers.dataLayer.push({ event: first });
				break;
			default:
				return false;
		}
		return stop;
	} catch {
		return false;
	}
}

if (typeof document !== 'undefined') {
	const button = '.ow-button-base a.sowb-button[data-sow-action]';
	const submit = 'form.sow-contact-form button.sow-submit[data-sow-action]';
	document.addEventListener('click', (event) => {
		if (event.defaultPrevented || !(event.target instanceof Element)) return;
		const item = event.target.closest<HTMLElement>(button + ',' + submit);
		if (item && shouldCancel(item.dataset.sowAction || '', window as InstalledProviders))
			event.preventDefault();
	});
	// A popup may have no destination. Preserve anchor styling for classic themes.
	document.addEventListener('keydown', (event) => {
		if (event.defaultPrevented || event.repeat || (event.key !== ' ' && event.key !== 'Enter'))
			return;
		const item = event.target;
		if (item instanceof HTMLElement && item.matches(button + '[role="button"]:not([href])')) {
			event.preventDefault();
			item.click();
		}
	});
}
