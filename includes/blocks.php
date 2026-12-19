<?php
/**
 * Blokken en koppelingen voor de blokeditor.
 *
 * 1. Koppeling "LP-pagina" (block bindings): een knop haalt zijn link uit LP instellingen
 *    (Lid worden-pagina, Doneerpagina, …). Verandert het adres van zo'n pagina, dan gaan
 *    alle knoppen vanzelf mee. In de blokcode:
 *    {"metadata":{"bindings":{"url":{"source":"lp-core/pagina","args":{"key":"lid"}}}}}
 *
 * 2. Echte blokken voor de shortcodes van LP Core (categorie "Libertaire Partij"), met een
 *    voorbeeld in de editor en instellingen in de zijbalk. De shortcodes blijven werken.
 */

defined( 'ABSPATH' ) || exit;

/* =========================================================================
 * Vaste LP-pagina's
 * ====================================================================== */

/**
 * @return array<string,array{0:string,1:string,2:string}> sleutel => [optie, standaardpad, label]
 */
function lp_core_pages(): array {
	return array(
		'lid'          => array( 'lp_pages_become_member_page_id', '/word-lid/', 'Lid worden-pagina' ),
		'doneer'       => array( 'lp_pages_donate_page_id', '/doneer/', 'Doneerpagina' ),
		'actief'       => array( 'lp_pages_get_active_page_id', '/word-actief/', 'Word actief-pagina' ),
		'kandidaat'    => array( 'lp_pages_candidate_page_id', '/word-actief/lp-kamerlid/', 'Kandidaat worden-pagina' ),
		'standpunten'  => array( 'lp_pages_standpoints_page_id', '/verkiezingen/standpunten/', 'Standpuntenpagina' ),
		'verkiezingen' => array( 'lp_pages_elections_page_id', '/verkiezingen/', 'Verkiezingenpagina' ),
		'evenementen'  => array( 'lp_pages_calendar_page_id', '/evenementen/', 'Evenementenpagina' ),
		'videos'       => array( 'lp_pages_youtube_videos_page_id', '/videos/', "Video'spagina" ),
		'video-shorts' => array( 'lp_pages_video_overview_page_id', '/video-en-shorts/', "Video's en shorts-pagina" ),
		'nieuws'       => array( 'page_for_posts', '/nieuws/', 'Nieuwspagina' ),
		'leden'        => array( 'lp_pages_members_decide_page_id', '/dit-is-de-lp/de-leden-beslissen/', 'De leden beslissen-pagina' ),
	);
}

/**
 * Adres van een vaste LP-pagina: de pagina uit LP instellingen, of anders het standaardpad.
 */
function lp_core_page_url( string $key ): string {
	$pages = lp_core_pages();
	if ( ! isset( $pages[ $key ] ) ) {
		return '';
	}
	[ $option, $path ] = $pages[ $key ];
	$id = (int) get_option( $option );
	if ( $id && 'publish' === get_post_status( $id ) ) {
		return (string) get_permalink( $id );
	}
	return home_url( $path );
}

add_action(
	'init',
	static function (): void {
		if ( function_exists( 'register_block_bindings_source' ) ) {
			register_block_bindings_source(
				'lp-core/pagina',
				array(
					'label'              => 'LP-pagina',
					'get_value_callback' => static fn( array $args ): string => lp_core_page_url( (string) ( $args['key'] ?? '' ) ),
				)
			);
		}
	}
);

/* =========================================================================
 * Blokken voor de shortcodes
 * ====================================================================== */

/**
 * Een blok per shortcode. Velden: type (number|text|select), label, default, en bij select de keuzes.
 * "context": wat het blok nodig heeft om iets te tonen, als uitleg in de editor.
 */
