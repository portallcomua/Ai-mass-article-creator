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
		$lang   = snp_get_site_output_language();
		$is_uk  = ( 'uk' === $lang );
		$is_pro = SNP_UAPM_Billing::is_pro_active();

		if ( ! SNP_UAPM_Billing::can_generate_article() ) {
			return new WP_Error(
				'snp_trial_expired',
				$is_uk
					? sprintf( '10-денний безкоштовний період тестування повної версії (%d днів) завершено. Оформіть та активуйте Pro у вкладці «Тариф Free / Pro» для продовження роботи.', SNP_UAPM_Billing::FREE_TRIAL_DAYS )
					: sprintf( 'Your %d-day free full-featured trial has ended. Activate Pro in the Free / Pro Plans tab to continue generating articles.', SNP_UAPM_Billing::FREE_TRIAL_DAYS )
			);
		}

		$mode    = isset( $input['mode'] ) && 'company' === $input['mode'] ? 'company' : 'topic';
		$query   = sanitize_text_field( (string) ( $input['query'] ?? '' ) );
		$tags    = sanitize_text_field( (string) ( $input['tags'] ?? '' ) );
		$address = sanitize_text_field( (string) ( $input['address'] ?? '' ) );
		$status  = in_array( $input['status'] ?? 'draft', array( 'draft', 'publish', 'pending' ), true )
			? (string) $input['status']
			: 'draft';
		$auto_comments  = ! empty( $input['auto_comments'] );
		$comments_count = max( 1, min( 5, absint( $input['comments_count'] ?? 3 ) ) );
		$comments_style = sanitize_key( (string) ( $input['comments_style'] ?? 'discussion' ) );
		$category_id      = absint( $input['category_id'] ?? 0 );
		$additional_images = max( 0, min( 10, absint( $input['additional_images'] ?? 2 ) ) );

		if ( '' === $query ) {
			return new WP_Error(
				'snp_empty_query',
				$is_uk ? 'Вкажіть тему статті або назву підприємства.' : 'Please provide a topic or company name.'
			);
		}

		// 1. Gather grounded facts from free + filled API sources.
		$context = SNP_Researcher::gather_context(
			array(
				'mode'    => $mode,
				'query'   => $query,
				'tags'    => $tags,
				'address' => $address,
				'lang'    => $lang,
			)
		);

		// 2. Deep semantic rewrite + 4-gram uniqueness check.
		$article = SNP_Rewriter::produce_unique_article( $context );
		if ( is_wp_error( $article ) ) {
			return $article;
		}

		// 3. Create initial WP Post so sideloaded attachments bind cleanly to it.
		$post_id = wp_insert_post(
			array(
				'post_title'   => $article['title'],
				'post_excerpt' => $article['excerpt'],
				'post_content' => '',
				'post_status'  => $status,
				'post_type'    => 'post',
				'post_category' => $category_id > 0 && term_exists( $category_id, 'category' ) ? array( $category_id ) : array(),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// 4. Attach comma-separated tags.
		if ( '' !== $tags ) {
			$tag_list = array_filter( array_map( 'trim', explode( ',', $tags ) ) );
			if ( ! empty( $tag_list ) ) {
				wp_set_post_tags( $post_id, $tag_list, true );
			}
		}

		// 5. Strict 100%-relevance image search, scoring, sideloading (1 Featured + 2..N Gallery).
		$media = SNP_Image_Matcher::attach_relevant_media( $context, $article, $post_id, $additional_images );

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

		$seo_report = SNP_SEO::apply( (int) $post_id, $article, $context );

		$comments_result = null;
		if ( $auto_comments ) {
			$comments_result = SNP_Comments::generate_for_post( (int) $post_id, $comments_count, $comments_style );
		}

		return array(
			'post_id'          => $post_id,
			'edit_url'         => get_edit_post_link( $post_id, 'raw' ),
			'view_url'         => get_permalink( $post_id ),
			'title'            => $article['title'],
			'language'         => $lang,
			'plan'             => $is_pro ? 'pro' : 'free_trial',
			'editor_used'      => $formatted['editor_used'],
			'uniqueness_score' => $article['uniqueness_score'],
			'source_check_available' => $article['source_check_available'] ?? false,
			'seo_score'        => $seo_report['score'] ?? 0,
			'site_uniqueness_score' => $seo_report['site_uniqueness_score'] ?? 0,
			'quality_report'   => $seo_report,
			'rewrite_passes'   => $article['rewrite_passes'],
			'provider_used'    => $article['provider_used'],
			'featured_id'      => $media['featured_id'],
			'gallery_count'    => count( $media['gallery_ids'] ),
			'rejected_images'  => $media['rejected_count'],
			'sources_used'     => $context['used_sources'],
			'comments_count'   => ( is_array( $comments_result ) && isset( $comments_result['count'] ) ) ? (int) $comments_result['count'] : 0,
			'comments_error'   => is_wp_error( $comments_result ) ? $comments_result->get_error_message() : '',
		);
	}
}
