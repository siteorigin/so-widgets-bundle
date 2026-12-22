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
		const { attributes } = settings;
		if (attributes?.siteoriginPremium !== undefined && attributes.metadata !== undefined)
			return settings;
		// A migration to an older version of the Group block can otherwise discard
		// the metadata for an explicitly hidden block on the next ordinary save.
		const next = { ...attributes };
		if (next.siteoriginPremium === undefined) next.siteoriginPremium = { type: 'object' };
		if (next.metadata === undefined) next.metadata = { type: 'object' };
		return { ...settings, attributes: next };
	},
);
