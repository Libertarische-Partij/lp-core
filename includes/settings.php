<?php
defined( 'ABSPATH' ) || exit;

/**
 * Alle instellingen, met dezelfde optienamen als het oude thema.
 * type: text | textarea | html | image | page | url | email | secret
 * public: mag via de shortcode [lp_option] op de site getoond worden.
 */
function lp_core_settings_fields(): array {
	return array(
		'Standaardafbeeldingen' => array(
			'lp_defaults_featured_image_id'       => array( 'Standaard uitgelichte afbeelding (berichten)', 'image', true ),
			'lp_defaults_calendar_item_image_id'  => array( 'Standaard afbeelding evenementen', 'image', true ),
		),
		'Contactgegevens' => array(
			'lp_contact_logo_id'                => array( 'Logo', 'image', true ),
			'lp_contact_company'                => array( 'Naam organisatie', 'text', true ),
			'lp_contact_street'                 => array( 'Adres', 'text', true ),
			'lp_contact_zipcode'                => array( 'Postcode', 'text', true ),
			'lp_contact_city'                   => array( 'Plaatsnaam', 'text', true ),
			'lp_contact_landline'               => array( 'Telefoonnummer', 'text', true ),
			'lp_contact_mobile'                 => array( 'Mobiel nummer', 'text', true ),
			'lp_contact_email'                  => array( 'E-mailadres', 'email', true ),
			'lp_contact_vat_number'             => array( 'Btw-nummer', 'text', true ),
			'lp_contact_coc_number'             => array( 'KvK-nummer', 'text', true ),
			'lp_contact_bank'                   => array( 'Bankrekening (IBAN)', 'text', true ),
			'lp_contact_press_name'             => array( 'Perscontact naam', 'text', true ),
			'lp_contact_press_job_title'        => array( 'Perscontact functie', 'text', true ),
			'lp_contact_press_email'            => array( 'Perscontact e-mailadres', 'email', true ),
			'lp_contact_press_phone'            => array( 'Perscontact telefoonnummer', 'text', true ),
			'lp_contact_secretariat_name'       => array( 'Secretariaat naam', 'text', true ),
			'lp_contact_secretariat_job_title'  => array( 'Secretariaat functie', 'text', true ),
			'lp_contact_secretariat_email'      => array( 'Secretariaat e-mailadres', 'email', true ),
			'lp_contact_secretariat_phone'      => array( 'Secretariaat telefoonnummer', 'text', true ),
		),
		'Sociale media' => array(
			'lp_social_facebook_url'  => array( 'Facebook', 'url', true ),
			'lp_social_twitter_url'   => array( 'X / Twitter', 'url', true ),
			'lp_social_instagram_url' => array( 'Instagram', 'url', true ),
			'lp_social_youtube_url'   => array( 'YouTube', 'url', true ),
		),
		"Pagina's" => array(
			'lp_pages_donate_page_id'         => array( 'Doneerpagina', 'page', true ),
			'lp_pages_become_member_page_id'  => array( 'Lid worden-pagina', 'page', true ),
			'lp_pages_standpoints_page_id'    => array( 'Standpuntenpagina', 'page', true ),
			'lp_pages_calendar_page_id'       => array( 'Evenementenpagina', 'page', true ),
			'lp_pages_youtube_videos_page_id' => array( "Video'spagina", 'page', true ),
			'lp_pages_video_overview_page_id' => array( "Video's en shorts-pagina", 'page', true ),
			'lp_pages_get_active_page_id'     => array( 'Word actief-pagina', 'page', true ),
			'lp_pages_candidate_page_id'      => array( 'Kandidaat worden-pagina', 'page', true ),
			'lp_pages_elections_page_id'      => array( 'Verkiezingenpagina', 'page', true ),
			'lp_pages_members_decide_page_id' => array( 'De leden beslissen-pagina', 'page', true ),
		),
		'Loginpagina' => array(
			'lp_login_page_logo_id'       => array( 'Logo', 'image', false ),
			'lp_login_page_background_id' => array( 'Achtergrondafbeelding', 'image', false ),
		),
		'Teksten' => array(
			'lp_other_404_page_content'       => array( "Tekst op de 404-pagina ('niet gevonden')", 'html', true ),
			'lp_other_search_page_no_results' => array( "Tekst bij zoeken zonder resultaten", 'html', true ),
		),
	);
}

