<?php
/**
 * Two-Mode Web & Enterprise Researcher.
 * Mode 1: Topic + Comma-separated tags.
 * Mode 2: Company / Enterprise Name + Address (full address, city, or country).
 * Strict Rule: Paid/keyed APIs are called ONLY when their API key is non-empty.
 *
 * @package SmartPress_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Researcher {

	/**
	 * Research topic or enterprise across configured sources.
	 *
	 * @param array $params ['mode' => 'topic'|'company', 'query' => string, 'tags' => string, 'address' => string, 'lang' => 'uk'|'en'].
	 * @return array
	 */
	public static function gather_context( array $params ): array {
		$mode     = isset( $params['mode'] ) && 'company' === $params['mode'] ? 'company' : 'topic';
		$query    = sanitize_text_field( (string) ( $params['query'] ?? '' ) );
		$tags     = sanitize_text_field( (string) ( $params['tags'] ?? '' ) );
		$address  = sanitize_text_field( (string) ( $params['address'] ?? '' ) );
		$lang     = ( isset( $params['lang'] ) && 'uk' === $params['lang'] ) ? 'uk' : 'en';
		$batch_id = sanitize_key( (string) ( $params['batch_id'] ?? '' ) );
		$settings = snp_get_settings();

		$cache_key = $batch_id ? 'snp_res_ctx_' . md5( $batch_id . '|' . $mode . '|' . $query . '|' . $address . '|' . $tags . '|' . $lang ) : '';
		if ( $cache_key ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$snippets       = array();
		$candidate_urls = array();
		$verified_geo   = array();
		$used_sources   = array();

		$search_phrase = $query;
		if ( 'company' === $mode && '' !== $address ) {
			$search_phrase = trim( '"' . $query . '" ' . $address );
		} elseif ( 'topic' === $mode && '' !== $tags ) {
			$search_phrase = trim( $query . ' ' . str_replace( ',', ' ', $tags ) );
		}

		// 1. OpenStreetMap Nominatim (Free, no key — great for company + address verification).
		if ( 'company' === $mode && ! empty( $settings['enable_osm_free'] ) ) {
			$osm = self::query_osm_nominatim( trim( $query . ' ' . $address ) );
			if ( ! empty( $osm ) ) {
				$verified_geo   = $osm;
				$used_sources[] = 'OpenStreetMap Nominatim';
				$snippets[]     = sprintf(
					'Geo Verification (OSM): Name=%s | Address=%s | Category=%s (%s) | Website=%s',
					$osm['display_name'] ?? $query,
					$osm['formatted_address'] ?? $address,
					$osm['class'] ?? '',
					$osm['type'] ?? '',
					$osm['website'] ?? ''
				);
			}
		}

		// 2. Wikipedia API (Free, no key).
		if ( ! empty( $settings['enable_wikipedia_free'] ) ) {
			$wiki = self::query_wikipedia( trim( $query . ( 'company' === $mode && $address ? ' ' . $address : '' ) ), $lang );
			if ( ! empty( $wiki ) ) {
				$used_sources[] = 'Wikipedia API';
				foreach ( $wiki as $item ) {
					$snippets[] = $item['title'] . ': ' . $item['extract'];
					if ( ! empty( $item['image'] ) ) {
						$candidate_urls[] = array(
							'url'    => $item['image'],
							'title'  => $item['title'],
							'source' => 'Wikipedia',
						);
					}
				}
			}
		}

		// 3. Serper.dev Google Search + Places (ONLY if key is filled).
		if ( SNP_Providers::is_key_filled( 'serper' ) ) {
			$serper = self::query_serper( $search_phrase, $lang );
			if ( ! empty( $serper['snippets'] ) ) {
				$used_sources[] = 'Serper Google Search';
				$snippets       = array_merge( $snippets, $serper['snippets'] );
			}
			if ( ! empty( $serper['images'] ) ) {
				$candidate_urls = array_merge( $candidate_urls, $serper['images'] );
			}
		}

		// 4. Tavily AI Search (ONLY if key is filled).
		if ( SNP_Providers::is_key_filled( 'tavily' ) ) {
			$tavily = self::query_tavily( $search_phrase );
			if ( ! empty( $tavily ) ) {
				$used_sources[] = 'Tavily AI Search';
				$snippets       = array_merge( $snippets, $tavily );
			}
		}

		// 5. Google Places API (ONLY if key is filled & company mode).
		if ( 'company' === $mode && SNP_Providers::is_key_filled( 'google_places' ) ) {
			$places = self::query_google_places( trim( $query . ' ' . $address ), $lang );
			if ( ! empty( $places['snippets'] ) ) {
				$used_sources[] = 'Google Places API';
				$snippets       = array_merge( $snippets, $places['snippets'] );
			}
			if ( ! empty( $places['images'] ) ) {
				$candidate_urls = array_merge( $candidate_urls, $places['images'] );
			}
		}

		// 6. Google Custom Search JSON API (ONLY if both key and CX are filled).
		if ( SNP_Providers::is_key_filled( 'google_cse_key' ) && SNP_Providers::is_key_filled( 'google_cse_cx' ) ) {
			$cse = self::query_google_cse( $search_phrase, $lang );
			if ( ! empty( $cse['snippets'] ) ) {
				$used_sources[] = 'Google Custom Search';
				$snippets       = array_merge( $snippets, $cse['snippets'] );
			}
		}

		// 7. SerpApi (ONLY if key is filled).
		if ( SNP_Providers::is_key_filled( 'serpapi' ) ) {
			$serpapi = self::query_serpapi( $search_phrase, $lang );
			if ( ! empty( $serpapi ) ) {
				$used_sources[] = 'SerpApi';
				$snippets       = array_merge( $snippets, $serpapi );
			}
		}

		$result = array(
			'mode'             => $mode,
			'query'            => $query,
			'tags'             => $tags,
			'address'          => $address,
			'lang'             => $lang,
			'snippets'         => array_values( array_unique( array_filter( $snippets ) ) ),
			'verified_geo'     => $verified_geo,
			'candidate_images' => $candidate_urls,
			'used_sources'     => array_values( array_unique( $used_sources ) ),
		);

		if ( $cache_key ) {
			set_transient( $cache_key, $result, 30 * MINUTE_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Query OpenStreetMap Nominatim for real enterprise location & extratags.
	 */
	private static function query_osm_nominatim( string $q ): array {
		$url = add_query_arg(
			array(
				'q'              => $q,
				'format'         => 'jsonv2',
				'addressdetails' => 1,
				'extratags'      => 1,
				'limit'          => 1,
			),
			'https://nominatim.openstreetmap.org/search'
		);

		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => array(
					'User-Agent' => 'SmartPressAIPublisher/2.0 (' . home_url() . ')',
				),
			)
		);

		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $data[0] ) || ! is_array( $data[0] ) ) {
			return array();
		}

		$hit = $data[0];
		return array(
			'display_name'      => $hit['display_name'] ?? '',
			'class'             => $hit['category'] ?? ( $hit['class'] ?? '' ),
			'type'              => $hit['type'] ?? '',
			'website'           => $hit['extratags']['website'] ?? ( $hit['extratags']['contact:website'] ?? '' ),
			'formatted_address' => $hit['display_name'] ?? '',
		);
	}

	/**
	 * Query Wikipedia REST / Action API.
	 */
	private static function query_wikipedia( string $q, string $lang ): array {
		$host = ( 'uk' === $lang ) ? 'uk.wikipedia.org' : 'en.wikipedia.org';
		$url  = add_query_arg(
			array(
				'action'      => 'query',
				'generator'   => 'search',
				'gsrsearch'   => $q,
				'gsrlimit'    => 3,
				'prop'        => 'extracts|pageimages',
				'exintro'     => 1,
				'explaintext' => 1,
				'pithumbsize' => 1200,
				'format'      => 'json',
			),
			'https://' . $host . '/w/api.php'
		);

		$res = wp_remote_get( $url, array( 'timeout' => 12 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $json['query']['pages'] ) || ! is_array( $json['query']['pages'] ) ) {
			return array();
		}

		$out = array();
		foreach ( $json['query']['pages'] as $page ) {
			if ( empty( $page['extract'] ) ) {
				continue;
			}
			$out[] = array(
				'title'   => (string) ( $page['title'] ?? '' ),
				'extract' => wp_trim_words( (string) $page['extract'], 140, '...' ),
				'image'   => $page['thumbnail']['source'] ?? '',
			);
		}
		return $out;
	}

	/**
	 * Query Serper.dev Google Search & Images.
	 */
	private static function query_serper( string $q, string $lang ): array {
		$key = SNP_Providers::get_key( 'serper' );
		$gl  = ( 'uk' === $lang ) ? 'ua' : 'us';
		$hl  = ( 'uk' === $lang ) ? 'uk' : 'en';

		$snippets = array();
		$images   = array();

		$res = wp_remote_post(
			'https://google.serper.dev/search',
			array(
				'timeout' => 15,
				'headers' => array(
					'X-API-KEY'    => $key,
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'q'   => $q,
						'gl'  => $gl,
						'hl'  => $hl,
						'num' => 6,
					)
				),
			)
		);

		if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
			$data = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! empty( $data['knowledgeGraph']['description'] ) ) {
				$snippets[] = 'Knowledge Graph: ' . $data['knowledgeGraph']['title'] . ' — ' . $data['knowledgeGraph']['description'];
			}
			if ( ! empty( $data['organic'] ) && is_array( $data['organic'] ) ) {
				foreach ( array_slice( $data['organic'], 0, 5 ) as $item ) {
					$snippets[] = ( $item['title'] ?? '' ) . ': ' . ( $item['snippet'] ?? '' ) . ' (' . ( $item['link'] ?? '' ) . ')';
				}
			}
		}

		// Also fetch exact Google Images for company/topic verification.
		$img_res = wp_remote_post(
			'https://google.serper.dev/images',
			array(
				'timeout' => 15,
				'headers' => array(
					'X-API-KEY'    => $key,
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'q'   => $q,
						'gl'  => $gl,
						'hl'  => $hl,
						'num' => 10,
					)
				),
			)
		);

		if ( ! is_wp_error( $img_res ) && 200 === wp_remote_retrieve_response_code( $img_res ) ) {
			$img_data = json_decode( wp_remote_retrieve_body( $img_res ), true );
			if ( ! empty( $img_data['images'] ) && is_array( $img_data['images'] ) ) {
				foreach ( $img_data['images'] as $img ) {
					if ( ! empty( $img['imageUrl'] ) ) {
						$images[] = array(
							'url'    => (string) $img['imageUrl'],
							'title'  => (string) ( $img['title'] ?? '' ),
							'source' => 'Serper Google Images',
						);
					}
				}
			}
		}

		return array(
			'snippets' => $snippets,
			'images'   => $images,
		);
	}

	/**
	 * Query Tavily AI Search API.
	 */
	private static function query_tavily( string $q ): array {
		$key = SNP_Providers::get_key( 'tavily' );
		$res = wp_remote_post(
			'https://api.tavily.com/search',
			array(
				'timeout' => 18,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'api_key'      => $key,
						'query'        => $q,
						'search_depth' => 'advanced',
						'max_results'  => 5,
					)
				),
			)
		);

		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data     = json_decode( wp_remote_retrieve_body( $res ), true );
		$snippets = array();
		if ( ! empty( $data['results'] ) && is_array( $data['results'] ) ) {
			foreach ( $data['results'] as $item ) {
				$snippets[] = ( $item['title'] ?? '' ) . ': ' . ( $item['content'] ?? '' );
			}
		}
		return $snippets;
	}

	/**
	 * Query Google Places API (New) for real business metadata and photos.
	 */
	private static function query_google_places( string $q, string $lang ): array {
		$key = SNP_Providers::get_key( 'google_places' );
		$res = wp_remote_post(
			'https://places.googleapis.com/v1/places:searchText',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-Goog-Api-Key'   => $key,
					'X-Goog-FieldMask' => 'places.displayName,places.formattedAddress,places.primaryTypeDisplayName,places.editorialSummary,places.websiteUri,places.photos',
				),
				'body'    => wp_json_encode(
					array(
						'textQuery'    => $q,
						'languageCode' => $lang,
						'maxResultCount' => 2,
					)
				),
			)
		);

		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array( 'snippets' => array(), 'images' => array() );
		}

		$data     = json_decode( wp_remote_retrieve_body( $res ), true );
		$snippets = array();
		$images   = array();

		if ( ! empty( $data['places'] ) && is_array( $data['places'] ) ) {
			foreach ( $data['places'] as $place ) {
				$name     = $place['displayName']['text'] ?? '';
				$addr     = $place['formattedAddress'] ?? '';
				$type     = $place['primaryTypeDisplayName']['text'] ?? '';
				$summary  = $place['editorialSummary']['text'] ?? '';
				$website  = $place['websiteUri'] ?? '';
				$snippets[] = sprintf( 'Google Places: %s | Type: %s | Address: %s | Website: %s | %s', $name, $type, $addr, $website, $summary );

				if ( ! empty( $place['photos'] ) && is_array( $place['photos'] ) ) {
					foreach ( array_slice( $place['photos'], 0, 5 ) as $photo ) {
						if ( ! empty( $photo['name'] ) ) {
							$photo_url  = sprintf(
								'https://places.googleapis.com/v1/%s/media?maxWidthPx=1280&key=%s',
								$photo['name'],
								rawurlencode( $key )
							);
							$images[]   = array(
								'url'    => $photo_url,
								'title'  => $name . ' ' . $type,
								'source' => 'Google Places Photos',
							);
						}
					}
				}
			}
		}

		return array(
			'snippets' => $snippets,
			'images'   => $images,
		);
	}

	/**
	 * Query Google Custom Search JSON API.
	 */
	private static function query_google_cse( string $q, string $lang ): array {
		$key = SNP_Providers::get_key( 'google_cse_key' );
		$cx  = SNP_Providers::get_key( 'google_cse_cx' );
		$url = add_query_arg(
			array(
				'key' => $key,
				'cx'  => $cx,
				'q'   => $q,
				'lr'  => ( 'uk' === $lang ) ? 'lang_uk' : 'lang_en',
				'num' => 5,
			),
			'https://www.googleapis.com/customsearch/v1'
		);

		$res = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array( 'snippets' => array() );
		}

		$data     = json_decode( wp_remote_retrieve_body( $res ), true );
		$snippets = array();
		if ( ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
			foreach ( $data['items'] as $item ) {
				$snippets[] = ( $item['title'] ?? '' ) . ': ' . ( $item['snippet'] ?? '' );
			}
		}
		return array( 'snippets' => $snippets );
	}

	/**
	 * Query SerpApi Google Search.
	 */
	private static function query_serpapi( string $q, string $lang ): array {
		$key = SNP_Providers::get_key( 'serpapi' );
		$url = add_query_arg(
			array(
				'engine'  => 'google',
				'q'       => $q,
				'hl'      => $lang,
				'api_key' => $key,
			),
			'https://serpapi.com/search.json'
		);

		$res = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data     = json_decode( wp_remote_retrieve_body( $res ), true );
		$snippets = array();
		if ( ! empty( $data['organic_results'] ) && is_array( $data['organic_results'] ) ) {
			foreach ( array_slice( $data['organic_results'], 0, 5 ) as $item ) {
				$snippets[] = ( $item['title'] ?? '' ) . ': ' . ( $item['snippet'] ?? '' );
			}
		}
		return $snippets;
	}
}
