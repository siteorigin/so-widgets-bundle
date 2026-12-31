<?php
/** Direct site creation can switch to an ID whose option table does not exist yet. */
return static function ( callable $visit, callable $expect ) {
	$parent      = get_current_blog_id();
	$network     = get_network();
	$blocks      = SiteOrigin_Widgets_Bundle_Widget_Block::single();
	$consent     = $blocks->hasMigrationConsent;
	$watched     = array( 'siteorigin_css_legacy', 'siteorigin_widget_bundle_version', 'sowb_block_migration' );
	$premature   = array();
	$observed    = array();
	$record      = static function ( $value, $key ) use ( $parent, &$premature ) {
		$site = get_current_blog_id();
		if ( $parent !== $site && doing_action( 'switch_blog' ) && ! wp_is_site_initialized( $site ) ) {
			$premature[] = $key;
		}
		return $value;
	};
	$observe     = static function ( $site ) use ( $parent, $blocks, &$observed ) {
		if ( $parent !== $site && ! wp_is_site_initialized( $site ) ) {
			$observed[] = $blocks->hasMigrationConsent;
		}
	};
	$preventMail = static function () {
		return true;
	};
	add_filter( 'pre_wp_mail', $preventMail );
	add_action( 'switch_blog', $observe, 99 );
	foreach ( $watched as $key ) {
		add_filter( 'pre_option_' . $key, $record, 10, 2 );
	}
	try {
		foreach ( array( 1, 0 ) as $public ) {
			$observed                    = array();
			$blocks->hasMigrationConsent = true;
			$id                          = wp_insert_site(
				array(
					'domain'     => $network->domain,
					'network_id' => (int) $network->id,
					'path'       => trailingslashit( $network->path ) . 'sowb-init-' . wp_generate_uuid4() . '/',
					'public'     => $public,
					'title'      => 'Island',
					'user_id'    => get_current_user_id(),
				)
			);
			$expect( ! is_wp_error( $id ) && (int) $id !== $parent, 'Create a separate site using wp_insert_site.' );
			try {
				$expect( ! $premature, 'Defer site option reads until tables exist. Early reads ' . implode( ', ', $premature ) );
				$expect( $observed && ! array_filter( $observed ), 'A site being created cannot inherit the parent migration consent.' );
				$visit(
					$id,
					static function () use ( $blocks, $expect, $id ) {
						$expect( wp_is_site_initialized( $id ) && ! $blocks->hasMigrationConsent, 'The new site can load its options on a later switch.' );
						update_option( 'sowb_block_migration', 1 );
						$expect( $blocks->hasMigrationConsent, 'The child can grant its own migration consent.' );
					}
				);
				$expect( ! ms_is_switched() && $parent === get_current_blog_id() && $consent === $blocks->hasMigrationConsent, 'Return to the parent with its original consent.' );
			} finally {
				wp_delete_site( $id );
			}
		}
	} finally {
		$blocks->hasMigrationConsent = $consent;
		foreach ( $watched as $key ) {
			remove_filter( 'pre_option_' . $key, $record );
		}
		remove_action( 'switch_blog', $observe, 99 );
		remove_filter( 'pre_wp_mail', $preventMail );
	}
};
