<?php
/** A read-more link or page boundary can split a shortcode pair. */
use SiteOrigin\Widgets\Audience;
use SiteOrigin\Widgets\BlogParts;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\SummarySource;

defined( 'WP_CLI' ) && WP_CLI || exit;
foreach ( array(
	'[toggle_visibility]',
	'[/toggle_visibility]',
	'[toggle_visibility /]',
	'[[toggle_visibility]]',
	'[[toggle_visibility]Example[/toggle_visibility]]',
	'<pre><code>' . $gate . '</code></pre>',
	'<textarea>' . $gate . '</textarea>',
	'<!-- wp:example/text {"sample":"' . $gate . '"} /-->',
) as $literal ) {
	$check( $literal . ' More' === SummarySource::article( $literal . ' ' . $gate . 'More' ), 'Do not treat example text, a comment or a standalone marker as an active gate.' );
}
$check( 'AB' === SummarySource::article( 'A' . $start . 'C' . $gate . 'D' . $stop . 'B' ), 'Omit a nested visibility region as one range.' );
$check( 'AB<!--more Walk on-->C' === SummarySource::article( 'A' . $gate . 'B<!--more Walk on-->C' ), 'A public Read More label stays unchanged.' );
foreach ( array( 0, $author ) as $account ) {
	wp_set_current_user( $account );
	$allowed = $account && $owner;
	$mount( $before );
	$GLOBALS['more'] = 0;
	$archive         = apply_filters( 'the_content', get_the_content() );
	$check( false !== strpos( $archive, 'Harbor' ) && false === strpos( $archive, 'Town' ) && false !== strpos( $archive, 'more-link' ), 'A gated cut retains a usable Read More link.' );
	$check( false === strpos( $archive, 'EastGate' ) && false === strpos( $archive, 'FerryTicket' ), 'The protected link text and following passage stay out of the teaser.' );
	$check( $allowed === ( false !== strpos( $archive, $label ) ), 'A live provider alone can admit a reader above the cut.' );
	$blog = BlogParts::content( array( 'content' => 'full' ), $before );
	$check( $allowed === ( false !== strpos( $blog, $label ) ) && false === strpos( $blog, 'Town' ) && false !== strpos( $blog, 'more-link' ), 'Blog full content respects the same cut.' );
	$check( false === strpos( get_the_excerpt( $before ), $label ), 'A public archive summary never includes the protected teaser.' );

	$editor      = Catalog::widget( 'editor' );
	$entry       = array(
		'text'  => 'Clifftop ' . $start . $label . '<!--more EastGate-->FerryTicket' . $stop . ' Beach',
		'autop' => false,
	);
	$full        = $editor->html( $entry );
	$public_text = false !== strpos( $full, 'Clifftop' ) && false !== strpos( $full, 'Beach' );
	$check( $public_text && $allowed === ( false !== strpos( $full, $label ) ) && $allowed === ( false !== strpos( $full, 'FerryTicket' ) ), 'The full Editor body keeps both public neighbors and respects either side of the marker.' );

	$action = $_POST['action'] ?? null;
	try {
		$GLOBALS['wp_query']->is_singular = false;
		$_POST['action']                  = 'sowb_list_fixture';
		$teaser                           = $editor->html( $entry );
		$check( false !== strpos( $teaser, 'Clifftop' ) && false !== strpos( $teaser, 'more-link' ) && false === strpos( $teaser, 'Beach' ), 'An action-based listing keeps the Editor cut and a working link.' );
		$check( false === strpos( $teaser, 'EastGate' ) && false === strpos( $teaser, 'FerryTicket' ) && $allowed === ( false !== strpos( $teaser, $label ) ), 'Private Read More labels cannot appear in Editor links.' );
	} finally {
		if ( null === $action ) {
			unset( $_POST['action'] );
		} else {
			$_POST['action'] = $action;
		}
	}

	$mount( $paged );
	$check( 2 === $GLOBALS['numpages'], 'Retain the two separately addressable pages.' );
	$GLOBALS['more'] = 1;
	foreach ( array(
		1 => 'Harbor',
		2 => 'Town',
	) as $number => $public_text ) {
		$GLOBALS['page'] = $number;
		$body            = apply_filters( 'the_content', get_the_content() );
		$private_text    = 1 === $number ? $label : 'FerryTicket';
		$check( false !== strpos( $body, $public_text ), 'The public text stays on its own page.' );
		$check( $allowed === ( false !== strpos( $body, $private_text ) ), 'The audience decision applies independently to page ' . $number );
	}
}
wp_set_current_user( 0 );
$mount( $sample );
$split = SummarySource::pages( array( $start . 'Boardwalk', '', 'Shore' . $stop ), true );
$check( '' === $split[1], 'An intentionally empty page stays empty.' );