function lp_core_field( string $name ): ?array {
	foreach ( lp_core_settings_fields() as $fields ) {
		if ( isset( $fields[ $name ] ) ) {
			return $fields[ $name ];
		}
	}
	return null;
}

add_action(
	'admin_menu',
	static function (): void {
		add_options_page( 'LP instellingen', 'LP instellingen', 'manage_options', 'lp-core-settings', 'lp_core_settings_page' );
	}
);

add_action(
	'admin_init',
	static function (): void {
		foreach ( lp_core_settings_fields() as $fields ) {
			foreach ( $fields as $name => $field ) {
				register_setting(
					'lp_core_settings',
					$name,
					array( 'sanitize_callback' => static fn( $value ) => lp_core_sanitize( $value, $field[1], $name ) )
				);
			}
		}
	}
);

function lp_core_sanitize( mixed $value, string $type, string $name ): mixed {
	$value = is_string( $value ) ? wp_unslash( $value ) : $value;
	return match ( $type ) {
		'image', 'page' => absint( $value ),
		'url'           => esc_url_raw( (string) $value ),
		'email'         => sanitize_email( (string) $value ),
		'textarea'      => sanitize_textarea_field( (string) $value ),
		'html'          => wp_kses_post( (string) $value ),
		// Leeg laten = bestaande sleutel behouden.
		'secret'        => '' === trim( (string) $value ) ? get_option( $name ) : sanitize_text_field( (string) $value ),
		default         => sanitize_text_field( (string) $value ),
	};
}

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( 'settings_page_lp-core-settings' !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'lp-core-admin', LP_CORE_URL . 'assets/admin.js', array( 'jquery' ), LP_CORE_VERSION, true );
	}
);

function lp_core_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1>LP instellingen</h1>
		<?php if ( lp_core_legacy_theme_active() ) : ?>
			<div class="notice notice-info"><p>Het oude StemLP-thema is nog actief. Deze instellingen zijn dezelfde als die van het thema; wijzigingen gelden voor beide.</p></div>
		<?php endif; ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'lp_core_settings' ); ?>
			<?php foreach ( array_filter( lp_core_settings_fields() ) as $section => $fields ) : ?>
				<h2 class="title"><?php echo esc_html( $section ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $fields as $name => $field ) : ?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
							<td><?php lp_core_render_input( $name, $field[1] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endforeach; ?>
			<?php submit_button( 'Instellingen opslaan' ); ?>
		</form>
	</div>
	<?php
}

function lp_core_render_input( string $name, string $type ): void {
	$value = get_option( $name, '' );
	switch ( $type ) {
		case 'image':
			$id = absint( $value );
			echo '<div class="lp-media">';
			echo '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) ( $id ?: '' ) ) . '">';
			echo '<div class="lp-media__preview">' . ( $id ? wp_get_attachment_image( $id, 'thumbnail' ) : '' ) . '</div>';
			echo '<button type="button" class="button lp-media__select">Selecteer afbeelding</button> ';
			echo '<button type="button" class="button-link lp-media__remove"' . ( $id ? '' : ' hidden' ) . '>Verwijderen</button>';
			echo '</div>';
			break;
		case 'page':
			wp_dropdown_pages(
				array(
					'name'              => esc_attr( $name ),
					'id'                => esc_attr( $name ),
					'selected'          => absint( $value ),
					'show_option_none'  => '— Kies een pagina —',
					'option_none_value' => '0',
				)
			);
			break;
		case 'textarea':
		case 'html':
			echo '<textarea class="large-text" rows="4" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( (string) $value ) . '</textarea>';
			if ( 'html' === $type ) {
				echo '<p class="description">HTML is toegestaan.</p>';
			}
			break;
		case 'secret':
			$set = '' !== (string) $value;
			echo '<input type="password" class="regular-text" autocomplete="off" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="" placeholder="' . esc_attr( $set ? '•••••••• (ingesteld; leeg laten om te behouden)' : '' ) . '">';
			break;
		default:
			$input_type = in_array( $type, array( 'url', 'email' ), true ) ? $type : 'text';
			echo '<input type="' . esc_attr( $input_type ) . '" class="regular-text" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
	}
}
