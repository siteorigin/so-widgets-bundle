/**
 * One scheduler per mounted block. Waiting one task lets Gutenberg settle its
 * initial context and lets React cancel a repeated mount before a request starts.
 * Once started, only edits to the same preview need a typing delay.
 */
export function previewScheduler() {
	let active = '';
	let attempt = -1;
	return (source: string, retry: number, request: (signal: AbortSignal) => void) => {
		const controller = new AbortController();
		const delay = source === active && attempt === retry ? 280 : 0;
		const timer = setTimeout(() => {
			active = source;
			attempt = retry;
			request(controller.signal);
		}, delay);
		return () => {
			clearTimeout(timer);
			controller.abort();
		};
	};
}
