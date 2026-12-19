<?php
/**
 * Ledenoverzicht (alleen beheerders): wie betaalt lidmaatschap, sinds wanneer, en betaalt hij/zij nog.
 *
 * Bron: Pronamic Pay. Een betaling telt als lidmaatschapsbetaling als hij geslaagd is én
 * (bij een abonnement hoort of "[Lidmaatschap]" in de omschrijving heeft). Zo tellen ook leden mee
 * die met de hand of in crypto betalen. Per e-mailadres komt één regel.
 *
 * Pronamic bevat betalingen vanaf 2023: "lid sinds 2023" kan dus ook "2023 of eerder" betekenen.
 *
 * lp_core_leden() en lp_core_lid( $email ) zijn de bouwstenen voor een latere koppeling met
 * leden.stemlp.nl (een lid ziet dan zijn eigen gegevens).
 */
defined( 'ABSPATH' ) || exit;

const LP_CORE_LEDEN_CACHE = 'lp_core_leden_cache';
const LP_CORE_LEDEN_MAX_AGE = DAY_IN_SECONDS;
/** Na zoveel maanden zonder betaling geldt iemand als inactief (jaarcontributie + 1 maand marge). */
const LP_CORE_LEDEN_GRACE_MONTHS = 13;

/** Pronamic-object (betaling of abonnement) als array, in dezelfde vorm als de Pronamic REST-API. */
function lp_core_pronamic_array( $object ): array {
	if ( ! is_object( $object ) ) {
		return array();
	}
	$json = method_exists( $object, 'get_json' ) ? $object->get_json() : $object;
	$data = json_decode( (string) wp_json_encode( $json ), true );
	return is_array( $data ) ? $data : array();
}

/** Naam uit een Pronamic-klant of -adres (kan een tekst of een object met voor-/achternaam zijn). */
function lp_core_pronamic_name( $name ): string {
	if ( is_string( $name ) ) {
		return trim( $name );
	}
	if ( is_array( $name ) ) {
		if ( ! empty( $name['full_name'] ) ) {
			return trim( (string) $name['full_name'] );
		}
		return trim( implode( ' ', array_filter( array( $name['first_name'] ?? '', $name['middle_name'] ?? '', $name['last_name'] ?? '' ) ) ) );
	}
	return '';
}

