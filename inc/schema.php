<?php
/**
 * Schema.org JSON-LD — one @graph per page.
 *
 * Every page carries the artist (MusicGroup) and WebSite nodes with stable
 * @ids, a WebPage node with breadcrumbs, and the entity the page is about:
 * MusicAlbum, MusicRecording (+ MusicComposition with plain lyrics),
 * MusicEvent list (home), ItemList (cancionero) or BlogPosting.
 *
 * @package Santiago_Moraes
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_head', 'sm_schema_output', 3 );

/**
 * Stable @id for the artist node.
 *
 * @return string
 */
function sm_schema_artist_id() {
	return home_url( '/#artist' );
}

/**
 * Stable @id for the website node.
 *
 * @return string
 */
function sm_schema_website_id() {
	return home_url( '/#website' );
}

/**
 * Print the JSON-LD graph for the current page.
 */
function sm_schema_output() {
	if ( is_404() || is_search() ) {
		return;
	}

	$graph = array(
		sm_schema_music_group( is_front_page() ),
		sm_schema_website(),
	);

	$page = sm_schema_webpage();

	if ( is_front_page() ) {
		$page['about']      = array( '@id' => sm_schema_artist_id() );
		$page['mainEntity'] = array( '@id' => sm_schema_artist_id() );
		foreach ( sm_schema_music_events() as $event ) {
			$graph[] = $event;
		}
	} elseif ( is_tax( 'album' ) ) {
		$album = sm_schema_music_album( get_queried_object() );
		if ( $album ) {
			$page['@type']      = 'ItemPage';
			$page['mainEntity'] = array( '@id' => $album['@id'] );
			$graph[]            = $album;
		}
	} elseif ( is_singular( 'cancion' ) ) {
		$recording = sm_schema_music_recording( get_queried_object() );
		if ( $recording ) {
			$page['@type']      = 'ItemPage';
			$page['mainEntity'] = array( '@id' => $recording['@id'] );
			$graph[]            = $recording;
		}
	} elseif ( is_page_template( 'templates/template-acordes.php' ) ) {
		$page['@type'] = 'CollectionPage';
		$list          = sm_schema_songbook_list();
		if ( $list ) {
			$page['mainEntity'] = $list;
		}
	} elseif ( is_page_template( 'templates/template-contact.php' ) ) {
		$page['@type'] = 'ContactPage';
	} elseif ( is_singular( 'post' ) ) {
		$article = sm_schema_blog_posting( get_queried_object() );
		$page['mainEntity'] = array( '@id' => $article['@id'] );
		$graph[]            = $article;
	}

	$breadcrumb = sm_schema_breadcrumb();
	if ( $breadcrumb ) {
		$page['breadcrumb'] = array( '@id' => $breadcrumb['@id'] );
		$graph[]            = $breadcrumb;
	}

	array_splice( $graph, 2, 0, array( $page ) );

	$data = array(
		'@context' => 'https://schema.org',
		'@graph'   => array_values( array_filter( $graph ) ),
	);

	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}

// =====================================================================
// Shared nodes.
// =====================================================================

/**
 * Public profile URLs of the artist: Theme Options social fields, the
 * free-form list in Theme Options > SEO, and the Bandsintown page.
 *
 * @return string[]
 */
function sm_schema_same_as() {
	$urls = array();

	foreach ( array( 'sm_social_spotify', 'sm_social_instagram', 'sm_social_youtube', 'sm_social_bandcamp', 'sm_social_soundcloud', 'sm_social_facebook', 'sm_social_twitter' ) as $key ) {
		$url = sm_get_option( $key, '' );
		if ( $url ) {
			$urls[] = $url;
		}
	}

	foreach ( preg_split( '/\R+/', (string) sm_get_option( 'sm_seo_same_as', '' ) ) as $line ) {
		$line = trim( $line );
		if ( $line && wp_http_validate_url( $line ) ) {
			$urls[] = $line;
		}
	}

	if ( function_exists( 'sm_bandsintown_artist_url' ) ) {
		$urls[] = sm_bandsintown_artist_url();
	}

	return array_values( array_unique( $urls ) );
}

