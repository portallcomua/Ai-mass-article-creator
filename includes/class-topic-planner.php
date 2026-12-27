<?php
/**
 * Automatic Broad-Topic Expansion Planner.
 *
 * Allows entering ONE broad topic (e.g. "Історії успіху відомих компаній" or
 * "Біографії відомих мільярдерів") with count = 1..100 without typing 30 lines manually.
 * Expands the topic into N unique, named subjects (people, companies, families, events)
 * with explicit headline directions so every generated article and its photos match
 * a distinct real hero/company.
 *
 * @package Ai_Mass_Article_Creator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Topic_Planner {

	const CHUNK_SIZE = 35;

	/**
	 * Plan N unique sub-topics / named entities from a single broad topic or company name.
	 *
	 * @param string $broad_topic User input topic or enterprise name.
	 * @param int    $count       Desired article count (1..100).
	 * @param array  $opts        ['mode' => 'topic'|'company', 'tags' => string, 'address' => string, 'lang' => 'uk'|'en'].
	 * @return array|WP_Error List of ['subject' => string, 'headline_hint' => string, 'angle' => string]
	 */
	public static function plan_subtopics( string $broad_topic, int $count, array $opts = array() ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 );
		}

		$broad_topic = trim( sanitize_text_field( $broad_topic ) );
		$count       = max( 1, min( 100, $count ) );
		$mode        = ( isset( $opts['mode'] ) && 'company' === $opts['mode'] ) ? 'company' : 'topic';
		$tags        = sanitize_text_field( (string) ( $opts['tags'] ?? '' ) );
		$address     = sanitize_text_field( (string) ( $opts['address'] ?? '' ) );
		$lang        = ( isset( $opts['lang'] ) && 'uk' === $opts['lang'] ) ? 'uk' : 'en';
		$is_uk       = ( 'uk' === $lang );

		if ( '' === $broad_topic ) {
			return new WP_Error(
				'snp_empty_topic',
				$is_uk ? 'Вкажіть загальну тему або назву підприємства.' : 'Please enter a broad topic or company name.'
			);
		}

		if ( 1 === $count ) {
			return array(
				array(
					'subject'       => $broad_topic,
					'headline_hint' => $broad_topic,
					'angle'         => $is_uk ? 'Повний огляд і ключові події' : 'Complete overview and key milestones',
				),
			);
		}

		$planned    = array();
		$seen_names = array();
		$attempts   = 0;

		while ( count( $planned ) < $count && $attempts < 5 ) {
			$attempts++;
			$remaining = $count - count( $planned );
			$take      = min( self::CHUNK_SIZE, $remaining );

			$exclude_list = array_map(
				function ( $item ) {
					return $item['subject'];
				},
				$planned
			);

			$batch = self::request_chunk( $broad_topic, $take, $mode, $tags, $address, $is_uk, $exclude_list );
			if ( is_wp_error( $batch ) ) {
				if ( empty( $planned ) ) {
					return $batch;
				}
				break;
			}

			$added_this_round = 0;
			foreach ( $batch as $item ) {
				if ( count( $planned ) >= $count ) {
					break;
				}
				$norm = mb_strtolower( trim( $item['subject'] ), 'UTF-8' );
				if ( '' === $norm ) {
					continue;
				}
				// For company mode on a single enterprise, allow the same company name across distinct headline hints.
				$dedup_key = ( 'company' === $mode )
					? mb_strtolower( trim( $item['headline_hint'] ), 'UTF-8' )
					: $norm;

				if ( isset( $seen_names[ $dedup_key ] ) ) {
					continue;
				}
				$seen_names[ $dedup_key ] = true;
				$planned[]                = $item;
				$added_this_round++;
			}

			if ( 0 === $added_this_round ) {
				break;
			}
		}

		if ( empty( $planned ) ) {
			return new WP_Error(
				'snp_planner_empty',
				$is_uk ? 'Не вдалося сформувати список підтем. Перевірте API-ключ AI у налаштуваннях.' : 'Could not plan sub-topics. Please verify your AI API key.'
			);
		}

		return array_slice( $planned, 0, $count );
	}

	/**
	 * Request one chunk of planned subjects from the active AI provider.
	 */
	private static function request_chunk(
		string $broad_topic,
		int $take,
		string $mode,
		string $tags,
		string $address,
		bool $is_uk,
		array $exclude_list
	) {
		$lang_name = $is_uk ? 'Ukrainian' : 'English';
		$system    = 'You are a chief editorial planner. Return strictly valid JSON only (no markdown fences, no commentary). Every item must represent a real, concrete, specific person, company, family, brand, event, or clear sub-topic — NEVER generic placeholders like "Part 1" or "Case #2".';

		$exclude_block = '';
		if ( ! empty( $exclude_list ) ) {
			$exclude_block = "\nDo NOT repeat any of these already selected subjects/headlines:\n- " . implode( "\n- ", array_slice( $exclude_list, -60 ) );
		}

		if ( 'company' === $mode ) {
			$prompt = sprintf(
				"Language: %s\nEnterprise / Query: \"%s\"\nLocation/Address: \"%s\"\nCount needed: %d\n%s\n\nDetermine whether the query names ONE specific enterprise (e.g. \"Фабрика Грона\") or a broad group of companies (e.g. \"Найвідоміші кондитерські фабрики України\").\n- If it names ONE specific company, create %d distinct editorial articles strictly about that company (history, flagship products, manufacturing tech, export, quality standards, founders, milestones, etc.), ensuring every \"headline_hint\" explicitly includes the company name.\n- If it describes a GROUP/CATEGORY of companies, list %d real, distinct companies matching the query and location, ensuring each \"headline_hint\" explicitly names that company.\n\nReturn JSON object with exact shape:\n{\n  \"items\": [\n    {\n      \"subject\": \"Exact company name\",\n      \"headline_hint\": \"Specific engaging headline explicitly naming the company (e.g. Apple — як це відбувалось: головні події)\",\n      \"angle\": \"Short unique editorial angle\"\n    }\n  ]\n}",
				$lang_name,
				$broad_topic,
				$address,
				$take,
				$exclude_block,
				$take,
				$take
			);
		} else {
			$prompt = sprintf(
				"Language: %s\nBroad Topic: \"%s\"\nTags/Context: \"%s\"\nExact count needed: %d\n%s\n\nBreak this broad topic into EXACTLY %d unique, concrete, real-world named subjects (specific billionaires, famous companies, renowned families/dynasties, iconic products, historical turning points, etc. matching the topic).\nCRITICAL: Every \"headline_hint\" MUST explicitly name WHO or WHAT the article is about — just like:\n- \"Історія успіху Білла Гейтса: від шкільного коду до створення Microsoft\"\n- \"Apple — як це відбувалось: головні події, що змінили індустрію\"\n- \"Сімейство Ротшильдів — повна історія фінансової династії\"\n\nReturn JSON object with exact shape:\n{\n  \"items\": [\n    {\n      \"subject\": \"Exact real person / company / family / entity name\",\n      \"headline_hint\": \"Compelling SEO headline explicitly naming the subject\",\n      \"angle\": \"Short unique editorial focus\"\n    }\n  ]\n}",
				$lang_name,
				$broad_topic,
				$tags,
				$take,
				$exclude_block,
				$take
			);
		}

		$res = SNP_Providers::generate_text( $system, $prompt );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$raw     = trim( (string) ( $res['text'] ?? '' ) );
		$raw     = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $raw );
		$decoded = json_decode( (string) $raw, true );

		if ( ! is_array( $decoded ) && preg_match( '/\{[\s\S]*\}/', (string) $raw, $match ) ) {
			$decoded = json_decode( $match[0], true );
		}

		if ( ! is_array( $decoded ) || empty( $decoded['items'] ) || ! is_array( $decoded['items'] ) ) {
			return new WP_Error(
				'snp_planner_parse',
				$is_uk ? 'AI повернув некоректний список підтем.' : 'AI returned an invalid sub-topics list.'
			);
		}

		$out = array();
		foreach ( $decoded['items'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$subject       = trim( sanitize_text_field( (string) ( $row['subject'] ?? '' ) ) );
			$headline_hint = trim( sanitize_text_field( (string) ( $row['headline_hint'] ?? '' ) ) );
			$angle         = trim( sanitize_text_field( (string) ( $row['angle'] ?? '' ) ) );

			if ( '' === $subject && '' === $headline_hint ) {
				continue;
			}
			if ( '' === $subject ) {
				$subject = $headline_hint;
			}
			if ( '' === $headline_hint ) {
				$headline_hint = $subject;
			}

			$out[] = array(
				'subject'       => $subject,
				'headline_hint' => $headline_hint,
				'angle'         => $angle,
			);
		}

		return $out;
	}
}
