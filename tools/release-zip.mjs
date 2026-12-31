import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { crc32, deflateRawSync } from 'node:zlib';
import { deflateAsync } from '@gfx/zopfli';
import { Uint8ArrayReader, Uint8ArrayWriter, ZipWriter } from '@zip.js/zip.js';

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
	// Supply the ZIP calendar fields directly. This also handles wall times
	// that never occur locally during a daylight saving transition.
	const stamp = new Date(modified(files, epoch));
	const date =
		((stamp.getUTCFullYear() - 1980) << 9) |
		((stamp.getUTCMonth() + 1) << 5) |
		stamp.getUTCDate();
	const time =
		(stamp.getUTCHours() << 11) | (stamp.getUTCMinutes() << 5) | (stamp.getUTCSeconds() >> 1);
	return writeZip(files, date * 65536 + time);
}

async function writeZip(files, rawLastModDate) {
	const archive = new ZipWriter(new Uint8ArrayWriter(), {
		rawLastModDate,
		extendedTimestamp: false,
		dataDescriptor: false,
		msDosCompatible: false,
		unixMode: 0o100644,
		useWebWorkers: false,
	});
	for (const name of Object.keys(files).sort()) {
		const data = files[name];
		let packed = deflateRawSync(data, { level: 9 });
		// Spend build time on the larger entries. Zopfli emits standard raw
		// DEFLATE, so both WordPress archive readers work without extra code.
		if (packed.length >= 1024 && !/\.woff2?$/.test(name)) {
			const dense = await deflateAsync(data, { numiterations: 3 });
			if (dense.length < packed.length) packed = dense;
		}
		const store = packed.length >= data.length;
		await archive.add(name, new Uint8ArrayReader(store ? data : packed), {
			passThrough: true,
			compressionMethod: store ? 0 : 8,
			signature: crc32(data),
			uncompressedSize: data.length,
		});
	}
	return Buffer.from(await archive.close());
}
