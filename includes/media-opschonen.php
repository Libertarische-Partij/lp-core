<?php
/**
 * Media → Media opschonen: ongebruikte en dubbele bestanden in de mediabibliotheek bekijken
 * en (na aanvinken) definitief verwijderen.
 *
 * "Gebruikt" = het bestand (ID of bestandsnaam, ook verkleinde versies) komt voor in:
 * de inhoud of samenvatting van een bericht/pagina/sjabloon/menu (alle statussen behalve revisies),
 * een uitgelichte afbeelding, term-meta (pijler-iconen, links bij verkiezingen), het logo/site-icoon
 * of de thema-instellingen. Bestanden die alleen buiten de site gebruikt worden (nieuwsbrieven,
 * e-mails, sociale media) ziet deze pagina als ongebruikt: daarom verwijdert hij nooit vanzelf.
 */
defined( 'ABSPATH' ) || exit;

const LP_CORE_MEDIA_SCAN = 'lp_core_media_scan_v2'; // v2: met vindplaatsen per bestand.

/** Bestandsnaam zonder formaat-achtervoegsels (-300x200, -scaled, -rotated), kleine letters. */
function lp_core_media_base( string $path ): string {
	$path = strtolower( ltrim( $path, '/' ) );
	return (string) preg_replace( array( '/-\d+x\d+(?=\.[a-z0-9]+$)/', '/-(scaled|rotated)(?=\.[a-z0-9]+$)/' ), '', $path );
}

/** Soort van een bijlage, voor het filter. */
function lp_core_media_kind( string $file, string $mime ): string {
	$name = strtolower( wp_basename( $file ) );
	if ( preg_match( '/unsplash|pexels|pixabay|shutterstock|istock|adobestock|adobe-stock|gettyimages|freepik|depositphotos|dreamstime|^(?:[a-z]+-){1,4}\d{5,8}_(?:640|1280|1920)\.|^photo-\d{10,}/', $name ) ) {
		return 'stock';
	}
	if ( 0 === strpos( $mime, 'video/' ) ) {
		return 'video';
	}
	if ( 'application/pdf' === $mime ) {
		return 'pdf';
	}
	if ( preg_match( '/screenshot|schermafbeelding|screen-shot/', $name ) ) {
		return 'screenshot';
	}
	if ( preg_match( '/whatsapp|img-\d{8}-wa/', $name ) ) {
		return 'whatsapp';
	}
	if ( preg_match( '/chatgpt|dall-?e/', $name ) ) {
		return 'ai';
	}
	return 0 === strpos( $mime, 'image/' ) ? 'afbeelding' : 'overig';
}

/** Een bron ("post:12", "thumb:12", "term:5", "option:site_logo") als leesbare link. */
function lp_core_media_source_html( string $src ): string {
	[ $type, $ref ] = array_pad( explode( ':', $src, 2 ), 2, '' );
	if ( 'post' === $type || 'thumb' === $type ) {
		$post = get_post( (int) $ref );
		if ( ! $post ) {
			return '';
		}
		$pt    = get_post_type_object( $post->post_type );
		$label = ( $pt ? $pt->labels->singular_name : $post->post_type ) . ': ' . ( '' !== $post->post_title ? $post->post_title : '#' . $post->ID );
		if ( 'publish' !== $post->post_status ) {
			$label .= ' (' . $post->post_status . ')';
		}
		$label .= 'thumb' === $type ? ' — uitgelichte afbeelding' : '';
		$url    = get_edit_post_link( $post->ID ) ?: get_permalink( $post );
		return '<a href="' . esc_url( (string) $url ) . '">' . esc_html( $label ) . '</a>';
	}
	if ( 'term' === $type ) {
		$term = get_term( (int) $ref );
		if ( ! $term instanceof WP_Term ) {
			return '';
		}
		$tax = get_taxonomy( $term->taxonomy );
		return '<a href="' . esc_url( (string) get_edit_term_link( $term ) ) . '">' . esc_html( ( $tax ? $tax->labels->singular_name : $term->taxonomy ) . ': ' . $term->name ) . '</a>';
	}
	$names = array( 'site_logo' => 'Logo van de site', 'site_icon' => 'Site-icoon', 'custom_logo' => 'Logo (thema)' );
	return esc_html( $names[ $ref ] ?? 'Instelling: ' . $ref );
}

