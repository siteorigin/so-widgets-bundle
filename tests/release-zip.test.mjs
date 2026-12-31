import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { crc32, deflateRawSync, inflateRawSync } from 'node:zlib';
import { unzipSync } from 'fflate';
import { compactSchema, releaseZip } from '../tools/release-zip.mjs';

const original = { 'plugin/file.php': Buffer.from('<?php return 1;') };
const changed = { 'plugin/file.php': Buffer.from('<?php return 2;') };

test('Schema whitespace removal preserves numeric key order, strings, escapes and numeric tokens', () => {
	const source = Buffer.from(
		' {\n  "normal": "  North  海 \\"word\\" \\\\ end ",\t"500" : [ 1.00, 2e3 ], "1.33": "\\u0020" \r\n}',
	);
	const expected =
		'{"normal":"  North  海 \\"word\\" \\\\ end ","500":[1.00,2e3],"1.33":"\\u0020"}';
	assert.equal(compactSchema(source).toString(), expected);
	assert.throws(() => compactSchema(Buffer.from('{ "a": 1 2 }')));
});

test('WOFF2 uses the smaller of storage and compression without changing its contents', async () => {
	for (const [data, method] of [
		[Buffer.from([5, 28, 42, 152]), 0],
		[Buffer.alloc(2048), 8],
	]) {
		const path = 'plugin/font.woff2';
		const zip = await releaseZip({ [path]: data });
		assert.equal(zip.readUInt16LE(8), method);
		assert.deepEqual(Buffer.from(unzipSync(zip)[path]), data);
	}
});

test('Large schemas use ordinary raw DEFLATE with the original CRC and Unix permissions', async () => {
	const file = 'plugin/schema/blog.json';
	const data = compactSchema(readFileSync(new URL('../schema/blog.json', import.meta.url)));
	const ordinary = deflateRawSync(data, { level: 9 });
	assert(ordinary.length >= 1024);
	const zip = await releaseZip({ [file]: data }, '4102444799');
	const central = zip.readUInt32LE(zip.length - 6);
	const packed = zip.subarray(30 + file.length, central);
	assert(packed.length <= ordinary.length);
	assert.equal(zip.readUInt16LE(8), 8);
	assert.equal(zip.readUInt32LE(14), crc32(data));
	assert.equal(zip.readUInt32LE(18), packed.length);
	assert.equal(zip.readUInt32LE(22), data.length);
	assert.equal(zip.readUInt16LE(central + 40), 0o100644);
	assert.deepEqual(inflateRawSync(packed), data);
	assert.deepEqual(Buffer.from(unzipSync(zip)[file]), data);
	// 2099-12-31 at 23:59:58, exercising the highest bit of the date.
	assert.equal(zip.readUInt16LE(10), 0xbf7d);
	assert.equal(zip.readUInt16LE(12), 0xef9f);
});

function stamp(zip) {
	let date;
	unzipSync(zip, {
		filter(entry) {
			date = entry.mtime;
			return false;
		},
	});
	assert.ok(date instanceof Date);
	return date.getTime();
}

test('Rebuilding unchanged sources is stable but replacing PHP changes the extracted timestamp', async () => {
	const epoch = process.env.SOURCE_DATE_EPOCH;
	try {
		delete process.env.SOURCE_DATE_EPOCH;
		const before = await releaseZip(original);
		const after = await releaseZip(changed);
		assert.deepEqual(await releaseZip(original), before);
		assert.notEqual(stamp(before), stamp(after));
		assert.deepEqual(
			Buffer.from(unzipSync(after)['plugin/file.php']),
			changed['plugin/file.php'],
		);
	} finally {
		if (epoch === undefined) delete process.env.SOURCE_DATE_EPOCH;
		else process.env.SOURCE_DATE_EPOCH = epoch;
	}
});

test('Release times are UTC and reproducible even inside a local daylight saving gap', async () => {
	const zone = process.env.TZ;
	try {
		const instant = Date.UTC(2026, 2, 8, 2, 15, 37);
		const epoch = String(instant / 1000);
		process.env.TZ = 'America/New_York';
		const archived = await releaseZip(original, epoch);
		assert.equal(process.env.TZ, 'America/New_York');
		process.env.TZ = 'UTC';
		assert.deepEqual(await releaseZip(original, epoch), archived);
		assert.equal(stamp(archived), instant - 1000);
		for (const invalid of ['', '2e9', '0', '-1', '4102444800']) {
			assert.throws(() => releaseZip(original, invalid));
		}
	} finally {
		if (zone === undefined) delete process.env.TZ;
		else process.env.TZ = zone;
	}
});

test('Known sizes, file order and UTC dates agree in the local and central headers', () => {
	const module = new URL('../tools/release-zip.mjs', import.meta.url).href;
	const files = {
		'plugin/z.php': 'Echoes'.repeat(20),
		'plugin/a.php': 'Coast / 庭',
	};
	const make = (zone, reverse) => {
		const run = [
			`import { releaseZip } from ${JSON.stringify(module)};`,
			`const files = Object.entries(${JSON.stringify(files)});`,
			`if (${reverse}) files.reverse();`,
			'const data = Object.fromEntries(files.map(([name, value]) => [name, Buffer.from(value)]));',
			"process.stdout.write(await releaseZip(data, '315532800'));",
		];
		return execFileSync(process.execPath, ['--input-type=module', '--eval', run.join('\n')], {
			env: { ...process.env, TZ: zone, NODE_NO_WARNINGS: '1' },
		});
	};
	const archive = make('America/Los_Angeles', false);
	assert.deepEqual(archive, make('Pacific/Auckland', true));
	const names = Object.keys(files).sort();
	const content = unzipSync(archive);
	assert.deepEqual(Object.keys(content), names);
	const end = archive.length - 22;
	assert.equal(archive.readUInt32LE(end), 0x06054b50);
	let local = 0;
	let central = archive.readUInt32LE(end + 16);
	const start = central;
	for (const name of names) {
		assert.deepEqual(Buffer.from(content[name]), Buffer.from(files[name]));
		assert.equal(archive.readUInt32LE(local), 0x04034b50);
		assert.equal(archive.readUInt32LE(central), 0x02014b50);
		assert.equal(archive.readUInt32LE(central + 42), local);
		// Both copies of the flags, method, date, CRC, sizes and name length.
		assert.deepEqual(
			archive.subarray(local + 6, local + 28),
			archive.subarray(central + 8, central + 30),
		);
		assert.equal(archive.readUInt16LE(local + 6) & 8, 0);
		// January 1, 1980 at midnight UTC, the first date the ZIP format supports.
		assert.equal(archive.readUInt16LE(local + 10), 0);
		assert.equal(archive.readUInt16LE(local + 12), 33);
		assert.equal(archive.readUInt32LE(local + 22), Buffer.byteLength(files[name]));
		assert.equal(archive.toString('utf8', local + 30, local + 30 + name.length), name);
		assert.equal(archive.toString('utf8', central + 46, central + 46 + name.length), name);
		local += 30 + name.length + archive.readUInt32LE(local + 18);
		central += 46 + name.length;
	}
	assert.equal(local, start);
	assert.equal(central, end);
});
