<?php
/**
 * Plugin Name:       LP Core
 * Description:       Functies van de Libertaire Partij die los van het thema werken: LP instellingen, shortcodes voor het thema, standaardafbeeldingen en de loginpagina. Vervangt de functies uit het oude StemLP-thema.
 * Version:           1.22.2
 * Update URI:        https://github.com/Libertarische-Partij/lp-core
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Libertaire Partij
 * License:           GPL-2.0-or-later
 * Text Domain:       lp-core
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/github-updater.php'; // Updates via GitHub-releases.

const LP_CORE_VERSION = '1.22.2';
define( 'LP_CORE_FILE', __FILE__ );
define( 'LP_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'LP_CORE_URL', plugin_dir_url( __FILE__ ) );

/**
 * True zolang het oude StemLP-thema nog actief is. Dan laat deze plugin
 * de onderdelen weg die dat thema zelf al doet, zodat niets dubbel draait.
 */
function lp_core_legacy_theme_active(): bool {
	return 'stemlp' === get_template();
}

require_once LP_CORE_DIR . 'includes/helpers.php';
require_once LP_CORE_DIR . 'includes/settings.php';
// De video-functies zitten sinds 1.16.0 in de plugin LP Video. Oude geplande import opruimen.
add_action( 'admin_init', static fn() => wp_next_scheduled( 'lp_core_youtube_import' ) && wp_clear_scheduled_hook( 'lp_core_youtube_import' ) );
require_once LP_CORE_DIR . 'includes/content-types.php';
require_once LP_CORE_DIR . 'includes/kandidaten-vacatures.php';
require_once LP_CORE_DIR . 'includes/verkiezingen.php';
require_once LP_CORE_DIR . 'includes/pijler-fields.php';
require_once LP_CORE_DIR . 'includes/pijler-page.php';
require_once LP_CORE_DIR . 'includes/pijler-order.php';
require_once LP_CORE_DIR . 'includes/shortcodes.php';
require_once LP_CORE_DIR . 'includes/defaults.php';
require_once LP_CORE_DIR . 'includes/login.php';
require_once LP_CORE_DIR . 'includes/ledenoverzicht.php';
require_once LP_CORE_DIR . 'includes/media-opschonen.php';
require_once LP_CORE_DIR . 'includes/archief-import.php';
require_once LP_CORE_DIR . 'includes/blocks.php';
require_once LP_CORE_DIR . 'includes/thema-updates.php';
require_once LP_CORE_DIR . 'includes/klassiek-blok.php';
require_once LP_CORE_DIR . 'includes/taakplanner.php';
require_once LP_CORE_DIR . 'includes/vertalingen.php';

register_activation_hook( __FILE__, 'lp_core_activate' );
register_deactivation_hook( __FILE__, 'lp_core_deactivate' );

function lp_core_activate(): void {
	flush_rewrite_rules();

	// Favicon: het oude thema had een eigen instelling, WordPress heeft hiervoor het site-icoon.
	$favicon = (int) get_option( 'lp_other_theme_favicon_image_id' );
	if ( ! get_option( 'site_icon' ) && $favicon && wp_attachment_is_image( $favicon ) ) {
		update_option( 'site_icon', $favicon );
	}

}

function lp_core_deactivate(): void {
	wp_clear_scheduled_hook( 'lp_core_youtube_import' );
	flush_rewrite_rules();
}