function lp_core_media_kinds(): array {
	return array(
		'stock'      => 'Stockfoto’s',
		'afbeelding' => 'Afbeeldingen',
		'pdf'        => 'PDF’s',
		'video'      => 'Video’s',
		'screenshot' => 'Screenshots',
		'whatsapp'   => 'WhatsApp-foto’s',
		'ai'         => 'AI-afbeeldingen',
		'overig'     => 'Overig',
	);
}

/** De analyse: [ 'time', 'unused' => [ id => kind ], 'dups' => [ [ids...] ], 'used' => [ id => true ] ]. */
function lp_core_media_scan( bool $refresh = false ): array {
	$cached = get_option( LP_CORE_MEDIA_SCAN );
	if ( ! $refresh && is_array( $cached ) && isset( $cached['time'] ) ) {
		return $cached;
	}
	global $wpdb;
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	$ids   = array();
	$files = array();
	// Per ID / bestandsnaam de bronnen bijhouden (maximaal 5), bijv. "post:123", "term:45", "option:site_logo".
	$note  = static function ( array &$bag, $key, string $src ): void {
		if ( ! isset( $bag[ $key ] ) ) {
			$bag[ $key ] = array();
		}
		if ( count( $bag[ $key ] ) < 5 && ! in_array( $src, $bag[ $key ], true ) ) {
			$bag[ $key ][] = $src;
		}
	};
	$scan  = static function ( string $text, string $src ) use ( &$ids, &$files, $note ): void {
		if ( '' === $text ) {
			return;
		}
		if ( preg_match_all( '/wp-image-(\d+)|"(?:id|mediaId|imageId|attachmentId|icon|image|logo)"\s*:\s*"?(\d+)|attachment_id=(\d+)/', $text, $m ) ) {
			foreach ( array_merge( $m[1], $m[2], $m[3] ) as $id ) {
				if ( $id ) {
					$note( $ids, (int) $id, $src );
				}
			}
		}
		if ( preg_match_all( '/\[gallery[^\]]*ids="([\d,]+)"/', $text, $m ) ) {
			foreach ( $m[1] as $list ) {
				foreach ( explode( ',', $list ) as $id ) {
					$note( $ids, (int) $id, $src );
				}
			}
		}
		if ( preg_match_all( '#uploads/((?:sites/\d+/)?\d{4}/\d{2}/[^"\'\s)?\#<>|\\\\]+)#', $text, $m ) ) {
			foreach ( $m[1] as $f ) {
				$note( $files, lp_core_media_base( rawurldecode( $f ) ), $src );
			}
		}
	};

	// Inhoud en samenvatting van alles behalve bijlagen, revisies en betalingen (in stukken).
	$skip = "'attachment','revision','pronamic_payment','pronamic_pay_subscr','customize_changeset','oembed_cache','user_request'";
	$last = 0;
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ($skip) AND post_status <> 'auto-draft' ORDER BY ID LIMIT 500", $last ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $row ) {
			$scan( (string) $row->post_content, 'post:' . $row->ID );
			$scan( (string) $row->post_excerpt, 'post:' . $row->ID );
			$last = (int) $row->ID;
		}
	} while ( $rows );

	// Uitgelichte afbeeldingen.
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id'" ) as $row ) { // phpcs:ignore WordPress.DB
		$note( $ids, (int) $row->meta_value, 'thumb:' . $row->post_id );
	}
	// Overige post-meta met een uploads-adres (bijv. velden van plug-ins).
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE '%wp-content/uploads/%' AND meta_key NOT LIKE '\\_wp\\_%'" ) as $row ) { // phpcs:ignore WordPress.DB
		$scan( (string) $row->meta_value, 'post:' . $row->post_id );
	}
	// Term-meta: pijler-iconen ('icon') en alle tekst met uploads-adressen (links bij verkiezingen).
	foreach ( $wpdb->get_results( "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta}" ) as $tm ) { // phpcs:ignore WordPress.DB
		if ( in_array( $tm->meta_key, array( 'icon', 'lp_icon', 'image', 'thumbnail_id' ), true ) && is_numeric( $tm->meta_value ) ) {
			$note( $ids, (int) $tm->meta_value, 'term:' . $tm->term_id );
		} else {
			$scan( (string) $tm->meta_value, 'term:' . $tm->term_id );
		}
	}
	// Logo, site-icoon, thema-instellingen en LP Core-instellingen.
	foreach ( array( 'site_logo', 'site_icon' ) as $opt ) {
		if ( get_option( $opt ) ) {
			$note( $ids, (int) get_option( $opt ), 'option:' . $opt );
		}
	}
	foreach ( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE (option_name LIKE 'theme_mods_%' OR option_name LIKE 'lp_core%' OR option_name LIKE 'widget_%') AND option_name NOT IN ('lp_core_media_scan','lp_core_media_scan_v2','lp_core_leden_cache')" ) as $o ) { // phpcs:ignore WordPress.DB
		$scan( (string) $o->option_value, 'option:' . $o->option_name );
		if ( preg_match_all( '/"custom_logo";i:(\d+)/', (string) $o->option_value, $m ) ) {
			foreach ( $m[1] as $id ) {
				$note( $ids, (int) $id, 'option:custom_logo' );
			}
		}
	}

	// Alle bijlagen beoordelen.
	$used   = array();
	$unused = array();
	$groups = array();
	$atts   = $wpdb->get_results( "SELECT p.ID, p.post_mime_type, m.meta_value AS file FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment'" ); // phpcs:ignore WordPress.DB
	$upload = wp_get_upload_dir();
	foreach ( $atts as $a ) {
		$id    = (int) $a->ID;
		$file  = (string) $a->file;
		$meta    = wp_get_attachment_metadata( $id );
		$sources = array_merge( $ids[ $id ] ?? array(), $files[ lp_core_media_base( $file ) ] ?? array() );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			$sources = array_merge( $sources, $files[ lp_core_media_base( dirname( $file ) . '/' . ( $size['file'] ?? '' ) ) ] ?? array() );
		}
		if ( ! empty( $meta['original_image'] ) ) {
			$sources = array_merge( $sources, $files[ lp_core_media_base( dirname( $file ) . '/' . $meta['original_image'] ) ] ?? array() );
		}
		$sources = array_slice( array_values( array_unique( $sources ) ), 0, 5 );
		if ( $sources ) {
			$used[ $id ] = $sources;
		} else {
			$unused[ $id ] = lp_core_media_kind( $file, (string) $a->post_mime_type );
		}
		// Dubbelen: zelfde soort en bestandsgrootte, of zelfde naam (zonder -1, -2) en afmetingen.
		$path = trailingslashit( $upload['basedir'] ) . $file;
		$size = ( $file && file_exists( $path ) ) ? (int) filesize( $path ) : 0;
		if ( $size ) {
			$groups[ 's:' . $a->post_mime_type . '|' . $size ][] = $id;
		}
		$name = preg_replace( array( '/\.[a-z0-9]+$/', '/-\d{1,2}$/', '/-(scaled|rotated)|-e\d{10,}/' ), '', strtolower( wp_basename( $file ) ) );
		$groups[ 'n:' . $name . '|' . ( $meta['width'] ?? '' ) . 'x' . ( $meta['height'] ?? '' ) . '|' . $a->post_mime_type ][] = $id;
		unset( $meta );
	}
	$dups = array();
	$seen = array();
	foreach ( $groups as $members ) {
		$members = array_values( array_unique( $members ) );
		if ( count( $members ) < 2 ) {
			continue;
		}
		sort( $members );
		$key = implode( ',', $members );
		if ( ! isset( $seen[ $key ] ) ) {
			$seen[ $key ] = true;
			$dups[]       = $members;
		}
	}

	$result = array( 'time' => time(), 'used' => $used, 'unused' => $unused, 'dups' => $dups, 'total' => count( $atts ) );
	update_option( LP_CORE_MEDIA_SCAN, $result, false );
	return $result;
}

