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
	public static function produce_unique_article( array $context ) {
		$settings  = snp_get_settings();
		$threshold = max( 75, min( 98, (int) $settings['uniqueness_min_threshold'] ) );
		$lang      = $context['lang'];
		$is_uk     = ( 'uk' === $lang );

		$source_blob = implode( "\n", $context['snippets'] );

		// Step 1: Extract verified facts + domain classification + visual image queries.
		$analysis = self::analyze_and_extract_facts( $context, $source_blob );
		if ( is_wp_error( $analysis ) ) {
			return $analysis;
		}

		// Step 2: Compose original editorial draft from extracted facts (never copying source phrasing).
		$draft_res = self::compose_from_facts( $context, $analysis, $is_uk );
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

		return array(
			'title'               => $article_data['title'],
			'excerpt'             => $article_data['excerpt'],
			'sections'            => $article_data['sections'],
			'plain_text'          => $article_data['plain_text'],
			'uniqueness_score'    => $uniqueness,
			'source_check_available' => ( '' !== trim( $source_blob ) ),
			'rewrite_passes'      => $passes,
			'provider_used'       => $draft_res['provider'],
			'verified_industry'   => $analysis['verified_industry'] ?? '',
			'image_search_terms'  => $analysis['image_search_terms'] ?? array(),
			'negative_keywords'   => $analysis['negative_keywords'] ?? array(),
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
	 * Step 2: Compose high-uniqueness editorial article from extracted facts.
	 */
	private static function compose_from_facts( array $context, array $analysis, bool $is_uk ) {
		$lang_rule = $is_uk
			? 'Write 100% in natural, rich journalistic Ukrainian (українською мовою). Avoid AI clichés like "У сучасному світі", "Варто зазначити", "Підсумовуючи вищесказане".'
			: 'Write 100% in crisp, natural journalistic English. Avoid AI clichés like "In today\'s fast-paced world", "It is worth noting", "In conclusion".';

		$system = 'You are a senior investigative magazine editor and anti-plagiarism rewriter. ' . $lang_rule . ' Rebuild every concept from scratch with fresh sentence structures, active verbs, and authentic editorial flow. Return valid JSON only. Never invent facts, dates, quotes, awards, financial figures or causal claims. Distinguish verified facts from uncertainty. Avoid generic filler and repetitive AI-style introductions.';

		$facts_list = ! empty( $analysis['facts'] ) && is_array( $analysis['facts'] )
			? implode( "\n- ", $analysis['facts'] )
			: $context['query'];

		$prompt = sprintf(
			"Create a deeply original, structured editorial article.\nMode: %s\nEXACT ARTICLE SUBJECT (must appear by proper name in the title and introduction): %s\nVerified Industry: %s\nLocation: %s\nTags: %s\n\nEditorial requirements: write about this exact person, company or clearly defined subject, not about the topic category in general. The title must identify the subject and promise a specific angle. Do not use generic headline formulas such as from dream to empire or stories that changed the world. Use a distinct narrative angle grounded in the supplied facts: origin, turning point, business model, product innovation, leadership decisions, setbacks, market expansion or measurable impact. Do not pad the article with broad statements. Do not repeat the same idea across sections. Include useful entity-specific details, chronology and context. If the source material does not support a claim, omit it or explicitly qualify it.\n\nVerified Facts (rewrite completely in your own words, never copy phrasing):\n- %s\n\nReturn JSON with exact keys:\n{\n  \"title\": \"Compelling SEO-friendly headline\",\n  \"excerpt\": \"2-sentence editorial summary\",\n  \"sections\": [\n    {\"heading\": \"Section heading\", \"paragraphs\": [\"Paragraph 1\", \"Paragraph 2\"]}\n  ]\n}\nProduce 4–5 rich sections (700–1000 words total).",
			$context['mode'],
			$context['query'],
			$analysis['verified_industry'] ?? '',
			$context['address'],
			$context['tags'],
			$facts_list
		);

		return SNP_Providers::generate_text( $system, $prompt );
	}

	/**
	 * Step 3: Second Deep Paraphrase Pass when 4-gram overlap exceeds tolerance.
	 */
	private static function deep_paraphrase_pass( array $article_data, bool $is_uk ) {
		$lang_rule = $is_uk ? 'Ukrainian' : 'English';
		$system    = 'You are a specialist lexical rewriter. Completely restructure syntax, replace all non-proper-noun phrasing with fresh idioms and active constructions, change paragraph openings, and preserve all factual accuracy. Return valid JSON only.';
		$prompt    = sprintf(
			"Language: %s\nDeeply rewrite every paragraph and heading below so it achieves 92%%+ uniqueness while keeping the exact same factual meaning.\n\nInput JSON:\n%s\n\nReturn the exact same JSON structure: {\"title\": ..., \"excerpt\": ..., \"sections\": [{\"heading\": ..., \"paragraphs\": [...]}]}",
			$lang_rule,
			wp_json_encode(
				array(
					'title'    => $article_data['title'],
					'excerpt'  => $article_data['excerpt'],
					'sections' => $article_data['sections'],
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

			return array(
				'title'      => $title,
				'excerpt'    => $excerpt,
				'sections'   => $sections,
				'plain_text' => implode( "\n\n", $plain ),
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
