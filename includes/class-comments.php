<?php
/**
 * AI-assisted comment drafting for existing and newly generated posts.
 *
 * @package Ai_Mass_Article_Creator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Comments {

	/**
	 * Generate clearly attributed AI comment drafts and save them as pending.
	 *
	 * @param int    $post_id Existing or newly generated post ID.
	 * @param int    $count   Number of comment drafts.
	 * @param string $style   Requested discussion style.
	 * @return array|WP_Error
	 */
	public static function generate_for_post( int $post_id, int $count = 3, string $style = 'discussion' ) {
		$post = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ) {
			return new WP_Error( 'snp_comments_invalid_post', 'Стаття не знайдена або має непідтримуваний статус.' );
		}

		if ( ! SNP_UAPM_Billing::can_generate_article() ) {
			return new WP_Error( 'snp_comments_access', 'Пробний період завершено. Активуйте PRO для генерації.' );
		}

		$count = max( 1, min( 5, $count ) );
		$styles = array(
			'supportive'  => 'Доброзичливі та схвальні, але без перебільшень.',
			'question'    => 'Коментарі з доречними запитаннями до автора.',
			'discussion' => 'Змістовні коментарі, що розвивають тему та запрошують до обговорення.',
			'neutral'     => 'Нейтральні, інформативні та природні за тоном.',
		);
		if ( ! isset( $styles[ $style ] ) ) {
			$style = 'discussion';
		}

		$lang = snp_get_site_output_language();
		$language = 'uk' === $lang ? 'українською мовою' : 'English';
		$content = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		$content = trim( preg_replace( '/\s+/', ' ', $content ) );
		$content = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, 7000 ) : substr( $content, 0, 7000 );

		$system = 'Ти допомагаєш редакції підготувати змістовні редакційні коментарі до статей. Не видавай їх за особистий досвід читачів, не вигадуй особисті історії, факти чи події. Поверни лише коректний JSON-масив рядків без Markdown.';
		$prompt = sprintf(
			"Підготуй рівно %d різних коментарів до статті мовою %s. Стиль: %s. Кожен коментар має бути змістовним, прив'язаним до тексту статті, 1–3 речення. Не повторюй заголовок, не використовуй рекламні заклики, не додавай вигаданих особистих історій. Поверни лише JSON-масив рядків.\n\nЗаголовок: %s\n\nТекст статті:\n%s",
			$count,
			$language,
			$styles[ $style ],
			$post->post_title,
			$content
		);

		$generated = SNP_Providers::generate_text( $system, $prompt );
		if ( is_wp_error( $generated ) ) {
			return $generated;
		}

		$raw = trim( (string) ( $generated['text'] ?? '' ) );
		$raw = preg_replace( '/^\x60\x60\x60(?:json)?\s*|\s*\x60\x60\x60$/i', '', $raw );
		$items = json_decode( $raw, true );

		if ( ! is_array( $items ) ) {
			$items = preg_split( '/\r\n|\r|\n/', $raw );
		}

		$created = array();
		$seen = array();
		foreach ( $items as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$comment = trim( sanitize_textarea_field( $item ) );
			$key = md5( strtolower( $comment ) );
			if ( '' === $comment || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$comment_author = ( 'uk' === $lang ) ? sprintf( 'Читач №%04d', wp_rand( 1000, 9999 ) ) : sprintf( 'Reader #%04d', wp_rand( 1000, 9999 ) );
			$comment_id = wp_insert_comment(
				array(
					'comment_post_ID'      => $post_id,
					'comment_author'       => $comment_author,
					'comment_author_email' => '',
					'comment_author_url'   => '',
					'comment_content'      => $comment,
					'comment_type'         => '',
					'comment_parent'       => 0,
					'user_id'              => 0,
					'comment_approved'     => 1,
					'comment_agent'        => 'AI Mass Article Creator',
				)
			);

			if ( $comment_id ) {
				$created[] = array(
					'id'      => (int) $comment_id,
					'content' => $comment,
				);
			}
			if ( count( $created ) >= $count ) {
				break;
			}
		}

		if ( empty( $created ) ) {
			return new WP_Error( 'snp_comments_empty', 'AI не повернув коментарі у придатному форматі. Спробуйте ще раз.' );
		}

		return array(
			'post_id'  => $post_id,
			'post_title' => get_the_title( $post_id ),
			'created'  => $created,
			'count'    => count( $created ),
			'status'   => 'publish',
		);
	}
}
