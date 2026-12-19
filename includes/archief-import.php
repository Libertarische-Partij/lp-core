<?php
/**
 * Archief-import: oude nieuwsberichten van stemlp.nl terughalen uit het Internet Archive.
 *
 * Alleen voor beheerders (manage_options), via REST:
 * - POST lp-core/v1/archief/concept        { slug, ts }          → bericht als concept terugzetten (met afbeeldingen)
 * - POST lp-core/v1/archief/doorverwijzing { slug, ts, target }  → gepubliceerd bericht zonder inhoud dat doorlinkt
 * - POST lp-core/v1/archief/export         { slug, ts, job }     → artikel (met afbeeldingen) in een exportmap zetten
 * - POST lp-core/v1/archief/export-zip     { job }               → exportmap inpakken als zip, geeft de download-URL
 *
 * Doorverwijsberichten hebben meta lp_extern_url: de link in overzichten wijst er direct naartoe
 * en wie het oude adres opent, wordt doorgestuurd.
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Doorverwijsberichten ---------- */

add_filter(
	'post_link',
	static function ( string $link, $post ): string {
		$url = get_post_meta( $post->ID, 'lp_extern_url', true );
		return $url ? esc_url_raw( $url ) : $link;
	},
	10,
	2
);

add_action(
	'template_redirect',
	static function (): void {
		if ( is_singular( 'post' ) ) {
			$url = get_post_meta( get_queried_object_id(), 'lp_extern_url', true );
			if ( $url ) {
				wp_redirect( esc_url_raw( $url ), 301 );
				exit;
			}
		}
	}
);

/* ---------- Hulpfuncties ---------- */

/** Bestaat er al een bericht (geen bijlage) met deze slug, in welke status dan ook? */
function lp_core_archief_exists( string $slug ): bool {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'post' AND post_status NOT IN ('auto-draft','inherit') LIMIT 1", $slug ) );
}

function lp_core_archief_fetch( string $slug, string $ts ) {
	$slug = sanitize_title( $slug );
	$ts   = preg_replace( '/\D/', '', $ts );
	if ( '' === $ts ) {
		$ts = '2024'; // Het archief kiest dan zelf de dichtstbijzijnde opname.
	}
	if ( '' === $slug || strlen( $ts ) < 4 ) {
		return new WP_Error( 'lp_archief', 'Ongeldige slug of tijdstempel.' );
	}
	$url = 'https://web.archive.org/web/' . $ts . 'id_/https://stemlp.nl/nieuws/' . $slug . '/';
	$res = wp_remote_get( $url, array( 'timeout' => 60, 'redirection' => 5 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'lp_archief', 'Archief gaf status ' . wp_remote_retrieve_response_code( $res ) );
	}
	$html = (string) wp_remote_retrieve_body( $res );

	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
	libxml_clear_errors();
	$xp = new DOMXPath( $dom );

	$meta = static function ( string $name ) use ( $xp ): string {
		$n = $xp->query( '//meta[@property="' . $name . '" or @name="' . $name . '"]/@content' );
		return $n && $n->length ? trim( $n->item( 0 )->nodeValue ) : '';
	};
	$h1    = $xp->query( '//h1' );
	$title = $h1 && $h1->length ? trim( $h1->item( 0 )->textContent ) : preg_replace( '/\s[–|-]\s.*$/u', '', $meta( 'og:title' ) );
	$date  = $meta( 'article:published_time' );

	$content = $xp->query( '//*[contains(concat(" ", normalize-space(@class), " "), " post-content ")]' );
	if ( ! $content || ! $content->length ) {
		return new WP_Error( 'lp_archief', 'Geen berichttekst gevonden in het archief.' );
	}
	$node = $content->item( 0 );

	// Rommel weg: scripts, formulieren, deelknoppen.
	foreach ( array( '//script', '//style', '//form', '//noscript', '//*[contains(@class,"share")]', '//*[contains(@class,"sharedaddy")]' ) as $q ) {
		foreach ( iterator_to_array( $xp->query( $q, $node ) ) as $n ) {
			$n->parentNode->removeChild( $n );
		}
	}

	$banner = '';
	$b      = $xp->query( '//*[contains(concat(" ", normalize-space(@class), " "), " banner ")]/@style' );
	if ( $b && $b->length && preg_match( '/url\(\s*[\'"]?([^\'")]+)/', $b->item( 0 )->nodeValue, $m ) ) {
		$banner = trim( $m[1] );
	}

	return array(
		'slug'    => $slug,
		'ts'      => $ts,
		'source'  => 'https://web.archive.org/web/' . $ts . '/https://stemlp.nl/nieuws/' . $slug . '/',
		'title'   => $title,
		'date'    => $date,
		'author'  => $meta( 'author' ),
		'banner'  => $banner,
		'dom'     => $dom,
		'xp'      => $xp,
		'node'    => $node,
	);
}

