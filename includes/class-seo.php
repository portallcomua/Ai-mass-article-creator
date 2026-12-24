<?php
/**
 * SEO metadata, structured data, internal links and editorial quality checks.
 *
 * @package Ai_Mass_Article_Creator
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class SNP_SEO {
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output_article_schema' ), 30 );
	}

	/**
	 * Apply SEO metadata and return a transparent quality report.
	 */
	public static function apply( int $post_id, array $article, array $context ): array {
		$title   = sanitize_text_field( (string) ( $article['title'] ?? get_the_title( $post_id ) ) );
		$desc    = sanitize_textarea_field( (string) ( $article['excerpt'] ?? '' ) );
		$keyword = sanitize_text_field( (string) ( $context['query'] ?? $title ) );
		$desc    = wp_trim_words( $desc, 30, '' );
		if ( '' === $desc ) { $desc = wp_trim_words( wp_strip_all_tags( (string) ( $article['plain_text'] ?? '' ) ), 28, '' ); }

		// Rank Math reads these native post meta keys when it is installed.
		update_post_meta( $post_id, 'rank_math_title', $title );
		update_post_meta( $post_id, 'rank_math_description', $desc );
		update_post_meta( $post_id, 'rank_math_focus_keyword', $keyword );
		update_post_meta( $post_id, '_rank_math_title', $title );
		update_post_meta( $post_id, '_rank_math_description', $desc );
		update_post_meta( $post_id, '_rank_math_focus_keyword', $keyword );
		update_post_meta( $post_id, '_snp_seo_title', $title );
		update_post_meta( $post_id, '_snp_seo_description', $desc );
		update_post_meta( $post_id, '_snp_focus_keyword', $keyword );

		$content = (string) get_post_field( 'post_content', $post_id );
		$content = self::add_internal_links( $content, $post_id, $keyword );
		if ( $content !== (string) get_post_field( 'post_content', $post_id ) ) {
			wp_update_post( array( 'ID' => $post_id, 'post_content' => $content ) );
		}

		$plain = trim( preg_replace( '/\\s+/u', ' ', wp_strip_all_tags( $content ) ) );
		$words = preg_split( '/\\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
		$h2    = substr_count( $content, '<h2' );
		$links = substr_count( $content, '<a ' );
		$keyword_count = 0;
		if ( '' !== $keyword ) {
			$keyword_count = preg_match_all( '/' . preg_quote( $keyword, '/' ) . '/iu', $plain );
		}
		$word_count = is_array( $words ) ? count( $words ) : 0;
		$checks = array(
			'title'       => ( mb_strlen( $title ) >= 30 && mb_strlen( $title ) <= 70 ),
			'description' => ( mb_strlen( $desc ) >= 70 && mb_strlen( $desc ) <= 170 ),
			'content'     => ( $word_count >= 500 ),
			'headings'    => ( $h2 >= 3 ),
			'keyword'     => ( $keyword_count >= 1 ),
			'internal'    => ( $links >= 1 ),
			'images'      => ( has_post_thumbnail( $post_id ) ),
		);
		$passed = count( array_filter( $checks ) );
		$site_uniqueness = self::site_uniqueness_score( $post_id, $plain );
		$report = array(
			'score' => (int) round( 100 * $passed / count( $checks ) ),
			'site_uniqueness_score' => $site_uniqueness,
			'word_count' => $word_count,
			'heading_count' => $h2,
			'internal_links' => $links,
			'checks' => $checks,
			'seo_title' => $title,
			'meta_description' => $desc,
			'focus_keyword' => $keyword,
		);
		update_post_meta( $post_id, '_snp_quality_report', $report );
		update_post_meta( $post_id, '_snp_schema_type', 'Article' );
		return $report;
	}

	/**
	 * Add a small number of contextual links to existing published posts.
	 */
	private static function add_internal_links( string $content, int $current_id, string $keyword ): string {
		$posts = get_posts( array(
			'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 30,
			'exclude' => array( $current_id ), 'orderby' => 'date', 'order' => 'DESC',
			'suppress_filters' => false,
		) );
		$added = 0;
		foreach ( $posts as $post ) {
			if ( $added >= 3 ) { break; }
			$anchor = trim( wp_strip_all_tags( $post->post_title ) );
			if ( mb_strlen( $anchor ) < 5 || mb_strlen( $anchor ) > 90 ) { continue; }
			if ( false === mb_stripos( wp_strip_all_tags( $content ), $anchor ) ) { continue; }
			$url = get_permalink( $post );
			if ( ! $url || false !== strpos( $content, 'href="' . esc_url( $url ) . '"' ) ) { continue; }
			$pattern = '/' . preg_quote( $anchor, '/' ) . '/iu';
			$replacement = '<a href="' . esc_url( $url ) . '">' . esc_html( $anchor ) . '</a>';
			$updated = preg_replace( $pattern, $replacement, $content, 1 );
			if ( is_string( $updated ) && $updated !== $content ) { $content = $updated; $added++; }
		}
		return $content;
	}

	/**
	 * Compare the new article with recent site content using 4-word shingles.
	 * This is an internal similarity estimate, not an Internet-wide plagiarism check.
	 */
	private static function site_uniqueness_score( int $post_id, string $content ): float {
		$words = preg_split( '/\\s+/u', mb_strtolower( preg_replace( '/[^\\p{L}\\p{N}\\s]+/u', ' ', wp_strip_all_tags( $content ) ), 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) || count( $words ) < 4 ) { return 0.0; }
		$article_grams = array();
		for ( $i = 0; $i <= count( $words ) - 4; $i++ ) { $article_grams[] = implode( ' ', array_slice( $words, $i, 4 ) ); }
		$article_grams = array_unique( $article_grams );
		if ( empty( $article_grams ) ) { return 0.0; }
		$lookup = array_fill_keys( $article_grams, true );
		$posts = get_posts( array(
			'post_type' => 'post', 'post_status' => array( 'publish', 'draft', 'pending' ),
			'numberposts' => 40, 'exclude' => array( $post_id ), 'fields' => 'ids',
			'orderby' => 'date', 'order' => 'DESC', 'suppress_filters' => false,
		) );
		$max_overlap = 0.0;
		foreach ( $posts as $other_id ) {
			$other = preg_split( '/\\s+/u', mb_strtolower( preg_replace( '/[^\\p{L}\\p{N}\\s]+/u', ' ', wp_strip_all_tags( get_post_field( 'post_content', $other_id ) ) ), 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $other ) || count( $other ) < 4 ) { continue; }
			$grams = array();
			for ( $i = 0; $i <= count( $other ) - 4; $i++ ) { $grams[] = implode( ' ', array_slice( $other, $i, 4 ) ); }
			$grams = array_unique( $grams );
			if ( empty( $grams ) ) { continue; }
			$matches = 0;
			foreach ( $grams as $gram ) { if ( isset( $lookup[ $gram ] ) ) { $matches++; } }
			$overlap = $matches / count( $grams );
			$max_overlap = max( $max_overlap, $overlap );
		}
		return round( max( 0, min( 100, ( 1 - $max_overlap ) * 100 ) ), 1 );
	}

	/**
	 * Emit Article JSON-LD only when Rank Math/Yoast are not already providing schema.
	 */
	public function output_article_schema(): void {
		if ( ! is_singular( 'post' ) || is_admin() || defined( 'RANK_MATH_VERSION' ) || class_exists( '\\RankMath\\Helper' ) || defined( 'WPSEO_VERSION' ) ) { return; }
		$post_id = get_queried_object_id();
		if ( ! get_post_meta( $post_id, '_snp_schema_type', true ) ) { return; }
		$post = get_post( $post_id );
		if ( ! $post ) { return; }
		$data = array(
			'@context' => 'https://schema.org',
			'@type' => 'Article',
			'headline' => get_the_title( $post_id ),
			'description' => (string) get_post_meta( $post_id, '_snp_seo_description', true ),
			'datePublished' => get_the_date( DATE_W3C, $post_id ),
			'dateModified' => get_the_modified_date( DATE_W3C, $post_id ),
			'mainEntityOfPage' => get_permalink( $post_id ),
			'author' => array( '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $post->post_author ) ),
			'publisher' => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ) ),
		);
		if ( has_post_thumbnail( $post_id ) ) {
			$data['image'] = array( get_the_post_thumbnail_url( $post_id, 'full' ) );
		}
		echo "\n<script type=\"application/ld+json\">" . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	}
}