/**
 * Artist node. On the home page it also lists the discography.
 *
 * @param bool $with_albums Whether to include the album list.
 * @return array
 */
function sm_schema_music_group( $with_albums = false ) {
	$genres = array_filter( array_map( 'trim', explode( ',', (string) sm_get_option( 'sm_seo_genres', 'Canción de autor, Folk, Indie' ) ) ) );

	$node = array(
		'@type' => 'MusicGroup',
		'@id'   => sm_schema_artist_id(),
		'name'  => sm_seo_artist_name(),
		'url'   => home_url( '/' ),
	);

	$bio = sm_get_option( 'sm_seo_bio', '' );
	if ( $bio ) {
		$node['description'] = trim( wp_strip_all_tags( $bio ) );
	}

	if ( $genres ) {
		$node['genre'] = array_values( $genres );
	}

	$origin = sm_get_option( 'sm_seo_origin', '' );
	if ( $origin ) {
		$node['foundingLocation'] = array(
			'@type' => 'Place',
			'name'  => $origin,
		);
	}

	$image = sm_get_option( 'sm_hero_image', '' );
	if ( ! $image ) {
		$image = get_site_icon_url( 512 );
	}
	if ( $image ) {
		$node['image'] = $image;
	}

	$same_as = sm_schema_same_as();
	if ( $same_as ) {
		$node['sameAs'] = $same_as;
	}

	if ( $with_albums ) {
		$albums = get_terms( array( 'taxonomy' => 'album', 'hide_empty' => false ) );
		if ( ! is_wp_error( $albums ) && $albums ) {
			$node['album'] = array();
			foreach ( sm_sort_albums( $albums ) as $term ) {
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$entry = array(
					'@type' => 'MusicAlbum',
					'@id'   => $link . '#album',
					'name'  => $term->name,
					'url'   => $link,
				);
				$year = get_term_meta( $term->term_id, '_album_year', true );
				if ( $year ) {
					$entry['datePublished'] = (string) $year;
				}
				$node['album'][] = $entry;
			}
		}
	}

	return $node;
}

/**
 * WebSite node with the song search action.
 *
 * @return array
 */
function sm_schema_website() {
	return array(
		'@type'           => 'WebSite',
		'@id'             => sm_schema_website_id(),
		'name'            => get_bloginfo( 'name' ),
		'url'             => home_url( '/' ),
		'inLanguage'      => get_bloginfo( 'language' ),
		'publisher'       => array( '@id' => sm_schema_artist_id() ),
		'potentialAction' => array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => home_url( '/?s={search_term_string}&post_type=cancion' ),
			),
			'query-input' => 'required name=search_term_string',
		),
	);
}

/**
 * WebPage node for the current URL.
 *
 * @return array
 */
function sm_schema_webpage() {
	$url = sm_get_canonical_url();
	if ( ! $url ) {
		$url = home_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Escaped by wp_json_encode; only used as an identifier.
		$url = esc_url_raw( $url );
	}
	$node = array(
		'@type'      => 'WebPage',
		'@id'        => $url,
		'url'        => $url,
		'name'       => wp_get_document_title(),
		'isPartOf'   => array( '@id' => sm_schema_website_id() ),
		'inLanguage' => get_bloginfo( 'language' ),
	);

	$description = sm_get_meta_description();
	if ( $description ) {
		$node['description'] = $description;
	}

	$image = sm_get_og_image();
	if ( $image ) {
		$node['primaryImageOfPage'] = array(
			'@type' => 'ImageObject',
			'url'   => $image,
		);
	}

	if ( is_singular() ) {
		$node['datePublished'] = get_the_date( 'c' );
		$node['dateModified']  = get_the_modified_date( 'c' );
	}

	return $node;
}

/**
 * BreadcrumbList for albums, songs, pages and posts. Home has none.
 *
 * @return array|null
 */
