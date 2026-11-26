<?php
/**
 * SEO — document titles, meta description, canonical, robots, Open Graph,
 * Twitter Cards, robots.txt and XML sitemap hygiene.
 *
 * Everything here derives from content the client already loads (song meta,
 * album term meta, Theme Options > SEO); nothing needs a plugin.
 *
 * @package Santiago_Moraes
 */

defined( 'ABSPATH' ) || exit;

// Core prints its own canonical on singular pages; the theme prints one for every context.
remove_action( 'wp_head', 'rel_canonical' );
remove_action( 'template_redirect', 'wp_shortlink_header', 11 );

// =====================================================================
// Context helpers.
// =====================================================================

/**
 * Artist display name used across titles, descriptions and schema.
 *
 * @return string
 */
function sm_seo_artist_name() {
	return sm_get_option( 'sm_logo_text', 'Santiago Moraes' );
}

/**
 * Whether a song has lyrics/chords loaded. Songs without them are thin
 * (title + streaming links) and are kept out of the index and the sitemap.
 *
 * @param int $post_id Song ID.
 * @return bool
 */
function sm_song_has_lyrics( $post_id ) {
	return '' !== trim( (string) get_post_meta( $post_id, '_cancion_lyrics', true ) );
}

/**
 * First album term of a song, or null.
 *
 * @param int $post_id Song ID.
 * @return WP_Term|null
 */
function sm_song_album( $post_id ) {
	$terms = get_the_terms( $post_id, 'album' );
	return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
}

/**
 * Release year of a song: its own meta, else the album's.
 *
 * @param int $post_id Song ID.
 * @return string
 */
function sm_song_year( $post_id ) {
	$year = (string) get_post_meta( $post_id, '_cancion_year', true );
	if ( '' === $year || '0' === $year ) {
		$album = sm_song_album( $post_id );
		$year  = $album ? (string) get_term_meta( $album->term_id, '_album_year', true ) : '';
	}
	return ( '' !== $year && '0' !== $year ) ? $year : '';
}

/**
 * Whether another published song shares this song's title (studio vs demo
 * versions). Used to disambiguate titles with the album name.
 *
 * @param WP_Post $post Song.
 * @return bool
 */
function sm_song_title_is_shared( $post ) {
	global $wpdb;

	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cancion' AND post_status = 'publish' AND post_title = %s AND ID <> %d",
			$post->post_title,
			$post->ID
		)
	);

	return (int) $count > 0;
}

/**
 * Lyrics as plain text: chord brackets and section labels removed, line
 * breaks kept. Used for schema and the lyric excerpt in descriptions.
 *
 * @param string $raw Raw lyrics in bracket notation.
 * @return string
 */
function sm_plain_lyrics( $raw ) {
	$raw   = str_replace( array( "\r\n", "\r" ), "\n", (string) $raw );
	$lines = array();

	foreach ( explode( "\n", $raw ) as $line ) {
		if ( false !== sm_detect_section_header( $line ) || sm_is_chords_only_line( $line ) ) {
			continue;
		}
		$text = preg_replace( '/\[[^\]]*\]/', '', $line );
		$text = preg_replace( '/[ \t]{2,}/', ' ', trim( $text ) );
		if ( '' !== $text ) {
			$lines[] = $text;
		}
	}

	return implode( "\n", $lines );
}

/**
 * Album facts shared by title, description and schema builders.
 *
 * @param WP_Term $term Album.
 * @return array{year:string,tracks:int,chords:int,is_demo:bool,is_single:bool,description:string}
 */
function sm_album_facts( $term ) {
	return array(
		'year'        => (string) get_term_meta( $term->term_id, '_album_year', true ),
		'tracks'      => (int) $term->count,
		'chords'      => (int) ( sm_get_albums_with_chords()[ $term->term_id ] ?? 0 ),
		'is_demo'     => (bool) get_term_meta( $term->term_id, '_album_is_demo', true ),
		'is_single'   => (bool) preg_match( '/(^|-)single($|-)/', $term->slug ),
		'description' => trim( wp_strip_all_tags( (string) get_term_meta( $term->term_id, '_album_description', true ) ) ),
	);
}

