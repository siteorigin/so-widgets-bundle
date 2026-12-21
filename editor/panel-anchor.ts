/** WordPress may store a sanitized title as a percent-encoded UTF-8 slug. */
function decoded(value: string) {
	try {
		return decodeURIComponent(value).normalize('NFC');
	} catch {
		return '';
	}
}

export function panelIndex(hash: string, choices: string[], accordion = false) {
	if (!hash || hash === '#') return -1;
	const name = decoded(hash.startsWith('#') ? hash.slice(1) : hash).toLowerCase();
	if (!name) return -1;
	const slugs = choices.map((choice) => decoded(choice).toLowerCase());
	const direct = slugs.indexOf(name);
	if (direct >= 0 || !accordion) return direct;

	// A repeated accordion title once gained its row index and a fresh
	// thirteen-digit hexadecimal suffix on every render. Match a saved
	// link only when the position and original title still describe it.
	const old = /^(.+)-([0-9]+)-[0-9a-f]{13}$/.exec(name);
	if (!old) return -1;
	const index = Number(old[2]);
	if (index <= 0 || index >= slugs.length || slugs[index] !== old[1] + '-' + index) return -1;
	const first = slugs.indexOf(old[1]);
	return first >= 0 && first < index ? index : -1;
}