function lp_core_block_defs(): array {
	return array(
		'evenementen'     => array(
			'title'     => 'LP Evenementen',
			'icon'      => 'calendar-alt',
			'desc'      => 'De eerstvolgende evenementen uit de agenda, als kaarten.',
			'shortcode' => 'lp_events',
			'fields'    => array(
				'count' => array( 'type' => 'number', 'label' => 'Aantal evenementen', 'default' => 3, 'min' => 1, 'max' => 12 ),
				'kop'   => array(
					'type'    => 'select',
					'label'   => 'Kopniveau van de titels',
					'default' => '3',
					'options' => array( '3' => 'H3 (onder een sectiekop)', '2' => 'H2 (direct onder de paginatitel)' ),
				),
			),
		),
		'pijlers'         => array(
			'title'     => 'LP Pijlers',
			'icon'      => 'columns',
			'desc'      => 'De pijlers van de standpunten, als kaarten.',
			'shortcode' => 'lp_pijlers',
			'fields'    => array(
				'count' => array( 'type' => 'number', 'label' => 'Aantal (0 = alle)', 'default' => 0, 'min' => 0, 'max' => 20 ),
				'style' => array(
					'type'    => 'select',
					'label'   => 'Weergave',
					'default' => '',
					'options' => array( '' => 'Foto met titel', 'boxed' => 'Kaart met tekst' ),
				),
				'kop'   => array(
					'type'    => 'select',
					'label'   => 'Kopniveau van de titels',
					'default' => '3',
					'options' => array( '3' => 'H3 (onder een sectiekop)', '2' => 'H2 (direct onder de paginatitel)' ),
				),
			),
		),
		'pijler-hero'     => array(
			'title'     => 'LP Pijlerkop',
			'icon'      => 'cover-image',
			'desc'      => 'De grote kop met afbeelding van een pijler.',
			'context'   => 'Wordt gevuld op de pagina van een pijler.',
			'shortcode' => 'lp_pijler_hero',
			'fields'    => array(),
		),
		'pijler-inhoud'   => array(
			'title'     => 'LP Pijlertekst',
			'icon'      => 'text-page',
			'desc'      => 'De tekst van een pijler: de eerste alinea, de rest, of alles.',
			'context'   => 'Wordt gevuld op de pagina van een pijler.',
			'shortcode' => 'lp_pijler_content',
			'fields'    => array(
				'part' => array(
					'type'    => 'select',
					'label'   => 'Deel',
					'default' => 'all',
					'options' => array( 'all' => 'Alles', 'intro' => 'Eerste alinea', 'rest' => 'Alles na de eerste alinea' ),
				),
			),
		),
		'kandidaten'      => array(
			'title'     => 'LP Kandidaten',
			'icon'      => 'groups',
			'desc'      => 'De kandidatenlijst van een verkiezing.',
			'context'   => 'Wordt gevuld op de pagina van een verkiezing, of kies hieronder een verkiezing.',
			'shortcode' => 'lp_kandidaten',
			'fields'    => array(
				'verkiezing' => array( 'type' => 'text', 'label' => 'Verkiezing (slug, leeg = huidige pagina)', 'default' => '' ),
				'archief'    => array(
					'type'    => 'select',
					'label'   => 'Archieflinks',
					'default' => 'ja',
					'options' => array( 'ja' => 'Tonen', 'nee' => 'Verbergen' ),
				),
			),
		),
		'verkiezing-info' => array(
			'title'     => 'LP Verkiezingsgegevens',
			'icon'      => 'info-outline',
			'desc'      => 'Datum, uitslag en links van een verkiezing.',
			'context'   => 'Wordt gevuld op de pagina van een verkiezing.',
			'shortcode' => 'lp_verkiezing_info',
			'fields'    => array(),
		),
		'contact'         => array(
			'title'     => 'LP Contactgegevens',
			'icon'      => 'email',
			'desc'      => 'Adres, telefoon, e-mail, KvK en IBAN uit LP instellingen.',
			'shortcode' => 'lp_contact',
			'fields'    => array(),
		),
		'menu'            => array(
			'title'     => 'LP Menu',
			'icon'      => 'menu',
			'desc'      => "Een menu uit Weergave → Menu's, als lijst met pijltjes.",
			'shortcode' => 'lp_menu',
			'fields'    => array(
				'location' => array(
					'type'    => 'select',
					'label'   => 'Menu',
					'default' => 'footer',
					'options' => array( 'footer' => 'Footer menu', 'footer_cta' => 'Footer call-to-action' ),
				),
			),
		),
		'optie'           => array(
			'title'     => 'LP Instelling',
			'icon'      => 'admin-settings',
			'desc'      => 'Toont één waarde uit LP instellingen, bijvoorbeeld een tekst of e-mailadres.',
			'shortcode' => 'lp_option',
			'fields'    => array(
				'name' => array( 'type' => 'text', 'label' => 'Naam van de instelling, bijv. lp_contact_email', 'default' => '' ),
			),
		),
		'jaar'            => array(
			'title'     => 'LP Jaartal',
			'icon'      => 'calendar',
			'desc'      => 'Het huidige jaar, bijvoorbeeld voor © in de footer.',
			'shortcode' => 'lp_year',
			'fields'    => array(),
			'inline'    => true,
		),
	);
}

