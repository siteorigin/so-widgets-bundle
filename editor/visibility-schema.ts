/**
 * Gutenberg can migrate a valid Group through an older schema when no layout
 * was specified. Include the parent settings on each version, without changing
 * existing definitions or asking the editor to default any saved values.
 */
import type { Instance } from './model.ts';

wp.hooks.addFilter(
	'blocks.registerBlockType',
	'siteorigin-widgets/visibility-schema',
	(settings: { attributes?: Instance }) => {
		if (settings.attributes?.siteoriginPremium !== undefined) return settings;
		return {
			...settings,
			attributes: { ...settings.attributes, siteoriginPremium: { type: 'object' } },
		};
	},
);
