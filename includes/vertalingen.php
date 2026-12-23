<?php
/**
 * Vertaling die blijft terugkomen onder Updates.
 *
 * Soms biedt WordPress dezelfde vertaling steeds opnieuw aan: het taalpakket op translate.wordpress.org
 * heeft dan een nieuwere datum dan de vertaling die erin zit, dus na elke installatie lijkt hij weer
 * verouderd. Na een installatie onthouden we welk pakket (plugin/thema, taal, versie en datum) is
 * geïnstalleerd; precies dat pakket wordt daarna 14 dagen niet meer aangeboden. Komt er een nieuwer
 * pakket (andere datum of versie), dan verschijnt dat gewoon.
 */

defined( 'ABSPATH' ) || exit;

const LP_CORE_VERTALINGEN = 'lp_core_vertalingen_geinstalleerd';

function lp_core_vertaling_sleutel( array $t ): string {
	return implode( '|', array( $t['type'] ?? '', $t['slug'] ?? '', $t['language'] ?? '', $t['version'] ?? '', $t['updated'] ?? '' ) );
}

/** Alle vertalingen die WordPress nu aanbiedt (uit de opgeslagen updategegevens). */
function lp_core_aangeboden_vertalingen(): array {
	$out = array();
	foreach ( array( 'update_core' => 'core', 'update_plugins' => 'plugin', 'update_themes' => 'theme' ) as $transient => $type ) {
		$data = get_site_transient( $transient );
		foreach ( ( is_object( $data ) && ! empty( $data->translations ) ) ? (array) $data->translations : array() as $t ) {
			$t         = (array) $t;
			$t['type'] = $t['type'] ?? $type;
			$out[]     = $t;
		}
	}
	return $out;
}

/* Na het installeren van vertalingen: onthoud welke pakketten het waren. */
add_action(
	'upgrader_process_complete',
	static function ( $upgrader, $extra ): void {
		if ( 'translation' !== ( $extra['type'] ?? '' ) ) {
			return;
		}
		$klaar     = (array) get_site_option( LP_CORE_VERTALINGEN, array() );
		$aangeboden = lp_core_aangeboden_vertalingen();
		foreach ( (array) ( $extra['translations'] ?? array() ) as $t ) {
			$t = (array) $t;
			foreach ( $aangeboden as $a ) {
				if ( ( $a['type'] ?? '' ) === ( $t['type'] ?? '' ) && ( $a['slug'] ?? '' ) === ( $t['slug'] ?? '' ) && ( $a['language'] ?? '' ) === ( $t['language'] ?? '' ) ) {
					$klaar[ lp_core_vertaling_sleutel( $a ) ] = time();
				}
			}
		}
		// Oude vermeldingen opruimen.
		$klaar = array_filter( $klaar, static fn( $tijd ) => (int) $tijd > time() - 30 * DAY_IN_SECONDS );
		update_site_option( LP_CORE_VERTALINGEN, $klaar );
	},
	5, // Vóór WordPress zelf de updategegevens ververst.
	2
);

/* Hetzelfde pakket niet opnieuw aanbieden binnen 14 dagen. */
$lp_core_filter_vertalingen = static function ( $data ) {
	if ( ! is_object( $data ) || empty( $data->translations ) ) {
		return $data;
	}
	$klaar = (array) get_site_option( LP_CORE_VERTALINGEN, array() );
	if ( ! $klaar ) {
		return $data;
	}
	$data->translations = array_values(
		array_filter(
			(array) $data->translations,
			static function ( $t ) use ( $klaar ): bool {
				$tijd = (int) ( $klaar[ lp_core_vertaling_sleutel( (array) $t ) ] ?? 0 );
				return $tijd < time() - 14 * DAY_IN_SECONDS;
			}
		)
	);
	return $data;
};
add_filter( 'site_transient_update_plugins', $lp_core_filter_vertalingen );
add_filter( 'site_transient_update_themes', $lp_core_filter_vertalingen );
add_filter( 'site_transient_update_core', $lp_core_filter_vertalingen );
