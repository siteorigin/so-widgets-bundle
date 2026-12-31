/**
 * Normalize the CSS named colors against the local browser's sRGB canvas.
 * No network, npm dependency or color parser is needed by the live widget.
 */
import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';

const names = `aliceblue antiquewhite aqua aquamarine azure
beige bisque black blanchedalmond blue blueviolet brown burlywood
cadetblue chartreuse chocolate coral cornflowerblue cornsilk crimson cyan
darkblue darkcyan darkgoldenrod darkgray darkgreen darkgrey darkkhaki darkmagenta
darkolivegreen darkorange darkorchid darkred darksalmon darkseagreen darkslateblue
darkslategray darkslategrey darkturquoise darkviolet deeppink deepskyblue dimgray
dimgrey dodgerblue firebrick floralwhite forestgreen fuchsia
gainsboro ghostwhite gold goldenrod gray green greenyellow grey
honeydew hotpink indianred indigo ivory khaki
lavender lavenderblush lawngreen lemonchiffon lightblue lightcoral lightcyan
lightgoldenrodyellow lightgray lightgreen lightgrey lightpink lightsalmon lightseagreen
lightskyblue lightslategray lightslategrey lightsteelblue lightyellow lime limegreen linen
magenta maroon mediumaquamarine mediumblue mediumorchid mediumpurple mediumseagreen
mediumslateblue mediumspringgreen mediumturquoise mediumvioletred midnightblue mintcream
mistyrose moccasin navajowhite navy oldlace olive olivedrab orange orangered orchid
palegoldenrod palegreen paleturquoise palevioletred papayawhip peachpuff peru pink
plum powderblue purple rebeccapurple red rosybrown royalblue
saddlebrown salmon sandybrown seagreen seashell sienna silver skyblue slateblue
slategray slategrey snow springgreen steelblue tan teal thistle tomato turquoise
violet wheat white whitesmoke yellow yellowgreen`
	.split(/\s+/)
	.sort();

assert.equal(new Set(names).size, 148);
const file = new URL('../assets/css-names.json', import.meta.url);
const browser = await chromium.launch();
try {
	const page = await browser.newPage();
	const values = await page.evaluate((keywords) => {
		const context = document.createElement('canvas').getContext('2d');
		return Object.fromEntries(
			keywords.map((name) => {
				if (!CSS.supports('color', name)) throw new Error('Unrecognized color ' + name);
				context.fillStyle = name;
				return [name, context.fillStyle];
			}),
		);
	}, names);
	for (const rgb of Object.values(values)) assert.match(rgb, /^#[a-f0-9]{6}$/);
	const result = JSON.stringify(values, null, 2) + '\n';
	if (process.argv.includes('--write')) writeFileSync(file, result);
	else assert.equal(readFileSync(file, 'utf8'), result);
} finally {
	await browser.close();
}