/**
 * Page slugs that only exist to 301 somewhere else (see inc/redirects.php).
 *
 * @return string[]
 */
function sm_redirected_page_slugs() {
	return array( 'shows', 'musica', 'acordes' );
}

/**
 * Clamp a description to roughly one SERP snippet, cutting on a word.
 *
 * @param string $text Description.
 * @param int    $max  Max characters.
 * @return string
 */
function sm_trim_description( $text, $max = 160 ) {
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );

	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}

	$cut = mb_substr( $text, 0, $max - 1 );
	$pos = mb_strrpos( $cut, ' ' );

	return rtrim( $pos ? mb_substr( $cut, 0, $pos ) : $cut, ' ,;:.' ) . '…';
}

// =====================================================================
// <title>
// =====================================================================

add_filter( 'document_title_parts', 'sm_document_title_parts' );

/**
 * Context-aware titles. The site name is appended by core unless unset here.
 *
 * @param array $parts Title parts (title, page, tagline, site).
 * @return array
 */
function sm_document_title_parts( $parts ) {
	$artist = sm_seo_artist_name();

	if ( is_front_page() ) {
		$custom = sm_get_option( 'sm_seo_home_title', '' );
		/* translators: %s: artist name */
		$parts['title'] = $custom ? $custom : sprintf( __( '%s – Letras y acordes, discos y shows', 'santiago-moraes' ), $artist );
		unset( $parts['tagline'], $parts['site'] );
		return $parts;
	}

	if ( is_singular( 'cancion' ) ) {
		$post  = get_queried_object();
		$album = sm_song_album( $post->ID );
		$name  = get_the_title( $post );

		if ( $album && sm_song_title_is_shared( $post ) ) {
			$name .= ' (' . $album->name . ')';
		}

		$parts['title'] = sm_song_has_lyrics( $post->ID )
			/* translators: 1: song title, 2: artist name */
			? sprintf( __( '%1$s – Letra y acordes de %2$s', 'santiago-moraes' ), $name, $artist )
			/* translators: 1: song title, 2: artist name */
			: sprintf( __( '%1$s – Canción de %2$s', 'santiago-moraes' ), $name, $artist );
		unset( $parts['site'] );
		return $parts;
	}

	if ( is_tax( 'album' ) ) {
		$term  = get_queried_object();
		$facts = sm_album_facts( $term );
		$name  = $term->name . ( $facts['year'] ? ' (' . $facts['year'] . ')' : '' );

		if ( $facts['is_single'] ) {
			/* translators: 1: single name, 2: artist name */
			$parts['title'] = sprintf( __( '%1$s – Single de %2$s', 'santiago-moraes' ), $name, $artist );
		} elseif ( $facts['is_demo'] ) {
			/* translators: 1: album name, 2: artist name */
			$parts['title'] = sprintf( __( '%1$s – Demos y descartes de %2$s', 'santiago-moraes' ), $name, $artist );
		} else {
			/* translators: 1: album name, 2: artist name */
			$parts['title'] = sprintf( __( '%1$s – Disco de %2$s', 'santiago-moraes' ), $name, $artist );
		}
		unset( $parts['site'] );
		return $parts;
	}

	if ( is_page_template( 'templates/template-acordes.php' ) ) {
		/* translators: %s: artist name */
		$parts['title'] = sprintf( __( 'Cancionero – Letras y acordes de %s', 'santiago-moraes' ), $artist );
		unset( $parts['site'] );
		return $parts;
	}

	if ( is_page_template( 'templates/template-contact.php' ) ) {
		/* translators: %s: artist name */
		$parts['title'] = sprintf( __( 'Contacto – %s', 'santiago-moraes' ), $artist );
		unset( $parts['site'] );
		return $parts;
	}

	return $parts;
}

