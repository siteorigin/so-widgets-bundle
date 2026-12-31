import assert from 'node:assert/strict';

/** Exercise the old Premium opt-in with the same local map library as the main marker checks. */
export async function checkMapLocation(page) {
	const host = page.locator('#sowb-location-case');
	const action = page.getByRole('button', { name: 'Locate on sample map' });
	const status = page.locator('#sowb-location-case + .sow-map-location [role=status]');
	await page.locator('#sowb-map-fixture').evaluate((source) => {
		const map = document.createElement('div');
		map.id = 'sowb-location-case';
		map.className = source.className;
		map.style.height = '100px';
		const settings = JSON.parse(source.dataset.options);
		settings.center_user_location = true;
		settings.locationControl = {
			label: 'Locate on sample map',
			busy: 'Checking',
			error: 'Unavailable',
			done: 'Centered',
		};
		map.dataset.options = JSON.stringify(settings);
		map.innerHTML =
			'<div class="sow-map-consent"><button type="button" class="sow-map-load">Show local map</button></div>';
		const original = Object.getOwnPropertyDescriptor(navigator, 'geolocation');
		const requests = [];
		window.sowbGeoTest = {
			requests,
			restore() {
				if (original) Object.defineProperty(navigator, 'geolocation', original);
				else delete navigator.geolocation;
				map.remove();
				delete window.sowbGeoTest;
			},
		};
		Object.defineProperty(navigator, 'geolocation', {
			configurable: true,
			value: {
				getCurrentPosition(ok, fail) {
					requests.push({ ok, fail });
				},
			},
		});
		map.addEventListener('sowb:map', ({ detail }) => {
			window.sowbGeoTest.detail = detail;
		});
		document.body.append(map);
	});
	try {
		assert.equal(await action.count(), 0);
		await host.getByRole('button', { name: 'Show local map' }).click();
		await action.waitFor();
		assert.equal(await page.evaluate(() => window.sowbGeoTest.requests.length), 0);
		await action.click();
		assert.equal(await action.isDisabled(), true);
		assert.equal(await status.textContent(), 'Checking');
		await page.evaluate(() => window.sowbGeoTest.requests[0].fail());
		assert.equal(await status.textContent(), 'Unavailable');
		await action.click();
		const result = await page.evaluate(() => {
			const { requests, detail } = window.sowbGeoTest;
			requests[1].ok({ coords: { latitude: 11, longitude: 12 } });
			return [requests.length, detail.map.center.lat, detail.centerMarker.position.lng];
		});
		assert.deepEqual(result, [2, 11, 12]);
		assert.equal(await status.textContent(), 'Centered');
		await action.click();
		await host.evaluate((map) => map.remove());
		await action.waitFor({ state: 'detached' });
		assert.equal(
			await page.evaluate(() => {
				const { requests, detail } = window.sowbGeoTest;
				requests[2].ok({ coords: { latitude: 55, longitude: 56 } });
				return detail.map.center.lat;
			}),
			11,
		);
		await checkContactLocation(page);
	} finally {
		await page.evaluate(() => window.sowbGeoTest.restore());
	}
}
async function checkContactLocation(page) {
	await page.evaluate(() => {
		const test = window.sowbGeoTest;
		const form = document.createElement('form');
		form.id = 'sowb-address-test';
		form.innerHTML =
			'<input class="sow-google-map-autocomplete" value="1, 2"><div class="sow-google-map-canvas" style="height:120px"><div class="sow-map-consent"><button type="button" class="sow-map-load">Preview meeting point</button></div></div>';
		test.submissions = 0;
		form.addEventListener('submit', (event) => {
			event.preventDefault();
			++test.submissions;
		});
		const settings = JSON.parse(document.querySelector('#sowb-map-fixture').dataset.options);
		delete settings.address;
		settings.contact = true;
		settings.locationControl = { label: 'Find meeting point', done: 'Copied' };
		const canvas = form.querySelector('.sow-google-map-canvas');
		canvas.dataset.options = JSON.stringify(settings);
		test.ready = 0;
		canvas.addEventListener('sowb:map', () => ++test.ready);
		const listener = (name, callback) => {
			test[name] = callback;
			return {
				remove() {
					delete test[name];
				},
			};
		};
		const { Map, Marker } = window.google.maps;
		const restore = test.restore;
		const methods = [Map.prototype.addListener, Marker.prototype.addListener];
		Map.prototype.addListener = Marker.prototype.addListener = listener;
		test.restore = () => {
			[Map.prototype.addListener, Marker.prototype.addListener] = methods;
			form.remove();
			restore();
		};
		document.body.append(form);
	});
	const form = page.locator('#sowb-address-test');
	const address = form.locator('input');
	const button = form.getByRole('button', { name: 'Preview meeting point' });
	const find = form.getByRole('button', { name: 'Find meeting point' });
	await find.waitFor();
	assert.deepEqual(
		await page.evaluate(() => [window.sowbGeoTest.ready, window.sowbGeoTest.requests.length]),
		[0, 3],
	);
	await button.click();
	await page.waitForFunction(() => window.sowbGeoTest.ready === 1);
	await page.evaluate(() => window.sowbGeoTest.click({ latLng: { lat: () => 5, lng: () => 6 } }));
	assert.equal(await address.inputValue(), '5.00000, 6.00000');
	await page.evaluate(() => window.sowbGeoTest.dragend({ latLng: { lat: 10, lng: -33 } }));
	assert.equal(await address.inputValue(), '10.00000, -33.00000');
	await find.click();
	await address.fill('New meeting point');
	await button.waitFor();
	await page.evaluate(() =>
		window.sowbGeoTest.requests.at(-1).ok({ coords: { latitude: 3, longitude: 4 } }),
	);
	assert.equal(await address.inputValue(), 'New meeting point');
	await find.click();
	await page.evaluate(() =>
		window.sowbGeoTest.requests.at(-1).ok({ coords: { latitude: 8, longitude: 12 } }),
	);
	assert.equal(await address.inputValue(), '8.00000, 12.00000');
	assert.deepEqual(
		await page.evaluate(() => {
			const test = window.sowbGeoTest;
			return [test.ready, test.submissions, test.requests.length, typeof test.dragend];
		}),
		[1, 0, 5, 'undefined'],
	);
}
