<?php
/**
 * Extra veld bij elke pijler: de tekst die gecentreerd op de afbeelding zweeft.
 */
defined( 'ABSPATH' ) || exit;

const LP_CORE_SLOGAN_META = 'lp_slogan';

/** Toegestane opmaak in de tekst op de afbeelding. */
function lp_core_slogan_allowed_html(): array {
	return array( 'u' => array(), 'em' => array(), 'strong' => array(), 'br' => array() );
}

function lp_core_pijler_slogan( int $term_id ): string {
	return wp_kses( (string) get_term_meta( $term_id, LP_CORE_SLOGAN_META, true ), lp_core_slogan_allowed_html() );
}

const LP_CORE_SLOGAN_X = 'lp_slogan_x';
const LP_CORE_SLOGAN_Y = 'lp_slogan_y';

/**
 * Positie van de tekst in procenten (0–100). 0/0 = linksboven, 50/0 = boven in het midden
 * (standaard), 100/100 = rechtsonder. De tekst blijft altijd binnen de afbeelding.
 *
 * @return array{0:int,1:int}
 */
function lp_core_slogan_position( int $term_id ): array {
	$x = get_term_meta( $term_id, LP_CORE_SLOGAN_X, true );
	$y = get_term_meta( $term_id, LP_CORE_SLOGAN_Y, true );
	return array(
		'' === $x ? 50 : max( 0, min( 100, (int) $x ) ),
		'' === $y ? 0 : max( 0, min( 100, (int) $y ) ),
	);
}

/** De zwevende tekst als HTML, leeg als er geen tekst is ingevuld. */
function lp_core_slogan_overlay( int $term_id ): string {
	$slogan = lp_core_pijler_slogan( $term_id );
	if ( '' === trim( wp_strip_all_tags( $slogan ) ) ) {
		return '';
	}
	[ $x, $y ] = lp_core_slogan_position( $term_id );
	return '<span class="lp-overlay" style="--lp-x:' . $x . ';--lp-y:' . $y . '"><span class="lp-overlay__text">' . $slogan . '</span></span>';
}

$lp_core_slogan_help = 'Wordt gecentreerd op de afbeelding getoond. Gebruik &lt;u&gt;woord&lt;/u&gt; om een woord te onderstrepen, bijvoorbeeld: Een &lt;u&gt;kleinere&lt;/u&gt; overheid. Leeg laten = geen tekst op de afbeelding.';

add_action(
	'pijler_add_form_fields',
	static function () use ( $lp_core_slogan_help ): void {
		wp_nonce_field( 'lp_core_slogan', 'lp_core_slogan_nonce' );
		?>
		<div class="form-field">
			<label for="lp-slogan">Tekst op afbeelding</label>
			<input type="text" id="lp-slogan" name="lp_slogan" value="">
			<p class="description"><?php echo wp_kses_post( $lp_core_slogan_help ); ?></p>
		</div>
		<?php
	}
);

