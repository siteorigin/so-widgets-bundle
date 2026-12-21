import { isHTML } from './dom.ts';

/**
 * The original select remains the form control. The optional search field has
 * no name, so a partial query cannot replace a visitor's actual choices.
 */
const mounted = new WeakSet<HTMLSelectElement>();

function attach(select: HTMLSelectElement) {
	const form = select.form;
	if (!form || !select.multiple || !select.id || mounted.has(select) || select.hidden) return;
	const document = select.ownerDocument;
	const controller = new AbortController();
	const { signal } = controller;
	const create = (className: string) => {
		const element = document.createElement('div');
		element.className = className;
		return element;
	};
	const holder = create('sow-choice-picker');
	const line = create('sow-choice-line');
	const picked = create('sow-choice-values');
	const list = create('sow-choice-list');
	const status = create('sow-choice-status');
	const query = document.createElement('input');
	const prefix = select.id + '-choice-';
	const labels = Array.from(select.labels);
	const required = select.required;
	const placeholder = select.dataset.sowPlaceholder || '';
	const remove = select.dataset.sowChoices || '%s';

	holder.style.cssText = select.style.cssText;
	holder.style.removeProperty('height');
	line.append(picked, query);
	holder.append(line, list, status);
	status.setAttribute('role', 'status');
	list.id = prefix + 'list';
	list.setAttribute('role', 'listbox');
	list.setAttribute('aria-multiselectable', 'true');
	list.hidden = true;
	query.type = 'text';
	query.id = prefix + 'search';
	query.autocomplete = 'off';
	query.spellcheck = false;
	query.setAttribute('role', 'combobox');
	query.setAttribute('aria-controls', list.id);
	query.setAttribute('aria-expanded', 'false');
	query.setAttribute('aria-autocomplete', 'list');
	query.setAttribute('aria-required', String(required));
	const title =
		labels.map((item) => item.textContent?.trim()).join(' ') || placeholder || select.name;
	list.setAttribute('aria-label', title);
	if (!labels.length) query.setAttribute('aria-label', title);
	for (const name of ['aria-invalid', 'aria-describedby']) {
		const value = select.getAttribute(name);
		if (value) query.setAttribute(name, value);
	}

	let active = -1;
	let choices: HTMLOptionElement[] = [];
	const close = () => {
		active = -1;
		list.hidden = true;
		query.setAttribute('aria-expanded', 'false');
		query.removeAttribute('aria-activedescendant');
		status.textContent = '';
	};
	function highlight(index: number) {
		list.children[active]?.classList.remove('sow-active');
		active = index;
		const item = list.children[active];
		if (!item) {
			query.removeAttribute('aria-activedescendant');
			return;
		}
		item.classList.add('sow-active');
		query.setAttribute('aria-activedescendant', item.id);
		if (isHTML(item)) {
			if (item.offsetTop < list.scrollTop) list.scrollTop = item.offsetTop;
			else if (item.offsetTop + item.offsetHeight > list.scrollTop + list.clientHeight) {
				list.scrollTop = item.offsetTop + item.offsetHeight - list.clientHeight;
			}
		}
	}
	function show(end = false) {
		if (query.disabled) return;
		const search = query.value.trim().toLocaleLowerCase();
		choices = Array.from(select.options).filter(
			(option) =>
				!option.disabled &&
				!option.hidden &&
				option.label.toLocaleLowerCase().includes(search),
		);
		list.replaceChildren();
		const rows = document.createDocumentFragment();
		for (const [index, option] of choices.entries()) {
			const item = create('sow-choice-entry');
			item.id = prefix + option.index;
			item.textContent = option.label;
			item.dataset.choice = String(index);
			item.setAttribute('role', 'option');
			item.setAttribute('aria-selected', String(option.selected));
			rows.append(item);
		}
		list.append(rows);
		status.textContent = choices.length ? '' : select.dataset.sowEmpty || '';
		list.hidden = false;
		query.setAttribute('aria-expanded', 'true');
		highlight(end ? choices.length - 1 : 0);
	}
	function validity() {
		const missing = required && !select.selectedOptions.length;
		query.required = missing;
		query.setCustomValidity(missing ? select.dataset.sowRequired || '' : '');
	}
	function change(option?: HTMLOptionElement) {
		if (!option || option.disabled || select.disabled) return;
		option.selected = !option.selected;
		query.value = '';
		query.focus({ preventScroll: true });
		close();
		for (const name of ['input', 'change'])
			select.dispatchEvent(new Event(name, { bubbles: true }));
	}
	function sync() {
		query.disabled = select.disabled;
		query.placeholder = select.selectedOptions.length ? '' : placeholder;
		picked.replaceChildren();
		for (const option of select.selectedOptions) {
			const token = document.createElement('button');
			token.type = 'button';
			token.disabled = select.disabled || option.disabled;
			token.textContent = option.label;
			token.setAttribute(
				'aria-label',
				remove.replace(/%(?:1\$)?s/, () => option.label),
			);
			token.addEventListener('click', () => change(option));
			picked.append(token);
		}
		validity();
		if (!list.hidden) show();
	}

	line.addEventListener('click', (event) => {
		if (isHTML(event.target) && !event.target.closest('button')) {
			query.focus();
			if (list.hidden) show();
		}
	});
	list.addEventListener('mousedown', (event) => event.preventDefault());
	list.addEventListener('click', (event) => {
		if (isHTML(event.target)) change(choices[Number(event.target.dataset.choice)]);
	});
	holder.addEventListener('focusout', (event) => {
		if (isHTML(event.relatedTarget) && holder.contains(event.relatedTarget)) return;
		query.value = '';
		close();
	});
	query.addEventListener('input', () => show());
	query.addEventListener('keydown', (event) => {
		if (event.isComposing || event.ctrlKey || event.metaKey) return;
		const key = event.key;
		if (key === 'ArrowDown' || key === 'ArrowUp') {
			const next = key === 'ArrowDown' ? 1 : -1;
			if (list.hidden) show(next < 0);
			else if (choices.length) highlight((active + choices.length + next) % choices.length);
		} else if (key === 'Enter' && !list.hidden) {
			change(choices[active]);
		} else if (key === 'Escape' && !list.hidden) {
			query.value = '';
			close();
			event.stopPropagation();
		} else if (key === 'Backspace' && !query.value && select.selectedOptions.length) {
			change(select.selectedOptions[select.selectedOptions.length - 1]);
		} else return;
		event.preventDefault();
	});
	select.addEventListener('change', sync, { signal });
	form.addEventListener(
		'reset',
		() =>
			queueMicrotask(() => {
				if (signal.aborted) return;
				query.value = '';
				close();
				sync();
			}),
		{ signal },
	);
	form.addEventListener(
		'click',
		(event) => {
			if (
				isHTML(event.target) &&
				event.target.closest('a')?.getAttribute('href') === '#' + select.id
			) {
				event.preventDefault();
				query.focus();
			}
		},
		{ signal },
	);

	mounted.add(select);
	select.after(holder);
	select.hidden = true;
	select.required = false;
	for (const label of labels) {
		label.htmlFor = query.id;
		if (placeholder) label.classList.add('sow-choice-placeholder');
	}
	sync();
	const observer = new MutationObserver(sync);
	observer.observe(select, {
		attributes: true,
		attributeFilter: ['disabled', 'selected', 'label', 'value'],
		childList: true,
		subtree: true,
	});
	select.addEventListener(
		'sowb:removed',
		() => {
			controller.abort();
			observer.disconnect();
			select.required = required;
			select.hidden = false;
			for (const label of labels) {
				label.htmlFor = select.id;
				label.classList.remove('sow-choice-placeholder');
			}
			holder.remove();
			mounted.delete(select);
		},
		{ once: true },
	);
}

const selector = 'select[multiple][data-sow-choices]';
document.addEventListener('sowb:ready', (event) => {
	if (isHTML(event.target) && event.target.matches(selector))
		attach(event.target as HTMLSelectElement);
});
document.querySelectorAll<HTMLSelectElement>(selector).forEach(attach);
