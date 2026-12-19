<?php
/**
 * Volgorde van de pijlers: Pijlers → Volgorde. Slepen en opslaan.
 * De volgorde staat in termmeta "lp_order". Zolang die nog niet is opgeslagen,
 * neemt LP Core de oude volgorde over (kolom term_order van "Category Order and Taxonomy Terms Order").
 */
defined( 'ABSPATH' ) || exit;

const LP_CORE_PIJLER_ORDER = 'lp_order';

const LP_CORE_PIJLERS_MENU = 'edit-tags.php?taxonomy=pijler&post_type=standpunt';

/**
 * Pijlers als eigen hoofdmenu, direct onder Standpunten, met de submenu's
 * "Alle pijlers" en "Volgorde". Onder Standpunten staat Pijlers dan niet meer.
 */
add_action(
	'admin_menu',
	static function (): void {
		global $menu, $submenu;
		if ( ! taxonomy_exists( 'pijler' ) ) {
			return;
		}
		// Pijlers weg onder Standpunten.
		// WordPress schrijft dit menu-adres met &amp;, dus beide varianten weghalen.
		remove_submenu_page( 'edit.php?post_type=standpunt', LP_CORE_PIJLERS_MENU );
		remove_submenu_page( 'edit.php?post_type=standpunt', str_replace( '&', '&amp;', LP_CORE_PIJLERS_MENU ) );

		// Positie: net na Standpunten.
		$position = null;
		foreach ( (array) $menu as $key => $item ) {
			if ( isset( $item[2] ) && 'edit.php?post_type=standpunt' === $item[2] ) {
				$position = (string) ( (float) $key + 0.1 );
				break;
			}
		}
		add_menu_page( 'Pijlers', 'Pijlers', 'manage_categories', LP_CORE_PIJLERS_MENU, '', 'dashicons-category', $position );

		// Volgorde-scherm (admin.php?page=lp-pijler-order), zonder eigen menuplek ...
		add_submenu_page( '', 'Volgorde van de pijlers', 'Volgorde', 'manage_categories', 'lp-pijler-order', 'lp_core_pijler_order_page' );
		// ... maar wel zichtbaar als submenu van Pijlers.
		$submenu[ LP_CORE_PIJLERS_MENU ] = array( // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			array( 'Alle pijlers', 'manage_categories', LP_CORE_PIJLERS_MENU ),
			array( 'Volgorde', 'manage_categories', 'admin.php?page=lp-pijler-order' ),
		);
	},
	20
);

/** Het juiste menu oplichten op de pijler-schermen. */
add_filter(
	'parent_file',
	static function ( $parent_file ) {
		global $submenu_file, $pagenow, $plugin_page;
		if ( in_array( $pagenow, array( 'edit-tags.php', 'term.php' ), true ) && 'pijler' === ( $_GET['taxonomy'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$submenu_file = LP_CORE_PIJLERS_MENU; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			return LP_CORE_PIJLERS_MENU;
		}
		if ( 'lp-pijler-order' === $plugin_page ) {
			$submenu_file = 'admin.php?page=lp-pijler-order'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			return LP_CORE_PIJLERS_MENU;
		}
		return $parent_file;
	}
);

/** Oude adres (onder Standpunten) doorsturen naar het nieuwe. */
add_action(
	'admin_init',
	static function (): void {
		global $pagenow;
		if ( 'edit.php' === $pagenow && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'lp-pijler-order' === ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( admin_url( 'admin.php?page=lp-pijler-order' ) );
			exit;
		}
	},
	1
);

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( 'admin_page_lp-pijler-order' === $hook ) {
			wp_enqueue_script( 'jquery-ui-sortable' );
		}
	}
);

/** Opslaan (gewoon formulier, geen AJAX). */
add_action(
	'admin_init',
	static function (): void {
		if ( empty( $_POST['lp_pijler_order_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( $_POST['lp_pijler_order_nonce'] ), 'lp_pijler_order' ) || ! current_user_can( 'manage_categories' ) ) {
			wp_die( 'Geen toestemming.' );
		}
		$ids = isset( $_POST['lp_order'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['lp_order'] ) ) : array();
		foreach ( array_values( array_filter( $ids ) ) as $i => $term_id ) {
			if ( term_exists( $term_id, 'pijler' ) ) {
				update_term_meta( $term_id, LP_CORE_PIJLER_ORDER, $i + 1 );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=lp-pijler-order&saved=1' ) );
		exit;
	}
);

function lp_core_pijler_order_page(): void {
	$terms = function_exists( 'lp_core_sorted_pijlers' ) ? lp_core_sorted_pijlers() : array();
	echo '<div class="wrap"><h1>Volgorde van de pijlers</h1>';
	if ( ! empty( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>De volgorde is opgeslagen.</p></div>';
	}
	echo '<p>Sleep de pijlers in de gewenste volgorde en klik op <strong>Volgorde opslaan</strong>. Deze volgorde geldt op de homepage (de eerste drie) en op de Standpunten-pagina.</p>';
	if ( ! $terms ) {
		echo '<p>Er zijn nog geen pijlers.</p></div>';
		return;
	}
	echo '<form method="post">';
	wp_nonce_field( 'lp_pijler_order', 'lp_pijler_order_nonce' );
	echo '<ul id="lp-pijler-order" style="max-width:560px;margin:16px 0">';
	foreach ( $terms as $t ) {
		$parent = $t->parent ? get_term( $t->parent, 'pijler' ) : null;
		$sub    = ( $parent && ! is_wp_error( $parent ) ) ? ' <span style="color:#646970">(onder ' . esc_html( $parent->name ) . ')</span>' : '';
		echo '<li style="display:flex;align-items:center;gap:10px;margin:0 0 6px;padding:10px 14px;background:#fff;border:1px solid #dcdcde;cursor:move">'
			. '<span class="dashicons dashicons-menu" aria-hidden="true" style="color:#8c8f94"></span>'
			. '<strong>' . esc_html( $t->name ) . '</strong>' . $sub // phpcs:ignore WordPress.Security.EscapeOutput
			. '<span style="margin-left:auto;color:#646970">' . esc_html( sprintf( _n( '%d standpunt', '%d standpunten', (int) $t->count ), (int) $t->count ) ) . '</span>'
			. '<input type="hidden" name="lp_order[]" value="' . (int) $t->term_id . '"></li>';
	}
	echo '</ul>';
	submit_button( 'Volgorde opslaan' );
	echo '</form></div>';
	echo "<script>jQuery(function($){ $('#lp-pijler-order').sortable({ axis: 'y', placeholder: 'lp-order-placeholder', forcePlaceholderSize: true }); });</script>";
	echo '<style>.lp-order-placeholder{height:42px;margin:0 0 6px;border:2px dashed #f6921a;background:#fff8ef;list-style:none}</style>';
}
