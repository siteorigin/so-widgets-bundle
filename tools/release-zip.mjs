import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { createRequire } from 'node:module';
import { buffer } from 'node:stream/consumers';
import { deflateRawSync } from 'node:zlib';

const require = createRequire(import.meta.url);

// PHP uses insertion order for choices, including numeric keys. A JSON.parse
// and stringify round trip would reorder weights and icon sizes in the editor.
export function compactSchema(source) {
	const input = source.toString('utf8');
	const output = input.replace(/"(?:[^"\\]|\\.)*"|[ \t\n\r]+/g, (token) =>
		token.startsWith('"') ? token : '',
	);
	assert.deepEqual(JSON.parse(output), JSON.parse(input));
	return Buffer.from(output);
}

// A ZIP stores local calendar fields, rounded down to two seconds. Extractors
// can preserve them, so a constant across releases can leave stale OPcache
// entries even with timestamp validation enabled.
function modified(files, epoch) {
	if (epoch !== undefined) {
		assert.match(epoch, /^\d+$/, 'SOURCE_DATE_EPOCH must contain whole Unix seconds');
		const time = Number(epoch) * 1000;
		assert(
			time >= Date.UTC(1980, 0, 1) && time < Date.UTC(2100, 0, 1),
			'ZIP years must be 1980–2099',
		);
		return time;
	}

	// Standalone source trees may have neither Git history nor a release date.
	// Assign the entire build a stable timestamp from its actual payload.
	const digest = createHash('sha256');
	for (const name of Object.keys(files).sort()) {
		const bytes = files[name];
		digest
			.update(name)
			.update('\0' + bytes.length + '\0')
			.update(bytes);
	}
	const start = Date.UTC(2000, 0, 1);
	const slots = (Date.UTC(2026, 0, 1) - start) / 2000;
	return start + (digest.digest().readUIntBE(0, 6) % slots) * 2000;
}

export function releaseZip(files, epoch = process.env.SOURCE_DATE_EPOCH) {
	const mtime = new Date(modified(files, epoch));
	const zone = process.env.TZ;
	try {
		// The writer computes its minimum ZIP date at load time and snapshots
		// each local timestamp synchronously when the entry is registered.
		process.env.TZ = 'UTC';
		const { ZipFile } = require('yazl');
		const archive = new ZipFile();
		archive.on('error', (error) => archive.outputStream.destroy(error));
		for (const name of Object.keys(files).sort()) {
			// Complete buffers put the CRC and sizes in both headers. Avoid a
			// redundant data descriptor per file on a 2 MiB dashboard upload.
			const data = files[name];
			// WOFF2 has its own compression. Keep DEFLATE only where it helps.
			const store =
				name.endsWith('.woff2') && deflateRawSync(data, { level: 9 }).length >= data.length;
			archive.addBuffer(data, name, {
				mtime,
				mode: 0o100644,
				compressionLevel: store ? 0 : 9,
				forceDosTimestamp: true,
			});
		}
		archive.end();
		return buffer(archive.outputStream);
	} finally {
		if (zone === undefined) delete process.env.TZ;
		else process.env.TZ = zone;
	}
}
