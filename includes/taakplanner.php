<?php
/**
 * Geplande taken (WP-cron): controle en herstel.
 *
 * WordPress voert geplande taken (zoals de rondes van LP Video en LP Aggregate) uit via wp-cron.
 * Blijft de vergrendeling ("doing_cron") hangen, bijvoorbeeld met een tijd in de toekomst of na een
 * afgebroken ronde, dan draait er geen enkele taak meer. Deze module:
 * - heft zo'n vastgelopen vergrendeling automatisch op (hoogstens eens per tien minuten gecontroleerd);
 * - toont onder Gereedschap → Geplande taken wat er achterloopt, met een knop om opnieuw te starten.
 */

defined( 'ABSPATH' ) || exit;

/** Vergrendeling die ouder is dan tien minuten of in de toekomst ligt, weghalen. Geeft true als dat gebeurde. */
function lp_core_cron_unlock( bool $force = false ): bool {
	$lock = get_transient( 'doing_cron' );
	if ( ! $lock ) {
		return false;
	}
	$now = microtime( true );
	if ( $force || (float) $lock > $now + 60 || (float) $lock < $now - 10 * MINUTE_IN_SECONDS ) {
		delete_transient( 'doing_cron' );
		update_option( 'lp_core_cron_unlocked', array( 'time' => time(), 'lock' => (string) $lock ), false );
		return true;
	}
	return false;
}

add_action(
	'admin_init',
	static function (): void {
		if ( get_transient( 'lp_core_cron_check' ) ) {
			return;
		}
		set_transient( 'lp_core_cron_check', 1, 10 * MINUTE_IN_SECONDS );
		if ( lp_core_cron_unlock() ) {
			spawn_cron();
		}
	}
);

/** @return array<int,array{0:int,1:string}> achterstallige taken: [tijdstip, hook] */
function lp_core_cron_overdue(): array {
	$out = array();
	foreach ( (array) _get_cron_array() as $ts => $hooks ) {
		if ( (int) $ts > time() - 5 * MINUTE_IN_SECONDS ) {
			continue;
		}
		foreach ( (array) $hooks as $hook => $events ) {
			$out[] = array( (int) $ts, (string) $hook );
		}
	}
	return $out;
}

add_action(
	'admin_menu',
	static fn() => add_management_page( 'Geplande taken', 'Geplande taken', 'manage_options', 'lp-taakplanner', 'lp_core_cron_page' )
);

add_action(
	'admin_post_lp_core_cron_restart',
	static function (): void {
		check_admin_referer( 'lp_core_cron_restart' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Geen toegang.' );
		}
		lp_core_cron_unlock( true );
		$spawned = spawn_cron();
		wp_safe_redirect( admin_url( 'tools.php?page=lp-taakplanner&lp_msg=' . ( $spawned ? 'ok' : 'nok' ) ) );
		exit;
	}
);

function lp_core_cron_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$lock     = get_transient( 'doing_cron' );
	$overdue  = lp_core_cron_overdue();
	$unlocked = get_option( 'lp_core_cron_unlocked' );
	$fmt      = static fn( int $ts ): string => wp_date( 'j F Y H:i', $ts );
	$rows     = array(
		'Automatische taakplanner'  => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? 'Uitgeschakeld (DISABLE_WP_CRON). Taken draaien alleen als de hosting wp-cron.php regelmatig aanroept.' : 'Aan',
		'Alternatieve planner'      => ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) ? 'Aan (ALTERNATE_WP_CRON)' : 'Uit',
		'Vergrendeling (doing_cron)' => $lock ? $fmt( (int) $lock ) . ( (float) $lock > microtime( true ) + 60 ? ' — ligt in de toekomst!' : '' ) : 'Geen',
		'Achterstallige taken'      => count( $overdue ) ? count( $overdue ) . ', oudste sinds ' . $fmt( min( array_column( $overdue, 0 ) ) ) : 'Geen',
		'Laatst automatisch hersteld' => is_array( $unlocked ) ? $fmt( (int) $unlocked['time'] ) : 'Nooit',
		'Servertijd'                => $fmt( time() ),
	);
	?>
	<div class="wrap">
		<h1>Geplande taken</h1>
		<?php if ( isset( $_GET['lp_msg'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-<?php echo 'ok' === $_GET['lp_msg'] ? 'success' : 'warning'; // phpcs:ignore ?>"><p><?php echo 'ok' === $_GET['lp_msg'] ? 'De taakplanner is opnieuw gestart. Ververs deze pagina over een minuut.' : 'De taakplanner kon niet worden gestart (waarschijnlijk uitgeschakeld of al bezig).'; // phpcs:ignore ?></p></div>
		<?php endif; ?>
		<p>WordPress voert hiermee onder andere de rondes van LP Video en LP Aggregate uit.</p>
		<table class="widefat striped" style="max-width:900px">
			<tbody>
			<?php foreach ( $rows as $label => $value ) : ?>
				<tr><th style="width:240px"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $value ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $overdue ) : ?>
			<h2>Achterstallig</h2>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Gepland voor</th><th>Taak</th></tr></thead>
				<tbody>
				<?php foreach ( array_slice( $overdue, 0, 40 ) as $row ) : ?>
					<tr><td><?php echo esc_html( $fmt( $row[0] ) ); ?></td><td><code><?php echo esc_html( $row[1] ); ?></code></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:1.5em">
			<input type="hidden" name="action" value="lp_core_cron_restart">
			<?php wp_nonce_field( 'lp_core_cron_restart' ); ?>
			<?php submit_button( 'Vergrendeling opheffen en opnieuw starten', 'primary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}