add_action(
	'pijler_edit_form_fields',
	static function ( WP_Term $term ) use ( $lp_core_slogan_help ): void {
		wp_nonce_field( 'lp_core_slogan', 'lp_core_slogan_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="lp-slogan">Tekst op afbeelding</label></th>
			<td>
				<input type="text" id="lp-slogan" name="lp_slogan" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, LP_CORE_SLOGAN_META, true ) ); ?>">
				<p class="description"><?php echo wp_kses_post( $lp_core_slogan_help ); ?></p>
			</td>
		</tr>
		<?php
		[ $x, $y ] = lp_core_slogan_position( $term->term_id );
		$icon      = (int) get_term_meta( $term->term_id, 'icon', true );
		?>
		<tr class="form-field">
			<th scope="row">Positie tekst</th>
			<td>
				<div class="lp-pos" style="--lp-x:<?php echo (int) $x; ?>;--lp-y:<?php echo (int) $y; ?>">
					<div class="lp-pos__stage">
						<?php echo $icon ? wp_get_attachment_image( $icon, 'medium_large', false, array( 'class' => 'lp-pos__img', 'alt' => '', 'draggable' => 'false' ) ) : '<div class="lp-pos__img lp-pos__img--empty">Nog geen afbeelding (veld Icon)</div>'; ?>
						<span class="lp-overlay"><span class="lp-overlay__text lp-pos__text"></span></span>
					</div>
					<div class="lp-pos__controls">
						<label>Horizontaal <input type="range" min="0" max="100" step="1" name="lp_slogan_x" value="<?php echo (int) $x; ?>" data-axis="x"> <output><?php echo (int) $x; ?></output>%</label>
						<label>Verticaal <input type="range" min="0" max="100" step="1" name="lp_slogan_y" value="<?php echo (int) $y; ?>" data-axis="y"> <output><?php echo (int) $y; ?></output>%</label>
						<div class="lp-pos__presets" role="group" aria-label="Snelle posities">
							<?php
							foreach ( array( 0, 50, 100 ) as $py ) {
								foreach ( array( 0, 50, 100 ) as $px ) {
									printf( '<button type="button" class="button" data-x="%1$d" data-y="%2$d" title="%3$s">%4$s</button>', $px, $py, esc_attr( "$px% / $py%" ), esc_html( array( 0 => '↖', 1 => '↑', 2 => '↗', 3 => '←', 4 => '•', 5 => '→', 6 => '↙', 7 => '↓', 8 => '↘' )[ ( $py / 50 ) * 3 + $px / 50 ] ) );
								}
							}
							?>
						</div>
						<p class="description">Sleep de tekst in het voorbeeld naar de juiste plek, of gebruik de schuifjes. Klik daarna op Bijwerken.</p>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( 'term.php' !== $hook || 'pijler' !== ( $_GET['taxonomy'] ?? '' ) ) {
			return;
		}
		wp_enqueue_style( 'lp-core', LP_CORE_URL . 'assets/lp-core.css', array(), LP_CORE_VERSION );
		wp_enqueue_style( 'lp-core-pos', LP_CORE_URL . 'assets/slogan-position.css', array( 'lp-core' ), LP_CORE_VERSION );
		wp_enqueue_script( 'lp-core-pos', LP_CORE_URL . 'assets/slogan-position.js', array(), LP_CORE_VERSION, true );
	}
);

$lp_core_save_slogan = static function ( int $term_id ): void {
	if ( ! isset( $_POST['lp_slogan'], $_POST['lp_core_slogan_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lp_core_slogan_nonce'] ), 'lp_core_slogan' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	foreach ( array( 'lp_slogan_x' => LP_CORE_SLOGAN_X, 'lp_slogan_y' => LP_CORE_SLOGAN_Y ) as $field => $meta ) {
		if ( isset( $_POST[ $field ] ) && '' !== $_POST[ $field ] ) {
			update_term_meta( $term_id, $meta, max( 0, min( 100, (int) $_POST[ $field ] ) ) );
		}
	}
	$value = trim( wp_kses( wp_unslash( (string) $_POST['lp_slogan'] ), lp_core_slogan_allowed_html() ) );
	if ( '' === $value ) {
		delete_term_meta( $term_id, LP_CORE_SLOGAN_META );
	} else {
		update_term_meta( $term_id, LP_CORE_SLOGAN_META, $value );
	}
};
add_action( 'created_pijler', $lp_core_save_slogan );
add_action( 'edited_pijler', $lp_core_save_slogan );

/* Kolom in het overzicht van pijlers, zodat je ziet welke al een tekst hebben. */
add_filter(
	'manage_edit-pijler_columns',
	static function ( array $columns ): array {
		$columns['lp_slogan'] = 'Tekst op afbeelding';
		return $columns;
	}
);
add_filter(
	'manage_pijler_custom_column',
	static fn( $content, $column, $term_id ) => 'lp_slogan' === $column ? lp_core_pijler_slogan( (int) $term_id ) : $content,
	10,
	3
);
