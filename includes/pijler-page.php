<?php
/**
 * Pijlerpagina: elke pijler kan een gewone (meestal privé) pagina krijgen waarvan de
 * blokinhoud op het pijler-archief (/pijler/…/) wordt getoond. Zo heb je de volle
 * blokeditor voor de tekst van een pijler. Zonder gekoppelde pagina wordt de
 * beschrijving van de pijler gebruikt, zoals voorheen.
 */
defined( 'ABSPATH' ) || exit;

const LP_CORE_PIJLER_PAGE = 'lp_page_id';

add_action(
	'init',
	static function (): void {
		if ( ! taxonomy_exists( 'pijler' ) ) {
			return;
		}
		register_term_meta(
			'pijler',
			LP_CORE_PIJLER_PAGE,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => static fn(): bool => current_user_can( 'manage_categories' ),
			)
		);
	},
	99
);

/** De gekoppelde pagina van een pijler, of null. */
function lp_core_pijler_page( int $term_id ): ?WP_Post {
	$id   = (int) get_term_meta( $term_id, LP_CORE_PIJLER_PAGE, true );
	$page = $id ? get_post( $id ) : null;
	return ( $page instanceof WP_Post && 'page' === $page->post_type && 'trash' !== $page->post_status ) ? $page : null;
}

