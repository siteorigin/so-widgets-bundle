import assert from 'node:assert/strict';
import test from 'node:test';
import { ClassicDrafts } from '../editor/classic-drafts.ts';

const name = 'widget-sow-editor[4][_sow_data]';
const base = 'widget-4-old';
const scope = 'first-user-blog-2-tab';
const text = { type: 'text', draft: true };
const fields = {
	title: text,
	text: { type: 'tinymce', draft: true },
	rows: {
		type: 'repeater',
		draft: true,
		fields: { title: text, content: { type: 'tinymce', draft: true } },
	},
	other: { type: 'text' },
	hide: { type: 'text', hidden: true, draft: true },
};
const source = {
	title: 'Original',
	text: 'Field notes',
	token: 'Must stay on server',
	rows: [],
	vendor: { retained: true },
};
function tab() {
	const data = new Map();
	const value = () => data.values().next().value;
	const storage = () => ({
		getItem: (key) => data.get(key) ?? null,
		setItem: (key, text) => data.set(key, text),
		removeItem: (key) => data.delete(key),
	});
	return { data, storage, value };
}
function interrupt(session = tab(), current = { ...source, title: 'Changed' }) {
	const drafts = new ClassicDrafts(scope);
	drafts.remember(name, base, source, current, fields);
	assert.equal(session.value(), undefined);
	drafts.handoff(session.storage, false);
	return session;
}
function reopen(session, account = scope, baseline = base, controls = fields) {
	const next = new ClassicDrafts(account);
	next.receive(session.storage);
	assert.equal(session.value(), undefined);
	const draft = next.offer(name, baseline, source, controls);
	assert.equal(next.offer(name, baseline, source, controls), undefined);
	return draft;
}

test('One-time handoff stores changed ordinary values and preserves data from the current form', () => {
	const rows = [{ title: 'Path B', content: '<p>Walk</p>' }, { title: 'Path A' }];
	const session = interrupt(tab(), { ...source, title: 'Changed', text: '<p>Wind</p>', rows });
	for (const value of ['Must stay on server', 'retained', 'Original', 'Field notes'])
		assert(!session.value().includes(value));
	const draft = reopen(session);
	assert.equal(draft.title, 'Changed');
	assert.equal(draft.vendor, source.vendor);
	assert.equal(draft.token, source.token);
	assert.equal(draft.text, '<p>Wind</p>');
	assert.equal(draft.text_selected_editor, 'html');
	assert.equal(draft.rows[0].content_selected_editor, 'html');
	assert.equal(draft.rows[1].title, 'Path A');
});

test('Use only the same site, account, permissions, original widget and control schema', () => {
	for (const changed of ['another-account', 'another-site', 'permissions-changed', ''])
		assert.equal(reopen(interrupt(), changed), undefined);
	assert.equal(reopen(interrupt(), scope, 'different-baseline'), undefined);
	assert.equal(reopen(interrupt(), scope, base, {}), undefined);
	const session = interrupt();
	const current = new ClassicDrafts(scope);
	current.receive(session.storage);
	assert.equal(current.offer('widget-42', base, source, fields), undefined);
	current.handoff(session.storage, false);
	assert.equal(session.value(), undefined, 'Never pass on a stale unmatched entry.');
});

test('No backups for private, hidden, credential, extension or undeclared controls', () => {
	for (const key of [
		'api_key',
		'secret',
		'password',
		'clientSecret',
		'customToken',
		'license_key',
		'private_note',
		'auth',
		'username',
		'headers',
		'email',
		'session',
		'cookie',
		'constructor',
		'__proto__',
	]) {
		const draft = new ClassicDrafts(scope);
		draft.remember(
			name,
			base,
			source,
			{ ...source, [key]: 'replacement' },
			{ ...fields, [key]: text },
		);
		assert.equal(draft.offer(name, base, source, fields), undefined, key);
	}
	for (const update of [
		{ other: 'Extension' },
		{ hide: 'Invisible' },
		{ extra: 32 },
		{ title: 'https://name:pass@example.org/route' },
		{ title: 'https://example.org/?api_key=test' },
		{ title: [] },
		{ rows: [{ title: 'Path', credentials: { private: true } }] },
		{ title: 'X'.repeat(140000) },
	]) {
		const session = interrupt(tab(), { ...source, ...update });
		assert.equal(session.value(), undefined);
	}
	const disabled = new ClassicDrafts('');
	disabled.remember(name, base, source, { ...source, title: 'No' }, fields);
	assert.equal(disabled.offer(name, base, source, fields), undefined);
});

test('Discard, undo, persisted page restoration and unavailable storage', () => {
	const book = new ClassicDrafts(scope);
	const session = tab();
	const write = () => book.remember(name, base, source, { ...source, title: 'Changed' }, fields);
	write();
	book.forget(name);
	assert.equal(book.offer(name, base, source, fields), undefined);
	write();
	book.remember(name, base, source, source, fields);
	assert.equal(book.offer(name, base, source, fields), undefined);
	write();
	book.handoff(session.storage, true);
	assert.equal(session.value(), undefined);
	assert.equal(book.offer(name, base, source, fields).title, 'Changed');
	const unavailable = () => {
		throw new Error('Disabled');
	};
	const full = () => ({
		setItem() {
			throw new Error('Quota');
		},
	});
	write();
	book.receive(unavailable);
	book.handoff(unavailable, false);
	book.handoff(full, false);
	assert.equal(book.offer(name, base, source, fields).title, 'Changed');
});

test('Reject malformed, expired or modified handoffs without disturbing other tab data', () => {
	for (const edit of [
		() => '{',
		() => JSON.stringify({ scope, entries: [null] }),
		(payload) => {
			payload.entries[0][1].time -= 360000;
			return JSON.stringify(payload);
		},
		(payload) => {
			payload.entries[0][1].patch = { other: 'Unexpected' };
			return JSON.stringify(payload);
		},
		(payload) => {
			payload.entries[0][1].patch = { text: [] };
			return JSON.stringify(payload);
		},
	]) {
		const session = interrupt();
		const key = session.data.keys().next().value;
		session.data.set(key, edit(JSON.parse(session.value())));
		session.data.set('another-editor', 'intact');
		const book = new ClassicDrafts(scope);
		book.receive(session.storage);
		assert.equal(book.offer(name, base, source, fields), undefined);
		assert.deepEqual([...session.data.keys()], ['another-editor']);
	}
});
test('Edits after Save belong to the next version only when WordPress returned exactly what was submitted', () => {
	const initial = { title: 'A', text: 'First', _sow_form_timestamp: 1 };
	const sent = { ...initial, title: 'B' };
	const returned = { text: 'First', title: 'B', _sow_form_timestamp: 2 };
	const edit = () => {
		const book = new ClassicDrafts(scope);
		book.submit(name, base, sent, fields);
		book.remember(name, base, initial, { ...sent, title: 'A' }, fields);
		return book;
	};
	assert.equal(
		edit().offer(name, 'second', returned, fields).title,
		'A',
		'A quick change back to the original text also counts.',
	);
	assert.equal(edit().offer(name, 'second', { ...returned, title: 'X' }, fields), undefined);
	assert.equal(
		edit().offer(name, 'second', { ...returned, other: 'Extra value' }, fields),
		undefined,
	);
	const saving = edit();
	saving.forget(name);
	assert.equal(saving.offer(name, 'second', returned, fields), undefined);
	const tabState = tab();
	edit().handoff(tabState.storage, false);
	assert.equal(tabState.value(), undefined, 'A temporary request copy is confined to this page.');
});