/** Oorspronkelijk adres van een uploads-afbeelding op stemlp.nl (zonder CDN en zonder -123x456). */
function lp_core_archief_original_url( string $src ): string {
	$src = html_entity_decode( trim( $src ) );
	$src = preg_replace( '#^https?://web\.archive\.org/web/\d+[a-z_]*/#', '', $src );
	$src = preg_replace( '#^(https?:)?//[^/]*wpcdnnode\.com/stemlp\.nl/#', 'https://stemlp.nl/', $src );
	$src = preg_replace( '#^(https?:)?//(www\.)?stemlp\.nl/#', 'https://stemlp.nl/', $src );
	if ( str_starts_with( $src, '/wp-content/' ) ) {
		$src = 'https://stemlp.nl' . $src;
	}
	return $src;
}

/** Afbeelding zoeken in de mediabibliotheek, anders uit het archief halen. Geeft [attachment_id, url] of null. */
function lp_core_archief_image( string $src, string $ts, int $post_id ) {
	$orig = lp_core_archief_original_url( $src );
	if ( ! preg_match( '#^https://stemlp\.nl/wp-content/uploads/#', $orig ) ) {
		return null;
	}
	$full = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $orig );
	foreach ( array_unique( array( $full, $orig ) ) as $u ) {
		$id = attachment_url_to_postid( $u );
		if ( $id ) {
			return array( $id, wp_get_attachment_url( $id ) );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( array_unique( array( $full, $orig ) ) as $u ) {
		$tmp = download_url( 'https://web.archive.org/web/' . $ts . 'im_/' . $u, 60 );
		if ( is_wp_error( $tmp ) ) {
			continue;
		}
		$type = wp_check_filetype( basename( wp_parse_url( $u, PHP_URL_PATH ) ) );
		if ( empty( $type['type'] ) || ! str_starts_with( $type['type'], 'image/' ) || ! @getimagesize( $tmp ) ) {
			wp_delete_file( $tmp );
			continue;
		}
		$id = media_handle_sideload( array( 'name' => basename( wp_parse_url( $u, PHP_URL_PATH ) ), 'tmp_name' => $tmp ), $post_id );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			continue;
		}
		return array( $id, wp_get_attachment_url( $id ) );
	}
	return null;
}

function lp_core_archief_inner_html( DOMNode $node ): string {
	$html = '';
	foreach ( $node->childNodes as $child ) {
		$html .= $node->ownerDocument->saveHTML( $child );
	}
	return $html;
}

/* ---------- REST ---------- */

