import assert from 'node:assert/strict';
import test from 'node:test';
import { attachment, results, stockAddress, stockEndpoint } from '../editor/stock-data.ts';

const site = 'https://example.org/network/wp-admin/post.php';
const ajax = '/network/wp-admin/admin-ajax.php';
const settings = { ajax, nonces: { images: 'fixture' }, media: true };
const photo = 'https://cdn.pixabay.com/photo/river-test.jpg';
test('use an authorized same-origin WordPress endpoint or offer no search', () => {
	assert.equal(stockEndpoint(settings, site), 'https://example.org' + ajax);
	for (const overrides of [
		{ media: false },
		{ nonces: {} },
		{ nonces: { images: '' } },
		{ ajax: '' },
		{ ajax: 'https://other.example.org/ajax' },
		{ ajax: 'invalid://site' },
	])
		assert.equal(stockEndpoint({ ...settings, ...overrides }, site), '');
});
test('read only signed image choices and supported HTTPS preview hosts', () => {
	assert.equal(stockAddress(photo), photo);
	for (const raw of [
		null,
		{},
		false,
		'',
		'/image.jpg',
		'http://cdn.pixabay.com/photo/a.jpg',
		'https://example.org/photo/a.jpg',
	])
		assert.equal(stockAddress(raw), '');
	const data = results({
		items: [
			{
				full_url: photo,
				import_signature: 'fixture',
				tags: 'River',
				thumbnail: 'https://example.org/photo.jpg',
			},
			{ full_url: 'https://example.org/river.jpg', import_signature: 'other' },
			{ full_url: photo },
			null,
		],
		keywords: ['Water', 'River', 'Water', null],
		page: '2',
		pages: 3,
	});
	assert.deepEqual(data, {
		page: 2,
		pages: 3,
		keywords: ['Water', 'River'],
		items: [
			{ full: photo, token: 'fixture', link: '', thumbnail: '', preview: '', title: 'River' },
		],
	});
	for (const failure of [
		null,
		{},
		{ error: true },
		{ items: [], page: 1, pages: 0 },
		{ items: {}, page: 1, pages: 1 },
	])
		assert.throws(() => results(failure));
});
test('the selected file always belongs to the local WordPress media response', () => {
	const saved = {
		error: false,
		attachment_id: '71',
		url: 'https://example.org/uploads/image.jpg',
		full_url: photo,
	};
	assert.deepEqual(attachment(saved), { id: 71, url: saved.url });
	assert.deepEqual(attachment({ ...saved, url: undefined }), { id: 71, url: '' });
	for (const change of [
		{ error: true },
		{ attachment_id: 0 },
		{ attachment_id: '9999999999999999999999999' },
		{ attachment_id: 'unknown' },
	])
		assert.throws(() => attachment({ ...saved, ...change }));
});