if ( ! has_filter( 'siteorigin_premium_block_visible' ) ) {
	$source                        = parse_blocks( $widget( 'editor', 'Public ' . $gate ) )[0];
	$block                         = new WP_Block( $source );
	$attrs                         = $source['attrs'];
	$attrs['widgetData']['future'] = array( 'style' => array( 'disable_widget' => true ) );
	$check( ! Audience::block( $attrs, $block ), 'A recognized Editor text pair never authorizes other restricted settings.' );
	unset( $attrs['widgetData']['future'] );
	$attrs['widgetData']['text'] .= $start;
	$check( ! Audience::block( $attrs, $block ), 'An extra unmatched opening tag receives no special treatment.' );
}

$inner = 0;
add_shortcode(
	'sowb_public_test',
	static function () use ( &$inner ) {
		++$inner;
		return 'Inside';
	}
);
remove_shortcode( 'toggle_visibility' );
try {
	$entry = array( 'text' => 'Outer ' . $start . '[sowb_public_test]' . $stop . ' Neighbor' );
	$body  = Catalog::widget( 'editor' )->html( $entry );
	$check( 0 === $inner && false === strpos( $body, 'Inside' ) && false !== strpos( $body, 'Neighbor' ), 'An inactive owner cannot expose or execute a nested shortcode.' );
} finally {
	remove_shortcode( 'sowb_public_test' );
	if ( $owner ) {
		add_shortcode( 'toggle_visibility', $owner );
	}
}

if ( $owner && ! is_multisite() ) {
	wp_set_current_user( $author );
	$subscriber = wp_insert_user(
		array(
			'user_login' => 'sowb_view_' . wp_generate_password( 16, false ),
			'user_pass'  => wp_generate_password( 32 ),
			'role'       => 'subscriber',
		)
	);
	$check( is_int( $subscriber ) && $subscriber > 0, 'Create the temporary reader.' );
	try {
		foreach ( array( 0, $author, $subscriber ) as $account ) {
			wp_set_current_user( $account );
			foreach ( array( 'show', 'hide' ) as $display ) {
				$pair      = '[toggle_visibility roles="editor, subscriber" display="' . $display . '"]' . $label . $stop;
				$reference = do_shortcode( $pair );
				if ( $subscriber === $account ) {
					$check( ( 'show' === $display ) === ( false !== strpos( $reference, $label ) ), 'The subscriber is recognized as the second role for ' . $display . '.' );
				}
				foreach ( array( '&quot;', '&#039;', '&#8221;', '“' ) as $delimiter ) {
					$encoded = str_replace( '"', $delimiter, $pair );
					$check( $reference === do_shortcode( $encoded ), 'Escaped lists and display options preserve the provider decision with ' . $delimiter . '.' );
				}
			}
			$check( do_shortcode( $gate ) === do_shortcode( esc_html( $gate ) ), 'Plain and HTML-escaped logged attributes reach the same decision.' );
		}
	} finally {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_set_current_user( $author );
		wp_delete_user( $subscriber );
		wp_set_current_user( 0 );
	}
}
