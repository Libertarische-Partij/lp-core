<?php
/**
 * Shortcodes die het blokthema gebruikt voor de dynamische onderdelen.
 * Ze werken in elk thema; zet ze in een Shortcode-blok.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function (): void {
	wp_register_style( 'lp-core', LP_CORE_URL . 'assets/lp-core.css', array(), LP_CORE_VERSION );
} );

// Altijd laden: ook de footer (menu's, logo) gebruikt deze opmaak, op elke pagina.
add_action( 'wp_enqueue_scripts', static fn() => wp_enqueue_style( 'lp-core' ) );

function lp_core_enqueue_style(): void {
	wp_enqueue_style( 'lp-core' );
}

/** Oranje datumblok (dag groot, maand eronder) voor op een kaartfoto. */
function lp_core_date_badge( string $day, string $month ): string {
	if ( '' === $day ) {
		return '';
	}
	return '<span class="lp-date-badge" aria-hidden="true"><span class="lp-date-badge__day">' . esc_html( $day ) . '</span><span class="lp-date-badge__month">' . esc_html( rtrim( $month, '.' ) ) . '</span></span>';
}

/*
 * Het Shortcode-blok zet standaard <p> om de shortcode heen, wat ongeldige HTML
 * geeft als de shortcode blokken (div's) teruggeeft. Hier direct en netjes renderen.
 */
add_filter(
	'render_block_core/shortcode',
	static fn( string $content, array $block ): string => do_shortcode( shortcode_unautop( wpautop( trim( (string) ( $block['innerHTML'] ?? '' ) ) ) ) ),
	10,
	2
);

// [lp_youtube_videos], [lp_youtube_embed] en [lp_youtube_date] komen sinds 1.16.0 uit de plugin LP Video.

/* -------------------------------------------------------------------------
 * [lp_events count="3"] — komende evenementen uit The Events Calendar.
 * ---------------------------------------------------------------------- */
add_shortcode(
	'lp_events',
	static function ( $atts ): string {
		if ( ! function_exists( 'tribe_get_events' ) ) {
			return '';
		}
		lp_core_enqueue_style();
		$atts   = shortcode_atts( array( 'count' => 3, 'kop' => 3 ), $atts, 'lp_events' );
		$events = tribe_get_events( array( 'posts_per_page' => max( 1, absint( $atts['count'] ) ), 'start_date' => 'now' ) );
		if ( ! $events ) {
			return '<p class="lp-empty">Er staan op dit moment geen evenementen gepland.</p>';
		}
		$html = '<div class="lp-grid lp-grid--events">';
		foreach ( $events as $event ) {
			$url    = get_permalink( $event );
			$image  = get_the_post_thumbnail( $event, 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) );
			$allday = function_exists( 'tribe_event_is_all_day' ) && tribe_event_is_all_day( $event->ID );
			$when   = tribe_get_start_date( $event, false, 'D j F' ) . ( $allday ? '' : ' · ' . tribe_get_start_date( $event, false, get_option( 'time_format' ) ) );
			$venue  = function_exists( 'tribe_get_venue' ) ? tribe_get_venue( $event->ID ) : '';

			// Oranje datumblok op de foto
			$badge = lp_core_date_badge( (string) tribe_get_start_date( $event, false, 'j' ), (string) tribe_get_start_date( $event, false, 'M' ) );
			$after = $venue ? '<p class="lp-card__text lp-card__venue">' . esc_html( $venue ) . '</p>' : '';
			$iso   = (string) tribe_get_start_date( $event, false, $allday ? 'Y-m-d' : 'Y-m-d\\TH:i' );
			$meta  = '<time datetime="' . esc_attr( $iso ) . '">' . esc_html( $when ) . '</time>';
			$html .= lp_core_card( $url, $image . $badge, get_the_title( $event ), $meta, 'lp-card--event lp-card--boxed', $after, (int) $atts['kop'] );
		}
		return $html . '</div>';
	}
);

/**
 * Alle pijlers in de volgorde die in het beheer is ingesteld (kolom term_order, zoals
 * "Category Order and Taxonomy Terms Order" die bijhoudt), daarna op naam. LP Core sorteert
 * zelf, zodat de volgorde voor iedere bezoeker gelijk is, ingelogd of niet.
 *
 * @return WP_Term[]
 */