add_action(
	'rest_api_init',
	static function (): void {
		$perm = static fn() => current_user_can( 'manage_options' );

		register_rest_route(
			'lp-core/v1',
			'/archief/concept',
			array(
				'methods'             => 'POST',
				'permission_callback' => $perm,
				'callback'            => static function ( WP_REST_Request $r ) {
					$slug = sanitize_title( (string) $r['slug'] );
					if ( lp_core_archief_exists( $slug ) ) {
						return array( 'skip' => 'Bestaat al: ' . $slug );
					}
					$a = lp_core_archief_fetch( $slug, (string) $r['ts'] );
					if ( is_wp_error( $a ) ) {
						return $a;
					}
					$cat     = get_term_by( 'name', 'Nieuws van de Libertaire Partij', 'category' );
					$post_id = wp_insert_post(
						array(
							'post_type'     => 'post',
							'post_status'   => 'draft',
							'post_title'    => $a['title'],
							'post_name'     => $slug,
							'post_date_gmt' => $a['date'] ? gmdate( 'Y-m-d H:i:s', strtotime( $a['date'] ) ) : '',
							'post_date'     => $a['date'] ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( $a['date'] ) ) ) : '',
							'post_category' => $cat ? array( $cat->term_id ) : array(),
							'post_content'  => '',
						),
						true
					);
					if ( is_wp_error( $post_id ) ) {
						return $post_id;
					}
					$ok      = 0;
					$missing = array();
					foreach ( iterator_to_array( $a['xp']->query( './/img', $a['node'] ) ) as $img ) {
						$src = $img->getAttribute( 'data-src' ) ?: $img->getAttribute( 'src' );
						$got = $src ? lp_core_archief_image( $src, $a['ts'], $post_id ) : null;
						if ( $got ) {
							$img->setAttribute( 'src', $got[1] );
							$img->setAttribute( 'class', 'wp-image-' . $got[0] );
							++$ok;
						} else {
							$missing[] = lp_core_archief_original_url( (string) $src );
							$img->parentNode->removeChild( $img );
						}
						foreach ( array( 'srcset', 'sizes', 'data-src', 'data-srcset', 'loading', 'decoding' ) as $att ) {
							$img->removeAttribute( $att );
						}
					}
					foreach ( iterator_to_array( $a['xp']->query( './/a[@href]', $a['node'] ) ) as $link ) {
						$href = lp_core_archief_original_url( $link->getAttribute( 'href' ) );
						$link->setAttribute( 'href', preg_replace( '#^https://stemlp\.nl/#', '/', $href ) );
						$link->removeAttribute( 'class' );
					}
					$content = trim( wp_kses_post( lp_core_archief_inner_html( $a['node'] ) ) );
					$content = preg_replace( '#<p>(\s|&nbsp;|<br\s*/?>)*</p>#', '', $content );

					$featured = '';
					if ( $a['banner'] ) {
						$got = lp_core_archief_image( $a['banner'], $a['ts'], $post_id );
						if ( $got ) {
							set_post_thumbnail( $post_id, $got[0] );
							$featured = $got[1];
						}
					}
					wp_update_post( array( 'ID' => $post_id, 'post_content' => $content ) );
					update_post_meta( $post_id, 'lp_archief_bron', $a['source'] );
					return array(
						'id'       => $post_id,
						'title'    => $a['title'],
						'date'     => $a['date'],
						'images'   => $ok,
						'missing'  => $missing,
						'featured' => $featured,
					);
				},
			)
		);

		register_rest_route(
			'lp-core/v1',
			'/archief/doorverwijzing',
			array(
				'methods'             => 'POST',
				'permission_callback' => $perm,
				'callback'            => static function ( WP_REST_Request $r ) {
					$slug   = sanitize_title( (string) $r['slug'] );
					$target = esc_url_raw( (string) $r['target'] );
					if ( ! $target ) {
						return new WP_Error( 'lp_archief', 'Geen doel-URL.' );
					}
					if ( lp_core_archief_exists( $slug ) ) {
						return array( 'skip' => 'Bestaat al: ' . $slug );
					}
					$a = lp_core_archief_fetch( $slug, (string) $r['ts'] );
					if ( is_wp_error( $a ) ) {
						return $a;
					}
					$cat     = get_term_by( 'name', 'Nieuws van de Libertaire Partij', 'category' );
					$post_id = wp_insert_post(
						array(
							'post_type'     => 'post',
							'post_status'   => 'publish',
							'post_title'    => $a['title'],
							'post_name'     => $slug,
							'post_date_gmt' => $a['date'] ? gmdate( 'Y-m-d H:i:s', strtotime( $a['date'] ) ) : '',
							'post_date'     => $a['date'] ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( $a['date'] ) ) ) : '',
							'post_category' => $cat ? array( $cat->term_id ) : array(),
							'post_content'  => '',
							'post_excerpt'  => 'Dit artikel staat op Libertair Perspectief.',
						),
						true
					);
					if ( is_wp_error( $post_id ) ) {
						return $post_id;
					}
					update_post_meta( $post_id, 'lp_extern_url', $target );
					update_post_meta( $post_id, 'lp_archief_bron', $a['source'] );
					return array( 'id' => $post_id, 'title' => $a['title'], 'date' => $a['date'] );
				},
			)
		);

		register_rest_route(
			'lp-core/v1',
			'/archief/export',
			array(
				'methods'             => 'POST',
				'permission_callback' => $perm,
				'callback'            => static function ( WP_REST_Request $r ) {
					$job = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $r['job'] ) );
					if ( strlen( $job ) < 12 ) {
						return new WP_Error( 'lp_archief', 'Ongeldige job.' );
					}
					$a = lp_core_archief_fetch( (string) $r['slug'], (string) $r['ts'] );
					if ( is_wp_error( $a ) ) {
						return $a;
					}
					$up   = wp_upload_dir();
					$day  = $a['date'] ? gmdate( 'Y-m-d', strtotime( $a['date'] ) ) : 'onbekend';
					$dir  = $up['basedir'] . '/lp-archief-export-' . $job . '/' . $day . '-' . $a['slug'];
					wp_mkdir_p( $dir );
					$n       = 0;
					$missing = array();
					$fetch   = static function ( string $u ) use ( $a ) {
						foreach ( array_unique( array( preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $u ), $u ) ) as $try ) {
							$res = wp_remote_get( 'https://web.archive.org/web/' . $a['ts'] . 'im_/' . $try, array( 'timeout' => 60 ) );
							if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) && str_starts_with( (string) wp_remote_retrieve_header( $res, 'content-type' ), 'image/' ) ) {
								return array( wp_remote_retrieve_body( $res ), $try );
							}
						}
						return null;
					};
					foreach ( iterator_to_array( $a['xp']->query( './/img', $a['node'] ) ) as $img ) {
						$src = lp_core_archief_original_url( (string) ( $img->getAttribute( 'data-src' ) ?: $img->getAttribute( 'src' ) ) );
						$got = preg_match( '#^https?://#', $src ) ? $fetch( $src ) : null;
						if ( $got ) {
							$ext  = strtolower( pathinfo( wp_parse_url( $got[1], PHP_URL_PATH ), PATHINFO_EXTENSION ) ) ?: 'jpg';
							$name = 'afbeelding-' . ( ++$n ) . '.' . $ext;
							file_put_contents( $dir . '/' . $name, $got[0] );
							$img->setAttribute( 'src', $name );
						} else {
							$missing[] = $src;
						}
						foreach ( array( 'srcset', 'sizes', 'data-src', 'data-srcset', 'loading', 'decoding', 'class', 'width', 'height' ) as $att ) {
							$img->removeAttribute( $att );
						}
					}
					foreach ( iterator_to_array( $a['xp']->query( './/a[@href]', $a['node'] ) ) as $link ) {
						$link->setAttribute( 'href', lp_core_archief_original_url( $link->getAttribute( 'href' ) ) );
						$link->removeAttribute( 'class' );
					}
					$banner = '';
					if ( $a['banner'] ) {
						$got = $fetch( lp_core_archief_original_url( $a['banner'] ) );
						if ( $got ) {
							$ext = strtolower( pathinfo( wp_parse_url( $got[1], PHP_URL_PATH ), PATHINFO_EXTENSION ) ) ?: 'jpg';
							file_put_contents( $dir . '/kopafbeelding.' . $ext, $got[0] );
							$banner = 'kopafbeelding.' . $ext;
						}
					}
					$body = trim( wp_kses_post( lp_core_archief_inner_html( $a['node'] ) ) );
					$body = preg_replace( '#<p>(\s|&nbsp;|<br\s*/?>)*</p>#', '', $body );
					$doc  = '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><title>' . esc_html( $a['title'] ) . '</title>'
						. '<style>body{font-family:Georgia,serif;max-width:720px;margin:40px auto;padding:0 20px;line-height:1.6;color:#222}img{max-width:100%;height:auto}.meta{color:#666;font-family:Arial,sans-serif;font-size:14px}</style></head><body>'
						. '<h1>' . esc_html( $a['title'] ) . '</h1>'
						. '<p class="meta">Oorspronkelijk gepubliceerd op stemlp.nl' . ( $a['date'] ? ' op ' . esc_html( wp_date( 'j F Y', strtotime( $a['date'] ) ) ) : '' ) . ( $a['author'] ? ' · ' . esc_html( $a['author'] ) : '' )
						. '<br>Bron: <a href="' . esc_url( $a['source'] ) . '">' . esc_html( $a['source'] ) . '</a></p>'
						. ( $banner ? '<p><img src="' . esc_attr( $banner ) . '" alt=""></p>' : '' )
						. $body . '</body></html>';
					file_put_contents( $dir . '/artikel.html', $doc );
					return array( 'title' => $a['title'], 'date' => $day, 'images' => $n, 'missing' => $missing, 'map' => basename( $dir ) );
				},
			)
		);

		register_rest_route(
			'lp-core/v1',
			'/archief/export-zip',
			array(
				'methods'             => 'POST',
				'permission_callback' => $perm,
				'callback'            => static function ( WP_REST_Request $r ) {
					$job = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $r['job'] ) );
					$up  = wp_upload_dir();
					$dir = $up['basedir'] . '/lp-archief-export-' . $job;
					if ( strlen( $job ) < 12 || ! is_dir( $dir ) || ! class_exists( 'ZipArchive' ) ) {
						return new WP_Error( 'lp_archief', 'Exportmap niet gevonden of ZipArchive ontbreekt.' );
					}
					$maps  = glob( $dir . '/*', GLOB_ONLYDIR );
					sort( $maps );
					$index = '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><title>Opinieartikelen stemlp.nl</title><style>body{font-family:Arial,sans-serif;max-width:720px;margin:40px auto;padding:0 20px;line-height:1.6}</style></head><body><h1>Opinieartikelen van stemlp.nl</h1><p>Teruggehaald uit het Internet Archive. Per artikel een map met artikel.html en de afbeeldingen.</p><ul>';
					foreach ( $maps as $m ) {
						$html = (string) file_get_contents( $m . '/artikel.html' );
						preg_match( '#<h1>(.*?)</h1>#s', $html, $t );
						$index .= '<li><a href="' . esc_attr( basename( $m ) ) . '/artikel.html">' . ( $t[1] ?? basename( $m ) ) . '</a> <small>(' . esc_html( substr( basename( $m ), 0, 10 ) ) . ')</small></li>';
					}
					$index .= '</ul></body></html>';
					file_put_contents( $dir . '/index.html', $index );
					$zipfile = $dir . '.zip';
					$zip     = new ZipArchive();
					$zip->open( $zipfile, ZipArchive::CREATE | ZipArchive::OVERWRITE );
					$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
					foreach ( $it as $file ) {
						$zip->addFile( $file->getPathname(), 'opinieartikelen-stemlp/' . substr( $file->getPathname(), strlen( $dir ) + 1 ) );
					}
					$zip->close();
					return array( 'url' => $up['baseurl'] . '/lp-archief-export-' . $job . '.zip', 'artikelen' => count( $maps ), 'bytes' => filesize( $zipfile ) );
				},
			)
		);
		register_rest_route(
			'lp-core/v1',
			'/archief/export-opruimen',
			array(
				'methods'             => 'POST',
				'permission_callback' => $perm,
				'callback'            => static function ( WP_REST_Request $r ) {
					$job = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $r['job'] ) );
					$up  = wp_upload_dir();
					$dir = $up['basedir'] . '/lp-archief-export-' . $job;
					if ( strlen( $job ) < 12 ) {
						return new WP_Error( 'lp_archief', 'Ongeldige job.' );
					}
					$removed = 0;
					if ( is_dir( $dir ) ) {
						$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
						foreach ( $it as $f ) {
							$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
							++$removed;
						}
						rmdir( $dir );
					}
					if ( is_file( $dir . '.zip' ) ) {
						unlink( $dir . '.zip' );
						++$removed;
					}
					return array( 'verwijderd' => $removed );
				},
			)
		);
	}
);
