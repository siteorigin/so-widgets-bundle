import { dialogCommand, localHistory } from './form-extensions.ts';
import { attachment, results, stockEndpoint } from './stock-data.ts';
import type { StockResults } from './stock-data.ts';
import type { MediaItem } from './pickers.tsx';

const { Modal, Spinner } = wp.components;
const { useEffect, useRef, useState } = wp.element;

type Job = 'search' | 'import';
export function StockPicker({
	select,
	close,
}: {
	select: (file: MediaItem) => void;
	close: () => void;
}) {
	const descriptionId = 'sowb-search-' + wp.element.useId();
	const [query, setQuery] = useState('');
	const [term, setTerm] = useState('');
	const [data, setData] = useState<StockResults>();
	const [selected, setSelected] = useState<number>();
	const [busy, setBusy] = useState<Job>();
	const [error, setError] = useState('');
	const pending = useRef<AbortController | undefined>(undefined);
	useEffect(
		() => () => {
			pending.current?.abort();
			pending.current = undefined;
		},
		[],
	);
	const chosen = selected === undefined ? undefined : data?.items[selected];
	const send = async (
		job: Job,
		fields: Record<string, string>,
		complete: (data: unknown) => void,
	) => {
		if (pending.current) return;
		const controller = new AbortController();
		pending.current = controller;
		const timer = setTimeout(() => controller.abort(), 30000);
		const config = window.sowbConfig;
		setBusy(job);
		setError('');
		try {
			const endpoint = stockEndpoint(config, window.location.href);
			if (!endpoint) throw new Error();
			const response = await fetch(endpoint, {
				method: 'POST',
				credentials: 'same-origin',
				mode: 'same-origin',
				redirect: 'error',
				signal: controller.signal,
				body: new URLSearchParams({
					...fields,
					action: 'so_widgets_image_' + job,
					_sononce: config.nonces?.images || '',
				}),
			});
			if (!response.ok) throw new Error();
			const data = await response.json();
			if (pending.current === controller) complete(data);
		} catch {
			if (pending.current === controller)
				setError(
					job === 'import'
						? wp.i18n.__(
								'Import could not be confirmed. Check the Media Library before trying again.',
								'so-widgets-bundle',
							)
						: wp.i18n.__(
								'Image search is temporarily unavailable. Try the Media Library.',
								'so-widgets-bundle',
							),
				);
		} finally {
			clearTimeout(timer);
			if (pending.current === controller) {
				pending.current = undefined;
				setBusy(undefined);
			}
		}
	};
	const search = (value: string, page = 1) => {
		const q = value.trim();
		if (!q || pending.current) return;
		setSelected(undefined);
		void send('search', { q, page: String(page) }, (reply) => {
			const output = results(reply);
			setData(output);
			setTerm(q);
			setQuery(q);
		});
	};
	const save = () => {
		if (!chosen) return;
		void send(
			'import',
			{
				post_id: String(window.sowbConfig.postId || 0),
				full_url: chosen.full,
				import_signature: chosen.token,
			},
			(reply) => {
				select(attachment(reply));
				close();
			},
		);
	};
	return (
		<Modal
			className="sowb-stock-modal"
			overlayClassName="sowb-icon-overlay"
			title={wp.i18n.__('Image Search', 'so-widgets-bundle')}
			onKeyDown={dialogCommand}
			onRequestClose={close}
		>
			<div className="sowb-stock" onKeyDown={localHistory}>
				<p id={descriptionId}>
					{wp.i18n.__(
						'Searching sends your keywords to SiteOrigin. Previews load from Pixabay. Importing adds the selected image to your Media Library.',
						'so-widgets-bundle',
					)}{' '}
					<a
						href="https://pixabay.com/service/terms/"
						target="_blank"
						rel="noopener noreferrer"
					>
						{wp.i18n.__('Pixabay terms', 'so-widgets-bundle')}
					</a>
				</p>
				<div className="sowb-controls" role="search">
					<input
						type="search"
						aria-label={wp.i18n.__('Image keywords', 'so-widgets-bundle')}
						aria-describedby={descriptionId}
						value={query}
						maxLength={100}
						disabled={!!busy}
						onChange={(event) => setQuery(event.target.value)}
						onKeyDown={(event) => {
							if (event.key === 'Enter' && !event.nativeEvent.isComposing) {
								event.preventDefault();
								event.stopPropagation();
								search(query);
							}
						}}
					/>
					<button
						type="button"
						className="button"
						disabled={!query.trim() || !!busy}
						onClick={() => search(query)}
					>
						{wp.i18n.__('Search images', 'so-widgets-bundle')}
					</button>
				</div>
				{error && <p role="alert">{error}</p>}
				<div role="status" aria-live="polite">
					{busy ? (
						<>
							<Spinner />
							{busy === 'search'
								? wp.i18n.__('Searching…', 'so-widgets-bundle')
								: wp.i18n.__('Importing image…', 'so-widgets-bundle')}
						</>
					) : (
						data &&
						(data.items.length
							? wp.i18n.sprintf(
									wp.i18n.__('Results for %1$s, page %2$d', 'so-widgets-bundle'),
									term,
									data.page,
								)
							: wp.i18n.__(
									'No images found. Try different keywords.',
									'so-widgets-bundle',
								))
					)}
				</div>
				{data && (
					<>
						<div className="sowb-stock-words">
							{data.keywords.map((word) => (
								<button
									type="button"
									className="button-link"
									key={word}
									disabled={!!busy}
									onClick={() => search(word)}
								>
									{word}
								</button>
							))}
						</div>
						<div className="sowb-stock-list">
							{data.items.map((item, index) => (
								<button
									type="button"
									key={index}
									aria-pressed={selected === index}
									disabled={!!busy}
									aria-label={
										item.title ||
										wp.i18n.sprintf(
											wp.i18n.__('Image %d', 'so-widgets-bundle'),
											index + 1,
										)
									}
									onClick={() => setSelected(index)}
								>
									{item.thumbnail ? (
										<img
											referrerPolicy="no-referrer"
											loading="lazy"
											src={item.thumbnail}
											alt=""
										/>
									) : (
										item.title || index + 1
									)}
								</button>
							))}
						</div>
						{(data.page > 1 || data.pages > 1) && (
							<div className="sowb-controls">
								<button
									type="button"
									className="button"
									disabled={!!busy || data.page <= 1}
									onClick={() => search(term, data.page - 1)}
								>
									{wp.i18n.__('Previous images', 'so-widgets-bundle')}
								</button>
								<button
									type="button"
									className="button"
									disabled={!!busy || data.page >= data.pages}
									onClick={() => search(term, data.page + 1)}
								>
									{wp.i18n.__('Next images', 'so-widgets-bundle')}
								</button>
							</div>
						)}
					</>
				)}
				{chosen && (
					<div className="sowb-stock-preview">
						{chosen.preview && (
							<img
								referrerPolicy="no-referrer"
								src={chosen.preview}
								alt={chosen.title}
							/>
						)}
						<div className="sowb-controls">
							{chosen.link && (
								<a href={chosen.link} target="_blank" rel="noopener noreferrer">
									{wp.i18n.__('View image details', 'so-widgets-bundle')}
								</a>
							)}
							<button
								type="button"
								className="button button-primary"
								disabled={!!busy}
								onClick={save}
							>
								{wp.i18n.__('Import image', 'so-widgets-bundle')}
							</button>
						</div>
					</div>
				)}
			</div>
		</Modal>
	);
}