function lp_core_sorted_pijlers(): array {
	global $wpdb;
	$terms = get_terms( array( 'taxonomy' => 'pijler', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ) );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return array();
	}
	// 1. Eigen volgorde van LP Core (Standpunten → Volgorde pijlers), als die is opgeslagen.
	$own = array();
	foreach ( $terms as $t ) {
		$v = get_term_meta( $t->term_id, 'lp_order', true );
		if ( '' !== $v ) {
			$own[ $t->term_id ] = (int) $v;
		}
	}
	if ( $own ) {
		usort(
			$terms,
			static function ( WP_Term $a, WP_Term $b ) use ( $own ): int {
				$oa = $own[ $a->term_id ] ?? PHP_INT_MAX;
				$ob = $own[ $b->term_id ] ?? PHP_INT_MAX;
				return $oa <=> $ob ?: strnatcasecmp( $a->name, $b->name );
			}
		);
		return $terms;
	}
	// 2. Anders de oude volgorde van "Category Order and Taxonomy Terms Order" (kolom term_order).
	static $has_col = null;
	if ( null === $has_col ) {
		$has_col = (bool) $wpdb->get_var( "SHOW COLUMNS FROM {$wpdb->terms} LIKE 'term_order'" ); // phpcs:ignore WordPress.DB
	}
	if ( $has_col ) {
		$ids   = implode( ',', array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ) );
		$order = $wpdb->get_results( "SELECT term_id, term_order FROM {$wpdb->terms} WHERE term_id IN ($ids)", OBJECT_K ); // phpcs:ignore WordPress.DB
		usort(
			$terms,
			static function ( WP_Term $a, WP_Term $b ) use ( $order ): int {
				$oa = isset( $order[ $a->term_id ] ) ? (int) $order[ $a->term_id ]->term_order : 0;
				$ob = isset( $order[ $b->term_id ] ) ? (int) $order[ $b->term_id ]->term_order : 0;
				return $oa <=> $ob ?: strnatcasecmp( $a->name, $b->name );
			}
		);
	}
	return $terms;
}

/* -------------------------------------------------------------------------
 * [lp_pijlers count="3"] — de pijlers (standpunten-categorieën) met icoon.
 * count="0" toont alles.
 * ---------------------------------------------------------------------- */
add_shortcode(
	'lp_pijlers',
	static function ( $atts ): string {
		if ( ! taxonomy_exists( 'pijler' ) ) {
			return '';
		}
		lp_core_enqueue_style();
		$atts  = shortcode_atts( array( 'count' => 0, 'style' => '', 'kop' => 3 ), $atts, 'lp_pijlers' );
		$boxed = 'boxed' === $atts['style'];
		$terms = lp_core_sorted_pijlers();
		if ( ! $terms ) {
			return '';
		}
		if ( absint( $atts['count'] ) > 0 ) {
			$terms = array_slice( $terms, 0, absint( $atts['count'] ) );
		}
		$html = '<div class="lp-grid lp-grid--pijlers' . ( $boxed ? ' lp-grid--boxed' : '' ) . '">';
		foreach ( $terms as $term ) {
			$icon  = (int) get_term_meta( $term->term_id, 'icon', true );
			$image = ( $icon ? wp_get_attachment_image( $icon, 'medium_large', false, array( 'alt' => '', 'loading' => 'lazy' ) ) : '' ) . lp_core_slogan_overlay( $term->term_id );
			$text  = (string) get_term_meta( $term->term_id, 'meta', true );
			if ( '' === $text ) {
				$text = wp_trim_words( wp_strip_all_tags( $term->description ), 22 );
			}
			$link  = get_term_link( $term );
			$meta  = $boxed ? esc_html( sprintf( _n( '%d standpunt', '%d standpunten', (int) $term->count, 'lp-core' ), (int) $term->count ) ) : '';
			$html .= lp_core_card( is_wp_error( $link ) ? '#' : $link, $image, $term->name, $meta, 'lp-card--pijler' . ( $boxed ? ' lp-card--boxed' : '' ), '<p class="lp-card__text">' . esc_html( $text ) . '</p>', (int) $atts['kop'] );
		}
		return $html . '</div>';
	}
);