// =====================================================================
// Meta description.
// =====================================================================

/**
 * Build a meta description based on context.
 *
 * @return string
 */
function sm_get_meta_description() {
	static $cache = null;

	if ( null === $cache ) {
		$cache = sm_build_meta_description();
	}

	return $cache;
}

/**
 * Uncached description builder (one context per request, so the cache above is safe).
 *
 * @return string
 */
function sm_build_meta_description() {
	$artist = sm_seo_artist_name();

	if ( is_front_page() ) {
		$custom = sm_get_option( 'sm_seo_home_description', '' );
		if ( $custom ) {
			return sm_trim_description( $custom );
		}

		$songs  = sm_count_songs_with_chords();
		$albums = wp_count_terms( array( 'taxonomy' => 'album', 'hide_empty' => false ) );
		$albums = is_wp_error( $albums ) ? 0 : (int) $albums;

		return sm_trim_description(
			sprintf(
				/* translators: 1: artist name, 2: "N canciones", 3: "N discos" */
				__( 'Sitio oficial de %1$s. Cancionero con letra y acordes de %2$s, %3$s para escuchar, próximos shows y contacto.', 'santiago-moraes' ),
				$artist,
				/* translators: %d: songs with chords */
				sprintf( _n( '%d canción', '%d canciones', $songs, 'santiago-moraes' ), $songs ),
				/* translators: %d: albums */
				sprintf( _n( '%d disco', '%d discos', $albums, 'santiago-moraes' ), $albums )
			)
		);
	}

	if ( is_singular( 'cancion' ) ) {
		$post = get_queried_object();

		if ( has_excerpt( $post ) ) {
			return sm_trim_description( get_the_excerpt( $post ) );
		}

		$album = sm_song_album( $post->ID );
		$year  = sm_song_year( $post->ID );
		$key   = get_post_meta( $post->ID, '_cancion_original_key', true );
		$capo  = (int) get_post_meta( $post->ID, '_cancion_capo', true );
		$title = get_the_title( $post );

		$from = '';
		if ( $album ) {
			/* translators: 1: album name, 2: year in parentheses */
			$from = sprintf( __( ' del disco %1$s%2$s', 'santiago-moraes' ), $album->name, $year ? ' (' . $year . ')' : '' );
		}

		if ( ! sm_song_has_lyrics( $post->ID ) ) {
			/* translators: 1: song title, 2: artist name, 3: " del disco X (year)" or empty */
			return sm_trim_description( sprintf( __( '«%1$s», canción de %2$s%3$s. Escuchala en Spotify, YouTube y Bandcamp.', 'santiago-moraes' ), $title, $artist, $from ) );
		}

		$playing = array();
		if ( $key ) {
			/* translators: %s: musical key */
			$playing[] = sprintf( __( 'tonalidad %s', 'santiago-moraes' ), $key );
		}
		if ( $capo > 0 ) {
			/* translators: %d: capo fret */
			$playing[] = sprintf( __( 'capo en traste %d', 'santiago-moraes' ), $capo );
		}
		$playing = $playing ? ' ' . ucfirst( implode( ', ', $playing ) ) . '.' : '';

		return sm_trim_description(
			sprintf(
				/* translators: 1: song title, 2: artist name, 3: " del disco X (year)" or empty, 4: " Tonalidad X, capo N." or empty */
				__( 'Letra y acordes de «%1$s» de %2$s%3$s.%4$s Transportá el tono, usá auto-scroll e imprimí la canción.', 'santiago-moraes' ),
				$title,
				$artist,
				$from,
				$playing
			)
		);
	}

	if ( is_tax( 'album' ) ) {
		$term  = get_queried_object();
		$facts = sm_album_facts( $term );

		if ( $facts['description'] ) {
			return sm_trim_description( $facts['description'] );
		}

		$chords = $facts['chords']
			/* translators: %d: songs with chords */
			? sprintf( _n( ', %d con letra y acordes', ', %d con letra y acordes', $facts['chords'], 'santiago-moraes' ), $facts['chords'] )
			: '';

		return sm_trim_description(
			sprintf(
				/* translators: 1: album name, 2: year in parentheses, 3: artist, 4: track count, 5: ", N con letra y acordes" or empty */
				_n( '«%1$s»%2$s, disco de %3$s: %4$d tema%5$s. Escuchalo en Spotify, YouTube y Bandcamp.', '«%1$s»%2$s, disco de %3$s: %4$d temas%5$s. Escuchalo en Spotify, YouTube y Bandcamp.', $facts['tracks'], 'santiago-moraes' ),
				$term->name,
				$facts['year'] ? ' (' . $facts['year'] . ')' : '',
				$artist,
				$facts['tracks'],
				$chords
			)
		);
	}

	if ( is_page_template( 'templates/template-acordes.php' ) ) {
		$songs  = sm_count_songs_with_chords();
		$albums = count( sm_get_albums_with_chords() );
		$scope  = sprintf( _n( '%d canción', '%d canciones', $songs, 'santiago-moraes' ), $songs );
		if ( $albums ) {
			/* translators: %d: albums with chords */
			$scope .= ' ' . sprintf( _n( 'de %d disco', 'de %d discos', $albums, 'santiago-moraes' ), $albums );
		}
		return sm_trim_description(
			sprintf(
				/* translators: 1: artist name, 2: "N canciones de M discos" */
				__( 'Cancionero de %1$s: letra y acordes de %2$s, con cambio de tono, auto-scroll y versión para imprimir.', 'santiago-moraes' ),
				$artist,
				$scope
			)
		);
	}

	if ( is_page_template( 'templates/template-contact.php' ) ) {
		$post = get_queried_object();
		if ( $post && trim( wp_strip_all_tags( $post->post_content ) ) ) {
			return sm_trim_description( $post->post_content );
		}
		/* translators: %s: artist name */
		return sm_trim_description( sprintf( __( 'Contacto de %s para fechas, prensa y consultas. Escribinos por el formulario o por redes.', 'santiago-moraes' ), $artist ) );
	}

	if ( is_singular() ) {
		$post = get_queried_object();
		if ( has_excerpt( $post ) ) {
			return sm_trim_description( get_the_excerpt( $post ) );
		}
		$content = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		return $content ? sm_trim_description( $content ) : '';
	}

	if ( is_search() ) {
		/* translators: %s: search query */
		return sprintf( __( 'Resultados de búsqueda para "%s"', 'santiago-moraes' ), get_search_query() );
	}

	if ( is_archive() ) {
		return sm_trim_description( wp_strip_all_tags( get_the_archive_title() ) . ' — ' . $artist );
	}

	return '';
}

