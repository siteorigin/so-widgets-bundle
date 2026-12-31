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
	} finally {
		await page.evaluate(() => window.sowbGeoTest.restore());
	}
}
