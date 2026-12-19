<?php
/**
 * Standpunten (berichttype "standpunt") en Pijlers (taxonomie "pijler"), overgenomen uit ACF
 * met exact dezelfde namen, adressen (/standpunt/…, /pijler/…) en instellingen.
 * Bestaande standpunten, pijlers en koppelingen blijven dus gewoon werken.
 *
 * Zolang ACF ze nog registreert, doet LP Core niets (geen dubbele registratie). Zet je ze in ACF
 * uit (ACF → Berichttypen / Taxonomieën → Deactiveren), dan neemt LP Core het automatisch over.
 */
defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		if ( ! post_type_exists( 'standpunt' ) ) {
			register_post_type(
				'standpunt',
				array(
					'labels'           => array(
						'name'                     => 'Standpunten',
						'singular_name'            => 'Standpunt',
						'menu_name'                => 'Standpunten',
						'all_items'                => 'Alle standpunten',
						'edit_item'                => 'Standpunt bewerken',
						'view_item'                => 'Standpunt bekijken',
						'view_items'               => 'Standpunten bekijken',
						'add_new_item'             => 'Nieuw standpunt toevoegen',
						'add_new'                  => 'Nieuw standpunt toevoegen',
						'new_item'                 => 'Nieuw standpunt',
						'search_items'             => 'Standpunten zoeken',
						'not_found'                => 'Geen standpunten gevonden',
						'not_found_in_trash'       => 'Geen standpunten gevonden in de prullenbak',
						'archives'                 => 'Standpunt archief',
						'attributes'               => 'Standpunt attributen',
						'insert_into_item'         => 'Invoegen in standpunt',
						'uploaded_to_this_item'    => 'Geüpload naar dit standpunt',
						'filter_items_list'        => 'Filter standpuntenlijst',
						'items_list_navigation'    => 'Standpuntenlijst navigatie',
						'items_list'               => 'Standpuntenlijst',
						'item_published'           => 'Standpunt gepubliceerd.',
						'item_published_privately' => 'Standpunt privé gepubliceerd.',
						'item_reverted_to_draft'   => 'Standpunt teruggezet naar concept.',
						'item_scheduled'           => 'Standpunt gepland.',
						'item_updated'             => 'Standpunt bijgewerkt.',
						'item_link'                => 'Standpunt link',
						'item_link_description'    => 'Een link naar een standpunt.',
					),
					'public'           => true,
					'show_in_rest'     => true,
					'menu_icon'        => 'dashicons-admin-post',
					'supports'         => array( 'title', 'editor', 'excerpt', 'revisions', 'thumbnail' ),
					'has_archive'      => true,
					'rewrite'          => array( 'feeds' => false ),
					'delete_with_user' => false,
				)
			);
		}

		if ( ! taxonomy_exists( 'pijler' ) ) {
			register_taxonomy(
				'pijler',
				array( 'standpunt' ),
				array(
					'labels'       => array(
						'name'                  => 'Pijlers',
						'singular_name'         => 'Pijler',
						'menu_name'             => 'Pijlers',
						'all_items'             => 'Alle pijlers',
						'edit_item'             => 'Pijler bewerken',
						'view_item'             => 'Pijler bekijken',
						'update_item'           => 'Pijler bijwerken',
						'add_new_item'          => 'Nieuwe pijler toevoegen',
						'new_item_name'         => 'Naam nieuwe pijler',
						'parent_item'           => 'Hoofdpijler',
						'parent_item_colon'     => 'Hoofdpijler:',
						'search_items'          => 'Pijlers zoeken',
						'not_found'             => 'Geen pijlers gevonden',
						'no_terms'              => 'Geen pijlers',
						'filter_by_item'        => 'Filter op pijler',
						'items_list_navigation' => 'Pijlerlijst navigatie',
						'items_list'            => 'Pijlerlijst',
						'back_to_items'         => '← Terug naar pijlers',
						'item_link'             => 'Pijler link',
						'item_link_description' => 'Een link naar een pijler',
					),
					'public'       => true,
					'hierarchical' => true,
					'show_in_menu' => true,
					'show_in_rest' => true,
				)
			);
		}
	},
	20 // Na ACF: registreert ACF ze nog, dan slaat LP Core over.
);

/* -------------------------------------------------------------------------
 * Icoon (afbeelding) en korte samenvatting van een pijler. Zelfde opslag als de ACF-velden
 * "icon" (bijlage-ID) en "meta" (tekst), dus bestaande gegevens blijven staan.
 * Zolang de ACF-veldgroep voor pijlers nog actief is, laat LP Core dat veld aan ACF.
 * ---------------------------------------------------------------------- */