/**
 * Registreert blokken voor een lijst definities. Ook gebruikt door LP Video.
 *
 * @param string $ns   Naamruimte, bijv. "lp".
 * @param array  $defs Zie lp_core_block_defs().
 */
function lp_core_register_shortcode_blocks( string $ns, array $defs ): void {
	foreach ( $defs as $slug => $def ) {
		$attributes = array();
		foreach ( $def['fields'] as $name => $field ) {
			$attributes[ $name ] = array(
				'type'    => 'number' === $field['type'] ? 'number' : 'string',
				'default' => $field['default'],
			);
		}
		register_block_type(
			$ns . '/' . $slug,
			array(
				'api_version'     => 3,
				'title'           => $def['title'],
				'description'     => $def['desc'],
				'category'        => 'libertaire-partij',
				'icon'            => $def['icon'],
				'attributes'      => $attributes,
				'supports'        => array( 'html' => false, 'reusable' => true ),
				'editor_script_handles' => array( 'lp-core-blocks' ),
				'editor_style_handles'  => array_values( array_filter( array( 'lp-core', $def['editor_style'] ?? '' ) ) ),
				'render_callback' => static function ( array $attrs ) use ( $def ): string {
					$parts = '';
					foreach ( $def['fields'] as $name => $field ) {
						$value = $attrs[ $name ] ?? $field['default'];
						if ( '' === $value || null === $value ) {
							continue;
						}
						$parts .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
					}
					return do_shortcode( '[' . $def['shortcode'] . $parts . ']' );
				},
			)
		);
	}
	// De editor krijgt de definities mee, zodat één script alle blokken kan tonen.
	$GLOBALS['lp_core_editor_blocks'][ $ns ] = array_merge( $GLOBALS['lp_core_editor_blocks'][ $ns ] ?? array(), $defs );
}

add_filter(
	'block_categories_all',
	static function ( array $cats ): array {
		foreach ( $cats as $cat ) {
			if ( 'libertaire-partij' === $cat['slug'] ) {
				return $cats;
			}
		}
		array_unshift( $cats, array( 'slug' => 'libertaire-partij', 'title' => 'Libertaire Partij', 'icon' => null ) );
		return $cats;
	}
);

add_action(
	'init',
	static function (): void {
		wp_register_script(
			'lp-core-blocks',
			LP_CORE_URL . 'assets/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-hooks' ),
			LP_CORE_VERSION,
			true
		);
		lp_core_register_shortcode_blocks( 'lp', lp_core_block_defs() );
	},
	20
);

// Na alle registraties (ook die van LP Video) de definities en pagina's aan het editorscript geven.
add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		$pages = array();
		foreach ( lp_core_pages() as $key => $page ) {
			$pages[ $key ] = array( 'label' => $page[2], 'url' => lp_core_page_url( $key ) );
		}
		wp_enqueue_script( 'lp-core-blocks' );
		wp_add_inline_script(
			'lp-core-blocks',
			'window.lpCoreEditor = ' . wp_json_encode(
				array(
					'blocks' => $GLOBALS['lp_core_editor_blocks'] ?? array(),
					'pages'  => $pages,
				)
			) . ';',
			'before'
		);
	},
	5
);