// =====================================================================
// Canonical.
// =====================================================================

/**
 * Canonical URL for the current page (paged archives keep their page number).
 *
 * @return string
 */
function sm_get_canonical_url() {
	if ( is_front_page() ) {
		return home_url( '/' );
	}
	if ( is_singular() ) {
		return get_permalink();
	}

	$base = '';
	if ( is_tax() || is_category() || is_tag() ) {
		$link = get_term_link( get_queried_object() );
		$base = is_wp_error( $link ) ? '' : $link;
	} elseif ( is_post_type_archive() ) {
		$base = get_post_type_archive_link( get_queried_object()->name );
	} elseif ( is_home() ) {
		$base = get_permalink( get_option( 'page_for_posts' ) ) ?: home_url( '/' );
	}

	if ( $base && is_paged() ) {
		$base = trailingslashit( $base ) . user_trailingslashit( 'page/' . get_query_var( 'paged' ), 'paged' );
	}

	return $base;
}

// =====================================================================
// Robots (through core's wp_robots so there is a single meta tag).
// =====================================================================

add_filter( 'wp_robots', 'sm_wp_robots' );

/**
 * Keep thin or duplicate contexts out of the index while still following links.
 *
 * @param array $robots Directives.
 * @return array
 */
function sm_wp_robots( $robots ) {
	$noindex = is_search()
		|| is_404()
		|| is_date()
		|| is_attachment()
		|| is_tax( 'genero' )
		|| ( is_singular( 'cancion' ) && ! sm_song_has_lyrics( get_queried_object_id() ) )
		|| ( is_page() && in_array( get_post_field( 'post_name', get_queried_object_id() ), sm_redirected_page_slugs(), true ) );

	if ( $noindex ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['max-image-preview'] );
	}

	return $robots;
}