// Na uploaden, verwijderen of het opslaan van inhoud (berichten, pagina's, verkiezingen, pijlers, logo)
// klopt de analyse niet meer: bij het volgende bezoek opnieuw uitrekenen.
$lp_core_media_stale = static function (): void {
	delete_option( LP_CORE_MEDIA_SCAN );
};
foreach ( array( 'add_attachment', 'delete_attachment', 'save_post', 'deleted_post', 'edited_term', 'created_term', 'delete_term', 'update_option_site_logo', 'update_option_site_icon' ) as $lp_core_hook ) {
	add_action( $lp_core_hook, $lp_core_media_stale );
}

add_action(
	'admin_menu',
	static function (): void {
		add_media_page( 'Media opschonen', 'Media opschonen', 'delete_others_posts', 'lp-media-opschonen', 'lp_core_media_page' );
	}
);

/** Opnieuw analyseren / aangevinkte bestanden verwijderen. */
add_action(
	'admin_post_lp_core_media',
	static function (): void {
		if ( ! current_user_can( 'delete_others_posts' ) || ! check_admin_referer( 'lp_core_media' ) ) {
			wp_die( 'Geen toestemming.' );
		}
		$back = wp_get_referer() ?: admin_url( 'upload.php?page=lp-media-opschonen' );
		if ( isset( $_POST['lp_refresh'] ) ) {
			lp_core_media_scan( true );
			wp_safe_redirect( add_query_arg( 'lp_msg', 'scan', remove_query_arg( 'lp_msg', $back ) ) );
			exit;
		}
		$ids = array_map( 'absint', (array) wp_unslash( $_POST['lp_ids'] ?? array() ) );
		if ( ! $ids || empty( $_POST['lp_sure'] ) ) {
			wp_safe_redirect( add_query_arg( 'lp_msg', $ids ? 'sure' : 'none', remove_query_arg( 'lp_msg', $back ) ) );
			exit;
		}
		// Vlak voor het verwijderen opnieuw controleren: alleen wat nu nog ongebruikt is, of een overbodige kopie.
		$scan    = lp_core_media_scan( true );
		$allowed = $scan['unused'];
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( isset( $allowed[ $id ] ) && 'attachment' === get_post_type( $id ) && current_user_can( 'delete_post', $id ) && wp_delete_attachment( $id, true ) ) {
				$deleted++;
			}
		}
		lp_core_media_scan( true );
		wp_safe_redirect( add_query_arg( array( 'lp_msg' => 'deleted', 'lp_n' => $deleted ), remove_query_arg( array( 'lp_msg', 'lp_n' ), $back ) ) );
		exit;
	}
);