function lp_core_acf_manages_pijler_icon(): bool {
	if ( ! function_exists( 'acf_get_field_groups' ) ) {
		return false;
	}
	foreach ( acf_get_field_groups( array( 'taxonomy' => 'pijler' ) ) as $group ) {
		if ( ! empty( $group['active'] ) ) {
			return true;
		}
	}
	return false;
}

function lp_core_pijler_icon_field( int $icon_id ): string {
	$preview = $icon_id ? wp_get_attachment_image( $icon_id, 'medium', false, array( 'style' => 'max-width:260px;height:auto;display:block;margin-bottom:8px' ) ) : '';
	return '<div class="lp-icon-field">'
		. '<div class="lp-icon-field__preview">' . $preview . '</div>'
		. '<input type="hidden" name="lp_icon" value="' . ( $icon_id ? (int) $icon_id : '' ) . '">'
		. '<button type="button" class="button lp-icon-field__pick">Afbeelding kiezen</button> '
		. '<button type="button" class="button-link lp-icon-field__clear"' . ( $icon_id ? '' : ' style="display:none"' ) . '>Verwijderen</button>'
		. '</div>';
}

add_action(
	'pijler_add_form_fields',
	static function (): void {
		if ( lp_core_acf_manages_pijler_icon() ) {
			return;
		}
		wp_nonce_field( 'lp_core_pijler_icon', 'lp_core_pijler_icon_nonce' );
		echo '<div class="form-field"><label>Afbeelding</label>' . lp_core_pijler_icon_field( 0 ) . '<p class="description">De afbeelding van de pijler, met de tekst op de afbeelding eroverheen.</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="form-field"><label for="lp-meta">Korte samenvatting</label><textarea id="lp-meta" name="lp_meta" rows="3"></textarea><p class="description">Eén of twee zinnen; staat onder de pijlerkaart op de homepage en de Standpunten-pagina.</p></div>';
	},
	5
);

add_action(
	'pijler_edit_form_fields',
	static function ( WP_Term $term ): void {
		if ( lp_core_acf_manages_pijler_icon() ) {
			return;
		}
		wp_nonce_field( 'lp_core_pijler_icon', 'lp_core_pijler_icon_nonce' );
		echo '<tr class="form-field"><th scope="row"><label>Afbeelding</label></th><td>' . lp_core_pijler_icon_field( (int) get_term_meta( $term->term_id, 'icon', true ) ) . '<p class="description">De afbeelding van de pijler, met de tekst op de afbeelding eroverheen.</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<tr class="form-field"><th scope="row"><label for="lp-meta">Korte samenvatting</label></th><td><textarea id="lp-meta" name="lp_meta" rows="3">' . esc_textarea( (string) get_term_meta( $term->term_id, 'meta', true ) ) . '</textarea><p class="description">Eén of twee zinnen; staat onder de pijlerkaart op de homepage en de Standpunten-pagina.</p></td></tr>';
	},
	5
);

$lp_core_save_pijler_icon = static function ( int $term_id ): void {
	if ( ! isset( $_POST['lp_core_pijler_icon_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lp_core_pijler_icon_nonce'] ), 'lp_core_pijler_icon' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_categories' ) || ! isset( $_POST['lp_icon'] ) ) {
		return;
	}
	update_term_meta( $term_id, 'icon', absint( $_POST['lp_icon'] ) ?: '' );
	if ( isset( $_POST['lp_meta'] ) ) {
		update_term_meta( $term_id, 'meta', sanitize_textarea_field( wp_unslash( $_POST['lp_meta'] ) ) );
	}
};
add_action( 'created_pijler', $lp_core_save_pijler_icon );
add_action( 'edited_pijler', $lp_core_save_pijler_icon );

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) || ( $_GET['taxonomy'] ?? '' ) !== 'pijler' || lp_core_acf_manages_pijler_icon() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_enqueue_media();
		wp_add_inline_script(
			'media-editor',
			"jQuery(function($){\n" .
			"  $(document).on('click','.lp-icon-field__pick',function(e){e.preventDefault();var box=$(this).closest('.lp-icon-field');\n" .
			"    var frame=wp.media({title:'Afbeelding van de pijler',library:{type:'image'},multiple:false,button:{text:'Gebruiken'}});\n" .
			"    frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();var url=(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url);\n" .
			"      box.find('input[name=lp_icon]').val(a.id);box.find('.lp-icon-field__preview').html('<img src=\"'+url+'\" style=\"max-width:260px;height:auto;display:block;margin-bottom:8px\" alt=\"\">');box.find('.lp-icon-field__clear').show();});\n" .
			"    frame.open();});\n" .
			"  $(document).on('click','.lp-icon-field__clear',function(e){e.preventDefault();var box=$(this).closest('.lp-icon-field');box.find('input[name=lp_icon]').val('');box.find('.lp-icon-field__preview').empty();$(this).hide();});\n" .
			"});"
		);
	}
);
