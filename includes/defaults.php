<?php
/**
 * Standaardafbeelding voor evenementen zonder uitgelichte afbeelding (zoals het oude thema deed).
 * Berichten zonder uitgelichte afbeelding tonen bewust geen afbeelding. Alleen op de website, niet in het beheer.
 */
defined( 'ABSPATH' ) || exit;

add_filter(
	'post_thumbnail_id',
	static function ( $thumbnail_id, $post ) {
		if ( $thumbnail_id || is_admin() || wp_is_serving_rest_request() || lp_core_legacy_theme_active() || ! $post ) {
			return $thumbnail_id;
		}
		$type = get_post_type( $post );
		$opt  = match ( $type ) {
			'tribe_events' => 'lp_defaults_calendar_item_image_id',
			default        => '',
		};
		return $opt ? ( (int) get_option( $opt ) ?: $thumbnail_id ) : $thumbnail_id;
	},
	10,
	2
);