function lp_core_media_page(): void {
	if ( ! current_user_can( 'delete_others_posts' ) ) {
		return;
	}
	$scan  = lp_core_media_scan();
	$kinds = lp_core_media_kinds();
	$view  = sanitize_key( $_GET['soort'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$paged = max( 1, absint( $_GET['p'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$per   = 60;

	// Telling per soort.
	$counts = array_fill_keys( array_keys( $kinds ), 0 );
	foreach ( $scan['unused'] as $kind ) {
		$counts[ $kind ] = ( $counts[ $kind ] ?? 0 ) + 1;
	}
	$dup_extra = array();
	foreach ( $scan['dups'] as $group ) {
		$used_in = array_values( array_filter( $group, static fn( $id ) => isset( $scan['used'][ $id ] ) ) );
		$keep    = $used_in ?: array( min( $group ) );
		foreach ( $group as $id ) {
			if ( ! in_array( $id, $keep, true ) && isset( $scan['unused'][ $id ] ) ) {
				$dup_extra[ $id ] = $keep[0];
			}
		}
	}

	echo '<div class="wrap lp-media"><h1>Media opschonen</h1>';
	$msg = sanitize_key( $_GET['lp_msg'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'deleted' === $msg ) {
		printf( '<div class="notice notice-success is-dismissible"><p>%d bestand(en) definitief verwijderd.</p></div>', absint( $_GET['lp_n'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	} elseif ( 'scan' === $msg ) {
		echo '<div class="notice notice-success is-dismissible"><p>De mediabibliotheek is opnieuw geanalyseerd.</p></div>';
	} elseif ( 'sure' === $msg ) {
		echo '<div class="notice notice-warning is-dismissible"><p>Vink “Ik begrijp dat dit definitief is” aan om te verwijderen.</p></div>';
	} elseif ( 'none' === $msg ) {
		echo '<div class="notice notice-warning is-dismissible"><p>Je hebt geen bestanden aangevinkt.</p></div>';
	}

	printf(
		'<p>%1$d bestanden in de mediabibliotheek, waarvan <strong>%2$d ongebruikt</strong> op de site en <strong>%3$d overbodige dubbele kopieën</strong>. Geanalyseerd: %4$s.</p>',
		(int) $scan['total'],
		count( $scan['unused'] ),
		count( $dup_extra ),
		esc_html( wp_date( 'j F Y, H:i', (int) $scan['time'] ) )
	);
	echo '<p class="description">“Ongebruikt” betekent: nergens op deze site gekoppeld. Een bestand kan nog wel in een nieuwsbrief, e-mail of op sociale media gebruikt worden; verwijderen maakt die links kapot en is definitief.</p>';

	// Filters.
	$base = admin_url( 'upload.php?page=lp-media-opschonen' );
	echo '<ul class="subsubsub">';
	$tabs = array( '' => array( 'Alle ongebruikte', count( $scan['unused'] ) ), 'dubbel' => array( 'Dubbele kopieën', count( $dup_extra ) ), 'gebruikt' => array( 'In gebruik', count( $scan['used'] ) ) );
	foreach ( $kinds as $k => $label ) {
		if ( $counts[ $k ] ) {
			$tabs[ $k ] = array( $label, $counts[ $k ] );
		}
	}
	$links = array();
	foreach ( $tabs as $k => $t ) {
		$links[] = '<li><a href="' . esc_url( $k ? add_query_arg( 'soort', $k, $base ) : $base ) . '"' . ( $k === $view ? ' class="current"' : '' ) . '>' . esc_html( $t[0] ) . ' <span class="count">(' . (int) $t[1] . ')</span></a>';
	}
	echo implode( ' | </li>', $links ) . '</li></ul><br class="clear">'; // phpcs:ignore WordPress.Security.EscapeOutput

	// Selectie voor deze weergave.
	if ( 'dubbel' === $view ) {
		$list = array_keys( $dup_extra );
	} elseif ( 'gebruikt' === $view ) {
		$list = array_keys( $scan['used'] );
	} elseif ( $view ) {
		$list = array_keys( array_filter( $scan['unused'], static fn( $k ) => $k === $view ) );
	} else {
		$list = array_keys( $scan['unused'] );
	}
	rsort( $list );
	$pages = max( 1, (int) ceil( count( $list ) / $per ) );
	$paged = min( $paged, $pages );
	$list  = array_slice( $list, ( $paged - 1 ) * $per, $per );

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'lp_core_media' );
	echo '<input type="hidden" name="action" value="lp_core_media">';
	$can_delete = 'gebruikt' !== $view;
	echo '<p class="lp-media__bar">';
	if ( $can_delete ) {
		echo '<label><input type="checkbox" id="lp-media-all"> Alles op deze pagina aanvinken</label>';
		echo '<label><input type="checkbox" name="lp_sure" value="1"> Ik begrijp dat dit definitief is</label>';
		echo '<button class="button button-primary" name="lp_delete" value="1">Aangevinkte bestanden verwijderen</button>';
	} else {
		echo '<span>Deze bestanden worden gebruikt en kunnen hier niet verwijderd worden.</span>';
	}
	echo '<button class="button" name="lp_refresh" value="1">Opnieuw analyseren</button></p>';

	if ( ! $list ) {
		echo '<p>Niets te tonen in deze weergave.</p>';
	}
	echo '<ul class="lp-media__grid">';
	foreach ( $list as $id ) {
		$file  = (string) get_post_meta( $id, '_wp_attached_file', true );
		$mime  = (string) get_post_mime_type( $id );
		$thumb = 0 === strpos( $mime, 'image/' ) ? wp_get_attachment_image( $id, 'thumbnail', false, array( 'loading' => 'lazy' ) ) : '<span class="lp-media__icon">' . esc_html( strtoupper( pathinfo( $file, PATHINFO_EXTENSION ) ) ) . '</span>';
		$path  = get_attached_file( $id );
		$size  = ( $path && file_exists( $path ) ) ? size_format( filesize( $path ), 0 ) : '';
		$kind  = isset( $scan['unused'][ $id ] ) ? ( $kinds[ $scan['unused'][ $id ] ] ?? '' ) : '';
		echo '<li>' . ( $can_delete ? '<label class="lp-media__item"><input type="checkbox" name="lp_ids[]" value="' . (int) $id . '">' : '<div class="lp-media__item">' ) . $thumb; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="lp-media__name">' . esc_html( wp_basename( $file ) ) . '</span>';
		echo '<span class="lp-media__meta">' . esc_html( get_the_date( 'j M Y', $id ) . ( $size ? ' · ' . $size : '' ) . ( $kind ? ' · ' . $kind : '' ) ) . '</span>';
		if ( isset( $scan['used'][ $id ] ) ) {
			$where = array_filter( array_map( 'lp_core_media_source_html', (array) $scan['used'][ $id ] ) );
			echo '<span class="lp-media__used"><strong>Gebruikt in:</strong> ' . ( $where ? implode( '<br>', $where ) : 'op de site' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo '<span class="lp-media__unused">Niet gebruikt op de site</span>';
			if ( isset( $dup_extra[ $id ] ) ) {
				$kept = (int) $dup_extra[ $id ];
				echo '<span class="lp-media__dup">Kopie van <a href="' . esc_url( (string) get_edit_post_link( $kept ) ) . '">' . esc_html( wp_basename( (string) get_post_meta( $kept, '_wp_attached_file', true ) ) ) . '</a>' . ( isset( $scan['used'][ $kept ] ) ? ' (in gebruik)' : '' ) . '</span>';
			}
		}
		echo $can_delete ? '</label>' : '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<a href="' . esc_url( wp_get_attachment_url( $id ) ) . '" target="_blank" rel="noopener">Openen</a> · <a href="' . esc_url( get_edit_post_link( $id ) ) . '">Details</a></li>';
	}
	echo '</ul>';

	if ( $pages > 1 ) {
		echo '<p class="lp-media__pages">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			$url = add_query_arg( array( 'soort' => $view ?: null, 'p' => $i ), $base );
			echo $i === $paged ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( $url ) . '">' . (int) $i . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</p>';
	}
	echo '</form></div>';
	?>
	<style>
	.lp-media__bar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; }
	.lp-media__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 14px; margin: 16px 0; }
	.lp-media__grid li { margin: 0; padding: 10px; background: #fff; border: 1px solid #dcdcde; font-size: 12px; }
	.lp-media__item { display: flex; flex-direction: column; gap: 6px; cursor: pointer; }
	.lp-media__item img, .lp-media__icon { display: block; width: 100%; height: 130px; object-fit: cover; background: #f0f0f1; }
	.lp-media__icon { display: grid; place-items: center; font-size: 20px; font-weight: 700; color: #50575e; }
	.lp-media__name { font-weight: 600; word-break: break-all; }
	.lp-media__meta { color: #646970; }
	.lp-media__unused { align-self: flex-start; padding: 2px 6px; background: #fcf0f1; color: #8a2424; font-weight: 600; }
	.lp-media__used { padding: 6px; background: #edfaef; line-height: 1.5; }
	.lp-media__dup { color: #646970; }
	.lp-media__item:has(input:checked) { outline: 3px solid #d63638; outline-offset: 6px; }
	.lp-media__pages a, .lp-media__pages strong { display: inline-block; min-width: 24px; text-align: center; }
	</style>
	<script>
	document.getElementById( 'lp-media-all' )?.addEventListener( 'change', function () {
		document.querySelectorAll( '.lp-media__grid input[type=checkbox]' ).forEach( ( c ) => { c.checked = this.checked; } );
	} );
	</script>
	<?php
}
