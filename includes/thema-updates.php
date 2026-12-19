<?php
/**
 * Updates voor het thema StemLP 2025 via GitHub, ook voor oudere themaversies zonder
 * "Update URI"-kop (tot en met 1.5.9). Nieuwere versies hebben die kop en worden door
 * de update-module van het thema zelf bijgewerkt; dan doet dit bestand niets.
 */

defined( 'ABSPATH' ) || exit;

const LP_CORE_THEME_SLUG = 'stemlp-2025';
const LP_CORE_THEME_REPO = 'Libertarische-Partij/stemlp-2025';

/** Nieuwste release van het thema op GitHub (zes uur bewaard; "Opnieuw controleren" haalt opnieuw op). */
function lp_core_theme_release(): ?array {
	$key    = 'lp_core_theme_release';
	$forced = is_admin() && isset( $_GET['force-check'] ); // phpcs:ignore WordPress.Security.NonceVerification
	$cached = $forced ? false : get_site_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached['version'] ? $cached : null;
	}
	// Eerst via de gewone GitHub-pagina (geen API-limiet), anders via de API.
	$head = wp_remote_head( 'https://github.com/' . LP_CORE_THEME_REPO . '/releases/latest', array( 'redirection' => 0, 'timeout' => 10, 'user-agent' => 'stemlp.nl-wordpress' ) );
	$loc  = is_wp_error( $head ) ? '' : (string) wp_remote_retrieve_header( $head, 'location' );
	if ( preg_match( '~/releases/tag/([^/?#]+)$~', $loc, $m ) ) {
		$tag = rawurldecode( $m[1] );
		$out = array(
			'version' => ltrim( $tag, 'vV' ),
			'url'     => 'https://github.com/' . LP_CORE_THEME_REPO . '/releases/tag/' . rawurlencode( $tag ),
			'package' => 'https://github.com/' . LP_CORE_THEME_REPO . '/releases/download/' . rawurlencode( $tag ) . '/' . LP_CORE_THEME_SLUG . '.zip',
		);
		set_site_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}
	$res  = wp_remote_get(
		'https://api.github.com/repos/' . LP_CORE_THEME_REPO . '/releases/latest',
		array( 'timeout' => 10, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'stemlp.nl-wordpress' ) )
	);
	$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
	$out  = array( 'version' => '' );
	if ( 200 === (int) wp_remote_retrieve_response_code( $res ) && is_array( $body ) ) {
		$zip = '';
		foreach ( (array) ( $body['assets'] ?? array() ) as $asset ) {
			if ( LP_CORE_THEME_SLUG . '.zip' === ( $asset['name'] ?? '' ) ) {
				$zip = (string) $asset['browser_download_url'];
			}
		}
		if ( $zip ) {
			$out = array(
				'version' => ltrim( (string) ( $body['tag_name'] ?? '' ), 'vV' ),
				'url'     => (string) ( $body['html_url'] ?? 'https://github.com/' . LP_CORE_THEME_REPO ),
				'package' => $zip,
			);
		}
	}
	set_site_transient( $key, $out, $out['version'] ? 10 * MINUTE_IN_SECONDS : 30 * MINUTE_IN_SECONDS );
	return $out['version'] ? $out : null;
}

add_filter(
	'pre_set_site_transient_update_themes',
	static function ( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$theme = wp_get_theme( LP_CORE_THEME_SLUG );
		if ( ! $theme->exists() || '' !== (string) $theme->get( 'UpdateURI' ) ) {
			return $transient; // Niet geïnstalleerd, of het thema regelt zijn updates zelf.
		}
		$rel = lp_core_theme_release();
		if ( $rel && version_compare( $rel['version'], (string) $theme->get( 'Version' ), '>' ) ) {
			$transient->response[ LP_CORE_THEME_SLUG ] = array(
				'theme'       => LP_CORE_THEME_SLUG,
				'new_version' => $rel['version'],
				'url'         => $rel['url'],
				'package'     => $rel['package'],
			);
			unset( $transient->no_update[ LP_CORE_THEME_SLUG ] );
		}
		return $transient;
	}
);
