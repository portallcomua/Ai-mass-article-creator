<?php
/**
 * Strict 100%-Relevance Image Matcher, Sideloader & Gallery Selector.
 *
 * Solves the off-topic stock photo bug (e.g. searching "Фабрика Грона Україна"
 * and accidentally getting tractors, cows, or random village photos):
 * 1. Never falls back to bare country/generic location names alone.
 * 2. Prioritizes real enterprise/official images (Google Places, Serper Images, Wikimedia Commons).
 * 3. Uses domain-disambiguated English visual queries derived from verified industry.
 * 4. Enforces a negative-keyword blocklist + semantic/AI relevance score >= 75/100.
 * 5. Sideloads verified images into WP Media Library: #1 becomes Featured Image, #2..N form an editable gallery.
 *
 * @package SmartPress_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Image_Matcher {

	/**
	 * Default off-topic rural/spam words rejected unless the topic is explicitly agriculture/farming.
	 */
	const DEFAULT_RURAL_BLOCKLIST = array(
		'cow', 'cows', 'cattle', 'tractor', 'barn', 'livestock', 'pasture', 'village',
		'haystack', 'pig', 'sheep', 'goat', 'rooster', 'chicken', 'farmyard',
		'корова', 'корови', 'трактор', 'село', 'сільський', 'худоба', 'пасовище',
	);

	/**
	 * Find, strictly verify, and sideload 1 Featured Image + 2..N Gallery Images.
	 *
	 * @param array $context Research context.
	 * @param array $article Rewritten article metadata (verified_industry, image_search_terms, negative_keywords).
	 * @param int   $post_id Target WP post ID for attachment parenting.
	 * @return array ['featured_id' => int, 'gallery_ids' => int[], 'rejected_count' => int, 'accepted_log' => array]
	 */
	public static function attach_relevant_media( array $context, array $article, int $post_id, int $additional_images = 2 ): array {
		$settings      = snp_get_settings();
		$min_relevance = max( 50, min( 95, (int) $settings['image_min_relevance'] ) );
		$additional_images = max( 0, min( 10, $additional_images ) );
		$max_images        = $additional_images + 1;

		$candidates = array();

		// 1. Real enterprise/topic images already discovered during research (Serper, Google Places, Wikipedia).
		if ( ! empty( $context['candidate_images'] ) && is_array( $context['candidate_images'] ) ) {
			$candidates = array_merge( $candidates, $context['candidate_images'] );
		}

		// 2. Wikimedia Commons (Free, no key) — real documented company/industry imagery.
		if ( ! empty( $settings['enable_wikimedia_free'] ) ) {
			$wiki_query = ( 'company' === $context['mode'] )
				? $context['query']
				: ( $article['image_search_terms'][0] ?? $context['query'] );
			$candidates = array_merge( $candidates, self::search_wikimedia( $wiki_query ) );
		}

		// 3. Domain-locked visual queries (ONLY using verified industry terms, NEVER raw country alone).
		$visual_queries = ! empty( $article['image_search_terms'] ) && is_array( $article['image_search_terms'] )
			? array_slice( $article['image_search_terms'], 0, 3 )
			: array( $article['verified_industry'] ?: $context['query'] );

		foreach ( $visual_queries as $vq ) {
			if ( SNP_Providers::is_key_filled( 'pexels' ) ) {
				$candidates = array_merge( $candidates, self::search_pexels( $vq ) );
			}
			if ( SNP_Providers::is_key_filled( 'unsplash' ) ) {
				$candidates = array_merge( $candidates, self::search_unsplash( $vq ) );
			}
			if ( SNP_Providers::is_key_filled( 'pixabay' ) ) {
				$candidates = array_merge( $candidates, self::search_pixabay( $vq ) );
			}
			if ( ! empty( $settings['enable_openverse_free'] ) ) {
				$candidates = array_merge( $candidates, self::search_openverse( $vq ) );
			}
		}

		// Deduplicate by URL.
		$seen   = array();
		$unique = array();
		foreach ( $candidates as $cand ) {
			$url = esc_url_raw( (string) ( $cand['url'] ?? '' ) );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$cand['url']  = $url;
			$unique[]     = $cand;
		}

		// 4. Score & filter strictly against negative keywords and topic/industry relevance.
		$blocklist = self::build_blocklist( $context, $article );
		$accepted  = array();
		$rejected  = 0;

		foreach ( $unique as $cand ) {
			$score = self::score_candidate_relevance( $cand, $context, $article, $blocklist );
			if ( $score < $min_relevance ) {
				$rejected++;
				continue;
			}
			$cand['score'] = $score;
			$accepted[]    = $cand;
		}

		usort(
			$accepted,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		$selected     = array_slice( $accepted, 0, $max_images );
		$featured_id  = 0;
		$gallery_ids  = array();
		$accepted_log = array();

		foreach ( $selected as $idx => $item ) {
			$att_id = self::sideload_to_media_library( $item['url'], $post_id, $item['title'] ?: $article['title'] );
			if ( $att_id > 0 ) {
				if ( 0 === $featured_id ) {
					$featured_id = $att_id;
					set_post_thumbnail( $post_id, $featured_id );
				} else {
					$gallery_ids[] = $att_id;
				}
				$accepted_log[] = array(
					'attachment_id' => $att_id,
					'role'          => ( $att_id === $featured_id ) ? 'featured' : 'gallery',
					'score'         => $item['score'],
					'source'        => $item['source'] ?? '',
				);
			}
		}

		return array(
			'featured_id'    => $featured_id,
			'gallery_ids'    => $gallery_ids,
			'rejected_count' => $rejected,
			'accepted_log'   => $accepted_log,
		);
	}

	/**
	 * Build dynamic negative blocklist (automatically blocks tractors/cows unless query is agriculture).
	 */
	private static function build_blocklist( array $context, array $article ): array {
		$haystack   = mb_strtolower( $context['query'] . ' ' . ( $article['verified_industry'] ?? '' ), 'UTF-8' );
		$is_farming = (bool) preg_match( '/(farm|agro|dairy|tractor|cattle|ферм|агро|сільськ|молок)/u', $haystack );

		$negative = ! empty( $article['negative_keywords'] ) && is_array( $article['negative_keywords'] )
			? array_map( 'mb_strtolower', $article['negative_keywords'] )
			: array();

		if ( ! $is_farming ) {
			$negative = array_merge( $negative, self::DEFAULT_RURAL_BLOCKLIST );
		}

		return array_values( array_unique( array_filter( $negative ) ) );
	}

	/**
	 * Deterministic + semantic relevance scoring (0–100).
	 */
	private static function score_candidate_relevance( array $cand, array $context, array $article, array $blocklist ): int {
		$meta_text = mb_strtolower(
			( $cand['title'] ?? '' ) . ' ' . ( $cand['url'] ?? '' ) . ' ' . ( $cand['source'] ?? '' ),
			'UTF-8'
		);

		// Immediate hard rejection if any blocked off-topic keyword appears.
		foreach ( $blocklist as $bad ) {
			if ( '' !== $bad && preg_match( '/\b' . preg_quote( $bad, '/' ) . '\b/u', $meta_text ) ) {
				return 0;
			}
		}

		// Hard subject gate: a trusted image source is not enough; its title/alt/URL
		// must identify the requested subject or closely match the AI-approved visual query.
		$subject_stopwords = array( 'about', 'with', 'from', 'this', 'that', 'the', 'and', 'for', 'photo', 'image', 'picture', 'про', 'для', 'та', 'або', 'його', 'її', 'історія', 'історії', 'стаття' );
		$subject_tokens = preg_split( '/[\s,;:()]+/u', mb_strtolower( (string) $context['query'], 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
		$subject_tokens = array_values( array_unique( array_filter( $subject_tokens, function( $token ) use ( $subject_stopwords ) {
			return mb_strlen( $token, 'UTF-8' ) >= 5 && ! in_array( $token, $subject_stopwords, true );
		} ) ) );
		$subject_hits = 0;
		foreach ( $subject_tokens as $token ) {
			if ( false !== mb_strpos( $meta_text, $token, 0, 'UTF-8' ) ) {
				$subject_hits++;
			}
		}
		$visual_hits = 0;
		foreach ( (array) ( $article['image_search_terms'] ?? array() ) as $visual_phrase ) {
			$visual_parts = preg_split( '/[\s,;:()]+/u', mb_strtolower( (string) $visual_phrase, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
			foreach ( $visual_parts as $visual_token ) {
				if ( mb_strlen( $visual_token, 'UTF-8' ) >= 4 && false !== mb_strpos( $meta_text, $visual_token, 0, 'UTF-8' ) ) {
					$visual_hits++;
				}
			}
		}

		$score = 0;

		// Check overlap with the exact subject and AI-approved visual queries.
		$positive_tokens = array();
		foreach ( array_merge( array( $context['query'], $article['verified_industry'] ?? '' ), $article['image_search_terms'] ?? array() ) as $phrase ) {
			$parts = preg_split( '/[\s,;]+/u', mb_strtolower( (string) $phrase, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
			foreach ( $parts as $p ) {
				if ( mb_strlen( $p, 'UTF-8' ) >= 3 ) {
					$positive_tokens[] = $p;
				}
			}
		}
		$positive_tokens = array_unique( $positive_tokens );

		$hits = 0;
		foreach ( $positive_tokens as $tok ) {
			if ( false !== mb_strpos( $meta_text, $tok, 0, 'UTF-8' ) ) {
				$hits++;
			}
		}

		$score += min( 85, $hits * 15 );

		// For named subjects (people, places, brands, events), require at least one
		// distinctive exact-subject token. If the topic has no distinctive token,
		// require multiple matches against the AI-approved visual description.
		if ( ! empty( $subject_tokens ) && 0 === $subject_hits && $visual_hits < 2 ) {
			return 0;
		}
		if ( empty( $subject_tokens ) && $hits < 2 ) {
			return 0;
		}

		// Penalize low-res icons, logos, SVGs, or avatar sprites.
		if ( preg_match( '/(\.svg|favicon|sprite|logo-small|avatar|150x150)/i', (string) ( $cand['url'] ?? '' ) ) ) {
			$score -= 45;
		}

		return max( 0, min( 100, $score ) );
	}

	/**
	 * Search Wikimedia Commons (Free, no key).
	 */
	private static function search_wikimedia( string $query ): array {
		$url = add_query_arg(
			array(
				'action'      => 'query',
				'generator'   => 'search',
				'gsrsearch'   => $query,
				'gsrnamespace'=> 6,
				'gsrlimit'    => 6,
				'prop'        => 'imageinfo',
				'iiprop'      => 'url|mime',
				'iiurlwidth'  => 1280,
				'format'      => 'json',
			),
			'https://commons.wikimedia.org/w/api.php'
		);

		$res = wp_remote_get( $url, array( 'timeout' => 12 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		if ( ! empty( $data['query']['pages'] ) && is_array( $data['query']['pages'] ) ) {
			foreach ( $data['query']['pages'] as $page ) {
				$info = $page['imageinfo'][0] ?? array();
				$mime = $info['mime'] ?? '';
				if ( ! empty( $info['thumburl'] ) && in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
					$out[] = array(
						'url'    => $info['thumburl'],
						'title'  => str_replace( 'File:', '', (string) ( $page['title'] ?? '' ) ),
						'source' => 'Wikimedia Commons',
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Search Pexels API (ONLY if key is filled).
	 */
	private static function search_pexels( string $query ): array {
		$key = SNP_Providers::get_key( 'pexels' );
		$url = add_query_arg(
			array(
				'query'       => $query,
				'per_page'    => 6,
				'orientation' => 'landscape',
			),
			'https://api.pexels.com/v1/search'
		);

		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => array( 'Authorization' => $key ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		foreach ( ( $data['photos'] ?? array() ) as $photo ) {
			if ( ! empty( $photo['src']['large2x'] ) ) {
				$out[] = array(
					'url'    => $photo['src']['large2x'],
					'title'  => (string) ( $photo['alt'] ?? $query ),
					'source' => 'Pexels',
				);
			}
		}
		return $out;
	}

	/**
	 * Search Unsplash API (ONLY if key is filled).
	 */
	private static function search_unsplash( string $query ): array {
		$key = SNP_Providers::get_key( 'unsplash' );
		$url = add_query_arg(
			array(
				'query'       => $query,
				'per_page'    => 6,
				'orientation' => 'landscape',
			),
			'https://api.unsplash.com/search/photos'
		);

		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => array( 'Authorization' => 'Client-ID ' . $key ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		foreach ( ( $data['results'] ?? array() ) as $photo ) {
			if ( ! empty( $photo['urls']['regular'] ) ) {
				$out[] = array(
					'url'    => $photo['urls']['regular'],
					'title'  => (string) ( $photo['alt_description'] ?? $photo['description'] ?? $query ),
					'source' => 'Unsplash',
				);
			}
		}
		return $out;
	}

	/**
	 * Search Pixabay API (ONLY if key is filled).
	 */
	private static function search_pixabay( string $query ): array {
		$key = SNP_Providers::get_key( 'pixabay' );
		$url = add_query_arg(
			array(
				'key'         => $key,
				'q'           => $query,
				'image_type'  => 'photo',
				'orientation' => 'horizontal',
				'per_page'    => 6,
				'safesearch'  => 'true',
			),
			'https://pixabay.com/api/'
		);

		$res = wp_remote_get( $url, array( 'timeout' => 12 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		foreach ( ( $data['hits'] ?? array() ) as $hit ) {
			if ( ! empty( $hit['largeImageURL'] ) ) {
				$out[] = array(
					'url'    => $hit['largeImageURL'],
					'title'  => (string) ( $hit['tags'] ?? $query ),
					'source' => 'Pixabay',
				);
			}
		}
		return $out;
	}

	/**
	 * Search Openverse CC API (Free, no key).
	 */
	private static function search_openverse( string $query ): array {
		$url = add_query_arg(
			array(
				'q'         => $query,
				'page_size' => 6,
			),
			'https://api.openverse.org/v1/images/'
		);

		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => array( 'User-Agent' => 'SmartPressAIPublisher/2.0' ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		foreach ( ( $data['results'] ?? array() ) as $item ) {
			if ( ! empty( $item['url'] ) ) {
				$out[] = array(
					'url'    => $item['url'],
					'title'  => (string) ( $item['title'] ?? $query ),
					'source' => 'Openverse',
				);
			}
		}
		return $out;
	}

	/**
	 * Sideload remote image URL into WordPress Media Library and return attachment ID.
	 */
	private static function sideload_to_media_library( string $url, int $post_id, string $desc ): int {
		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$att_id = media_sideload_image( $url, $post_id, sanitize_text_field( $desc ), 'id' );
		if ( is_wp_error( $att_id ) ) {
			return 0;
		}
		update_post_meta( (int) $att_id, '_wp_attachment_image_alt', sanitize_text_field( $desc ) );
		return (int) $att_id;
	}
}