// =====================================================================
// Open Graph / Twitter helpers.
// =====================================================================

/**
 * Open Graph type.
 *
 * @return string
 */
function sm_get_og_type() {
	if ( is_singular( 'cancion' ) ) {
		return 'music.song';
	}
	if ( is_tax( 'album' ) ) {
		return 'music.album';
	}
	if ( is_singular( 'post' ) ) {
		return 'article';
	}
	return 'website';
}

/**
 * Locale in Open Graph form (es_AR). Bare "es" falls back to es_ES.
 *
 * @return string
 */
function sm_get_og_locale() {
	$locale = str_replace( '-', '_', get_locale() );
	return false === strpos( $locale, '_' ) ? 'es_ES' : $locale;
}

/**
 * Image for sharing: attachment ID when it comes from the media library so
 * width/height/alt can be sent too, URL otherwise.
 *
 * @return array{url:string,id:int}
 */
function sm_get_og_image_data() {
	$id = 0;

	if ( is_singular() && has_post_thumbnail() ) {
		$id = (int) get_post_thumbnail_id();
	} elseif ( is_tax( 'album' ) ) {
		$id = (int) get_term_meta( get_queried_object_id(), '_album_cover_id', true );
	} elseif ( is_singular( 'cancion' ) ) {
		$album = sm_song_album( get_queried_object_id() );
		$id    = $album ? (int) get_term_meta( $album->term_id, '_album_cover_id', true ) : 0;
	}

	if ( $id ) {
		$src = wp_get_attachment_image_src( $id, 'large' );
		if ( $src ) {
			return array( 'url' => $src[0], 'id' => $id, 'width' => (int) $src[1], 'height' => (int) $src[2] );
		}
	}

	$hero = sm_get_option( 'sm_hero_image', '' );
	if ( $hero ) {
		return array( 'url' => $hero, 'id' => 0 );
	}

	$icon = get_site_icon_url( 512 );
	if ( $icon ) {
		return array( 'url' => $icon, 'id' => 0 );
	}

	return array( 'url' => SM_THEME_URI . '/assets/images/og-default.png', 'id' => 0, 'width' => 1200, 'height' => 630 );
}

/**
 * Backwards-compatible accessor: sharing image URL.
 *
 * @return string
 */
function sm_get_og_image() {
	return sm_get_og_image_data()['url'];
}

/**
 * Twitter/X handle derived from the profile URL in Theme Options.
 *
 * @return string "@handle" or empty.
 */
function sm_get_twitter_handle() {
	$url = sm_get_option( 'sm_social_twitter', '' );
	if ( $url && preg_match( '#(?:twitter|x)\.com/@?([A-Za-z0-9_]{1,15})#', $url, $m ) ) {
		return '@' . $m[1];
	}
	return '';
}

// =====================================================================
// <head> output.
// =====================================================================

add_action( 'wp_head', 'sm_seo_meta_tags', 2 );

/**
 * Output SEO meta tags in <head>.
 */
