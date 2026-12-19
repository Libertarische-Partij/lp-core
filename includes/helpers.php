<?php
defined( 'ABSPATH' ) || exit;

/**
 * Leest een LP-instelling. De optienamen zijn gelijk aan die van het oude thema,
 * zodat alle bestaande waarden behouden blijven.
 */
function lp_core_option( string $name, mixed $default = '' ): mixed {
	$value = get_option( $name, $default );
	return ( null === $value || '' === $value ) ? $default : $value;
}

/**
 * Datum in de taal van de site.
 */
function lp_core_format_date( int $timestamp, string $format = '' ): string {
	if ( ! $timestamp ) {
		return '';
	}
	return wp_date( $format ?: get_option( 'date_format' ), $timestamp );
}

/**
 * Kaart (afbeelding + titel + regel eronder), gedeeld door video's, evenementen en pijlers.
 */
function lp_core_card( string $url, string $image_html, string $title, string $meta = '', string $extra_class = '', string $after = '', int $heading = 3 ): string {
	$h     = 'h' . min( 6, max( 2, $heading ) );
	$html  = '<article class="lp-card ' . esc_attr( $extra_class ) . '">';
	// De afbeelding linkt naar hetzelfde als de titel: voor toetsenbord en schermlezer verborgen, zodat de link niet dubbel klinkt.
	$html .= '<a class="lp-card__image" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">' . $image_html . '</a>';
	$html .= '<div class="lp-card__body">';
	if ( '' !== $meta ) {
		$html .= '<div class="lp-card__meta">' . $meta . '</div>';
	}
	$html .= '<' . $h . ' class="lp-card__title"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></' . $h . '>';
	$html .= $after;
	$html .= '</div></article>';
	return $html;
}
