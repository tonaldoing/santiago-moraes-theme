<?php
/**
 * llms.txt — plain-text summary of the site for AI assistants and answer engines.
 *
 * /llms.txt      → who the artist is, sections, discography and songs with chords.
 * /llms-full.txt → the same plus the plain lyrics of every song with chords.
 *
 * Both are generated from the same content the HTML uses, so they never drift.
 *
 * @package Santiago_Moraes
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'sm_register_llms_routes' );
add_filter( 'query_vars', 'sm_llms_query_vars' );
add_action( 'template_redirect', 'sm_serve_llms_txt' );

/**
 * Rewrite rules for both files.
 */
function sm_register_llms_routes() {
	add_rewrite_rule( '^llms\.txt$', 'index.php?sm_llms=summary', 'top' );
	add_rewrite_rule( '^llms-full\.txt$', 'index.php?sm_llms=full', 'top' );
}

/**
 * Register the query var.
 *
 * @param array $vars Query vars.
 * @return array
 */
function sm_llms_query_vars( $vars ) {
	$vars[] = 'sm_llms';
	return $vars;
}

/**
 * Serve the requested file as UTF-8 text.
 */
function sm_serve_llms_txt() {
	$mode = get_query_var( 'sm_llms' );

	if ( ! in_array( $mode, array( 'summary', 'full' ), true ) ) {
		return;
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'X-Robots-Tag: noindex' );

	echo sm_llms_txt_content( 'full' === $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text, built from sanitized content.
	exit;
}

/**
 * Markdown body of llms.txt.
 *
 * @param bool $with_lyrics Whether to append plain lyrics (llms-full.txt).
 * @return string
 */
function sm_llms_txt_content( $with_lyrics = false ) {
	$artist = sm_seo_artist_name();
	$home   = home_url( '/' );
	$bio    = trim( wp_strip_all_tags( (string) sm_get_option( 'sm_seo_bio', '' ) ) );
	$origin = sm_get_option( 'sm_seo_origin', '' );
	$songs  = sm_count_songs_with_chords();
	$lines  = array();

	$lines[] = '# ' . $artist;
	$lines[] = '';
	$lines[] = '> ' . ( $bio ? $bio : sprintf(
		/* translators: %s: artist name */
		__( 'Sitio oficial de %s: cancionero con letra y acordes de sus canciones, discografía completa y próximos shows.', 'santiago-moraes' ),
		$artist
	) );
	$lines[] = '';
	$lines[] = '- ' . __( 'Sitio', 'santiago-moraes' ) . ': ' . $home;
	$lines[] = '- ' . __( 'Idioma', 'santiago-moraes' ) . ': ' . get_bloginfo( 'language' );
	if ( $origin ) {
		$lines[] = '- ' . __( 'Origen', 'santiago-moraes' ) . ': ' . $origin;
	}
	$same_as = sm_schema_same_as();
	if ( $same_as ) {
		$lines[] = '- ' . __( 'Perfiles oficiales', 'santiago-moraes' ) . ': ' . implode( ', ', $same_as );
	}
	$lines[] = '- ' . __( 'Sitemap', 'santiago-moraes' ) . ': ' . home_url( '/wp-sitemap.xml' );
	if ( ! $with_lyrics ) {
		$lines[] = '- ' . __( 'Versión con letras completas', 'santiago-moraes' ) . ': ' . home_url( '/llms-full.txt' );
	}
	$lines[] = '';

	// Sections.
	$lines[] = '## ' . __( 'Secciones', 'santiago-moraes' );
	$lines[] = '';
	$lines[] = sprintf(
		/* translators: 1: cancionero URL, 2: "N canciones" */
		__( '- [Cancionero](%1$s): letra y acordes de %2$s, con cambio de tono, auto-scroll y versión para imprimir.', 'santiago-moraes' ),
		sm_cancionero_url(),
		/* translators: %d: songs with chords */
		sprintf( _n( '%d canción', '%d canciones', $songs, 'santiago-moraes' ), $songs )
	);
	/* translators: %s: home URL with #discos anchor */
	$lines[] = sprintf( __( '- [Discos](%s): discografía completa con tracklist y links a Spotify, YouTube y Bandcamp.', 'santiago-moraes' ), $home . '#discos' );
	if ( function_exists( 'sm_bandsintown_artist_url' ) ) {
		/* translators: 1: home URL with #shows anchor, 2: Bandsintown URL */
		$lines[] = sprintf( __( '- [Próximos shows](%1$s): fechas actualizadas desde Bandsintown (%2$s).', 'santiago-moraes' ), $home . '#shows', sm_bandsintown_artist_url() );
	}
	/* translators: %s: contact URL */
	$lines[] = sprintf( __( '- [Contacto](%s): formulario para fechas, prensa y consultas.', 'santiago-moraes' ), sm_contact_url() );
	$lines[] = '';

	// Discography.
	$albums = get_terms( array( 'taxonomy' => 'album', 'hide_empty' => false ) );
	if ( ! is_wp_error( $albums ) && $albums ) {
		$lines[] = '## ' . __( 'Discos', 'santiago-moraes' );
		$lines[] = '';
		foreach ( sm_sort_albums( $albums ) as $term ) {
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$facts = sm_album_facts( $term );
			$label = $term->name . ( $facts['year'] ? ' (' . $facts['year'] . ')' : '' );
			$bits  = array();
			if ( $facts['is_single'] ) {
				$bits[] = __( 'single', 'santiago-moraes' );
			} elseif ( $facts['is_demo'] ) {
				$bits[] = __( 'demos y descartes', 'santiago-moraes' );
			}
			/* translators: %d: track count */
			$bits[] = sprintf( _n( '%d tema', '%d temas', $facts['tracks'], 'santiago-moraes' ), $facts['tracks'] );
			if ( $facts['chords'] ) {
				/* translators: %d: songs with chords */
				$bits[] = sprintf( __( '%d con letra y acordes', 'santiago-moraes' ), $facts['chords'] );
			}
			$line = sprintf( '- [%s](%s): %s.', $label, $link, implode( ', ', $bits ) );
			if ( $facts['description'] ) {
				$line .= ' ' . $facts['description'];
			}
			$lines[] = $line;
		}
		$lines[] = '';
	}

	// Songs with chords.
	$ids = sm_get_song_ids_with_chords();
	if ( $ids ) {
		$posts = get_posts(
			array(
				'post_type'      => 'cancion',
				'post__in'       => $ids,
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$lines[] = '## ' . __( 'Canciones con letra y acordes', 'santiago-moraes' );
		$lines[] = '';
		foreach ( $posts as $post ) {
			$album = sm_song_album( $post->ID );
			$year  = sm_song_year( $post->ID );
			$key   = get_post_meta( $post->ID, '_cancion_original_key', true );
			$capo  = (int) get_post_meta( $post->ID, '_cancion_capo', true );
			$meta  = array();
			if ( $album ) {
				$meta[] = __( 'disco', 'santiago-moraes' ) . ' ' . $album->name . ( $year ? ' (' . $year . ')' : '' );
			}
			if ( $key ) {
				$meta[] = __( 'tonalidad', 'santiago-moraes' ) . ' ' . $key;
			}
			if ( $capo > 0 ) {
				$meta[] = __( 'capo', 'santiago-moraes' ) . ' ' . $capo;
			}
			$lines[] = sprintf( '- [%s](%s)%s', get_the_title( $post ), get_permalink( $post ), $meta ? ' — ' . implode( ', ', $meta ) : '' );
		}
		$lines[] = '';

		if ( $with_lyrics ) {
			$lines[] = '## ' . __( 'Letras', 'santiago-moraes' );
			$lines[] = '';
			foreach ( $posts as $post ) {
				$lyrics = sm_plain_lyrics( get_post_meta( $post->ID, '_cancion_lyrics', true ) );
				if ( ! $lyrics ) {
					continue;
				}
				$album   = sm_song_album( $post->ID );
				$lines[] = '### ' . get_the_title( $post ) . ( $album ? ' (' . $album->name . ')' : '' );
				$lines[] = '';
				$lines[] = get_permalink( $post );
				$lines[] = '';
				$lines[] = $lyrics;
				$lines[] = '';
			}
		}
	}

	// Upcoming shows.
	if ( function_exists( 'sm_bandsintown_get_events' ) ) {
		$events = sm_bandsintown_get_events();
		if ( $events ) {
			$lines[] = '## ' . __( 'Próximos shows', 'santiago-moraes' );
			$lines[] = '';
			foreach ( $events as $event ) {
				$venue = $event['venue'] ?: ( $event['title'] ?: $event['city'] );
				$where = array_filter( array( $venue, $event['city'] ) );
				$lines[] = sprintf( '- %s — %s%s', gmdate( 'Y-m-d', (int) $event['ts'] ), implode( ', ', array_unique( $where ) ), $event['url'] ? ' (' . $event['url'] . ')' : '' );
			}
			$lines[] = '';
		}
	}

	return implode( "\n", $lines );
}