/** Keuzelijst met pagina's (ook privé en concept). */
function lp_core_pijler_page_dropdown( int $selected ): string {
	$pages   = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => array( 'publish', 'private', 'draft' ),
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);
	$html    = '<select name="lp_page_id" id="lp-page-id"><option value="0">— Geen: de beschrijving gebruiken —</option>';
	foreach ( $pages as $p ) {
		$label = $p->post_title . ( 'publish' !== $p->post_status ? ' (' . ( 'private' === $p->post_status ? 'privé' : 'concept' ) . ')' : '' );
		$html .= '<option value="' . (int) $p->ID . '"' . selected( $selected, $p->ID, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $html . '</select>';
}

$lp_core_pijler_page_help = 'De inhoud van deze pagina staat op de pijlerpagina, met de volledige blokeditor (kopjes, opsommingen, LP-kaders, kolommen, afbeeldingen). De eerste alinea wordt de intro naast de afbeelding. Zet de pagina op privé, dan staat de tekst niet ook nog onder een tweede adres op de site.';

add_action(
	'pijler_add_form_fields',
	static function () use ( $lp_core_pijler_page_help ): void {
		wp_nonce_field( 'lp_core_pijler_page', 'lp_core_pijler_page_nonce' );
		echo '<div class="form-field"><label for="lp-page-id">Pijlerpagina</label>' . lp_core_pijler_page_dropdown( 0 ) . '<p class="description">' . esc_html( $lp_core_pijler_page_help ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
);

add_action(
	'pijler_edit_form_fields',
	static function ( WP_Term $term ) use ( $lp_core_pijler_page_help ): void {
		wp_nonce_field( 'lp_core_pijler_page', 'lp_core_pijler_page_nonce' );
		$page = lp_core_pijler_page( $term->term_id );
		$edit = $page ? ' <a href="' . esc_url( get_edit_post_link( $page->ID ) ) . '">Pagina bewerken</a>' : '';
		echo '<tr class="form-field"><th scope="row"><label for="lp-page-id">Pijlerpagina</label></th><td>' . lp_core_pijler_page_dropdown( $page ? $page->ID : 0 ) . $edit . '<p class="description">' . esc_html( $lp_core_pijler_page_help ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
);

$lp_core_save_pijler_page = static function ( int $term_id ): void {
	if ( ! isset( $_POST['lp_core_pijler_page_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lp_core_pijler_page_nonce'] ), 'lp_core_pijler_page' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	update_term_meta( $term_id, LP_CORE_PIJLER_PAGE, isset( $_POST['lp_page_id'] ) ? absint( $_POST['lp_page_id'] ) : 0 );
};
add_action( 'created_pijler', $lp_core_save_pijler_page );
add_action( 'edited_pijler', $lp_core_save_pijler_page );

/** De inhoud van een pijler als HTML: de gekoppelde pagina, anders de beschrijving. */
function lp_core_pijler_content_html( WP_Term $term ): string {
	$page = lp_core_pijler_page( $term->term_id );
	if ( $page ) {
		return (string) apply_filters( 'the_content', $page->post_content );
	}
	return wpautop( (string) term_description( $term ) );
}

/**
 * [lp_pijler_content part="intro|rest|all"] — inhoud van de pijler op het pijler-archief.
 * "intro" is de eerste alinea, "rest" alles daarna.
 */
add_shortcode(
	'lp_pijler_content',
	static function ( $atts ): string {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term || 'pijler' !== $term->taxonomy ) {
			return '';
		}
		$part = sanitize_key( shortcode_atts( array( 'part' => 'all' ), $atts )['part'] );
		$html = trim( lp_core_pijler_content_html( $term ) );
		if ( 'all' === $part ) {
			return $html;
		}
		$intro = '';
		$rest  = $html;
		if ( preg_match( '#^\s*(<p\b[^>]*>.*?</p>)#s', $html, $m ) ) {
			$intro = $m[1];
			$rest  = trim( substr( $html, strlen( $m[0] ) ) );
		}
		return 'intro' === $part ? $intro : $rest;
	}
);

/* -------------------------------------------------------------------------
 * Zichtbaarheid in het beheer: welke pagina hoort bij welke pijler, en welke
 * standpunten horen daarbij.
 * ---------------------------------------------------------------------- */

/** Kaart pagina-ID → pijler (eenmalig per request). */
function lp_core_pijler_page_map(): array {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	$map   = array();
	$terms = get_terms( array( 'taxonomy' => 'pijler', 'hide_empty' => false ) );
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $t ) {
			$pid = (int) get_term_meta( $t->term_id, LP_CORE_PIJLER_PAGE, true );
			if ( $pid ) {
				$map[ $pid ] = $t;
			}
		}
	}
	return $map;
}

/** Standpunten van een pijler (alle statussen behalve prullenbak). */
function lp_core_pijler_standpunten( int $term_id ): array {
	return get_posts(
		array(
			'post_type'   => 'standpunt',
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
			'tax_query'   => array( array( 'taxonomy' => 'pijler', 'terms' => $term_id, 'include_children' => false ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

// Kolom "Pijler" in de paginalijst.
add_filter(
	'manage_page_posts_columns',
	static function ( array $cols ): array {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['lp_pijler'] = 'Pijler';
			}
		}
		return $new;
	}
);
add_action(
	'manage_page_posts_custom_column',
	static function ( string $col, int $post_id ): void {
		if ( 'lp_pijler' !== $col ) {
			return;
		}
		$map = lp_core_pijler_page_map();
		if ( empty( $map[ $post_id ] ) ) {
			echo '—';
			return;
		}
		$t = $map[ $post_id ];
		$n = count( lp_core_pijler_standpunten( $t->term_id ) );
		echo '<a href="' . esc_url( get_edit_term_link( $t->term_id, 'pijler' ) ) . '">' . esc_html( $t->name ) . '</a><br><span style="color:#646970">' . esc_html( sprintf( _n( '%d standpunt', '%d standpunten', $n ), $n ) ) . '</span>';
	},
	10,
	2
);

// Kolom "Pijlerpagina" in de pijlerlijst.
add_filter(
	'manage_edit-pijler_columns',
	static function ( array $cols ): array {
		$cols['lp_pijler_page'] = 'Pijlerpagina';
		return $cols;
	}
);
add_filter(
	'manage_pijler_custom_column',
	static function ( string $out, string $col, int $term_id ): string {
		if ( 'lp_pijler_page' !== $col ) {
			return $out;
		}
		$page = lp_core_pijler_page( $term_id );
		return $page ? '<a href="' . esc_url( get_edit_post_link( $page->ID ) ) . '">' . esc_html( $page->post_title ) . '</a>' : '—';
	},
	10,
	3
);

// Zijbalkvak "Pijler" op het bewerkscherm van een pijlerpagina, en "Pijlerpagina" bij een standpunt.
add_action(
	'add_meta_boxes',
	static function ( string $post_type, $post ): void {
		if ( 'page' === $post_type && $post instanceof WP_Post && ! empty( lp_core_pijler_page_map()[ $post->ID ] ) ) {
			add_meta_box( 'lp-pijler-info', 'Pijler', 'lp_core_pijler_info_box', 'page', 'side', 'high' );
		}
		if ( 'standpunt' === $post_type ) {
			add_meta_box( 'lp-standpunt-pijler', 'Pijlerpagina', 'lp_core_standpunt_pijler_box', 'standpunt', 'side', 'default' );
		}
	},
	10,
	2
);

function lp_core_pijler_info_box( WP_Post $post ): void {
	$t = lp_core_pijler_page_map()[ $post->ID ] ?? null;
	if ( ! $t ) {
		return;
	}
	echo '<p>Deze pagina is de inhoud van de pijler <strong>' . esc_html( $t->name ) . '</strong>.</p>';
	echo '<p><a href="' . esc_url( get_term_link( $t ) ) . '" target="_blank">Pijler bekijken</a> · <a href="' . esc_url( get_edit_term_link( $t->term_id, 'pijler' ) ) . '">Pijler-instellingen</a></p>';
	$items = lp_core_pijler_standpunten( $t->term_id );
	echo '<p style="margin-bottom:4px"><strong>Standpunten (' . count( $items ) . ')</strong></p>';
	if ( $items ) {
		echo '<ul style="margin:0 0 8px 1.1em;list-style:disc">';
		foreach ( $items as $s ) {
			$state = 'publish' !== $s->post_status ? ' <em>(' . esc_html( get_post_status_object( $s->post_status )->label ?? $s->post_status ) . ')</em>' : '';
			echo '<li><a href="' . esc_url( get_edit_post_link( $s->ID ) ) . '">' . esc_html( $s->post_title ) . '</a>' . $state . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
	}
	echo '<p><a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=standpunt' ) ) . '">Nieuw standpunt</a></p>';
}

function lp_core_standpunt_pijler_box( WP_Post $post ): void {
	$terms = get_the_terms( $post->ID, 'pijler' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		echo '<p>Dit standpunt hangt nog aan geen enkele pijler. Kies een pijler bij <strong>Pijlers</strong>.</p>';
		return;
	}
	foreach ( $terms as $t ) {
		$page = lp_core_pijler_page( $t->term_id );
		echo '<p><strong>' . esc_html( $t->name ) . '</strong><br>';
		echo '<a href="' . esc_url( get_term_link( $t ) ) . '" target="_blank">Pijler bekijken</a>';
		echo $page ? ' · <a href="' . esc_url( get_edit_post_link( $page->ID ) ) . '">Pijlerpagina bewerken</a>' : ' · <span style="color:#646970">geen pijlerpagina</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</p>';
	}
}