function sm_schema_breadcrumb() {
	if ( is_front_page() ) {
		return null;
	}

	$items = array(
		array( 'name' => __( 'Inicio', 'santiago-moraes' ), 'item' => home_url( '/' ) ),
	);

	if ( is_tax( 'album' ) ) {
		$term    = get_queried_object();
		$items[] = array( 'name' => $term->name, 'item' => get_term_link( $term ) );
	} elseif ( is_singular( 'cancion' ) ) {
		$post  = get_queried_object();
		$album = sm_song_album( $post->ID );
		if ( $album && ! is_wp_error( get_term_link( $album ) ) ) {
			$items[] = array( 'name' => $album->name, 'item' => get_term_link( $album ) );
		}
		$items[] = array( 'name' => get_the_title( $post ), 'item' => get_permalink( $post ) );
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
			$items[] = array( 'name' => get_the_title( $ancestor ), 'item' => get_permalink( $ancestor ) );
		}
		$items[] = array( 'name' => get_the_title( $post ), 'item' => get_permalink( $post ) );
	} elseif ( is_archive() ) {
		$items[] = array( 'name' => wp_strip_all_tags( get_the_archive_title() ), 'item' => sm_get_canonical_url() );
	} else {
		return null;
	}

	$list = array();
	foreach ( $items as $i => $item ) {
		$entry = array(
			'@type'    => 'ListItem',
			'position' => $i + 1,
			'name'     => $item['name'],
		);
		if ( $i < count( $items ) - 1 && ! is_wp_error( $item['item'] ) ) {
			$entry['item'] = $item['item'];
		}
		$list[] = $entry;
	}

	$base = sm_get_canonical_url() ?: home_url( '/' );

	return array(
		'@type'           => 'BreadcrumbList',
		'@id'             => $base . '#breadcrumb',
		'itemListElement' => $list,
	);
}

// =====================================================================
// Music entities.
// =====================================================================

/**
 * Published songs of an album in tracklist order (menu_order, then title).
 *
 * @param int $term_id Album term ID.
 * @return int[]
 */
function sm_album_track_ids( $term_id ) {
	return get_posts(
		array(
			'post_type'      => 'cancion',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'album',
					'field'    => 'term_id',
					'terms'    => (int) $term_id,
				),
			),
		)
	);
}

/**
 * Streaming URLs of a song, in a stable order.
 *
 * @param int $post_id Song ID.
 * @return string[]
 */
function sm_song_streaming_urls( $post_id ) {
	$urls = array();
	foreach ( array( '_cancion_spotify_url', '_cancion_youtube_url', '_cancion_soundcloud_url' ) as $key ) {
		$url = get_post_meta( $post_id, $key, true );
		if ( $url ) {
			$urls[] = $url;
		}
	}
	return $urls;
}

/**
 * MusicAlbum node for an album term.
 *
 * @param WP_Term $term Album term.
 * @return array|null
 */
function sm_schema_music_album( $term ) {
	if ( ! $term instanceof WP_Term ) {
		return null;
	}

	$link = get_term_link( $term );
	if ( is_wp_error( $link ) ) {
		return null;
	}

	$facts = sm_album_facts( $term );

	$node = array(
		'@type'               => 'MusicAlbum',
		'@id'                 => $link . '#album',
		'name'                => $term->name,
		'url'                 => $link,
		'inLanguage'          => get_bloginfo( 'language' ),
		'byArtist'            => array( '@id' => sm_schema_artist_id() ),
		'albumProductionType' => $facts['is_demo'] ? 'https://schema.org/DemoAlbum' : 'https://schema.org/StudioAlbum',
		'albumReleaseType'    => $facts['is_single'] ? 'https://schema.org/SingleRelease' : 'https://schema.org/AlbumRelease',
	);

	if ( $facts['year'] ) {
		$node['datePublished'] = $facts['year'];
	}

	if ( $facts['description'] ) {
		$node['description'] = $facts['description'];
	}

	$cover_id = (int) get_term_meta( $term->term_id, '_album_cover_id', true );
	$cover    = $cover_id ? wp_get_attachment_image_url( $cover_id, 'large' ) : '';
	if ( $cover ) {
		$node['image'] = $cover;
	}

	$same_as = array();
	foreach ( array( '_album_spotify_url', '_album_bandcamp_url', '_album_youtube_url' ) as $key ) {
		$url = get_term_meta( $term->term_id, $key, true );
		if ( $url ) {
			$same_as[] = $url;
		}
	}
	if ( $same_as ) {
		$node['sameAs'] = $same_as;
	}

	$tracks = sm_album_track_ids( $term->term_id );
	if ( $tracks ) {
		$node['numTracks'] = count( $tracks );
		$node['track']     = array();
		foreach ( $tracks as $position => $track_id ) {
			$node['track'][] = array(
				'@type'    => 'MusicRecording',
				'@id'      => get_permalink( $track_id ) . '#recording',
				'name'     => get_the_title( $track_id ),
				'url'      => get_permalink( $track_id ),
				'position' => $position + 1,
				'byArtist' => array( '@id' => sm_schema_artist_id() ),
			);
		}
	}

	return $node;
}

