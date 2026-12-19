<?php
/**
 * Klassieke tekst in een blokpagina weer met alinea's tonen.
 *
 * Als een bericht of evenement uit de klassieke editor in de blokeditor wordt geopend, zet
 * WordPress (en The Events Calendar bij evenementen) de oude tekst in één blok "Klassiek"
 * (core/freeform). Op een pagina met blokken voegt WordPress geen alinea's meer toe, waardoor
 * zo'n tekst als één lap zonder witregels verscheen. Hier krijgt alleen dat blok zijn alinea's terug.
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'render_block',
	static function ( string $content, array $block ): string {
		if ( 'core/freeform' !== ( $block['blockName'] ?? '' ) || '' === trim( $content ) ) {
			return $content;
		}
		return wpautop( $content );
	},
	5,
	2
);