/* [lp_term_icon] — icoon van de pijler op het pijler-archief. */
add_shortcode(
	'lp_term_icon',
	static function (): string {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return '';
		}
		$icon = (int) get_term_meta( $term->term_id, 'icon', true );
		return $icon ? '<figure class="lp-term-icon">' . wp_get_attachment_image( $icon, 'large', false, array( 'alt' => '' ) ) . lp_core_slogan_overlay( $term->term_id ) . '</figure>' : '';
	}
);

/* [lp_pijler_hero] — blauwe kop van een pijlerpagina: label, titel, slogan en de collage. */
add_shortcode(
	'lp_pijler_hero',
	static function (): string {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return '';
		}
		$icon   = (int) get_term_meta( $term->term_id, 'icon', true );
		$slogan = function_exists( 'lp_core_pijler_slogan' ) ? lp_core_pijler_slogan( $term->term_id ) : '';
		$html   = '<div class="lp-pijler-hero__in"><div class="lp-pijler-hero__text">';
		$html  .= '<p class="is-style-lp-label">Standpunt</p>';
		$html  .= '<h1 class="lp-pijler-hero__title">' . esc_html( $term->name ) . '</h1>';
		if ( '' !== trim( wp_strip_all_tags( $slogan ) ) ) {
			$html .= '<p class="lp-pijler-hero__slogan">' . wp_kses( $slogan, array( 'u' => array(), 'strong' => array(), 'em' => array(), 'br' => array() ) ) . '</p>';
		}
		$html .= '</div>';
		if ( $icon ) {
			$html .= '<div class="lp-pijler-hero__img">' . wp_get_attachment_image( $icon, 'large', false, array( 'alt' => '', 'loading' => 'eager', 'fetchpriority' => 'high' ) ) . '</div>';
		}
		return $html . '</div>';
	}
);

/* [lp_kandidaten] staat in includes/verkiezingen.php. */


/* -------------------------------------------------------------------------
 * [lp_contact] — contactgegevens uit de LP instellingen.
 * ---------------------------------------------------------------------- */
add_shortcode(
	'lp_contact',
	static function (): string {
		lp_core_enqueue_style();
		$o    = static fn( string $n ): string => trim( (string) get_option( $n, '' ) );
		$line = static fn( string $label, string $value, string $href = '' ): string => '' === $value ? '' :
			'<dt>' . esc_html( $label ) . '</dt><dd>' . ( $href ? '<a href="' . esc_url( $href ) . '">' . esc_html( $value ) . '</a>' : esc_html( $value ) ) . '</dd>';
		$tel  = static fn( string $n ): string => 'tel:' . preg_replace( '/[^0-9+]/', '', $n );

		$html  = '<div class="lp-contact">';
		// Alle contactgegevens van de partij in één <address>, ook e-mail en telefoon.
		$html .= '<address class="lp-contact__org"><p class="lp-contact__adres"><strong>' . esc_html( $o( 'lp_contact_company' ) ) . '</strong><br>' . esc_html( $o( 'lp_contact_street' ) ) . '<br>' . esc_html( trim( $o( 'lp_contact_zipcode' ) . ' ' . $o( 'lp_contact_city' ) ) ) . '</p>';
		$html .= '<dl>';
		$html .= $line( 'E-mail', $o( 'lp_contact_email' ), 'mailto:' . $o( 'lp_contact_email' ) );
		$html .= $line( 'Telefoon', $o( 'lp_contact_landline' ), $tel( $o( 'lp_contact_landline' ) ) );
		if ( $o( 'lp_contact_mobile' ) !== $o( 'lp_contact_landline' ) ) {
			$html .= $line( 'Mobiel', $o( 'lp_contact_mobile' ), $tel( $o( 'lp_contact_mobile' ) ) );
		}
		$html .= $line( 'KvK', $o( 'lp_contact_coc_number' ) );
		$html .= $line( 'Btw', $o( 'lp_contact_vat_number' ) );
		$html .= $line( 'IBAN', $o( 'lp_contact_bank' ) );
		$html .= '</dl></address>';

		foreach ( array( 'press' => 'Perscontact', 'secretariat' => 'Secretariaat' ) as $key => $title ) {
			$name = $o( "lp_contact_{$key}_name" );
			if ( '' === $name ) {
				continue;
			}
			$html .= '<h3>' . esc_html( $title ) . '</h3><address><dl>';
			$html .= $line( 'Naam', trim( $name . ( $o( "lp_contact_{$key}_job_title" ) ? ' (' . $o( "lp_contact_{$key}_job_title" ) . ')' : '' ) ) );
			$html .= $line( 'E-mail', $o( "lp_contact_{$key}_email" ), 'mailto:' . $o( "lp_contact_{$key}_email" ) );
			$html .= $line( 'Telefoon', $o( "lp_contact_{$key}_phone" ), $tel( $o( "lp_contact_{$key}_phone" ) ) );
			$html .= '</dl></address>';
		}
		return $html . '</div>';
	}
);

