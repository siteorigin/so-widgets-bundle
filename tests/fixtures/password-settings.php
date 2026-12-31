<?php
/** No mail account or third-party endpoint is used in these fixtures. */
use SiteOrigin\Widgets\Admin;
use SiteOrigin\Widgets\SettingsPasswords;

defined( 'WP_CLI' ) && WP_CLI || exit;

class SOWB_Test_Saved_Settings extends SiteOrigin_Widget {
	public function get_settings_form() {
		$item = array(
			'title'  => array( 'type' => 'text' ),
			'origin' => array(
				'type'    => 'password',
				'default' => 'sowb-synthetic-default',
			),
		);
		$rows = array(
			'type'   => 'repeater',
			'fields' => $item,
		);
		return array(
			'details'     => array(
				'type'   => 'section',
				'fields' => $item,
			),
			'stops'       => array(
				'type'   => 'repeater',
				'fields' => $item + array( 'days' => $rows ),
			),
			'owner'       => $item['origin'],
			'contributor' => $item['origin'],
		);
	}
}

return static function ( $expect, $create ) {
	$source = array(
		'details' => array(
			'title'  => 'Pier',
			'origin' => 'sowb-synthetic-pier',
		),
		'owner'   => 'sowb-synthetic-owner',
		'stops'   => array(
			4 => array(
				'title'  => 'Market',
				'origin' => 'sowb-synthetic-market',
			),
			7 => array(
				'title'  => 'Station',
				'origin' => 'sowb-synthetic-station',
			),
			9 => array(
				'title'  => 'Bridge',
				'origin' => 'sowb-synthetic-bridge',
				'days'   => array(
					3 => array(
						'title'  => 'Mon',
						'origin' => 'sowb-synthetic-mon',
					),
					5 => array(
						'title'  => 'Tue',
						'origin' => 'sowb-synthetic-tue',
					),
				),
			),
		),
	);
	$form   = static function ( $render ) use ( $expect ) {
		ob_start();
		$render();
		$html = ob_get_clean();
		$expect( false === strpos( $html, 'sowb-synthetic-' ), 'Never send the old or default password in editor HTML.' );
		$expect( false !== strpos( $html, __( 'Leave this blank to keep any saved password.', 'so-widgets-bundle' ) ), 'The editor explains how to keep a stored password.' );
		$expect( preg_match( '/class="sowb-value"[^>]* value="([^"]+)"/', $html, $match ), 'The shared form includes the serialized safe settings.' );
		return json_decode( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ), true );
	};
	$widget = new SOWB_Test_Saved_Settings( 'sowb-test-local-stops', 'Local stops' );
	$key    = 'so_widget_settings[' . get_class( $widget ) . ']';
	$expect( add_option( $key, $source, '', false ), 'Start with a dedicated settings record.' );
	try {
		$read    = static function () use ( $widget, $form ) {
			return $form(
				static function () use ( $widget ) {
					Admin::settings( $widget );
				}
			);
		};
		$data    = $read();
		$classic = $form(
			static function () use ( $widget ) {
				$widget->_set( 1 );
				$widget->form( $widget->get_global_settings(), 'settings' );
			}
		);
		$expect( $classic === $data, 'The old and new settings forms use the same identity.' );
		$before_form = static function ( $settings ) use ( $expect ) {
			$expect( false === strpos( wp_json_encode( $settings ), 'sowb-synthetic-' ), 'The settings presentation hook sees no saved or default passwords.' );
			$settings['stops']             = array_reverse( $settings['stops'] );
			$settings['details']['origin'] = 'sowb-synthetic-form-default';
			return $settings;
		};
		add_filter( 'siteorigin_widgets_form_instance_sowb-test-local-stops', $before_form );
		try {
			$projected = $form(
				static function () use ( $widget ) {
					$widget->form( $widget->get_global_settings(), 'settings' );
				}
			);
		} finally {
			remove_filter( 'siteorigin_widgets_form_instance_sowb-test-local-stops', $before_form );
		}
		$expect( array_reverse( $data['stops'] ) === $projected['stops'], 'Reordering in an extension presentation hook preserves stored identities.' );
		$expect( 'Station' === $data['stops'][1]['title'] && isset( $data['stops'][1][ SettingsPasswords::ROW ] ), 'A sparse repeatable item can be moved by the editor.' );
		$account = get_current_user_id();
		wp_set_current_user( 0 );
		try {
			$foreign = SettingsPasswords::keep(
				\SiteOrigin\Widgets\PasswordFields::paths( $widget->get_settings_form() ),
				$source,
				$data,
				array(
					'stops' => array(
						array(
							SettingsPasswords::ROW => 2,
							'title'                => 'Another account',
						),
					),
				),
				$key
			);
			$expect( $source['stops'] === $foreign['stops'], 'Identities from a different editor cannot claim a saved password.' );
		} finally {
			wp_set_current_user( $account );
		}
		$prior                    = $data;
		$market                   = $data['stops'][0];
		$bridge                   = $data['stops'][2];
		$bridge['days']           = array_reverse( $bridge['days'] );
		$bridge['title']          = 'Footbridge';
		$bridge['origin']         = '';
		$data['stops']            = array( $bridge, array( 'title' => 'Square' ), $market );
		$data['details']['title'] = 'Old pier';
		$data['owner']            = '';
		$result                   = $widget->save_global_settings( $data );
		$expect( $result === get_option( $key ) && false === strpos( wp_json_encode( $result ), SettingsPasswords::ROW ), 'Settings never store ownership markers.' );
		$expect( $source['owner'] === $result['owner'] && $source['details']['origin'] === $result['details']['origin'] && ! isset( $result['contributor'] ), 'Keep omitted and blank passwords without materializing defaults.' );
		$expect( 'Old pier' === $result['details']['title'] && 'Footbridge' === $result['stops'][0]['title'], 'Save adjacent public edits normally.' );
		$expect( $source['stops'][9]['origin'] === $result['stops'][0]['origin'] && $source['stops'][4]['origin'] === $result['stops'][2]['origin'], 'Transfer only the original rows through movement and deletion.' );
		$expect( $source['stops'][9]['days'][5]['origin'] === $result['stops'][0]['days'][0]['origin'], 'Nested row identities follow their original parent.' );
		$expect( ! isset( $result['stops'][1]['origin'] ) && false === strpos( wp_json_encode( $result ), 'sowb-synthetic-station' ), 'An inserted item never inherits an old password at the same position.' );
		$input                       = $read();
		$input['stops'][1]['origin'] = 'sowb-synthetic-new';
		$input['owner']              = 'sowb-synthetic-replaced';
		$replaced                    = $widget->save_global_settings( $input );
		$expect( 'sowb-synthetic-new' === $replaced['stops'][1]['origin'] && $input['owner'] === $replaced['owner'], 'Honor a typed replacement.' );
		$stale = $widget->save_global_settings( $prior );
		$expect( $stale['stops'] === $replaced['stops'], 'A stale form cannot repurpose old rows.' );
		$duplicate            = $read();
		$duplicate['stops'][] = $duplicate['stops'][0];
		$check                = $widget->save_global_settings( $duplicate );
		$expect( $check['stops'] === $replaced['stops'], 'A repeated identifier cannot transfer a password twice.' );
		$reorder = static function ( $clean ) use ( $expect ) {
			$expect( false === strpos( wp_json_encode( $clean ), 'sowb-synthetic-' ), 'The general validator sees no saved password.' );
			$clean['stops'] = array_reverse( $clean['stops'] );
			return $clean;
		};
		add_filter( 'siteorigin_widgets_sanitize_instance_sowb-test-local-stops', $reorder );
		try {
			$sorted = $widget->save_global_settings( $read() );
		} finally {
			remove_filter( 'siteorigin_widgets_sanitize_instance_sowb-test-local-stops', $reorder );
		}
		$expect( 'Market' === $sorted['stops'][0]['title'] && $source['stops'][4]['origin'] === $sorted['stops'][0]['origin'], 'A settings extension can reorder the rows during validation without moving passwords to unrelated rows.' );
		$expect( false === strpos( wp_json_encode( $sorted ), SettingsPasswords::ROW ), 'Drop temporary row identities after validation.' );
		$last          = $read();
		$last['stops'] = array();
		$expect( array() === $widget->save_global_settings( $last )['stops'], 'Removing the complete list is still possible.' );
	} finally {
		delete_option( $key );
	}

	$manager = new class() extends SiteOrigin_Widget_Meta_Box_Manager {
		public function initialize() {}
	};
	$manager->append_to_form( 'route', $widget->get_settings_form(), 'page' );
	$id      = $create( 'Saved widget settings' );
	$meta    = SiteOrigin_Widget_Meta_Box_Manager::POST_META_KEY;
	$initial = array(
		'route_details' => $source['details'],
		'route_stops'   => $source['stops'],
	);
	update_post_meta( $id, $meta, $initial );
	$data     = $form(
		static function () use ( $manager, $id ) {
			$manager->render_widgets_meta_box( get_post( $id ) );
		}
	);
	$previous = $_POST;
	try {
		$data['route_stops']            = array_reverse( $data['route_stops'] );
		$data['route_details']['title'] = 'Updated';
		$_POST                          = array(
			'_widget_post_meta_nonce' => wp_create_nonce( 'widget_post_meta_save' ),
			'widget_post_meta'        => wp_slash( wp_json_encode( $data ) ),
		);
		$manager->save_widget_post_meta( $id );
		$saved = get_post_meta( $id, $meta, true );
		$expect( 'Updated' === $saved['route_details']['title'] && $source['details']['origin'] === $saved['route_details']['origin'], 'Keep a metabox password through a sibling edit.' );
		$expect( $source['stops'][9]['origin'] === $saved['route_stops'][0]['origin'], 'Metabox rows also follow moves.' );
		$second = $create( 'Another post with the same widget settings' );
		update_post_meta( $second, $meta, $initial );
		$manager->save_widget_post_meta( $second );
		$expect( $initial['route_stops'] === get_post_meta( $second, $meta, true )['route_stops'], 'The same row identifiers cannot be used on a different post.' );
	} finally {
		$_POST = $previous;
	}
};
