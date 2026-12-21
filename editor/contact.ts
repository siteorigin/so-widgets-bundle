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
function google(key: string) {
	if (window.grecaptcha?.ready) return Promise.resolve(window.grecaptcha);
	if (provider) return provider;
	provider = new Promise<Captcha>((resolve, reject) => {
		const script = document.createElement('script');
		script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
		script.async = true;
		script.onload = () => {
			const api = window.grecaptcha;
			if (api?.ready) api.ready(() => resolve(api));
			else reject();
		};
		script.onerror = () => {
			provider = undefined;
			reject();
		};
		document.head.append(script);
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
				event.preventDefault();
				if (pending) return;
				pending = true;
				google(sitekey)
					.then((api) => api.execute(sitekey, { action: 'sowb_contact' }))
					.then((token) => {
						if (signal.aborted) return;
						const response = document.createElement('input');
						response.type = 'hidden';
						response.name = 'g-recaptcha-response';
						response.value = token;
						area.replaceChildren(response);
						verified = true;
						host.requestSubmit();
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
