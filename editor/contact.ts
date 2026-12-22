import { isForm } from './dom.ts';
type Captcha = {
	ready(callback: () => void): void;
	render(node: HTMLElement, options: object): number;
	execute(key: string, options: object): Promise<string>;
};
declare global {
	interface Window {
		grecaptcha?: Captcha;
	}
}

let provider: Promise<Captcha> | undefined;
// A theme can install a queue with only ready() while the provider loads.
// Read the live object again when the callback runs.
function ready() {
	return new Promise<Captcha>((resolve, reject) => {
		const api = window.grecaptcha;
		if (!api?.ready) return reject();
		api.ready(() => {
			const loaded = window.grecaptcha;
			if (loaded) resolve(loaded);
			else reject();
		});
	});
}

function google(key: string) {
	if (provider) return provider;
	if (window.grecaptcha?.ready) return ready();
	provider = new Promise<Captcha>((resolve, reject) => {
		const script = document.createElement('script');
		script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
		script.async = true;
		script.onload = () => resolve(ready());
		script.onerror = () => reject();
		document.head.append(script);
	}).catch((error: unknown) => {
		provider = undefined;
		throw error;
	});
	return provider;
}

export function contact(host: HTMLElement, signal: AbortSignal) {
	if (!isForm(host)) return;
	const check = host.querySelector<HTMLInputElement>('input[name="sowb_browser"]');
	if (check) check.value = '1';
	const area = host.querySelector<HTMLElement>('.sow-recaptcha');
	if (!area) return;
	const { sitekey, version, theme, size, type } = area.dataset;
	if (!sitekey) return;
	const failed = () => {
		if (signal.aborted) return;
		if (area.dataset.error) area.textContent = area.dataset.error;
		area.setAttribute('role', 'alert');
	};
	if (version === 'v2') {
		google('explicit')
			.then((api) => {
				if (!signal.aborted) api.render(area, { sitekey, theme, size, type });
			})
			.catch(failed);
	} else if (version === 'v3') {
		let pending = false,
			verified = false;
		host.addEventListener(
			'submit',
			(event) => {
				if (verified) {
					verified = false;
					return;
				}
				if (event.defaultPrevented) return;
				event.preventDefault();
				if (pending) return;
				pending = true;
				google(sitekey)
					.then((api) =>
						signal.aborted ? '' : api.execute(sitekey, { action: 'sowb_contact' }),
					)
					.then((token) => {
						if (signal.aborted) return;
						if (!token) return failed();
						const response = document.createElement('input');
						response.type = 'hidden';
						response.name = 'g-recaptcha-response';
						response.value = token;
						area.replaceChildren(response);
						area.removeAttribute('role');
						verified = true;
						try {
							const button = event.submitter as
								HTMLButtonElement | HTMLInputElement | null;
							host.requestSubmit(button?.form === host ? button : undefined);
						} finally {
							// Native validation may prevent the follow-up submit event
							// if a required field changed during verification.
							verified = false;
						}
					})
					.catch(failed)
					.finally(() => {
						pending = false;
					});
			},
			{ signal },
		);
	}
}
