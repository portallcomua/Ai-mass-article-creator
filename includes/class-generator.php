<?php
/**
 * Main Article Generation Pipeline Orchestrator.
 * Enforces Free monthly limit & Pro feature capabilities cleanly via SNP_UAPM_Billing.
 *
 * @package Ai_Mass_Article_Creator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Generator {

	/**
	 * Execute end-to-end article research, deep rewrite, image verification, and WP post creation.
	 *
	 * @param array $input ['mode', 'query', 'tags', 'address', 'status']
	 * @return array|WP_Error
	 */
	public static function create_article_post( array $input ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 );
		}

		$lang   = snp_get_site_output_language();
		$is_uk  = ( 'uk' === $lang );
		$is_pro = SNP_UAPM_Billing::is_pro_active();

		if ( ! SNP_UAPM_Billing::can_generate_article() ) {
			return new WP_Error(
				'snp_trial_expired',
				$is_uk
					? sprintf( '10-денний безкоштовний період тестування повної версії (%d днів) завершено. Оформіть Pro у вкладці «Тариф Free / PRO» для продовження роботи.', SNP_UAPM_Billing::FREE_TRIAL_DAYS )
					: sprintf( 'Your %d-day free full-featured trial has ended. Upgrade to Pro in the Free / PRO Plans tab to continue generating articles.', SNP_UAPM_Billing::FREE_TRIAL_DAYS )
			);
		}

		$mode                 = isset( $input['mode'] ) && 'company' === $input['mode'] ? 'company' : 'topic';
		$query                = sanitize_text_field( (string) ( $input['query'] ?? '' ) );
		$broad_topic          = sanitize_text_field( (string) ( $input['broad_topic'] ?? '' ) );
		$planned_subject      = sanitize_text_field( (string) ( $input['planned_subject'] ?? '' ) );
		$headline_hint        = sanitize_text_field( (string) ( $input['headline_hint'] ?? '' ) );
		$planned_angle        = sanitize_text_field( (string) ( $input['planned_angle'] ?? '' ) );
		$tags                 = sanitize_text_field( (string) ( $input['tags'] ?? '' ) );
		$address              = sanitize_text_field( (string) ( $input['address'] ?? '' ) );
		$category_id          = max( 0, (int) ( $input['category_id'] ?? 0 ) );
		$batch_id             = sanitize_key( (string) ( $input['batch_id'] ?? '' ) );
		$batch_index          = max( 1, (int) ( $input['batch_index'] ?? 1 ) );
		$batch_total          = max( 1, (int) ( $input['batch_total'] ?? 1 ) );
		$comment_count        = max( 0, min( 15, (int) ( $input['comment_count'] ?? 3 ) ) );
		$comment_author_style = in_array( $input['comment_author_style'] ?? 'nicknames', array( 'nicknames', 'anonymous', 'mixed' ), true )
			? (string) $input['comment_author_style']
			: 'nicknames';
		$enable_seo           = isset( $input['enable_seo'] ) ? (bool) $input['enable_seo'] : true;
		$status               = in_array( $input['status'] ?? 'draft', array( 'draft', 'publish', 'pending' ), true )
			? (string) $input['status']
			: 'draft';

		$effective_subject = '' !== $planned_subject ? $planned_subject : $query;

		if ( '' === $effective_subject ) {
			return new WP_Error(
				'snp_empty_query',
				$is_uk ? 'Вкажіть тему статті або назву підприємства.' : 'Please provide a topic or company name.'
			);
		}

		$category_name = '';
		if ( $category_id > 0 ) {
			$term = get_term( $category_id, 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				$category_name = $term->name;
			} else {
				$category_id = 0;
			}
		}

		// 1. Gather grounded facts for the specific planned subject (e.g., Bill Gates, Apple, Rothschild family).
		$context = SNP_Researcher::gather_context(
			array(
				'mode'     => $mode,
				'query'    => $effective_subject,
				'tags'     => $tags,
				'address'  => $address,
				'lang'     => $lang,
				'batch_id' => $batch_id,
			)
		);

		// 2. Deep semantic rewrite + named subject headline direction + SEO metadata + comments + 4-gram uniqueness check.
		$article = SNP_Rewriter::produce_unique_article(
			$context,
			array(
				'batch_id'             => $batch_id,
				'batch_index'          => $batch_index,
				'batch_total'          => $batch_total,
				'category_name'        => $category_name,
				'broad_topic'          => $broad_topic ?: $query,
				'headline_hint'        => $headline_hint,
				'planned_angle'        => $planned_angle,
				'comment_count'        => $comment_count,
				'comment_author_style' => $comment_author_style,
			)
		);
		if ( is_wp_error( $article ) ) {
			return $article;
		}

		// 3. Create initial WP Post so sideloaded attachments bind cleanly to it.
		$post_args = array(
			'post_title'     => $article['title'],
			'post_excerpt'   => $article['excerpt'],
			'post_content'   => '',
			'post_status'    => $status,
			'post_type'      => 'post',
			'comment_status' => 'open',
			'ping_status'    => 'open',
		);
		if ( $category_id > 0 ) {
			$post_args['post_category'] = array( $category_id );
		}

		$post_id = wp_insert_post( $post_args, true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( $category_id > 0 ) {
			wp_set_post_categories( $post_id, array( $category_id ), false );
		}

		// 4. Attach comma-separated user tags.
		if ( '' !== $tags ) {
			$tag_list = array_filter( array_map( 'trim', explode( ',', $tags ) ) );
			if ( ! empty( $tag_list ) ) {
				wp_set_post_tags( $post_id, $tag_list, true );
			}
		}

		// 5. Strict 100%-relevance image search, scoring, sideloading (1 Featured + 2..N Gallery).
		$media = SNP_Image_Matcher::attach_relevant_media( $context, $article, $post_id, $batch_index );

		// 6. Auto-detect Elementor / Gutenberg / Classic Editor & format post + editable gallery.
		$formatted = SNP_Editor_Adapter::format_post_payload( $article, $media['gallery_ids'], $lang );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $formatted['post_content'],
			)
		);

		foreach ( $formatted['meta_input'] as $meta_key => $meta_value ) {
			update_post_meta( $post_id, $meta_key, $meta_value );
		}

		// 7. Full SEO Optimization (RankMath / Yoast / AIOSEO / Schema / clean URL slug / AI + User tags).
		$seo_info = array(
			'seo_score'     => 0,
			'focus_keyword' => '',
			'tags_count'    => 0,
		);
		if ( $enable_seo ) {
			$seo_info = SNP_SEO_Comments::apply_seo_optimization( $post_id, $article, $context, $media, $category_id, $tags );
		}

		// 8. Generate and attach realistic comments under varied logins or Анонім1, 2...
		$comments_added = SNP_SEO_Comments::insert_generated_comments( $post_id, $article, $context, $comment_count, $comment_author_style );

		return array(
			'post_id'          => $post_id,
			'edit_url'         => get_edit_post_link( $post_id, 'raw' ),
			'view_url'         => get_permalink( $post_id ),
			'title'            => $article['title'],
			'category_name'    => $category_name,
			'language'         => $lang,
			'plan'             => $is_pro ? 'pro' : 'free_trial',
			'editor_used'      => $formatted['editor_used'],
			'uniqueness_score' => $article['uniqueness_score'],
			'rewrite_passes'   => $article['rewrite_passes'],
			'provider_used'    => $article['provider_used'],
			'featured_id'      => $media['featured_id'],
			'gallery_count'    => count( $media['gallery_ids'] ),
			'rejected_images'  => $media['rejected_count'],
			'seo_score'        => $seo_info['seo_score'],
			'seo_focus'        => $seo_info['focus_keyword'],
			'tags_count'       => $seo_info['tags_count'],
			'comments_added'   => $comments_added,
			'sources_used'     => $context['used_sources'],
		);
	}
}
