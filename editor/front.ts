/** Browser enhancements remain optional. Each widget also has a static presentation. */
function initialize(scope: Document | Element) {
	scope
		.querySelectorAll<HTMLInputElement>('.sow-contact-form input[name="sowb_browser"]')
		.forEach((field) => {
			field.value = '1';
		});
	scope
		.querySelector<HTMLElement>(
			'.sow-contact-submitted .sow-form-errors,.sow-contact-form-success.sow-contact-submitted',
		)
		?.focus();
}
if (document.readyState === 'loading')
	document.addEventListener('DOMContentLoaded', () => initialize(document), { once: true });
else initialize(document);