/**
 * MusicRecording node for a song, with the composition and plain lyrics nested.
 *
 * @param WP_Post $post Song.
 * @return array|null
 */
function sm_schema_music_recording( $post ) {
	if ( ! $post instanceof WP_Post ) {
		return null;
	}

	$url   = get_permalink( $post );
	$album = sm_song_album( $post->ID );
	$year  = sm_song_year( $post->ID );

	$node = array(
		'@type'               => 'MusicRecording',
		'@id'                 => $url . '#recording',
		'name'                => get_the_title( $post ),
		'url'                 => $url,
		'inLanguage'          => get_bloginfo( 'language' ),
		'byArtist'            => array( '@id' => sm_schema_artist_id() ),
		'isAccessibleForFree' => true,
	);

	if ( $year ) {
		$node['datePublished'] = $year;
	}

	if ( $album ) {
		$album_link = get_term_link( $album );
		if ( ! is_wp_error( $album_link ) ) {
			$node['inAlbum'] = array(
				'@type' => 'MusicAlbum',
				'@id'   => $album_link . '#album',
				'name'  => $album->name,
				'url'   => $album_link,
			);
		}
		$cover_id = (int) get_term_meta( $album->term_id, '_album_cover_id', true );
		$cover    = $cover_id ? wp_get_attachment_image_url( $cover_id, 'large' ) : '';
		if ( $cover ) {
			$node['image'] = $cover;
		}
	}

	$genres = get_the_terms( $post->ID, 'genero' );
	if ( $genres && ! is_wp_error( $genres ) ) {
		$node['genre'] = wp_list_pluck( $genres, 'name' );
	}

	$same_as = sm_song_streaming_urls( $post->ID );
	if ( $same_as ) {
		$node['sameAs'] = $same_as;
	}

	$composition = array(
		'@type'    => 'MusicComposition',
		'@id'      => $url . '#composition',
		'name'     => get_the_title( $post ),
		'composer' => array( '@id' => sm_schema_artist_id() ),
		'lyricist' => array( '@id' => sm_schema_artist_id() ),
	);

	$key = get_post_meta( $post->ID, '_cancion_original_key', true );
	if ( $key ) {
		$composition['musicalKey'] = $key;
	}

	$lyrics = sm_plain_lyrics( get_post_meta( $post->ID, '_cancion_lyrics', true ) );
	if ( $lyrics ) {
		$composition['lyrics'] = array(
			'@type'      => 'CreativeWork',
			'inLanguage' => get_bloginfo( 'language' ),
			'text'       => $lyrics,
		);
	}

	$node['recordingOf'] = $composition;

	return $node;
}

/**
 * ItemList of every song with chords, for the Cancionero page.
 *
 * @return array|null
 */
