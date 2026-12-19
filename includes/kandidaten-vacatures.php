<?php
/**
 * Kandidaten (berichttype "kandidaat") en Vacatures (berichttype "vacature"), overgenomen uit ACF
 * met dezelfde namen en adressen: /kandidaat/ en /kandidaat/…, /vacatures/ en /vacature/….
 * Plus het vak "Kandidaatgegevens" met dezelfde velden als de ACF-veldgroep "Kandidaat"
 * (nummer, geboorteplaats, geboortejaar, occupatie, quote), opgeslagen onder dezelfde namen.
 *
 * Zolang ACF de berichttypen of de veldgroep nog levert, doet LP Core voor dat onderdeel niets.
 */
defined( 'ABSPATH' ) || exit;

/** De velden van een kandidaat: meta-sleutel => label. */
function lp_core_kandidaat_fields(): array {
	return array(
		'occupatie'      => 'Beroep',
		'geboorteplaats' => 'Geboorteplaats',
		'geboortejaar'   => 'Geboortejaar',
		'quote'          => 'Quote',
	);
}

add_action(
	'init',
	static function (): void {
		if ( ! post_type_exists( 'kandidaat' ) ) {
			register_post_type(
				'kandidaat',
				array(
					'labels'           => array(
						'name'                     => 'Kandidaten',
						'singular_name'            => 'Kandidaat',
						'menu_name'                => 'Kandidaten',
						'all_items'                => 'Alle kandidaten',
						'edit_item'                => 'Kandidaat bewerken',
						'view_item'                => 'Kandidaat bekijken',
						'view_items'               => 'Kandidaten bekijken',
						'add_new_item'             => 'Nieuwe kandidaat toevoegen',
						'add_new'                  => 'Nieuwe kandidaat toevoegen',
						'new_item'                 => 'Nieuwe kandidaat',
						'search_items'             => 'Kandidaten zoeken',
						'not_found'                => 'Geen kandidaten gevonden',
						'not_found_in_trash'       => 'Geen kandidaten gevonden in de prullenbak',
						'archives'                 => 'Kandidatenarchief',
						'insert_into_item'         => 'Invoegen in kandidaat',
						'uploaded_to_this_item'    => 'Geüpload naar deze kandidaat',
						'items_list'               => 'Kandidatenlijst',
						'item_published'           => 'Kandidaat gepubliceerd.',
						'item_updated'             => 'Kandidaat bijgewerkt.',
						'item_link'                => 'Kandidaat link',
						'item_link_description'    => 'Een link naar een kandidaat.',
					),
					'public'           => true,
					'show_in_rest'     => true,
					'menu_icon'        => 'dashicons-groups',
					'supports'         => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
					'has_archive'      => 'kandidaat',
					'rewrite'          => array( 'slug' => 'kandidaat', 'with_front' => true ),
					'delete_with_user' => false,
				)
			);
		}

		if ( ! post_type_exists( 'vacature' ) ) {
			register_post_type(
				'vacature',
				array(
					'labels'           => array(
						'name'                     => 'Vacatures',
						'singular_name'            => 'Vacature',
						'menu_name'                => 'Vacatures',
						'all_items'                => 'Alle vacatures',
						'edit_item'                => 'Vacature bewerken',
						'view_item'                => 'Vacature bekijken',
						'view_items'               => 'Vacatures bekijken',
						'add_new_item'             => 'Nieuwe vacature toevoegen',
						'add_new'                  => 'Nieuwe vacature toevoegen',
						'new_item'                 => 'Nieuwe vacature',
						'search_items'             => 'Vacatures zoeken',
						'not_found'                => 'Geen vacatures gevonden',
						'not_found_in_trash'       => 'Geen vacatures gevonden in de prullenbak',
						'archives'                 => 'Vacature archief',
						'insert_into_item'         => 'Invoegen in vacature',
						'uploaded_to_this_item'    => 'Geüpload naar deze vacature',
						'items_list'               => 'Vacaturelijst',
						'item_published'           => 'Vacature gepubliceerd.',
						'item_updated'             => 'Vacature bijgewerkt.',
						'item_link'                => 'Vacature link',
						'item_link_description'    => 'Een link naar een vacature.',
					),
					'description'      => 'Als vrijwilliger van de Libertaire Partij maak je deel uit van een enthousiast team dat verspreid is over heel Nederland en ben jij een belangrijke stem voor onze partij. Doe mee en word vrijwilliger. Samen kunnen we de toekomst van Nederland vormgeven!',
					'public'           => true,
					'show_in_rest'     => true,
					'menu_icon'        => 'dashicons-megaphone',
					'supports'         => array( 'title', 'editor', 'thumbnail', 'revisions', 'excerpt' ),
					'has_archive'      => 'vacatures',
					'rewrite'          => array( 'slug' => 'vacature', 'with_front' => true ),
					'delete_with_user' => false,
				)
			);
		}

		// De velden ook via de REST-API (blokeditor) beschikbaar maken.
		foreach ( array_keys( lp_core_kandidaat_fields() ) as $key ) {
			register_post_meta(
				'kandidaat',
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
				)
			);
		}
	},
	20 // Na ACF: registreert ACF ze nog, dan slaat LP Core over.
);

/** Levert een actieve ACF-veldgroep de kandidaatvelden nog? Dan laat LP Core het vak weg. */
function lp_core_acf_manages_kandidaat(): bool {
	if ( ! function_exists( 'acf_get_field_groups' ) ) {
		return false;
	}
	return (bool) acf_get_field_groups( array( 'post_type' => 'kandidaat' ) );
}

add_action(
	'add_meta_boxes_kandidaat',
	static function (): void {
		if ( lp_core_acf_manages_kandidaat() ) {
			return;
		}
		add_meta_box(
			'lp-kandidaat',
			'Kandidaatgegevens',
			static function ( WP_Post $post ): void {
				wp_nonce_field( 'lp_core_kandidaat', 'lp_core_kandidaat_nonce' );
				foreach ( lp_core_kandidaat_fields() as $key => $label ) {
					$value = (string) get_post_meta( $post->ID, $key, true );
					$id    = 'lp-kandidaat-' . $key;
					echo '<p><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $label ) . '</strong></label><br>';
					if ( 'quote' === $key ) {
						echo '<textarea id="' . esc_attr( $id ) . '" name="lp_kandidaat[' . esc_attr( $key ) . ']" rows="3" class="widefat">' . esc_textarea( $value ) . '</textarea>';
					} else {
						echo '<input type="text" id="' . esc_attr( $id ) . '" name="lp_kandidaat[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" class="widefat">';
					}
					echo '</p>';
				}
			},
			'kandidaat',
			'side',
			'default'
		);
	}
);

add_action(
	'save_post_kandidaat',
	static function ( int $post_id ): void {
		if ( ! isset( $_POST['lp_core_kandidaat_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lp_core_kandidaat_nonce'] ), 'lp_core_kandidaat' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$input = isset( $_POST['lp_kandidaat'] ) && is_array( $_POST['lp_kandidaat'] ) ? wp_unslash( $_POST['lp_kandidaat'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( array_keys( lp_core_kandidaat_fields() ) as $key ) {
			$value = 'quote' === $key ? sanitize_textarea_field( (string) ( $input[ $key ] ?? '' ) ) : sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
			if ( 'nummer' === $key && '' !== $value ) {
				$value = (string) absint( $value );
			}
			update_post_meta( $post_id, $key, $value );
		}
	}
);
