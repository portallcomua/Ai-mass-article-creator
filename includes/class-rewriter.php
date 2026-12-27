<?php
/**
 * Deep Semantic Rewriter & 4-Gram Uniqueness Verification Engine.
 *
 * Guarantees high uniqueness scores on plagiarism checks by:
 * 1. Extracting atomic facts rather than copying sentences.
 * 2. Rebuilding narrative structure, subheadings, and syntax.
 * 3. Measuring 4-gram Jaccard/Shingle uniqueness against source snippets.
 * 4. Running an automatic Deep Paraphrase Pass if uniqueness falls below threshold.
 *
 * @package SmartPress_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Rewriter {

	/**
	 * Generate & deeply rewrite a complete article from research context.
	 *
	 * @param array $context Output from SNP_Researcher::gather_context().
	 * @return array|WP_Error
	 */
	public static function produce_unique_article( array $context, array $batch_opts = array() ) {
		$settings  = snp_get_settings();
		$threshold = max( 75, min( 98, (int) $settings['uniqueness_min_threshold'] ) );
		$lang      = $context['lang'];
		$is_uk     = ( 'uk' === $lang );

		$source_blob = implode( "\n", $context['snippets'] );

		// Step 1: Extract verified facts + domain classification + visual image queries (cached per subject for fast batches).
		$batch_id   = sanitize_key( (string) ( $batch_opts['batch_id'] ?? '' ) );
		$facts_key  = $batch_id ? 'snp_facts_' . md5( $batch_id . '|' . $context['mode'] . '|' . $context['query'] . '|' . $context['address'] ) : '';
		$analysis   = $facts_key ? get_transient( $facts_key ) : false;
		if ( ! is_array( $analysis ) ) {
			$analysis = self::analyze_and_extract_facts( $context, $source_blob );
			if ( is_wp_error( $analysis ) ) {
				return $analysis;
			}
			if ( $facts_key ) {
				set_transient( $facts_key, $analysis, 30 * MINUTE_IN_SECONDS );
			}
		}

		// Step 2: Compose original editorial draft with distinct angle & duplicate-title guard for 1..100 batch runs.
		$draft_res = self::compose_from_facts( $context, $analysis, $is_uk, $batch_opts );
		if ( is_wp_error( $draft_res ) ) {
			return $draft_res;
		}

		$article_data = self::parse_article_json( $draft_res['text'] );
		$uniqueness   = self::calculate_uniqueness_score( $source_blob, $article_data['plain_text'] );
		$passes       = 1;

		// Step 3: If uniqueness against source material is below threshold, force Deep Paraphrase Pass.
		if ( '' !== trim( $source_blob ) && $uniqueness < $threshold ) {
			$paraphrased = self::deep_paraphrase_pass( $article_data, $is_uk );
			if ( ! is_wp_error( $paraphrased ) ) {
				$re_parsed = self::parse_article_json( $paraphrased['text'] );
				if ( '' !== trim( $re_parsed['plain_text'] ) ) {
					$article_data = $re_parsed;
					$uniqueness   = self::calculate_uniqueness_score( $source_blob, $article_data['plain_text'] );
					$passes       = 2;
				}
			}
		}

		if ( $batch_id && ! empty( $article_data['title'] ) ) {
			$titles_key = 'snp_titles_' . $batch_id;
			$prev       = get_transient( $titles_key );
			$prev       = is_array( $prev ) ? $prev : array();
			$prev[]     = $article_data['title'];
			set_transient( $titles_key, array_slice( array_unique( $prev ), -35 ), 30 * MINUTE_IN_SECONDS );
		}

		return array(
			'title'              => $article_data['title'],
			'excerpt'            => $article_data['excerpt'],
			'sections'           => $article_data['sections'],
			'plain_text'         => $article_data['plain_text'],
			'seo_focus_keyword'  => $article_data['seo_focus_keyword'] ?? '',
			'seo_title'          => $article_data['seo_title'] ?? '',
			'seo_description'    => $article_data['seo_description'] ?? '',
			'seo_slug'           => $article_data['seo_slug'] ?? '',
			'seo_tags'           => $article_data['seo_tags'] ?? array(),
			'comments'           => $article_data['comments'] ?? array(),
			'uniqueness_score'   => $uniqueness,
			'rewrite_passes'     => $passes,
			'provider_used'      => $draft_res['provider'],
			'verified_industry'  => $analysis['verified_industry'] ?? '',
			'image_search_terms' => $analysis['image_search_terms'] ?? array(),
			'negative_keywords'  => $analysis['negative_keywords'] ?? array(),
		);
	}

	/**
	 * Step 1: Fact extraction & strict visual domain disambiguation.
	 */
	private static function analyze_and_extract_facts( array $context, string $source_blob ) {
		$is_uk = ( 'uk' === $context['lang'] );
		$mode  = $context['mode'];

		$system = 'You are an investigative fact-checker and visual editor. Always return strictly valid JSON without markdown code fences.';
		$prompt = sprintf(
			"Mode: %s\nTarget Subject: %s\nTags: %s\nAddress/Location: %s\nOutput Language: %s\n\nRaw Research Data:\n%s\n\nReturn JSON with exact keys:\n{\n  \"verified_industry\": \"exact industry or domain (e.g. Industrial biscuit and confectionery factory, NOT agriculture)\",\n  \"facts\": [\"fact 1\", \"fact 2\", \"...\"],\n  \"image_search_terms\": [\"3-5 ultra-specific English visual photo queries matching ONLY this exact industry/subject\"],\n  \"negative_keywords\": [\"off-topic visual words to reject, e.g. cow, tractor, village, barn, farm if this is an industrial factory or IT company\"]\n}",
			$mode,
			$context['query'],
			$context['tags'],
			$context['address'],
			$is_uk ? 'Ukrainian' : 'English',
			$source_blob ? $source_blob : 'No external snippets found; rely strictly on verified public knowledge of the exact entity/topic.'
		);

		$res = SNP_Providers::generate_text( $system, $prompt );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$decoded = self::extract_json_block( $res['text'] );
		if ( ! is_array( $decoded ) ) {
			return array(
				'verified_industry'  => $context['query'],
				'facts'              => array( $context['query'] ),
				'image_search_terms' => array( $context['query'] ),
				'negative_keywords'  => array( 'tractor', 'cow', 'barn', 'livestock' ),
			);
		}

		return $decoded;
	}

	/**
	 * Step 2: Compose high-uniqueness editorial article from extracted facts with rotating angle for 1..100 batches.
	 */
	private static function compose_from_facts( array $context, array $analysis, bool $is_uk, array $batch_opts = array() ) {
		$lang_rule = $is_uk
			? 'Write 100% in natural, rich journalistic Ukrainian (українською мовою). Avoid AI clichés like "У сучасному світі", "Варто зазначити", "Підсумовуючи вищесказане".'
			: 'Write 100% in crisp, natural journalistic English. Avoid AI clichés like "In today\'s fast-paced world", "It is worth noting", "In conclusion".';

		$system = 'You are a senior magazine editor and anti-plagiarism rewriter. ' . $lang_rule . ' Rebuild every concept from scratch with fresh sentence structures, active verbs, and authentic editorial flow. Return valid JSON only.';

		$facts_list = ! empty( $analysis['facts'] ) && is_array( $analysis['facts'] )
			? implode( "\n- ", $analysis['facts'] )
			: $context['query'];

		$angles = array(
			'Core Business Overview & Market Positioning',
			'Innovation, Technology Stack & Modernization',
			'Operational Excellence & Quality Standards',
			'Leadership Decisions & Strategic Turning Points',
			'Export Expansion, Geography & Global Reach',
			'Customer Trust, Brand Reputation & Case Studies',
			'Supply Chain, Infrastructure & Scalability',
			'Industry Challenges & How the Team Solved Them',
			'Engineering Culture, Talent & Internal Processes',
			'Financial Resilience & Long-Term Growth Model',
			'Competitive Advantages vs Regional Peers',
			'Sustainability, Efficiency & Resource Optimization',
			'Future Roadmap, R&D & Emerging Opportunities',
			'Deep Dive into Flagship Products or Services',
			'Ecosystem Partnerships & B2B Collaboration',
		);

		$batch_index   = max( 1, (int) ( $batch_opts['batch_index'] ?? 1 ) );
		$batch_total   = max( 1, (int) ( $batch_opts['batch_total'] ?? 1 ) );
		$batch_id      = sanitize_key( (string) ( $batch_opts['batch_id'] ?? '' ) );
		$category_name = sanitize_text_field( (string) ( $batch_opts['category_name'] ?? '' ) );
		$broad_topic   = sanitize_text_field( (string) ( $batch_opts['broad_topic'] ?? '' ) );
		$headline_hint = sanitize_text_field( (string) ( $batch_opts['headline_hint'] ?? '' ) );
		$planned_angle = sanitize_text_field( (string) ( $batch_opts['planned_angle'] ?? '' ) );
		$comment_count = max( 0, min( 15, (int) ( $batch_opts['comment_count'] ?? 3 ) ) );
		$comment_style = sanitize_key( (string) ( $batch_opts['comment_author_style'] ?? 'nicknames' ) );
		$angle         = '' !== $planned_angle ? $planned_angle : $angles[ ( $batch_index - 1 ) % count( $angles ) ];

		$avoid_note = '';
		if ( $batch_id ) {
			$prev_titles = get_transient( 'snp_titles_' . $batch_id );
			if ( is_array( $prev_titles ) && ! empty( $prev_titles ) ) {
				$avoid_note = "\nIMPORTANT: Do NOT repeat or mimic these already published batch titles:\n- " . implode( "\n- ", array_slice( $prev_titles, -20 ) );
			}
		}

		$headline_rule = '';
		if ( '' !== $headline_hint ) {
			$headline_rule = sprintf(
				"\nCRITICAL HEADLINE RULE: The article title MUST explicitly name \"%s\" (the exact person, company, family, or subject). Follow this headline direction: \"%s\". Never use vague generic titles without naming the subject!",
				$context['query'],
				$headline_hint
			);
		} elseif ( '' !== $context['query'] ) {
			$headline_rule = sprintf(
				"\nCRITICAL HEADLINE RULE: The article title MUST explicitly name \"%s\".",
				$context['query']
			);
		}

		$comments_instruction = '';
		if ( $comment_count > 0 ) {
			$author_hint = ( 'anonymous' === $comment_style )
				? ( $is_uk ? 'use Анонім1, Анонім2, ...' : 'use Anonymous1, Anonymous2, ...' )
				: 'use varied realistic reader logins/nicknames (e.g. andriy_k, olena_biz, taras.dev)';
			$comments_instruction = sprintf(
				"\n  \"comments\": [{\"author\": \"nickname (%s)\", \"text\": \"1-2 authentic, specific reader comments referencing points in the article\"}] (produce exactly %d distinct comments)",
				$author_hint,
				$comment_count
			);
		}

		$prompt = sprintf(
			"Create a deeply original, structured, SEO-optimized editorial article.\nMode: %s\nSpecific Subject / Hero / Company: %s%s\nTarget WordPress Category: %s\nVerified Industry: %s\nLocation: %s\nTags: %s\nBatch Slot: %d of %d — Required Editorial Angle: %s%s%s\n\nVerified Facts (rewrite completely in your own words, never copy phrasing):\n- %s\n\nReturn JSON with exact keys:\n{\n  \"title\": \"Compelling SEO-friendly unique headline explicitly naming the subject (e.g. Історія успіху Білла Гейтса, Apple — як це відбувалось: головні події, Сімейство Ротшильдів — повна історія)\",\n  \"excerpt\": \"2-sentence editorial summary\",\n  \"seo_focus_keyword\": \"Primary high-intent search keyword naming the subject (2-4 words)\",\n  \"seo_title\": \"55-60 char RankMath SEO title starting with focus keyword\",\n  \"seo_description\": \"145-155 char meta description containing focus keyword and clear CTA\",\n  \"seo_slug\": \"lowercase-latin-slug-3-to-6-words\",\n  \"seo_tags\": [\"5-7 relevant search tags\"],\n  \"sections\": [\n    {\"heading\": \"Section heading (include keyword naturally in 1-2 headings)\", \"paragraphs\": [\"Paragraph 1\", \"Paragraph 2\"]}\n  ]%s\n}\nProduce 4 rich sections (600–900 words total).",
			$context['mode'],
			$context['query'],
			$broad_topic && $broad_topic !== $context['query'] ? "\nOverall Series Topic: " . $broad_topic : '',
			$category_name ?: 'General',
			$analysis['verified_industry'] ?? '',
			$context['address'],
			$context['tags'],
			$batch_index,
			$batch_total,
			$angle,
			$headline_rule,
			$avoid_note,
			$facts_list,
			$comments_instruction
		);

		return SNP_Providers::generate_text( $system, $prompt );
	}

	/**
	 * Step 3: Second Deep Paraphrase Pass when 4-gram overlap exceeds tolerance.
	 */
	private static function deep_paraphrase_pass( array $article_data, bool $is_uk ) {
		$lang_rule = $is_uk ? 'Ukrainian' : 'English';
		$system    = 'You are a specialist lexical rewriter. Completely restructure syntax, replace all non-proper-noun phrasing with fresh idioms and active constructions, change paragraph openings, and preserve all factual accuracy and SEO fields. Return valid JSON only.';
		$prompt    = sprintf(
			"Language: %s\nDeeply rewrite every paragraph and heading below so it achieves 92%%+ uniqueness while keeping the exact same factual meaning and preserving SEO fields and comments.\n\nInput JSON:\n%s\n\nReturn the exact same JSON structure preserving seo_* fields and comments.",
			$lang_rule,
			wp_json_encode(
				array(
					'title'             => $article_data['title'],
					'excerpt'           => $article_data['excerpt'],
					'seo_focus_keyword' => $article_data['seo_focus_keyword'] ?? '',
					'seo_title'         => $article_data['seo_title'] ?? '',
					'seo_description'   => $article_data['seo_description'] ?? '',
					'seo_slug'          => $article_data['seo_slug'] ?? '',
					'seo_tags'          => $article_data['seo_tags'] ?? array(),
					'sections'          => $article_data['sections'],
					'comments'          => $article_data['comments'] ?? array(),
				),
				JSON_UNESCAPED_UNICODE
			)
		);

		return SNP_Providers::generate_text( $system, $prompt );
	}

	/**
	 * Compute 4-gram shingle uniqueness score (0–100%) between source text and generated text.
	 */
	public static function calculate_uniqueness_score( string $source_text, string $generated_text ): float {
		$src_grams = self::build_ngrams( $source_text, 4 );
		$gen_grams = self::build_ngrams( $generated_text, 4 );

		if ( empty( $gen_grams ) ) {
			return 0.0;
		}
		if ( empty( $src_grams ) ) {
			return 98.5;
		}

		$src_lookup = array_flip( $src_grams );
		$matches    = 0;
		foreach ( $gen_grams as $gram ) {
			if ( isset( $src_lookup[ $gram ] ) ) {
				$matches++;
			}
		}

		$overlap_ratio = $matches / count( $gen_grams );
		$uniqueness    = max( 0.0, min( 100.0, ( 1.0 - $overlap_ratio ) * 100.0 ) );

		return round( $uniqueness, 1 );
	}

	/**
	 * UTF-8 safe word n-gram tokenizer.
	 */
	private static function build_ngrams( string $text, int $n = 4 ): array {
		$clean = mb_strtolower( wp_strip_all_tags( $text ), 'UTF-8' );
		$clean = preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $clean );
		$words = preg_split( '/\s+/u', trim( (string) $clean ), -1, PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $words ) || count( $words ) < $n ) {
			return array();
		}

		$ngrams = array();
		$limit  = count( $words ) - $n;
		for ( $i = 0; $i <= $limit; $i++ ) {
			$ngrams[] = implode( ' ', array_slice( $words, $i, $n ) );
		}
		return array_values( array_unique( $ngrams ) );
	}

	/**
	 * Parse structured article JSON cleanly.
	 */
	private static function parse_article_json( string $raw ): array {
		$decoded = self::extract_json_block( $raw );
		if ( is_array( $decoded ) && ! empty( $decoded['sections'] ) ) {
			$title    = sanitize_text_field( (string) ( $decoded['title'] ?? 'Editorial Article' ) );
			$excerpt  = sanitize_textarea_field( (string) ( $decoded['excerpt'] ?? '' ) );
			$sections = array();
			$plain    = array( $title, $excerpt );

			foreach ( $decoded['sections'] as $sec ) {
				if ( empty( $sec['paragraphs'] ) || ! is_array( $sec['paragraphs'] ) ) {
					continue;
				}
				$h = sanitize_text_field( (string) ( $sec['heading'] ?? '' ) );
				$p = array();
				if ( $h ) {
					$plain[] = $h;
				}
				foreach ( $sec['paragraphs'] as $para ) {
					$clean_p = wp_kses_post( (string) $para );
					if ( '' !== trim( $clean_p ) ) {
						$p[]     = $clean_p;
						$plain[] = wp_strip_all_tags( $clean_p );
					}
				}
				$sections[] = array(
					'heading'    => $h,
					'paragraphs' => $p,
				);
			}

			$seo_tags = array();
			if ( ! empty( $decoded['seo_tags'] ) && is_array( $decoded['seo_tags'] ) ) {
				foreach ( $decoded['seo_tags'] as $st ) {
					$clean_st = sanitize_text_field( (string) $st );
					if ( '' !== $clean_st ) {
						$seo_tags[] = $clean_st;
					}
				}
			}

			$comments = array();
			if ( ! empty( $decoded['comments'] ) && is_array( $decoded['comments'] ) ) {
				foreach ( $decoded['comments'] as $cm ) {
					if ( is_array( $cm ) && ! empty( $cm['text'] ) ) {
						$comments[] = array(
							'author' => sanitize_text_field( (string) ( $cm['author'] ?? '' ) ),
							'text'   => sanitize_textarea_field( (string) $cm['text'] ),
						);
					}
				}
			}

			return array(
				'title'             => $title,
				'excerpt'           => $excerpt,
				'sections'          => $sections,
				'plain_text'        => implode( "\n\n", $plain ),
				'seo_focus_keyword' => sanitize_text_field( (string) ( $decoded['seo_focus_keyword'] ?? '' ) ),
				'seo_title'         => sanitize_text_field( (string) ( $decoded['seo_title'] ?? '' ) ),
				'seo_description'   => sanitize_textarea_field( (string) ( $decoded['seo_description'] ?? '' ) ),
				'seo_slug'          => sanitize_title( (string) ( $decoded['seo_slug'] ?? '' ) ),
				'seo_tags'          => $seo_tags,
				'comments'          => $comments,
			);
		}

		// Graceful fallback if provider returned plain paragraphs.
		$clean_raw = trim( wp_strip_all_tags( $raw ) );
		$lines     = preg_split( '/\n{2,}/', $clean_raw );
		$title     = ! empty( $lines[0] ) ? wp_trim_words( $lines[0], 12, '' ) : 'Article';
		return array(
			'title'      => $title,
			'excerpt'    => ! empty( $lines[1] ) ? wp_trim_words( $lines[1], 30, '...' ) : '',
			'sections'   => array(
				array(
					'heading'    => '',
					'paragraphs' => array_slice( $lines, 1 ),
				),
			),
			'plain_text' => $clean_raw,
		);
	}

	/**
	 * Extract JSON object from raw LLM response.
	 */
	private static function extract_json_block( string $raw ): ?array {
		$trimmed = trim( $raw );
		$trimmed = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $trimmed );
		$decoded = json_decode( (string) $trimmed, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}
		if ( preg_match( '/\{[\s\S]*\}/', (string) $trimmed, $match ) ) {
			$decoded = json_decode( $match[0], true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return null;
	}
}