/** Rekent het overzicht opnieuw uit uit alle Pronamic-betalingen en -abonnementen. */
function lp_core_leden_build(): array {
	if ( ! function_exists( 'get_pronamic_payment' ) || ! function_exists( 'get_pronamic_subscription' ) ) {
		return array();
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	// Abonnementen per e-mailadres: naam en automatische incasso.
	$subs_by_email = array();
	$sub_email     = array();
	$sub_ids       = get_posts( array( 'post_type' => 'pronamic_pay_subscr', 'post_status' => 'any', 'fields' => 'ids', 'nopaging' => true, 'suppress_filters' => true ) );
	foreach ( $sub_ids as $i => $sub_id ) {
		$s     = lp_core_pronamic_array( get_pronamic_subscription( $sub_id ) );
		$email = strtolower( trim( (string) ( $s['customer']['email'] ?? $s['billing_address']['email'] ?? '' ) ) );
		if ( '' === $email ) {
			continue;
		}
		$name = lp_core_pronamic_name( $s['customer']['name'] ?? '' );
		if ( '' === $name ) {
			$name = lp_core_pronamic_name( $s['billing_address']['name'] ?? '' );
		}
		$sub_email[ (int) $sub_id ] = $email;
		$subs_by_email[ $email ][]  = array(
			'name'   => $name,
			'status' => (string) ( $s['status'] ?? '' ),
			'next'   => (string) ( $s['next_payment_date'] ?? '' ),
		);
		if ( 0 === $i % 200 && function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	// Lidmaatschapsbetalingen per e-mailadres.
	$members = array();
	$pay_ids = get_posts( array( 'post_type' => 'pronamic_payment', 'post_status' => 'any', 'fields' => 'ids', 'nopaging' => true, 'suppress_filters' => true ) );
	foreach ( $pay_ids as $i => $pay_id ) {
		$p = lp_core_pronamic_array( get_pronamic_payment( $pay_id ) );
		if ( 'Success' !== ( $p['status'] ?? '' ) ) {
			continue;
		}
		$subs = array_map( static fn( $s ) => (int) ( $s['id'] ?? 0 ), (array) ( $p['subscriptions'] ?? array() ) );
		$subs = array_filter( $subs );
		if ( ! $subs && false === strpos( (string) ( $p['description'] ?? '' ), '[Lidmaatschap]' ) ) {
			continue;
		}
		$email = strtolower( trim( (string) ( $p['customer']['email'] ?? '' ) ) );
		if ( '' === $email && $subs ) {
			$email = $sub_email[ reset( $subs ) ] ?? '';
		}
		if ( '' === $email ) {
			continue;
		}
		$date = (string) get_post_field( 'post_date', $pay_id );
		$m    = $members[ $email ] ?? array( 'dates' => array(), 'total' => 0.0 );
		$m['dates'][] = $date;
		$m['total']  += (float) ( $p['total_amount']['value'] ?? 0 );
		$members[ $email ] = $m;
		if ( 0 === $i % 200 && function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	$now  = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
	$rows = array();
	foreach ( $members as $email => $m ) {
		sort( $m['dates'] );
		$first = (string) reset( $m['dates'] );
		$last  = (string) end( $m['dates'] );
		$subs  = $subs_by_email[ $email ] ?? array();
		$name  = '';
		foreach ( $subs as $s ) {
			if ( '' !== $s['name'] ) {
				$name = $s['name'];
				break;
			}
		}
		$months_since = ( $now - strtotime( $last ) ) / ( 30.4375 * DAY_IN_SECONDS );
		$rows[]       = array(
			'email'    => $email,
			'name'     => $name,
			'since'    => substr( $first, 0, 10 ),
			'last'     => substr( $last, 0, 10 ),
			'years'    => round( ( $now - strtotime( $first ) ) / YEAR_IN_SECONDS, 1 ),
			'payments' => count( $m['dates'] ),
			'total'    => round( $m['total'], 2 ),
			'incasso'  => (bool) $subs,
			'paying'   => $months_since <= LP_CORE_LEDEN_GRACE_MONTHS,
		);
	}
	usort( $rows, static fn( $a, $b ) => strcmp( $a['since'], $b['since'] ) );
	return $rows;
}

/** Het overzicht, uit de cache (hoogstens een dag oud) of vers uitgerekend. */
function lp_core_leden( bool $refresh = false ): array {
	$cache = get_option( LP_CORE_LEDEN_CACHE );
	if ( ! $refresh && is_array( $cache ) && isset( $cache['time'], $cache['rows'] ) && ( time() - (int) $cache['time'] ) < LP_CORE_LEDEN_MAX_AGE ) {
		return $cache['rows'];
	}
	$rows = lp_core_leden_build();
	update_option( LP_CORE_LEDEN_CACHE, array( 'time' => time(), 'rows' => $rows ), false );
	return $rows;
}

/** Eén lid op e-mailadres (voor de latere koppeling met leden.stemlp.nl), of null. */
function lp_core_lid( string $email ): ?array {
	$email = strtolower( trim( $email ) );
	foreach ( lp_core_leden() as $row ) {
		if ( $row['email'] === $email ) {
			return $row;
		}
	}
	return null;
}

// Na een nieuwe of gewijzigde betaling is de cache verouderd: bij het volgende bezoek opnieuw uitrekenen.
add_action( 'pronamic_payment_status_update', static fn() => delete_option( LP_CORE_LEDEN_CACHE ) );

add_action(
	'admin_menu',
	static function (): void {
		add_menu_page( 'Ledenoverzicht', 'Ledenoverzicht', 'manage_options', 'lp-leden', 'lp_core_leden_page', 'dashicons-id-alt', 71 );
	}
);

/** "Vernieuwen" (gewoon formulier). */
add_action(
	'admin_post_lp_core_leden_refresh',
	static function (): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'lp_core_leden_refresh' ) ) {
			wp_die( 'Geen toestemming.' );
		}
		lp_core_leden( true );
		wp_safe_redirect( admin_url( 'admin.php?page=lp-leden&refreshed=1' ) );
		exit;
	}
);

function lp_core_leden_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap lp-leden"><h1>Ledenoverzicht</h1>';
	if ( ! function_exists( 'get_pronamic_payment' ) ) {
		echo '<div class="notice notice-error"><p>Pronamic Pay is niet actief; zonder Pronamic is er geen ledenoverzicht.</p></div></div>';
		return;
	}
	$rows  = lp_core_leden();
	$cache = get_option( LP_CORE_LEDEN_CACHE );
	if ( ! empty( $_GET['refreshed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>Het overzicht is opnieuw uitgerekend.</p></div>';
	}

	$paying  = count( array_filter( $rows, static fn( $r ) => $r['paying'] ) );
	$incasso = count( array_filter( $rows, static fn( $r ) => $r['incasso'] ) );
	$per_year = array();
	foreach ( $rows as $r ) {
		$y              = substr( $r['since'], 0, 4 );
		$per_year[ $y ] = ( $per_year[ $y ] ?? 0 ) + 1;
	}
	ksort( $per_year );

	echo '<div class="lp-leden__cards">';
	printf( '<div class="lp-leden__card"><strong>%d</strong><span>leden in Pronamic</span></div>', count( $rows ) );
	printf( '<div class="lp-leden__card"><strong>%d</strong><span>actief (betaald in de laatste %d maanden)</span></div>', (int) $paying, (int) LP_CORE_LEDEN_GRACE_MONTHS );
	printf( '<div class="lp-leden__card"><strong>%d</strong><span>inactief</span></div>', count( $rows ) - $paying );
	printf( '<div class="lp-leden__card"><strong>%d</strong><span>met automatische incasso</span></div>', (int) $incasso );
	echo '</div>';

	echo '<p class="lp-leden__years"><strong>Lid sinds:</strong> ';
	echo esc_html( implode( ' · ', array_map( static fn( $y, $n ) => $y . ': ' . $n, array_keys( $per_year ), $per_year ) ) );
	echo '</p>';

	echo '<p class="description">Bron: geslaagde lidmaatschapsbetalingen in Pronamic Pay, per e-mailadres. Pronamic bevat betalingen vanaf 2023, dus "lid sinds 2023" kan ook eerder zijn. ';
	printf( 'Bijgewerkt: %s.', esc_html( isset( $cache['time'] ) ? wp_date( 'j F Y, H:i', (int) $cache['time'] ) : '-' ) );
	echo '</p>';

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lp-leden__refresh">';
	wp_nonce_field( 'lp_core_leden_refresh' );
	echo '<input type="hidden" name="action" value="lp_core_leden_refresh"><button class="button">Nu opnieuw uitrekenen</button></form>';

	echo '<div class="lp-leden__tools"><input type="search" id="lp-leden-search" class="regular-text" placeholder="Zoek op naam of e-mail…"> ';
	echo '<select id="lp-leden-filter"><option value="">Iedereen</option><option value="1">Actief</option><option value="0">Inactief</option></select> ';
	echo '<label>Per pagina <select id="lp-leden-per"><option>25</option><option selected>50</option><option>100</option><option value="0">Alle</option></select></label> ';
	echo '<span id="lp-leden-count"></span></div>';

	$cols = array(
		'email'    => 'E-mail',
		'name'     => 'Naam',
		'since'    => 'Lid sinds',
		'years'    => 'Jaren lid',
		'last'     => 'Laatste betaling',
		'payments' => 'Betalingen',
		'total'    => 'Totaal betaald',
		'incasso'  => 'Incasso',
		'paying'   => 'Status',
	);
	echo '<table class="widefat striped lp-leden__table"><thead><tr>';
	foreach ( $cols as $key => $label ) {
		echo '<th scope="col"><button type="button" class="lp-leden__sort" data-key="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button></th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		printf(
			'<tr data-paying="%1$d" data-email="%2$s" data-name="%3$s" data-since="%4$s" data-years="%15$s" data-last="%6$s" data-payments="%7$d" data-total="%8$s" data-incasso="%9$d"><td>%2$s</td><td>%3$s</td><td>%10$s</td><td>%5$s</td><td>%11$s</td><td>%7$d</td><td>€ %12$s</td><td>%13$s</td><td>%14$s</td></tr>',
			(int) $r['paying'],
			esc_html( $r['email'] ),
			esc_html( $r['name'] ),
			esc_attr( $r['since'] ),
			esc_html( number_format_i18n( $r['years'], 1 ) ),
			esc_attr( $r['last'] ),
			(int) $r['payments'],
			esc_attr( (string) $r['total'] ),
			(int) $r['incasso'],
			esc_html( wp_date( 'j M Y', strtotime( $r['since'] ) ) ),
			esc_html( wp_date( 'j M Y', strtotime( $r['last'] ) ) ),
			esc_html( number_format_i18n( $r['total'], 2 ) ),
			$r['incasso'] ? 'Ja' : 'Nee',
			$r['paying'] ? '<span class="lp-leden__ok">Actief</span>' : '<span class="lp-leden__late">Inactief</span>',
			esc_attr( (string) $r['years'] )
		);
	}
	echo '</tbody></table>';
	echo '<div class="tablenav bottom"><div class="tablenav-pages lp-leden__pages"><span class="pagination-links">';
	echo '<button type="button" class="button lp-leden__nav" data-go="first" aria-label="Eerste pagina">«</button> ';
	echo '<button type="button" class="button lp-leden__nav" data-go="prev" aria-label="Vorige pagina">‹</button> ';
	echo '<span class="paging-input" id="lp-leden-pageinfo"></span> ';
	echo '<button type="button" class="button lp-leden__nav" data-go="next" aria-label="Volgende pagina">›</button> ';
	echo '<button type="button" class="button lp-leden__nav" data-go="last" aria-label="Laatste pagina">»</button>';
	echo '</span></div></div></div>';
	?>
	<style>
	.lp-leden__cards { display: flex; flex-wrap: wrap; gap: 12px; margin: 16px 0; }
	.lp-leden__card { min-width: 170px; padding: 14px 18px; background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #f6921a; }
	.lp-leden__card strong { display: block; font-size: 26px; line-height: 1.2; color: #03254c; }
	.lp-leden__refresh { margin: 8px 0 16px; }
	.lp-leden__tools { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
	.lp-leden__sort { padding: 0; border: 0; background: none; font: inherit; font-weight: 600; cursor: pointer; color: inherit; }
	.lp-leden__sort::after { content: " ↕"; color: #a7aaad; }
	.lp-leden__sort[aria-sort="ascending"]::after { content: " ▲"; color: inherit; }
	.lp-leden__sort[aria-sort="descending"]::after { content: " ▼"; color: inherit; }
	.lp-leden__sort:hover { color: #2271b1; }
	.lp-leden__pages { float: none; display: flex; justify-content: flex-end; margin: 10px 0; }
	.lp-leden__pages .paging-input { margin: 0 8px; line-height: 30px; }
	.lp-leden__ok { color: #008a20; font-weight: 600; }
	.lp-leden__late { color: #d63638; font-weight: 600; }
	</style>
	<script>
	( function () {
		const tbody = document.querySelector( '.lp-leden__table tbody' );
		const rows = Array.from( tbody.rows );
		const search = document.getElementById( 'lp-leden-search' );
		const filter = document.getElementById( 'lp-leden-filter' );
		const count = document.getElementById( 'lp-leden-count' );
		const numeric = [ 'years', 'payments', 'total', 'incasso', 'paying' ];
		const per = document.getElementById( 'lp-leden-per' );
		const info = document.getElementById( 'lp-leden-pageinfo' );
		let page = 1;
		function matches( tr ) {
			const q = search.value.trim().toLowerCase();
			return ( ! q || ( tr.dataset.email + ' ' + tr.dataset.name ).toLowerCase().includes( q ) ) && ( '' === filter.value || tr.dataset.paying === filter.value );
		}
		function apply() {
			const hits = rows.filter( matches );
			const size = parseInt( per.value, 10 ) || hits.length || 1;
			const pages = Math.max( 1, Math.ceil( hits.length / size ) );
			page = Math.min( Math.max( 1, page ), pages );
			const from = ( page - 1 ) * size, to = from + size;
			rows.forEach( function ( tr ) { tr.hidden = true; } );
			hits.forEach( function ( tr, i ) { tr.hidden = i < from || i >= to; } );
			count.textContent = hits.length + ' van ' + rows.length + ' leden';
			info.textContent = 'Pagina ' + page + ' van ' + pages;
			document.querySelectorAll( '.lp-leden__nav' ).forEach( function ( b ) {
				b.disabled = ( 'first' === b.dataset.go || 'prev' === b.dataset.go ) ? page <= 1 : page >= pages;
			} );
			window.__lpPages = pages;
		}
		document.querySelectorAll( '.lp-leden__nav' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				const go = b.dataset.go;
				page = 'first' === go ? 1 : 'prev' === go ? page - 1 : 'next' === go ? page + 1 : window.__lpPages;
				apply();
			} );
		} );
		document.querySelectorAll( '.lp-leden__sort' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				const key = btn.dataset.key;
				const dir = 'ascending' === btn.getAttribute( 'aria-sort' ) ? -1 : 1;
				document.querySelectorAll( '.lp-leden__sort' ).forEach( function ( b ) { b.removeAttribute( 'aria-sort' ); } );
				btn.setAttribute( 'aria-sort', 1 === dir ? 'ascending' : 'descending' );
				rows.sort( function ( a, b ) {
					const x = a.dataset[ key ], y = b.dataset[ key ];
					return ( numeric.includes( key ) ? ( parseFloat( x ) - parseFloat( y ) ) : x.localeCompare( y, 'nl' ) ) * dir;
				} ).forEach( function ( tr ) { tbody.appendChild( tr ); } );
				page = 1;
				apply();
			} );
		} );
		search.addEventListener( 'input', function () { page = 1; apply(); } );
		filter.addEventListener( 'change', function () { page = 1; apply(); } );
		per.addEventListener( 'change', function () { page = 1; apply(); } );
		apply();
	} )();
	</script>
	<?php
}
