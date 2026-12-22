const { useEffect, useState } = wp.element;
type Match = { value: string; label: string };
type Results = { choices: Match[]; unavailable: boolean };

export function FontNotice() {
	return (
		<p className="sowb-font-notice" role="status">
			{wp.i18n.__(
				'External Google Fonts are off. The selected font is saved and will display where it is available locally. An administrator can change this in Plugins → SiteOrigin Widgets.',
				'so-widgets-bundle',
			)}
		</p>
	);
}

export function FontField({
	descriptionId,
	id,
	value,
	onChange,
}: {
	id: string;
	descriptionId?: string;
	value: string;
	onChange: (value: string) => void;
}) {
	const [focused, setFocused] = useState(false);
	const [result, setResult] = useState<Results & { value: string }>();
	const system = window.sowbConfig.fonts;
	const query = value === 'default' ? '' : value.trim();
	useEffect(() => {
		if (!focused && (!query || system.includes(query))) return;
		const controller = new AbortController();
		const timer = setTimeout(() => {
			const params = new URLSearchParams({
				query: query.slice(0, 128),
				postId: String(window.sowbConfig.postId || 0),
			});
			wp.apiFetch<Results>({
				path: '/sowb/v2/fonts?' + params.toString(),
				signal: controller.signal,
			})
				.then((found) => {
					if (!controller.signal.aborted) setResult({ ...found, value: query });
				})
				.catch(() => {
					if (!controller.signal.aborted) setResult(undefined);
				});
		}, 180);
		return () => {
			clearTimeout(timer);
			controller.abort();
		};
	}, [query, focused, system]);
	const current = result?.value === query ? result : undefined;
	return (
		<>
			<input
				id={id}
				aria-describedby={descriptionId}
				type="text"
				list={id + '-choices'}
				placeholder={wp.i18n.__('Font family', 'so-widgets-bundle')}
				value={value}
				onFocus={() => setFocused(true)}
				onChange={(event) => onChange(event.target.value)}
			/>
			<datalist id={id + '-choices'}>
				<option value="default" />
				{(current?.choices || system.map((value) => ({ value, label: value }))).map(
					(option) => (
						<option key={option.value} value={option.value} label={option.label} />
					),
				)}
			</datalist>
			{current?.unavailable && <FontNotice />}
		</>
	);
}

/** The block canvas may live in an iframe, separate from its inspector. */
export function previewFonts(document: Document, sheets: string[]) {
	for (const href of sheets) {
		let url: URL;
		try {
			url = new URL(href, window.location.href);
		} catch {
			continue;
		}
		if (url.protocol !== 'https:' && url.origin !== window.location.origin) continue;
		if (
			Array.from(document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')).some(
				(link) => link.href === url.href,
			)
		)
			continue;
		const link = document.createElement('link');
		link.rel = 'stylesheet';
		link.href = url.href;
		link.dataset.sowbPreviewFont = 'true';
		document.head.append(link);
	}
}