function sm_seo_meta_tags() {
	// Skip if a popular SEO plugin is active.
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'FLAVOR_SEO_VERSION' ) ) {
		return;
	}

	$site_name   = get_bloginfo( 'name' );
	$description = sm_get_meta_description();
	$canonical   = sm_get_canonical_url();
	$image       = sm_get_og_image_data();
	$title       = wp_get_document_title();
	$tags        = array();

	if ( $description ) {
		$tags[] = '<meta name="description" content="' . esc_attr( $description ) . '">';
	}
	if ( $canonical ) {
		$tags[] = '<link rel="canonical" href="' . esc_url( $canonical ) . '">';
	}

	$tags[] = '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '">';
	$tags[] = '<meta property="og:locale" content="' . esc_attr( sm_get_og_locale() ) . '">';
	$tags[] = '<meta property="og:type" content="' . esc_attr( sm_get_og_type() ) . '">';
	$tags[] = '<meta property="og:title" content="' . esc_attr( $title ) . '">';

	if ( $canonical ) {
		$tags[] = '<meta property="og:url" content="' . esc_url( $canonical ) . '">';
	}
	if ( $description ) {
		$tags[] = '<meta property="og:description" content="' . esc_attr( $description ) . '">';
	}
	if ( $image['url'] ) {
		$tags[] = '<meta property="og:image" content="' . esc_url( $image['url'] ) . '">';
		if ( ! empty( $image['width'] ) && ! empty( $image['height'] ) ) {
			$tags[] = '<meta property="og:image:width" content="' . (int) $image['width'] . '">';
			$tags[] = '<meta property="og:image:height" content="' . (int) $image['height'] . '">';
		}
		$alt = $image['id'] ? get_post_meta( $image['id'], '_wp_attachment_image_alt', true ) : '';
		$tags[] = '<meta property="og:image:alt" content="' . esc_attr( $alt ? $alt : $title ) . '">';
	}

	// Music-specific Open Graph properties.
	if ( is_singular( 'cancion' ) ) {
		$album = sm_song_album( get_queried_object_id() );
		if ( $album && ! is_wp_error( get_term_link( $album ) ) ) {
			$tags[] = '<meta property="music:album" content="' . esc_url( get_term_link( $album ) ) . '">';
		}
		$tags[] = '<meta property="music:musician" content="' . esc_url( home_url( '/' ) ) . '">';
		$year   = sm_song_year( get_queried_object_id() );
		if ( $year ) {
			$tags[] = '<meta property="music:release_date" content="' . esc_attr( $year ) . '">';
		}
	} elseif ( is_tax( 'album' ) ) {
		$facts  = sm_album_facts( get_queried_object() );
		$tags[] = '<meta property="music:musician" content="' . esc_url( home_url( '/' ) ) . '">';
		if ( $facts['year'] ) {
			$tags[] = '<meta property="music:release_date" content="' . esc_attr( $facts['year'] ) . '">';
		}
	} elseif ( is_singular( 'post' ) ) {
		$tags[] = '<meta property="article:published_time" content="' . esc_attr( get_the_date( 'c' ) ) . '">';
		$tags[] = '<meta property="article:modified_time" content="' . esc_attr( get_the_modified_date( 'c' ) ) . '">';
	}

	// Twitter Card.
	$tags[] = '<meta name="twitter:card" content="summary_large_image">';
	$tags[] = '<meta name="twitter:title" content="' . esc_attr( $title ) . '">';
	if ( $description ) {
		$tags[] = '<meta name="twitter:description" content="' . esc_attr( $description ) . '">';
	}
	if ( $image['url'] ) {
		$tags[] = '<meta name="twitter:image" content="' . esc_url( $image['url'] ) . '">';
	}
	$handle = sm_get_twitter_handle();
	if ( $handle ) {
		$tags[] = '<meta name="twitter:site" content="' . esc_attr( $handle ) . '">';
		$tags[] = '<meta name="twitter:creator" content="' . esc_attr( $handle ) . '">';
	}

	echo implode( "\n", $tags ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
}

// =====================================================================
// robots.txt
// =====================================================================

add_filter( 'robots_txt', 'sm_robots_txt', 10, 2 );

/**
 * Keep internal search out of crawl budget and point crawlers to llms.txt.
 * Core already appends the Sitemap: line.
 *
 * @param string $output robots.txt body.
 * @param bool   $public Whether the site is public.
 * @return string
 */
