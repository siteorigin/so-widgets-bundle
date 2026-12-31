import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';

/** A literal URL in the saved comment or body can be consumed by Unwind's Video template. */
export async function videoArticle({ wp, session, page, load, save }) {
	const fixture = fileURLToPath(new URL('fixtures/video-article.php', import.meta.url));
	const run = (action) =>
		wp(
			'eval-file',
			fixture,
			action,
			session,
			...(action === 'read'
				? ['--skip-plugins=so-widgets-bundle,siteorigin-panels,siteorigin-premium']
				: []),
		);
	try {
		const post = JSON.parse(run('seed'));
		for (const day of ['First day', 'Second day']) {
			const status = await load(post, 3);
			assert.equal(status.portable, 3);
			const { raw, body } = JSON.parse(run('read'));
			assert.doesNotMatch(raw, /https?:\/\//i);
			const result = await page.evaluate(
				({ body, day }) => {
					const store = wp.data.select('core/block-editor');
					const article = document.createElement('template');
					article.innerHTML = body;
					const get = (name) => article.content.querySelector(name)?.getAttribute('src');
					const [button, image, video, paragraph] = store.getBlocks();
					const links = Array.from(article.content.querySelectorAll('a'), (a) =>
						a.getAttribute('href'),
					);
					const loaded = {
						name: button.name,
						links,
						day: article.content.textContent.includes(day),
						image: get('img'),
						video: get('video source') || get('video'),
						target: button.attributes.widgetData.url,
						photo: image.attributes.widgetData.image_fallback,
						movie: video.attributes.widgetData.video.self_sources[0]
							.self_video_fallback,
					};
					if (day === 'First day' && paragraph.name === 'core/paragraph') {
						wp.data
							.dispatch('core/block-editor')
							.updateBlockAttributes(paragraph.clientId, { content: 'Second day' });
					}
					return loaded;
				},
				{ body, day },
			);
			assert.equal(result.name, 'sowb/widget-block');
			assert.equal(result.day, true);
			assert.equal(result.target, post.link);
			assert.equal(result.photo, post.photo);
			assert.equal(result.movie, post.movie);
			assert.equal(result.links.filter((value) => value === post.link).length, 2);
			assert.equal(result.image, post.photo);
			assert.equal(result.video, post.movie);
			if (day === 'First day') await save();
		}
		console.log(
			'Reopened three Unwind Video widgets and verified the plugin-free links after editing a paragraph.',
		);
	} finally {
		run('cleanup');
	}
}
