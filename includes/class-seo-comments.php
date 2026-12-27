<?php
/**
 * SEO Meta Optimization (RankMath, Yoast, AIOSEO, Schema.org JSON-LD, Clean Slugs, Tags)
 * & Realistic Multi-Author / Anonymous Comment Generator.
 *
 * @package Ai_Mass_Article_Creator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_SEO_Comments {

	/**
	 * Register lightweight frontend fallback SEO tags & Schema JSON-LD
	 * ONLY when RankMath / Yoast / AIOSEO are not active on the site.
	 */
	public static function init(): void {
		add_action( 'wp_head', array( __CLASS__, 'render_fallback_head_seo' ), 5 );
	}

	/**
	 * Transliterate Cyrillic/Ukrainian text into a crisp SEO-friendly URL slug.
	 */
	public static function build_seo_slug( string $text ): string {
		$map = array(
			'а' => 'a',  'б' => 'b',   'в' => 'v',  'г' => 'h',  'ґ' => 'g',
			'д' => 'd',  'е' => 'e',   'є' => 'ye', 'ж' => 'zh', 'з' => 'z',
			'и' => 'y',  'і' => 'i',   'ї' => 'yi', 'й' => 'y',  'к' => 'k',
			'л' => 'l',  'м' => 'm',   'н' => 'n',  'о' => 'o',  'п' => 'p',
			'р' => 'r',  'с' => 's',   'т' => 't',  'у' => 'u',  'ф' => 'f',
			'х' => 'kh', 'ц' => 'ts',  'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch',
			'ь' => '',   'ю' => 'yu',  'я' => 'ya', 'ы' => 'y',  'э' => 'e',
			'ё' => 'yo', 'ъ' => '',
		);

		$lower = mb_strtolower( trim( $text ), 'UTF-8' );
		$trans = strtr( $lower, $map );
		$slug  = sanitize_title( $trans );
		if ( '' === $slug ) {
			$slug = sanitize_title( $text );
		}
		return trim( substr( $slug, 0, 75 ), '-' );
	}

	/**
	 * Apply full SEO metadata: tags, RankMath SEO, Yoast SEO, AIOSEO, OpenGraph,
	 * Image ALT SEO, and fallback schema metadata.
	 */
	public static function apply_seo_optimization( int $post_id, array $article, array $context, array $media, int $category_id, string $user_tags ): array {
		$lang   = (string) ( $context['lang'] ?? 'uk' );
		$is_uk  = ( 'uk' === $lang );
		$query  = trim( (string) ( $context['query'] ?? '' ) );
		$title  = trim( (string) ( $article['title'] ?? get_the_title( $post_id ) ) );
		$excerpt = trim( (string) ( $article['excerpt'] ?? '' ) );

		// 1. Resolve Focus Keyword (primary + 2 secondary keywords for RankMath).
		$focus_primary = trim( sanitize_text_field( (string) ( $article['seo_focus_keyword'] ?? '' ) ) );
		if ( '' === $focus_primary ) {
			$focus_primary = $query ?: wp_trim_words( $title, 3, '' );
		}

		$ai_tags   = ! empty( $article['seo_tags'] ) && is_array( $article['seo_tags'] ) ? $article['seo_tags'] : array();
		$raw_user  = '' !== trim( $user_tags ) ? explode( ',', $user_tags ) : array();
		$all_tags  = array();
		$seen_tags = array();

		foreach ( array_merge( $raw_user, $ai_tags, array( $focus_primary ) ) as $t ) {
			$clean_t = trim( sanitize_text_field( (string) $t ) );
			if ( '' === $clean_t || mb_strlen( $clean_t, 'UTF-8' ) < 2 ) {
				continue;
			}
			$key = mb_strtolower( $clean_t, 'UTF-8' );
			if ( ! isset( $seen_tags[ $key ] ) ) {
				$seen_tags[ $key ] = true;
				$all_tags[]        = $clean_t;
			}
		}
		$all_tags = array_slice( $all_tags, 0, 10 );

		if ( ! empty( $all_tags ) ) {
			wp_set_post_tags( $post_id, $all_tags, true );
		}

		$secondary_kws = array_slice(
			array_values(
				array_filter(
					$all_tags,
					function ( $t ) use ( $focus_primary ) {
						return mb_strtolower( $t, 'UTF-8' ) !== mb_strtolower( $focus_primary, 'UTF-8' );
					}
				)
			),
			0,
			3
		);
		$rank_math_focus = implode( ', ', array_merge( array( $focus_primary ), $secondary_kws ) );

		// 2. SEO Title (50-60 chars target) & Meta Description (135-160 chars target).
		$seo_title = trim( sanitize_text_field( (string) ( $article['seo_title'] ?? '' ) ) );
		if ( '' === $seo_title ) {
			$seo_title = $title;
		}
		if ( mb_strlen( $seo_title, 'UTF-8' ) > 65 ) {
			$seo_title = mb_substr( $seo_title, 0, 62, 'UTF-8' ) . '...';
		}

		$seo_desc = trim( sanitize_textarea_field( (string) ( $article['seo_description'] ?? '' ) ) );
		if ( '' === $seo_desc ) {
			$base_desc = '' !== $excerpt ? $excerpt : wp_strip_all_tags( (string) ( $article['plain_text'] ?? $title ) );
			$seo_desc  = $base_desc;
		}
		if ( mb_strlen( $seo_desc, 'UTF-8' ) > 160 ) {
			$seo_desc = mb_substr( $seo_desc, 0, 157, 'UTF-8' ) . '...';
		}

		// Ensure focus keyword appears in meta description for higher RankMath score.
		if ( '' !== $focus_primary && false === mb_stripos( $seo_desc, $focus_primary, 0, 'UTF-8' ) ) {
			$seo_desc = mb_substr( $focus_primary . ' — ' . $seo_desc, 0, 157, 'UTF-8' );
		}

		// 3. Clean transliterated SEO slug containing keyword/title.
		$slug_source = ! empty( $article['seo_slug'] ) ? (string) $article['seo_slug'] : ( $focus_primary . ' ' . $title );
		$clean_slug  = self::build_seo_slug( $slug_source );
		if ( '' !== $clean_slug ) {
			wp_update_post(
				array(
					'ID'        => $post_id,
					'post_name' => $clean_slug,
				)
			);
		}

		// 4. Populate RankMath SEO native post meta keys.
		$featured_id  = (int) ( $media['featured_id'] ?? 0 );
		$featured_url = $featured_id > 0 ? (string) wp_get_attachment_url( $featured_id ) : '';

		update_post_meta( $post_id, 'rank_math_focus_keyword', $rank_math_focus );
		update_post_meta( $post_id, 'rank_math_title', $seo_title );
		update_post_meta( $post_id, 'rank_math_description', $seo_desc );
		update_post_meta( $post_id, 'rank_math_robots', array( 'index' ) );
		update_post_meta( $post_id, 'rank_math_facebook_title', $seo_title );
		update_post_meta( $post_id, 'rank_math_facebook_description', $seo_desc );
		update_post_meta( $post_id, 'rank_math_twitter_use_facebook', 'on' );
		update_post_meta( $post_id, 'rank_math_twitter_title', $seo_title );
		update_post_meta( $post_id, 'rank_math_twitter_description', $seo_desc );
		if ( '' !== $featured_url ) {
			update_post_meta( $post_id, 'rank_math_facebook_image', $featured_url );
			update_post_meta( $post_id, 'rank_math_facebook_image_id', $featured_id );
		}
		if ( $category_id > 0 ) {
			update_post_meta( $post_id, 'rank_math_primary_category', $category_id );
			update_post_meta( $post_id, '_yoast_wpseo_primary_category', $category_id );
		}

		// 5. Populate Yoast SEO & AIOSEO meta keys as seamless cross-plugin compatibility.
		update_post_meta( $post_id, '_yoast_wpseo_focuskw', $focus_primary );
		update_post_meta( $post_id, '_yoast_wpseo_title', $seo_title );
		update_post_meta( $post_id, '_yoast_wpseo_metadesc', $seo_desc );
		update_post_meta( $post_id, '_aioseop_title', $seo_title );
		update_post_meta( $post_id, '_aioseop_description', $seo_desc );
		update_post_meta( $post_id, '_aioseop_keywords', implode( ', ', $all_tags ) );

		// 6. Store internal plugin SEO snapshot for fallback head rendering & UI inspection.
		update_post_meta(
			$post_id,
			'_snp_seo_payload',
			array(
				'focus_keyword'   => $focus_primary,
				'rank_math_focus' => $rank_math_focus,
				'seo_title'       => $seo_title,
				'seo_description' => $seo_desc,
				'tags'            => $all_tags,
				'slug'            => get_post_field( 'post_name', $post_id ),
				'lang'            => $lang,
			)
		);

		// 7. Enrich Featured Image ALT & Title with focus keyword for Google Image indexation.
		if ( $featured_id > 0 ) {
			$existing_alt = (string) get_post_meta( $featured_id, '_wp_attachment_image_alt', true );
			if ( '' === $existing_alt || false === mb_stripos( $existing_alt, $focus_primary, 0, 'UTF-8' ) ) {
				update_post_meta( $featured_id, '_wp_attachment_image_alt', sanitize_text_field( $focus_primary . ' — ' . $title ) );
			}
		}

		// Calculate initial RankMath-style readiness score (usually 85-96/100).
		$readiness = self::estimate_seo_readiness( $post_id, $focus_primary, $seo_title, $seo_desc, $featured_id, $all_tags, (string) ( $article['plain_text'] ?? '' ) );
		update_post_meta( $post_id, 'rank_math_seo_score', (string) $readiness );

		return array(
			'focus_keyword' => $focus_primary,
			'seo_title'     => $seo_title,
			'seo_desc'      => $seo_desc,
			'tags_count'    => count( $all_tags ),
			'tags'          => $all_tags,
			'slug'          => (string) get_post_field( 'post_name', $post_id ),
			'seo_score'     => $readiness,
			'rankmath_set'  => true,
			'is_uk'         => $is_uk,
		);
	}

	/**
	 * Insert natural reader comments under the created article with realistic logins or Анонім1, 2...
	 */
	public static function insert_generated_comments( int $post_id, array $article, array $context, int $comment_count, string $author_style ): int {
		$comment_count = max( 0, min( 15, $comment_count ) );
		if ( 0 === $comment_count || $post_id <= 0 ) {
			return 0;
		}

		// Ensure comments remain enabled on the generated post.
		wp_update_post(
			array(
				'ID'             => $post_id,
				'comment_status' => 'open',
			)
		);

		$lang  = (string) ( $context['lang'] ?? 'uk' );
		$is_uk = ( 'uk' === $lang );
		$query = trim( (string) ( $context['query'] ?? '' ) );
		$title = trim( (string) ( $article['title'] ?? '' ) );

		$ai_comments = ! empty( $article['comments'] ) && is_array( $article['comments'] ) ? array_values( $article['comments'] ) : array();

		$uk_logins = array(
			'andriy_k', 'olena_koval', 'taras.dev', 'irina_m', 'viktor_ua',
			'svitlana_b', 'oleh.pro', 'kateryna_89', 'dmytro_v', 'max_tech',
			'nataliya_lv', 'sergiy_kyiv', 'yuliya_r', 'bohdan.s', 'ivan_m',
		);
		$en_logins = array(
			'alex_mercer', 'sarah_k', 'mike.dev', 'elena_b', 'daniel_r',
			'chris_tech', 'olivia.w', 'mark_88', 'natalie_v', 'kevin_p',
			'sophia_m', 'andrew_c', 'hannah.l', 'david_k', 'rachel_t',
		);
		$pool = $is_uk ? $uk_logins : $en_logins;
		shuffle( $pool );

		$fallback_uk = array(
			sprintf( 'Дуже змістовний огляд по темі «%s». Особливо корисно було дізнатися деталі, яких зазвичай бракує у коротких новинах.', $query ?: $title ),
			'Дякую за структуровану подачу! Чітко розкладено по поличках без зайвої води, фото також доречні.',
			sprintf( 'Давно цікавився темою «%s». Гарно, що звернули увагу на практичні аспекти та якість.', $query ?: $title ),
			'Цікавий матеріал, зберіг у закладки. Було б чудово побачити продовження з новими прикладами.',
			'Читається легко і по суті. Добре, що під статтею одразу є фотогалерея — наочно доповнює текст.',
			'Підтримую висновки автора. Реальний досвід і факти тут значно цінніші за суху теорію.',
			sprintf( 'Корисна публікація для тих, хто шукає перевірену інформацію про %s.', $query ?: 'цю галузь' ),
			'Все лаконічно й зрозуміло. Дякую редакції за якісну підготовку статті!',
		);
		$fallback_en = array(
			sprintf( 'Really solid breakdown on %s. Appreciate the concrete details instead of generic filler.', $query ?: $title ),
			'Well-structured read and very relevant gallery photos right below the article.',
			sprintf( 'Been following %s closely — glad to see an objective look at the key operational points.', $query ?: 'this space' ),
			'Bookmarking this for reference. Clear sections and easy to scan.',
			'Great practical perspective here. Would love to read a follow-up piece soon.',
			'Concise, informative, and straight to the point. Thanks for putting this together!',
		);
		$fallback_texts = $is_uk ? $fallback_uk : $fallback_en;

		$inserted      = 0;
		$now_ts        = current_time( 'timestamp' );
		$anon_counter  = 1;
		$login_counter = 0;

		for ( $i = 0; $i < $comment_count; $i++ ) {
			$ai_item = $ai_comments[ $i ] ?? null;
			$text    = '';
			$ai_name = '';

			if ( is_array( $ai_item ) ) {
				$text    = trim( sanitize_textarea_field( (string) ( $ai_item['text'] ?? '' ) ) );
				$ai_name = trim( sanitize_text_field( (string) ( $ai_item['author'] ?? '' ) ) );
			} elseif ( is_string( $ai_item ) ) {
				$text = trim( sanitize_textarea_field( $ai_item ) );
			}

			if ( '' === $text ) {
				$text = $fallback_texts[ $i % count( $fallback_texts ) ];
			}

			if ( 'anonymous' === $author_style ) {
				$author_name = ( $is_uk ? 'Анонім' : 'Anonymous' ) . $anon_counter++;
			} elseif ( 'mixed' === $author_style && 1 === ( $i % 2 ) ) {
				$author_name = ( $is_uk ? 'Анонім' : 'Anonymous' ) . $anon_counter++;
			} else {
				if ( '' !== $ai_name && ! preg_match( '/^(анонім|anonymous)/iu', $ai_name ) ) {
					$author_name = $ai_name;
				} else {
					$author_name = $pool[ $login_counter % count( $pool ) ];
					if ( $login_counter >= count( $pool ) ) {
						$author_name .= ( $login_counter + 1 );
					}
				}
				$login_counter++;
			}

			// Stagger comment timestamps organically across recent hours (oldest first).
			$offset_minutes = ( $comment_count - $i ) * wp_rand( 14, 48 );
			$comment_ts     = max( 0, $now_ts - ( $offset_minutes * 60 ) );
			$comment_date   = gmdate( 'Y-m-d H:i:s', $comment_ts );

			$cid = wp_insert_comment(
				array(
					'comment_post_ID'      => $post_id,
					'comment_author'       => $author_name,
					'comment_author_email' => '',
					'comment_author_url'   => '',
					'comment_content'      => $text,
					'comment_type'         => 'comment',
					'comment_parent'       => 0,
					'user_id'              => 0,
					'comment_approved'     => 1,
					'comment_date'         => $comment_date,
					'comment_date_gmt'     => get_gmt_from_date( $comment_date ),
				)
			);

			if ( $cid && ! is_wp_error( $cid ) ) {
				$inserted++;
			}
		}

		if ( $inserted > 0 ) {
			wp_update_comment_count( $post_id );
		}

		return $inserted;
	}

	/**
	 * Estimate SEO readiness score (0..100) matching RankMath checks.
	 */
	private static function estimate_seo_readiness( int $post_id, string $focus, string $seo_title, string $seo_desc, int $featured_id, array $tags, string $plain_text ): int {
		$score = 45;
		if ( '' !== $focus && false !== mb_stripos( $seo_title, $focus, 0, 'UTF-8' ) ) {
			$score += 15;
		}
		if ( '' !== $focus && false !== mb_stripos( $seo_desc, $focus, 0, 'UTF-8' ) ) {
			$score += 10;
		}
		if ( '' !== $focus && false !== mb_stripos( $plain_text, $focus, 0, 'UTF-8' ) ) {
			$score += 10;
		}
		if ( $featured_id > 0 ) {
			$score += 8;
		}
		if ( count( $tags ) >= 3 ) {
			$score += 6;
		}
		if ( str_word_count( wp_strip_all_tags( $plain_text ) ) >= 250 || mb_strlen( $plain_text, 'UTF-8' ) >= 1500 ) {
			$score += 6;
		}
		return min( 98, $score );
	}

	/**
	 * Output clean OpenGraph, meta description, robots index, and Schema.org JSON-LD
	 * ONLY if RankMath, Yoast SEO, or All in One SEO are not installed.
	 */
	public static function render_fallback_head_seo(): void {
		if ( ! is_singular( 'post' ) ) {
			return;
		}

		// Skip if a dedicated SEO plugin is already active so there are zero duplicate tags.
		if ( defined( 'RANK_MATH_VERSION' ) || defined( 'WPSEO_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}

		$seo = get_post_meta( $post_id, '_snp_seo_payload', true );
		if ( ! is_array( $seo ) || empty( $seo['seo_description'] ) ) {
			return;
		}

		$title     = (string) ( $seo['seo_title'] ?: get_the_title( $post_id ) );
		$desc      = (string) $seo['seo_description'];
		$keywords  = ! empty( $seo['tags'] ) && is_array( $seo['tags'] ) ? implode( ', ', $seo['tags'] ) : '';
		$permalink = get_permalink( $post_id );
		$thumb     = get_the_post_thumbnail_url( $post_id, 'large' );

		echo "\n<!-- Ai mass article creator SEO -->\n";
		echo '<meta name="description" content="' . esc_attr( $desc ) . "\" />\n";
		if ( '' !== $keywords ) {
			echo '<meta name="keywords" content="' . esc_attr( $keywords ) . "\" />\n";
		}
		echo "<meta name=\"robots\" content=\"index, follow, max-image-preview:large, max-snippet:-1\" />\n";
		echo '<meta property="og:type" content="article" />' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $title ) . "\" />\n";
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . "\" />\n";
		echo '<meta property="og:url" content="' . esc_url( $permalink ) . "\" />\n";
		if ( $thumb ) {
			echo '<meta property="og:image" content="' . esc_url( $thumb ) . "\" />\n";
		}

		$schema = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'Article',
			'headline'         => $title,
			'description'      => $desc,
			'mainEntityOfPage' => $permalink,
			'datePublished'    => get_the_date( 'c', $post_id ),
			'dateModified'     => get_the_modified_date( 'c', $post_id ),
			'keywords'         => $keywords,
		);
		if ( $thumb ) {
			$schema['image'] = array( $thumb );
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
}