function sm_robots_txt( $output, $public ) {
	if ( ! $public ) {
		return $output;
	}

	$output .= "Disallow: /*?s=\n";
	$output .= "Disallow: /*&s=\n";
	$output .= "Disallow: /search/\n";
	$output .= "\n# Resumen del sitio para asistentes de IA\n";
	$output .= '# ' . home_url( '/llms.txt' ) . "\n";

	return $output;
}

// =====================================================================
// XML sitemaps.
// =====================================================================

/**
 * Only indexable URLs go in the sitemap: songs with lyrics, pages that do
 * not redirect. Noindexed contexts (genero archives) drop out as well.
 */
add_filter( 'wp_sitemaps_posts_query_args', 'sm_sitemap_posts_query_args', 10, 2 );
add_filter( 'wp_sitemaps_taxonomies', 'sm_sitemap_taxonomies' );
add_filter( 'wp_sitemaps_add_provider', 'sm_sitemap_remove_users_provider', 10, 2 );

/**
 * Filter the posts sitemap query per post type.
 *
 * @param array  $args      WP_Query args.
 * @param string $post_type Post type.
 * @return array
 */
function sm_sitemap_posts_query_args( $args, $post_type ) {
	if ( 'cancion' === $post_type ) {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'key'     => '_cancion_lyrics',
				'value'   => '',
				'compare' => '!=',
			),
		);
	}

	if ( 'page' === $post_type ) {
		$redirected = get_posts(
			array(
				'post_type'      => 'page',
				'post_name__in'  => sm_redirected_page_slugs(),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		if ( $redirected ) {
			$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), $redirected );
		}
	}

	return $args;
}

/**
 * Drop the genero taxonomy (noindexed) from the sitemap index.
 *
 * @param array $taxonomies Taxonomy objects keyed by name.
 * @return array
 */
function sm_sitemap_taxonomies( $taxonomies ) {
	unset( $taxonomies['genero'] );
	return $taxonomies;
}

/**
 * Drop the users sitemap: author archives are redirected (see inc/security.php)
 * and listing them would only expose WordPress usernames.
 *
 * @param WP_Sitemaps_Provider $provider Provider instance.
 * @param string               $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function sm_sitemap_remove_users_provider( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}

/**
 * Whether the current main query is a valid core sitemap (or stylesheet) request.
 * Unknown sitemap names or subtypes keep the normal 404 flow.
 *
 * @return bool
 */
function sm_is_sitemap_request() {
	if ( get_query_var( 'sitemap-stylesheet' ) ) {
		return true;
	}

	$name = get_query_var( 'sitemap' );

	if ( ! $name ) {
		return false;
	}

	if ( 'index' === $name ) {
		return true;
	}

	$provider = wp_sitemaps_get_server()->registry->get_provider( $name );

	if ( ! $provider ) {
		return false;
	}

	$subtype = get_query_var( 'sitemap-subtype' );

	return ! $subtype || array_key_exists( $subtype, $provider->get_object_subtypes() );
}

/**
 * Short-circuit WP::handle_404() for sitemap requests. The sitemap renderer
 * does its own 404 handling for unknown sitemaps, so a 404 here is always wrong.
 *
 * @param bool $preempt Whether to skip default 404 handling.
 * @return bool
 */
function sm_sitemap_pre_handle_404( $preempt ) {
	return sm_is_sitemap_request() ? true : $preempt;
}
add_filter( 'pre_handle_404', 'sm_sitemap_pre_handle_404' );

/**
 * Force a 200 right before the core renderer runs (template_redirect, priority 10)
 * in case a plugin already flagged the request as 404.
 */
function sm_sitemap_force_200() {
	global $wp_query;

	if ( ! sm_is_sitemap_request() || ! wp_sitemaps_get_server()->sitemaps_enabled() ) {
		return;
	}

	$wp_query->is_404 = false;
	status_header( 200 );
}
add_action( 'template_redirect', 'sm_sitemap_force_200', 9 );