/* -------------------------------------------------------------------------
 * [lp_header_buttons] — "Word lid" en "Doneer", met teksten en pagina's uit de instellingen.
 * ---------------------------------------------------------------------- */
add_shortcode(
	'lp_header_buttons',
	static function (): string {
		$buttons = array(
			array( 'lp_pages_become_member_page_id', 'lp_header_become_member_button_text', 'Word lid', '/word-lid/' ),
			array( 'lp_pages_donate_page_id', 'lp_header_donate_button_text', 'Doneer', '/doneer/' ),
		);
		$html = '<div class="wp-block-buttons lp-header-buttons">';
		foreach ( $buttons as [ $page_opt, $text_opt, $text_default, $url_default ] ) {
			$page = (int) get_option( $page_opt );
			$url  = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : home_url( $url_default );
			$html .= '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $url ) . '">' . esc_html( lp_core_option( $text_opt, $text_default ) ) . '</a></div>';
		}
		return $html . '</div>';
	}
);

/* -------------------------------------------------------------------------
 * [lp_menu location="footer"] — een klassiek WordPress-menu (Weergave > Menu's).
 * ---------------------------------------------------------------------- */
add_shortcode(
	'lp_menu',
	static function ( $atts ): string {
		$atts = shortcode_atts( array( 'location' => 'footer' ), $atts, 'lp_menu' );
		if ( ! has_nav_menu( $atts['location'] ) ) {
			return '';
		}
		return (string) wp_nav_menu(
			array(
				'theme_location' => sanitize_key( $atts['location'] ),
				'container'      => 'nav',
				'container_class' => 'lp-menu lp-menu--' . sanitize_html_class( $atts['location'] ),
				'depth'          => 1,
				'echo'           => false,
				'fallback_cb'    => '__return_empty_string',
			)
		);
	}
);

/* -------------------------------------------------------------------------
 * [lp_option name="lp_contact_email"] — toont één LP-instelling.
 * Alleen instellingen die openbaar mogen (dus nooit de API-sleutel).
 * ---------------------------------------------------------------------- */
add_shortcode(
	'lp_option',
	static function ( $atts ): string {
		$atts  = shortcode_atts( array( 'name' => '', 'size' => 'medium' ), $atts, 'lp_option' );
		$field = lp_core_field( (string) $atts['name'] );
		if ( ! $field || ! $field[2] ) {
			return '';
		}
		$value = get_option( $atts['name'], '' );
		return match ( $field[1] ) {
			'image'    => $value ? wp_get_attachment_image( (int) $value, sanitize_key( $atts['size'] ), false, array( 'class' => 'lp-option-image' ) ) : '',
			'page'     => $value ? esc_url( get_permalink( (int) $value ) ) : '',
			'html'     => wp_kses_post( wpautop( (string) $value ) ),
			'textarea' => nl2br( esc_html( (string) $value ) ),
			'url'      => esc_url( (string) $value ),
			default    => esc_html( (string) $value ),
		};
	}
);

add_shortcode( 'lp_year', static fn(): string => esc_html( wp_date( 'Y' ) ) );
