<?php
/**
 * Verkiezingen en kieslijsten.
 *
 * - Taxonomie "verkiezing" (Kandidaten → Verkiezingen), met per verkiezing: soort, plaats en datum.
 *   Elke verkiezing heeft een eigen pagina: /verkiezing/{slug}/ met de kieslijst op volgorde.
 * - Een kandidaat kan op meerdere lijsten staan, met per lijst een eigen nummer
 *   (vak "Kieslijsten"; opgeslagen in post-meta "lp_lijsten" = [ term_id => nummer ]).
 * - [lp_kandidaten]                       op de Kandidaten-pagina: lopende verkiezingen per blok + archief.
 * - [lp_kandidaten verkiezing="slug"]     één kieslijst op volgorde (op de verkiezingspagina vanzelf).
 * - [lp_verkiezing_info]                  soort, plaats, datum en beschrijving van de verkiezing (verkiezingspagina).
 *
 * Kandidaten zonder lijst blijven zichtbaar op de Kandidaten-pagina, met hun oude nummer (meta "nummer").
 */
defined( 'ABSPATH' ) || exit;

const LP_CORE_LIJSTEN = 'lp_lijsten';

/** Soorten verkiezingen: sleutel => [ naam, heeft een plaats? ]. */
function lp_core_verkiezing_types(): array {
	return array(
		'tweede-kamer'      => array( 'Tweede Kamer', false ),
		'gemeenteraad'      => array( 'Gemeenteraad', true ),
		'provinciale-staten' => array( 'Provinciale Staten', true ),
		'waterschap'        => array( 'Waterschap', true ),
		'europees'          => array( 'Europees Parlement', false ),
	);
}

/* -------------------------------------------------------------------------
 * Taxonomie
 * ---------------------------------------------------------------------- */
add_action(
	'init',
	static function (): void {
		register_taxonomy(
			'verkiezing',
			array( 'kandidaat' ),
			array(
				'labels'             => array(
					'name'          => 'Verkiezingen',
					'singular_name' => 'Verkiezing',
					'menu_name'     => 'Verkiezingen',
					'all_items'     => 'Alle verkiezingen',
					'edit_item'     => 'Verkiezing bewerken',
					'view_item'     => 'Verkiezing bekijken',
					'update_item'   => 'Verkiezing bijwerken',
					'add_new_item'  => 'Nieuwe verkiezing toevoegen',
					'new_item_name' => 'Naam van de verkiezing',
					'search_items'  => 'Verkiezingen zoeken',
					'not_found'     => 'Geen verkiezingen gevonden',
					'no_terms'      => 'Geen verkiezingen',
					'back_to_items' => '← Terug naar verkiezingen',
				),
				'public'             => true,
				'hierarchical'       => false,
				// Niet in de REST-API: anders toont de blokeditor een eigen paneel "Verkiezingen" naast het vak
				// "Kieslijsten", en overschrijven die twee elkaar bij het opslaan. Koppelen gaat alleen via "Kieslijsten".
				'show_in_rest'       => false,
				'show_admin_column'  => false,
				'meta_box_cb'        => false,
				'rewrite'            => array( 'slug' => 'verkiezing', 'with_front' => false ),
			)
		);
	},
	25 // Na de registratie van "kandidaat".
);

// Nieuwe adressen (/verkiezing/...) eenmalig activeren.
add_action(
	'init',
	static function (): void {
		if ( get_option( 'lp_core_verkiezing_rewrite' ) !== '1' ) {
			flush_rewrite_rules( false );
			update_option( 'lp_core_verkiezing_rewrite', '1' );
		}
	},
	99
);

/* -------------------------------------------------------------------------
 * Gegevens van een verkiezing
 * ---------------------------------------------------------------------- */
function lp_core_verkiezing_meta( WP_Term $term ): array {
	return array(
		'type'         => (string) get_term_meta( $term->term_id, 'lp_type', true ),
		'plaats'       => (string) get_term_meta( $term->term_id, 'lp_plaats', true ),
		'datum'        => (string) get_term_meta( $term->term_id, 'lp_datum', true ),
		'stemmen'      => (string) get_term_meta( $term->term_id, 'lp_stemmen', true ),
		'percentage'   => (string) get_term_meta( $term->term_id, 'lp_percentage', true ),
		'zetels'       => (string) get_term_meta( $term->term_id, 'lp_zetels', true ),
		'lijsttrekker' => (string) get_term_meta( $term->term_id, 'lp_lijsttrekker', true ),
		'links'        => (string) get_term_meta( $term->term_id, 'lp_links', true ),
	);
}

