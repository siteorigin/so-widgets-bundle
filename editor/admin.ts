/** Keep filters independent of the submitted checkboxes, including hidden selections. */
wp.domReady(() => {
	const admin = document.querySelector('.sowb-admin');
	const board = admin?.querySelector<HTMLElement>('.sowb-admin-grid');
	const toolbar = admin?.querySelector<HTMLElement>('.sowb-admin-actions');
	const search = toolbar?.querySelector<HTMLInputElement>('input[type=search]');
	const results = admin?.querySelector<HTMLElement>('.sowb-results');
	if (!board || !toolbar || !search || !results) return;
	const filters = toolbar.querySelectorAll<HTMLButtonElement>('[data-filter]');
	const views = toolbar.querySelectorAll<HTMLButtonElement>('[data-view]');
	const bulk = toolbar.querySelectorAll<HTMLButtonElement>('[data-enable]');
	const cards = Array.from(board.querySelectorAll<HTMLElement>('article'), (card) => ({
		card,
		name: card.querySelector('h2')?.textContent?.toLowerCase() ?? '',
		input: card.querySelector<HTMLInputElement>('input[type=checkbox]'),
	}));
	let filter = 'all';
	const update = () => {
		const query = search.value.trim().toLowerCase();
		const counts: Record<string, number> = { all: 0, enabled: 0, disabled: 0 };
		let available = false;
		for (const { card, name, input } of cards) {
			const active = input?.checked ?? card.dataset.active === '1';
			const state = active ? 'enabled' : 'disabled';
			const matches = name.includes(query);
			if (matches) {
				counts.all++;
				counts[state]++;
			}
			card.hidden = !matches || (filter !== 'all' && filter !== state);
			if (!card.hidden && input) available = true;
		}
		for (const button of filters) {
			const key = button.dataset.filter!;
			button.setAttribute('aria-pressed', String(key === filter));
			button.querySelector('span')!.textContent = String(counts[key]);
		}
		for (const button of bulk) button.disabled = !available;
		const count = counts[filter];
		results.classList.toggle('screen-reader-text', count > 0);
		results.textContent = count
			? wp.i18n.sprintf(
					wp.i18n._n(
						'%d matching widget',
						'%d matching widgets',
						count,
						'so-widgets-bundle',
					),
					count,
				)
			: wp.i18n.__('No widgets match these filters.', 'so-widgets-bundle');
	};
	search.addEventListener('input', update);
	search.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') event.preventDefault();
	});
	for (const button of filters)
		button.addEventListener('click', () => {
			filter = button.dataset.filter!;
			update();
		});
	for (const button of bulk)
		button.addEventListener('click', () => {
			for (const { card, input } of cards)
				if (!card.hidden && input) input.checked = button.dataset.enable === '1';
			update();
			if (button.disabled)
				toolbar
					.querySelector<HTMLButtonElement>('[data-filter][aria-pressed=true]')
					?.focus();
		});
	cards.forEach(({ card, input }, index) => {
		input?.addEventListener('change', () => {
			update();
			if (!card.hidden) return;
			// Moving out of the selected group must not strand keyboard focus.
			const next = cards.find((item, i) => i > index && !item.card.hidden && item.input);
			const previous = cards
				.slice(0, index)
				.reverse()
				.find((item) => !item.card.hidden && item.input);
			(next?.input ?? previous?.input ?? search).focus();
		});
	});
	const setView = (key: string) => {
		board.classList.toggle('is-compact', key === 'list');
		for (const view of views)
			view.setAttribute('aria-pressed', String(view.dataset.view === key));
	};
	const preference = 'sowb.widgets.view';
	let first = 'grid';
	try {
		if (localStorage.getItem(preference) === 'list') first = 'list';
	} catch {
		// Storage is optional, including in private browsing.
	}
	setView(first);
	for (const button of views)
		button.addEventListener('click', () => {
			const key = button.dataset.view!;
			setView(key);
			try {
				localStorage.setItem(preference, key);
			} catch {
				// The selected view still works for this page.
			}
		});
	update();
	toolbar.querySelectorAll<HTMLElement>('[hidden]').forEach((group) => (group.hidden = false));
});
