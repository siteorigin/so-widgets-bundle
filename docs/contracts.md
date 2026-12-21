# Interoperability data

The schema directory describes the public form fields available from the 28 widgets registered in a clean installation of Widgets Bundle 1.77.1. These JSON documents record identifiers, input types, presentational labels, option values, constraints and defaults. They contain no PHP callbacks, JavaScript, stylesheets or template code. Dynamic choices such as taxonomies must be resolved on the site where the widget is edited.

The icon maps associate persisted icon names with the glyphs of their respective typefaces. Font binaries are the corresponding original third-party resources. See assets/fonts/licenses.txt for attribution. They do not require any of the former widget implementation at runtime.
## Map extension controls

The `siteorigin_widgets_google_maps_widget_styles` filter receives a map descriptor containing `styles` and `map_name`, followed by the current instance. Add consent settings through `siteorigin_widgets_settings_form_sow-google-map`. The map canvas emits a bubbling `sowb:map` event after consent and provider initialization. Its detail contains the map, an optional center marker, an abort signal tied to the canvas lifetime and a `recenter` function.

```js
document.addEventListener('sowb:map', (event) => {
	const { recenter, signal } = event.detail;
	event.target.querySelector('.garden-location')?.addEventListener('click', () => {
		recenter({ lat: -33.988, lng: 18.431 });
	}, { signal });
});
```

The method updates the map and its configured center marker. It accepts finite latitude and longitude values in degrees and returns false for invalid coordinates or a removed canvas. Browser fixtures exercise both legacy and advanced markers, independent of an external API key.
## Conditional editor fields

A `siteorigin.widgets.fieldVisible` JavaScript filter receives the visibility decision and a context containing `slug`, `name`, `field`, `path`, `root` and `sibling`. Paths include the current field name. Calling `sibling('style_method')` reads from the same section or repeated item and falls back to the local field default. Hidden metadata stays hidden. Changing the visibility of a control leaves its stored value intact.

```js
wp.hooks.addFilter('siteorigin.widgets.fieldVisible', 'my-site/map-option', (visible, context) => {
	if (context.slug === 'google-map' && context.name === 'trail_color') {
		return context.sibling('style_method') === 'custom';
	}
	return visible;
});
```