/** Links (downloads, programma, manifest) als [ [naam, adres], ... ]. Opgeslagen als "Naam | adres" per regel. */
function lp_core_verkiezing_links( WP_Term $term ): array {
	$out = array();
	foreach ( preg_split( '/\R/', lp_core_verkiezing_meta( $term )['links'] ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( 2 === count( $parts ) && '' !== $parts[0] && '' !== $parts[1] ) {
			$out[] = $parts;
		}
	}
	return $out;
}

/** Uitslag als tekst, bijv. "2.754 stemmen · 0,03% · 0 zetels". Leeg als er niets bekend is. */
function lp_core_verkiezing_uitslag( WP_Term $term ): string {
	$m     = lp_core_verkiezing_meta( $term );
	$parts = array();
	if ( '' !== $m['stemmen'] ) {
		$parts[] = number_format_i18n( (int) $m['stemmen'] ) . ' ' . ( 1 === (int) $m['stemmen'] ? 'stem' : 'stemmen' );
	}
	if ( '' !== $m['percentage'] ) {
		$parts[] = str_replace( '.', ',', $m['percentage'] ) . '%';
	}
	if ( '' !== $m['zetels'] ) {
		$parts[] = (int) $m['zetels'] . ' ' . ( 1 === (int) $m['zetels'] ? 'zetel' : 'zetels' );
	}
	return implode( ' · ', $parts );
}

/** Voorbij = de verkiezingsdatum ligt vóór vandaag. Zonder datum: lopend. */
function lp_core_verkiezing_is_past( WP_Term $term ): bool {
	$datum = lp_core_verkiezing_meta( $term )['datum'];
	return '' !== $datum && $datum < wp_date( 'Y-m-d' );
}

/** Korte omschrijving, bijv. "Gemeenteraad Utrecht · 18 maart 2026". */
function lp_core_verkiezing_subtitle( WP_Term $term ): string {
	$m     = lp_core_verkiezing_meta( $term );
	$types = lp_core_verkiezing_types();
	$parts = array();
	if ( isset( $types[ $m['type'] ] ) ) {
		$parts[] = trim( $types[ $m['type'] ][0] . ( $types[ $m['type'] ][1] && '' !== $m['plaats'] ? ' ' . $m['plaats'] : '' ) );
	} elseif ( '' !== $m['plaats'] ) {
		$parts[] = $m['plaats'];
	}
	if ( '' !== $m['datum'] ) {
		$parts[] = wp_date( 'j F Y', strtotime( $m['datum'] . ' 12:00' ) );
	}
	return implode( ' · ', $parts );
}

/** Verkiezingen, lopend (oplopend op datum, zonder datum achteraan) of voorbij (nieuwste eerst). */
function lp_core_verkiezingen( bool $past ): array {
	$terms = get_terms( array( 'taxonomy' => 'verkiezing', 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$terms = array_values( array_filter( $terms, static fn( $t ) => lp_core_verkiezing_is_past( $t ) === $past ) );
	usort(
		$terms,
		static function ( $a, $b ) use ( $past ) {
			$da = lp_core_verkiezing_meta( $a )['datum'] ?: ( $past ? '0000' : '9999' );
			$db = lp_core_verkiezing_meta( $b )['datum'] ?: ( $past ? '0000' : '9999' );
			return $past ? strcmp( $db, $da ) : strcmp( $da, $db );
		}
	);
	return $terms;
}

/* -------------------------------------------------------------------------
 * Velden bij een verkiezing (toevoegen + bewerken)
 * ---------------------------------------------------------------------- */
function lp_core_verkiezing_fields_html( array $m, bool $table ): string {
	$select = '<select name="lp_type" id="lp-type"><option value="">— Kies —</option>';
	foreach ( lp_core_verkiezing_types() as $key => $type ) {
		$select .= '<option value="' . esc_attr( $key ) . '"' . selected( $m['type'], $key, false ) . '>' . esc_html( $type[0] ) . '</option>';
	}
	$select .= '</select>';
	$fields = array(
		array( 'lp-type', 'Soort verkiezing', $select, '' ),
		array( 'lp-plaats', 'Plaats', '<input type="text" name="lp_plaats" id="lp-plaats" value="' . esc_attr( $m['plaats'] ) . '">', 'Gemeente, provincie of waterschap. Leeg laten bij Tweede Kamer en Europees Parlement.' ),
		array( 'lp-datum', 'Verkiezingsdatum', '<input type="date" name="lp_datum" id="lp-datum" value="' . esc_attr( $m['datum'] ) . '">', 'Na deze datum staat de lijst bij "Eerdere verkiezingen".' ),
		array( 'lp-lijsttrekker', 'Lijsttrekker', '<input type="text" name="lp_lijsttrekker" id="lp-lijsttrekker" value="' . esc_attr( $m['lijsttrekker'] ?? '' ) . '">', 'Vooral handig als de kandidatenlijst zelf niet op de site staat.' ),
		array( 'lp-stemmen', 'Uitslag: stemmen', '<input type="number" min="0" step="1" name="lp_stemmen" id="lp-stemmen" value="' . esc_attr( $m['stemmen'] ?? '' ) . '">', 'Aantal stemmen op de LP. Leeg laten als het (nog) niet bekend is.' ),
		array( 'lp-percentage', 'Uitslag: percentage', '<input type="text" name="lp_percentage" id="lp-percentage" value="' . esc_attr( $m['percentage'] ?? '' ) . '" placeholder="0,15">', 'Zonder %-teken, bijv. 0,15.' ),
		array( 'lp-zetels', 'Uitslag: zetels', '<input type="number" min="0" step="1" name="lp_zetels" id="lp-zetels" value="' . esc_attr( $m['zetels'] ?? '' ) . '">', '' ),
		array( 'lp-links', 'Links en downloads', '<textarea name="lp_links" id="lp-links" rows="4" class="large-text" placeholder="Verkiezingsprogramma | https://stemlp.nl/wp-content/uploads/…pdf">' . esc_textarea( $m['links'] ?? '' ) . '</textarea><p><button type="button" class="button" id="lp-links-kies">Document uit mediabibliotheek toevoegen</button></p>', 'Eén link per regel: naam | adres. Met de knop kies of upload je een document; het komt er dan zelf bij. Staat er alleen een adres op een regel, dan wordt de titel van het bestand de naam. Verschijnen als knoppen op de verkiezingspagina.' ),
	);
	$html = wp_nonce_field( 'lp_core_verkiezing', 'lp_core_verkiezing_nonce', true, false );
	foreach ( $fields as $f ) {
		$help = $f[3] ? '<p class="description">' . esc_html( $f[3] ) . '</p>' : '';
		$html .= $table
			? '<tr class="form-field"><th scope="row"><label for="' . $f[0] . '">' . $f[1] . '</label></th><td>' . $f[2] . $help . '</td></tr>'
			: '<div class="form-field"><label for="' . $f[0] . '">' . $f[1] . '</label>' . $f[2] . $help . '</div>';
	}
	return $html;
}

add_action(
	'verkiezing_add_form_fields',
	static function (): void {
		echo lp_core_verkiezing_fields_html( array( 'type' => '', 'plaats' => '', 'datum' => '', 'stemmen' => '', 'percentage' => '', 'zetels' => '', 'lijsttrekker' => '', 'links' => '' ), false ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
);
add_action(
	'verkiezing_edit_form_fields',
	static function ( WP_Term $term ): void {
		echo lp_core_verkiezing_fields_html( lp_core_verkiezing_meta( $term ), true ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
);

/** Naam voor een link zonder naam: de titel van het bestand in de mediabibliotheek, anders de bestandsnaam. */
function lp_core_link_naam( string $url ): string {
	$id    = attachment_url_to_postid( $url );
	$titel = $id ? (string) get_the_title( $id ) : '';
	if ( '' === $titel ) {
		$titel = (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_FILENAME );
	}
	$titel = trim( preg_replace( '/[-_]+/', ' ', $titel ) );
	return '' !== $titel ? ucfirst( $titel ) : 'Download';
}

$lp_core_save_verkiezing = static function ( int $term_id ): void {
	if ( ! isset( $_POST['lp_core_verkiezing_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lp_core_verkiezing_nonce'] ), 'lp_core_verkiezing' ) || ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	$type  = sanitize_key( wp_unslash( $_POST['lp_type'] ?? '' ) );
	$datum = sanitize_text_field( wp_unslash( $_POST['lp_datum'] ?? '' ) );
	update_term_meta( $term_id, 'lp_type', isset( lp_core_verkiezing_types()[ $type ] ) ? $type : '' );
	update_term_meta( $term_id, 'lp_plaats', sanitize_text_field( wp_unslash( $_POST['lp_plaats'] ?? '' ) ) );
	update_term_meta( $term_id, 'lp_datum', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) ? $datum : '' );
	$stemmen = trim( (string) wp_unslash( $_POST['lp_stemmen'] ?? '' ) );
	$zetels  = trim( (string) wp_unslash( $_POST['lp_zetels'] ?? '' ) );
	$pct     = str_replace( ',', '.', trim( sanitize_text_field( wp_unslash( $_POST['lp_percentage'] ?? '' ) ), " %\t" ) );
	update_term_meta( $term_id, 'lp_stemmen', '' === $stemmen ? '' : (string) absint( str_replace( '.', '', $stemmen ) ) );
	update_term_meta( $term_id, 'lp_zetels', '' === $zetels ? '' : (string) absint( $zetels ) );
	update_term_meta( $term_id, 'lp_percentage', is_numeric( $pct ) ? $pct : '' );
	update_term_meta( $term_id, 'lp_lijsttrekker', sanitize_text_field( wp_unslash( $_POST['lp_lijsttrekker'] ?? '' ) ) );
	$links = array();
	foreach ( preg_split( '/\R/', (string) wp_unslash( $_POST['lp_links'] ?? '' ) ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		// Alleen een adres (bijv. geplakt uit de mediabibliotheek): de titel van het bestand wordt de naam.
		if ( 1 === count( $parts ) && preg_match( '~^https?://~i', $parts[0] ) ) {
			$parts = array( lp_core_link_naam( $parts[0] ), $parts[0] );
		}
		if ( 2 === count( $parts ) && '' === $parts[0] && '' !== $parts[1] ) {
			$parts[0] = lp_core_link_naam( $parts[1] );
		}
		if ( 2 === count( $parts ) && '' !== $parts[0] && '' !== esc_url_raw( $parts[1] ) ) {
			$links[] = sanitize_text_field( $parts[0] ) . ' | ' . esc_url_raw( $parts[1] );
		}
	}
	update_term_meta( $term_id, 'lp_links', implode( "\n", $links ) );
};
add_action( 'created_verkiezing', $lp_core_save_verkiezing );
add_action( 'edited_verkiezing', $lp_core_save_verkiezing );

/** Kolommen in de lijst met verkiezingen. */
add_filter(
	'manage_edit-verkiezing_columns',
	static function ( array $columns ): array {
		unset( $columns['description'], $columns['posts'] );
		$columns['lp_soort']      = 'Soort';
		$columns['lp_datum']      = 'Datum';
		$columns['lp_uitslag']    = 'Uitslag';
		$columns['lp_kandidaten'] = 'Kandidaten';
		return $columns;
	}
);
add_filter(
	'manage_verkiezing_custom_column',
	static function ( $out, string $column, int $term_id ) {
		$term = get_term( $term_id, 'verkiezing' );
		if ( ! $term instanceof WP_Term ) {
			return $out;
		}
		$m = lp_core_verkiezing_meta( $term );
		if ( 'lp_soort' === $column ) {
			$types = lp_core_verkiezing_types();
			return esc_html( trim( ( $types[ $m['type'] ][0] ?? '' ) . ' ' . $m['plaats'] ) );
		}
		if ( 'lp_datum' === $column ) {
			return '' === $m['datum'] ? '—' : esc_html( wp_date( 'j M Y', strtotime( $m['datum'] . ' 12:00' ) ) ) . ( lp_core_verkiezing_is_past( $term ) ? ' <span style="color:#646970">(voorbij)</span>' : '' );
		}
		if ( 'lp_uitslag' === $column ) {
			return esc_html( lp_core_verkiezing_uitslag( $term ) ?: '—' );
		}
		if ( 'lp_kandidaten' === $column ) {
			return '<a href="' . esc_url( admin_url( 'edit.php?post_type=kandidaat&verkiezing=' . $term->slug ) ) . '">' . (int) $term->count . '</a>';
		}
		return $out;
	},
	10,
	3
);

/* -------------------------------------------------------------------------
 * Kieslijsten bij een kandidaat
 * ---------------------------------------------------------------------- */

/**
 * [ term_id => nummer ] van een kandidaat (alleen bestaande verkiezingen).
 * Ook een verkiezing die op een andere manier is gekoppeld (zonder nummer) telt mee,
 * zodat opslaan via "Kieslijsten" die koppeling nooit stilletjes weghaalt.
 */
function lp_core_kandidaat_lijsten( int $post_id ): array {
	$lijsten = get_post_meta( $post_id, LP_CORE_LIJSTEN, true );
	$out     = array();
	foreach ( is_array( $lijsten ) ? $lijsten : array() as $term_id => $nr ) {
		if ( term_exists( (int) $term_id, 'verkiezing' ) ) {
			$out[ (int) $term_id ] = (int) $nr;
		}
	}
	$assigned = wp_get_object_terms( $post_id, 'verkiezing', array( 'fields' => 'ids' ) );
	foreach ( is_wp_error( $assigned ) ? array() : $assigned as $term_id ) {
		$out += array( (int) $term_id => 0 );
	}
	return $out;
}

add_action(
	'add_meta_boxes_kandidaat',
	static function (): void {
		add_meta_box( 'lp-kieslijsten', 'Kieslijsten', 'lp_core_kieslijsten_box', 'kandidaat', 'side', 'high' );
	},
	5
);

function lp_core_kieslijsten_box( WP_Post $post ): void {
	$terms = get_terms( array( 'taxonomy' => 'verkiezing', 'hide_empty' => false ) );
	$terms = is_wp_error( $terms ) ? array() : $terms;
	usort( $terms, static fn( $a, $b ) => strcmp( lp_core_verkiezing_meta( $b )['datum'], lp_core_verkiezing_meta( $a )['datum'] ) );
	$lijsten = lp_core_kandidaat_lijsten( $post->ID );
	wp_nonce_field( 'lp_core_kieslijsten', 'lp_core_kieslijsten_nonce' );

	if ( ! $terms ) {
		echo '<p>Er zijn nog geen verkiezingen. Maak er eerst een aan bij <a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=verkiezing&post_type=kandidaat' ) ) . '">Kandidaten → Verkiezingen</a>.</p>';
		return;
	}
	$options = static function ( int $current ) use ( $terms ): string {
		$html = '<option value="">— Kies een verkiezing —</option>';
		foreach ( $terms as $t ) {
			$sub   = lp_core_verkiezing_subtitle( $t );
			$html .= '<option value="' . (int) $t->term_id . '"' . selected( $current, $t->term_id, false ) . '>' . esc_html( $t->name . ( $sub ? ' (' . $sub . ')' : '' ) ) . '</option>';
		}
		return $html;
	};
	$row = static fn( int $term_id, string $nr ): string => '<div class="lp-lijst"><select name="lp_lijst_term[]" aria-label="Verkiezing">' . $options( $term_id ) . '</select><div class="lp-lijst__nr"><label>Nummer <input type="number" min="1" step="1" name="lp_lijst_nr[]" value="' . esc_attr( $nr ) . '" class="small-text"></label><button type="button" class="button-link button-link-delete lp-lijst-remove">Verwijderen</button></div></div>';

	echo '<p>Op welke kieslijst(en) staat deze kandidaat, en op welk nummer?</p>';
	echo '<style>.lp-lijst{margin:0 0 12px;padding:0 0 12px;border-bottom:1px solid #dcdcde}.lp-lijst select{width:100%;max-width:100%}.lp-lijst__nr{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:6px}.lp-lijst__nr input{width:70px}</style>';
	echo '<div class="lp-lijsten">';
	if ( $lijsten ) {
		foreach ( $lijsten as $term_id => $nr ) {
			echo $row( $term_id, (string) $nr ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	} else {
		// Nog geen lijst: het oude nummer alvast invullen.
		echo $row( 0, (string) get_post_meta( $post->ID, 'nummer', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</div>';
	echo '<p><button type="button" class="button" id="lp-lijst-add">Lijst toevoegen</button></p>';
	echo '<template id="lp-lijst-row">' . $row( 0, '' ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput
	?>
	<script>
	( function () {
		const tbody = document.querySelector( '.lp-lijsten' );
		document.getElementById( 'lp-lijst-add' ).addEventListener( 'click', function () {
			tbody.appendChild( document.getElementById( 'lp-lijst-row' ).content.firstElementChild.cloneNode( true ) );
		} );
		tbody.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'lp-lijst-remove' ) ) {
				e.target.closest( '.lp-lijst' ).remove();
			}
		} );
	} )();
	</script>
	<?php
}

add_action(
	'save_post_kandidaat',
	static function ( int $post_id ): void {
		if ( ! isset( $_POST['lp_core_kieslijsten_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lp_core_kieslijsten_nonce'] ), 'lp_core_kieslijsten' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$terms   = array_map( 'absint', (array) wp_unslash( $_POST['lp_lijst_term'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$numbers = array_map( 'absint', (array) wp_unslash( $_POST['lp_lijst_nr'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$lijsten = array();
		foreach ( $terms as $i => $term_id ) {
			if ( $term_id && term_exists( $term_id, 'verkiezing' ) ) {
				$lijsten[ $term_id ] = $numbers[ $i ] ?? 0;
			}
		}
		update_post_meta( $post_id, LP_CORE_LIJSTEN, $lijsten );
		wp_set_object_terms( $post_id, array_keys( $lijsten ), 'verkiezing' );
	}
);

/** Kolom "Kieslijsten" in de kandidatenlijst (in plaats van het oude "Nr."), en filter per verkiezing. */
add_filter(
	'manage_kandidaat_posts_columns',
	static function ( array $columns ): array {
		unset( $columns['lp_nummer'] );
		return array_slice( $columns, 0, 2, true ) + array( 'lp_lijsten' => 'Kieslijsten' ) + array_slice( $columns, 2, null, true );
	},
	20
);
add_action(
	'manage_kandidaat_posts_custom_column',
	static function ( string $column, int $post_id ): void {
		if ( 'lp_lijsten' !== $column ) {
			return;
		}
		$out = array();
		foreach ( lp_core_kandidaat_lijsten( $post_id ) as $term_id => $nr ) {
			$term  = get_term( $term_id, 'verkiezing' );
			$out[] = esc_html( $term->name ) . ( $nr ? ' <strong>#' . (int) $nr . '</strong>' : '' );
		}
		echo $out ? implode( '<br>', $out ) : '<span style="color:#646970">Nog geen lijst</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
	},
	10,
	2
);
add_action(
	'restrict_manage_posts',
	static function ( string $post_type ): void {
		if ( 'kandidaat' !== $post_type ) {
			return;
		}
		$current = sanitize_title( wp_unslash( $_GET['verkiezing'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<select name="verkiezing"><option value="">Alle verkiezingen</option>';
		foreach ( (array) get_terms( array( 'taxonomy' => 'verkiezing', 'hide_empty' => false ) ) as $t ) {
			if ( $t instanceof WP_Term ) {
				echo '<option value="' . esc_attr( $t->slug ) . '"' . selected( $current, $t->slug, false ) . '>' . esc_html( $t->name ) . '</option>';
			}
		}
		echo '</select>';
	}
);

/* -------------------------------------------------------------------------
 * Weergave
 * ---------------------------------------------------------------------- */

/** Kaart van één kandidaat, met het nummer op deze lijst. */
function lp_core_kandidaat_card( WP_Post $p, int $nr ): string {
	$field = static fn( string $name ): string => (string) get_post_meta( $p->ID, $name, true );
	$job   = $field( 'occupatie' );
	$place = trim( $field( 'geboorteplaats' ) . ( $field( 'geboortejaar' ) ? ', ' . $field( 'geboortejaar' ) : '' ), ', ' );
	$quote = $field( 'quote' );
	$name  = preg_replace( '/^\s*\d+\s*[.)]\s*/u', '', get_the_title( $p ) ); // "1. Naam" → "Naam"
	$first = strtok( $name, ' ' );

	$html  = '<article class="lp-card lp-card--kandidaat lp-card--boxed">';
	$photo = get_the_post_thumbnail( $p, 'medium_large', array( 'alt' => '' ) );
	if ( '' === $photo ) {
		// Geen foto: een vlak in de LP-kleuren met een silhouet, even groot als een foto.
		$photo = '<span class="lp-kandidaat__placeholder" role="img" aria-label="Geen foto"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 12a5 5 0 1 0-5-5 5 5 0 0 0 5 5Zm0 2c-4.4 0-8 2.2-8 5v2h16v-2c0-2.8-3.6-5-8-5Z"/></svg></span>';
	}
	$html .= '<div class="lp-card__image">' . $photo;
	if ( $nr ) {
		$html .= '<span class="lp-date-badge lp-kandidaat__nr"><span class="lp-date-badge__month">Nr.</span><span class="lp-date-badge__day">' . (int) $nr . '</span></span>';
	}
	$html .= '</div><div class="lp-card__body">';
	if ( $job ) {
		$html .= '<p class="lp-card__meta">' . esc_html( $job ) . '</p>';
	}
	$html .= '<h3 class="lp-card__title">' . esc_html( $name ) . '</h3>';
	if ( $place ) {
		$html .= '<p class="lp-card__venue">' . esc_html( $place ) . '</p>';
	}
	if ( $quote ) {
		$html .= '<blockquote class="lp-card__quote"><p>' . esc_html( $quote ) . '</p></blockquote>';
	}
	if ( '' !== trim( $p->post_content ) ) {
		// Met een Meer-blok (<!--more-->) toont de kaart alleen het deel erboven, plus een link naar het hele verhaal.
		$ext  = get_extended( $p->post_content );
		$body = apply_filters( 'the_content', $ext['main'] );
		if ( '' !== trim( $ext['extended'] ) ) {
			$body .= '<p class="wp-block-post-excerpt__more-text lp-card__readmore"><a class="wp-block-post-excerpt__more-link" href="' . esc_url( get_permalink( $p ) ) . '">Lees meer</a></p>';
		}
		$html .= '<details class="lp-card__more"><summary>Meer over ' . esc_html( $first ) . '</summary>' . $body . '</details>';
	}
	return $html . '</div></article>';
}

/** Klapt bij openen/sluiten van één kaart de andere kaarten in dezelfde rij mee open/dicht. */
function lp_core_kandidaten_script(): void {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_register_script( 'lp-core-kandidaten', false, array(), LP_CORE_VERSION, true );
	wp_enqueue_script( 'lp-core-kandidaten' );
	wp_add_inline_script(
		'lp-core-kandidaten',
		"document.addEventListener('toggle',function(e){var d=e.target;if(!d.matches||!d.matches('.lp-grid--kandidaten .lp-card__more'))return;if(d.dataset.lpSync){delete d.dataset.lpSync;return;}var c=d.closest('.lp-card'),g=d.closest('.lp-grid--kandidaten');if(!c||!g)return;var t=c.offsetTop;g.querySelectorAll('.lp-card').forEach(function(o){if(o===c||o.offsetTop!==t)return;var od=o.querySelector('.lp-card__more');if(od&&od.open!==d.open){od.dataset.lpSync='1';od.open=d.open;}});},true);"
	);
}

/** Raster van kandidaten: [ [WP_Post, nummer], ... ], gesorteerd op nummer (zonder nummer achteraan). */
function lp_core_kandidaten_grid( array $items ): string {
	if ( ! $items ) {
		return '';
	}
	usort( $items, static fn( $a, $b ) => ( $a[1] ?: PHP_INT_MAX ) <=> ( $b[1] ?: PHP_INT_MAX ) ?: strcmp( $a[0]->post_title, $b[0]->post_title ) );
	lp_core_kandidaten_script();
	$html = '<div class="lp-grid lp-grid--boxed lp-grid--kandidaten">';
	foreach ( $items as $item ) {
		$html .= lp_core_kandidaat_card( $item[0], (int) $item[1] );
	}
	return $html . '</div>';
}

/** De kieslijst van één verkiezing. */
function lp_core_kieslijst( WP_Term $term ): array {
	$posts = get_posts(
		array(
			'post_type'   => 'kandidaat',
			'numberposts' => -1,
			'tax_query'   => array( array( 'taxonomy' => 'verkiezing', 'terms' => $term->term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	return array_map( static fn( $p ) => array( $p, lp_core_kandidaat_lijsten( $p->ID )[ $term->term_id ] ?? 0 ), $posts );
}

add_action(
	'init',
	static function (): void {
		remove_shortcode( 'lp_kandidaten' );
		add_shortcode( 'lp_kandidaten', 'lp_core_kandidaten_shortcode' );
		add_shortcode( 'lp_verkiezing_info', 'lp_core_verkiezing_info_shortcode' );
	},
	30
);

function lp_core_kandidaten_shortcode( $atts ): string {
	if ( ! post_type_exists( 'kandidaat' ) ) {
		return '';
	}
	$atts = shortcode_atts( array( 'verkiezing' => '', 'archief' => 'ja' ), $atts, 'lp_kandidaten' );
	if ( function_exists( 'lp_core_enqueue_style' ) ) {
		lp_core_enqueue_style();
	}

	// Eén lijst: opgegeven, of de verkiezingspagina waarop we staan.
	$term = '' !== $atts['verkiezing'] ? get_term_by( 'slug', sanitize_title( $atts['verkiezing'] ), 'verkiezing' ) : ( is_tax( 'verkiezing' ) ? get_queried_object() : null );
	if ( $term instanceof WP_Term ) {
		$items = lp_core_kieslijst( $term );
		if ( $items ) {
			return lp_core_kandidaten_grid( $items );
		}
		return lp_core_verkiezing_is_past( $term )
			? '<p class="lp-verkiezing-leeg">De kandidatenlijst van deze verkiezing staat niet op de site. Stond jij op deze lijst, of heb je de lijst nog? <a href="/contact/">Laat het ons weten</a>.</p>'
			: '<p class="lp-verkiezing-leeg">De kandidaten voor deze verkiezing worden binnenkort bekendgemaakt.</p>';
	}

	// Kandidaten-pagina: lopende verkiezingen, dan kandidaten zonder lijst, dan het archief.
	$html   = '';
	$blocks = 0;
	foreach ( lp_core_verkiezingen( false ) as $t ) {
		$items = lp_core_kieslijst( $t );
		if ( ! $items ) {
			continue;
		}
		$blocks++;
		$sub   = lp_core_verkiezing_subtitle( $t );
		$html .= '<section class="lp-verkiezing-blok"><header class="lp-verkiezing-blok__head"><h2 class="wp-block-heading">' . esc_html( $t->name ) . '</h2>';
		$html .= ( $sub ? '<p class="lp-verkiezing-blok__sub">' . esc_html( $sub ) . '</p>' : '' );
		$html .= '<a class="lp-verkiezing-blok__link" href="' . esc_url( get_term_link( $t ) ) . '">Bekijk de lijst →</a></header>';
		$html .= lp_core_kandidaten_grid( $items ) . '</section>';
	}

	$loose = array();
	foreach ( get_posts( array( 'post_type' => 'kandidaat', 'numberposts' => -1 ) ) as $p ) {
		if ( ! lp_core_kandidaat_lijsten( $p->ID ) ) {
			$loose[] = array( $p, (int) get_post_meta( $p->ID, 'nummer', true ) );
		}
	}
	if ( $loose ) {
		$html .= '<section class="lp-verkiezing-blok">' . ( $blocks ? '<header class="lp-verkiezing-blok__head"><h2 class="wp-block-heading">Kandidaten</h2></header>' : '' ) . lp_core_kandidaten_grid( $loose ) . '</section>';
	}

	if ( 'nee' !== $atts['archief'] ) {
		$past = lp_core_verkiezingen( true );
		if ( $past ) {
			// Per jaar, nieuwste eerst; binnen een jaar Tweede Kamer, Europees, Provinciaal, Waterschap, Gemeente.
			$order  = array_flip( array( 'tweede-kamer', 'europees', 'provinciale-staten', 'waterschap', 'gemeenteraad' ) );
			$byYear = array();
			foreach ( $past as $t ) {
				$m                        = lp_core_verkiezing_meta( $t );
				$byYear[ substr( $m['datum'], 0, 4 ) ?: '—' ][] = $t;
			}
			krsort( $byYear );
			$html .= '<section class="lp-verkiezing-archief"><h2 class="wp-block-heading">Eerdere verkiezingen</h2>';
			foreach ( $byYear as $year => $terms ) {
				usort( $terms, static fn( $a, $b ) => ( $order[ lp_core_verkiezing_meta( $a )['type'] ] ?? 9 ) <=> ( $order[ lp_core_verkiezing_meta( $b )['type'] ] ?? 9 ) ?: strcmp( $a->name, $b->name ) );
				$html .= '<h3 class="lp-verkiezing-archief__year">' . esc_html( (string) $year ) . '</h3><ul class="lp-verkiezing-archief__list">';
				foreach ( $terms as $t ) {
					$sub     = lp_core_verkiezing_subtitle( $t );
					$uitslag = lp_core_verkiezing_uitslag( $t );
					$count   = (int) $t->count;
					$html   .= '<li class="' . ( $count ? '' : 'lp-verkiezing-archief__item--zonder-lijst' ) . '"><a href="' . esc_url( get_term_link( $t ) ) . '"><strong>' . esc_html( $t->name ) . '</strong>';
					$html   .= $sub ? '<span>' . esc_html( $sub ) . '</span>' : '';
					$html   .= '<span class="lp-verkiezing-archief__meta">' . esc_html( $count ? sprintf( _n( '%d kandidaat', '%d kandidaten', $count, 'lp-core' ), $count ) : 'Kandidatenlijst niet beschikbaar' ) . ( $uitslag ? ' · ' . esc_html( $uitslag ) : '' ) . '</span></a></li>';
				}
				$html .= '</ul>';
			}
			$html .= '</section>';
		}
	}
	return '' !== $html ? $html : '<p>Er staan nog geen kandidaten op de site.</p>';
}

/** Soort, plaats, datum en beschrijving van de verkiezing (voor de verkiezingspagina). */
function lp_core_verkiezing_info_shortcode(): string {
	$term = is_tax( 'verkiezing' ) ? get_queried_object() : null;
	if ( ! $term instanceof WP_Term ) {
		return '';
	}
	$sub  = lp_core_verkiezing_subtitle( $term );
	$html = '<div class="lp-verkiezing-info">';
	if ( $sub ) {
		$html .= '<p class="lp-verkiezing-info__sub">' . esc_html( $sub ) . '</p>';
	}
	$m       = lp_core_verkiezing_meta( $term );
	$uitslag = lp_core_verkiezing_uitslag( $term );
	$facts   = array();
	if ( '' !== $m['lijsttrekker'] ) {
		$facts[] = '<li><strong>Lijsttrekker:</strong> ' . esc_html( $m['lijsttrekker'] ) . '</li>';
	}
	if ( '' !== $uitslag ) {
		$facts[] = '<li><strong>Uitslag LP:</strong> ' . esc_html( $uitslag ) . '</li>';
	}
	if ( $facts ) {
		$html .= '<ul class="lp-verkiezing-info__facts">' . implode( '', $facts ) . '</ul>';
	}
	$links = lp_core_verkiezing_links( $term );
	if ( $links ) {
		$html .= '<div class="wp-block-buttons lp-verkiezing-info__links">';
		foreach ( $links as $link ) {
			$is_file = (bool) preg_match( '/\.(pdf|docx?|odt)(\?|$)/i', $link[1] );
			$html   .= '<div class="wp-block-button is-style-lp-white' . ( $is_file ? ' lp-link--download' : '' ) . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $link[1] ) . '"' . ( $is_file ? ' download' : '' ) . '>' . esc_html( $link[0] ) . '</a></div>';
		}
		$html .= '</div>';
	}
	if ( lp_core_verkiezing_is_past( $term ) ) {
		$html .= '<p class="lp-verkiezing-info__past">' . ( $term->count ? 'Deze verkiezing is voorbij. Dit was onze kieslijst.' : 'Deze verkiezing is voorbij.' ) . '</p>';
	}
	if ( '' !== trim( $term->description ) ) {
		$html .= wpautop( wp_kses_post( $term->description ) );
	}
	return $html . '</div>';
}

/** Op de pagina van een kandidaat: op welke lijst(en) staat hij/zij. */
add_filter(
	'the_content',
	static function ( string $content ): string {
		if ( ! is_singular( 'kandidaat' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$items = array();
		foreach ( lp_core_kandidaat_lijsten( get_the_ID() ) as $term_id => $nr ) {
			$t       = get_term( $term_id, 'verkiezing' );
			$items[] = '<li><a href="' . esc_url( get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>' . ( $nr ? ' — nummer ' . (int) $nr : '' ) . '</li>';
		}
		return $items ? $content . '<div class="lp-kandidaat-lijsten"><h2 class="wp-block-heading">Kandidaat voor</h2><ul>' . implode( '', $items ) . '</ul></div>' : $content;
	}
);

/* Knop "Document uit mediabibliotheek toevoegen" bij Links en downloads. */
add_action(
	'admin_enqueue_scripts',
	static function (): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'verkiezing' !== $screen->taxonomy ) {
			return;
		}
		wp_enqueue_media();
		wp_add_inline_script(
			'media-editor',
			"jQuery(function($){\$(document).on('click','#lp-links-kies',function(e){e.preventDefault();var f=wp.media({title:'Document voor deze verkiezing',button:{text:'Toevoegen'},multiple:true});f.on('select',function(){var t=\$('#lp-links'),v=t.val().replace(/\\s+$/,'');f.state().get('selection').each(function(a){a=a.toJSON();v+=(v?'\\n':'')+(a.title||a.filename).replace(/[-_]+/g,' ')+' | '+a.url;});t.val(v);});f.open();});});"
		);
	}
);
