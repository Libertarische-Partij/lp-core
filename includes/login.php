<?php
/**
 * Loginpagina in LP-stijl (logo en achtergrond uit de LP instellingen).
 */
defined( 'ABSPATH' ) || exit;

add_action(
	'login_enqueue_scripts',
	static function (): void {
		if ( lp_core_legacy_theme_active() ) {
			return;
		}
		$logo = wp_get_attachment_image_src( (int) get_option( 'lp_login_page_logo_id' ), 'medium' );
		$bg   = wp_get_attachment_image_src( (int) get_option( 'lp_login_page_background_id' ), 'full' );

		$css = '';
		if ( $logo ) {
			$css .= sprintf(
				'#login h1 a{background-image:url(%s);background-size:contain;background-position:center;width:100%%;max-width:320px;height:%dpx;}',
				esc_url( $logo[0] ),
				(int) min( 120, round( 320 * $logo[2] / max( 1, $logo[1] ) ) )
			);
		}
		if ( $bg ) {
			$css .= sprintf( 'body.login{background:#03254c url(%s) center/cover no-repeat fixed;}', esc_url( $bg[0] ) );
			$css .= 'body.login #nav a,body.login #backtoblog a,body.login .privacy-policy-link{color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.6);}';
		}
		$css .= '.login form{border-radius:0;box-shadow:8px 8px 0 #222;border:0;}';
		$css .= '.wp-core-ui .button-primary{background:#03254c;border-color:#03254c;border-radius:0;}';
		$css .= '.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:#053d7d;border-color:#053d7d;}';

		wp_register_style( 'lp-core-login', false, array(), LP_CORE_VERSION );
		wp_enqueue_style( 'lp-core-login' );
		wp_add_inline_style( 'lp-core-login', $css );
	}
);

add_filter( 'login_headerurl', static fn() => home_url( '/' ) );
add_filter( 'login_headertext', static fn() => get_bloginfo( 'name' ) );