function sm_schema_songbook_list() {
	$ids = sm_get_song_ids_with_chords();
	if ( empty( $ids ) ) {
		return null;
	}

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

	$items = array();
	foreach ( $posts as $i => $post ) {
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $i + 1,
			'url'      => get_permalink( $post ),
			'name'     => get_the_title( $post ),
		);
	}

	return array(
		'@type'           => 'ItemList',
		'name'            => __( 'Cancionero', 'santiago-moraes' ),
		'numberOfItems'   => count( $items ),
		'itemListElement' => $items,
	);
}

/**
 * MusicEvent nodes from the Bandsintown cache (home page only).
 *
 * @return array[]
 */
function sm_schema_music_events() {
	if ( ! function_exists( 'sm_bandsintown_get_events' ) ) {
		return array();
	}

	$limit  = (int) sm_get_option( 'sm_shows_limit', 5 );
	$events = sm_bandsintown_get_events();
	if ( $limit > 0 ) {
		$events = array_slice( $events, 0, $limit );
	}

	$artist = sm_seo_artist_name();
	$image  = sm_get_option( 'sm_hero_image', '' );
	$nodes  = array();

	foreach ( $events as $event ) {
		if ( empty( $event['ts'] ) ) {
			continue;
		}

		$venue = $event['venue'] ?: ( $event['title'] ?: $event['city'] );
		$place = array(
			'@type' => 'Place',
			'name'  => $venue,
		);

		$address = array_filter(
			array(
				'streetAddress'   => $event['street'] ?? '',
				'addressLocality' => $event['city_name'] ?? '',
				'addressRegion'   => $event['region'] ?? '',
				'postalCode'      => $event['postal_code'] ?? '',
				'addressCountry'  => $event['country'] ?? '',
			)
		);
		if ( empty( $address['addressLocality'] ) && $event['city'] ) {
			$address['addressLocality'] = $event['city'];
		}
		if ( $address ) {
			$place['address'] = array_merge( array( '@type' => 'PostalAddress' ), $address );
		}
		if ( ! empty( $event['lat'] ) && ! empty( $event['lng'] ) ) {
			$place['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => $event['lat'],
				'longitude' => $event['lng'],
			);
		}

		$node = array(
			'@type'               => 'MusicEvent',
			'@id'                 => $event['url'] ?: home_url( '/#shows' ) . '-' . $event['ts'],
			/* translators: 1: artist name, 2: venue or city */
			'name'                => sprintf( __( '%1$s en %2$s', 'santiago-moraes' ), $artist, $venue ),
			'startDate'           => gmdate( 'Y-m-d\TH:i', (int) $event['ts'] ),
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'location'            => $place,
			'performer'           => array( '@id' => sm_schema_artist_id() ),
			'organizer'           => array( '@id' => sm_schema_artist_id() ),
		);

		if ( $image ) {
			$node['image'] = $image;
		}

		if ( $event['url'] ) {
			$node['url']    = $event['url'];
			$node['offers'] = array(
				'@type'        => 'Offer',
				'url'          => $event['url'],
				'availability' => ! empty( $event['sold_out'] ) ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
			);
			if ( ! empty( $event['free'] ) ) {
				$node['isAccessibleForFree'] = true;
			}
		}

		$nodes[] = $node;
	}

	return $nodes;
}

/**
 * BlogPosting node for a regular post.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function sm_schema_blog_posting( $post ) {
	$url  = get_permalink( $post );
	$node = array(
		'@type'            => 'BlogPosting',
		'@id'              => $url . '#article',
		'headline'         => get_the_title( $post ),
		'url'              => $url,
		'mainEntityOfPage' => $url,
		'datePublished'    => get_the_date( 'c', $post ),
		'dateModified'     => get_the_modified_date( 'c', $post ),
		'inLanguage'       => get_bloginfo( 'language' ),
		'author'           => array( '@id' => sm_schema_artist_id() ),
		'publisher'        => array( '@id' => sm_schema_artist_id() ),
	);

	if ( has_post_thumbnail( $post ) ) {
		$node['image'] = get_the_post_thumbnail_url( $post, 'large' );
	}

	$description = sm_get_meta_description();
	if ( $description ) {
		$node['description'] = $description;
	}

	return $node;
}
