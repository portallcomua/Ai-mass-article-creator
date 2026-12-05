<?php
/**
 * Active Editor & Page Builder Auto-Detection and Formatting Adapter.
 *
 * Automatically detects Elementor, Gutenberg (Block Editor), Classic Editor,
 * WPBakery, or Divi, and formats article content + standard editable WP gallery.
 *
 * @package SmartPress_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Editor_Adapter {

	/**
	 * Detect active editor/builder on the current WordPress site.
	 */
	public static function detect_environment(): array {
		$elementor_active = defined( 'ELEMENTOR_VERSION' ) || did_action( 'elementor/loaded' );
		$classic_active   = class_exists( 'Classic_Editor' );
		$wpbakery_active  = defined( 'WPB_VC_VERSION' );
		$divi_active      = defined( 'ET_BUILDER_VERSION' );
		$gutenberg_active = function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( 'post' ) && ! $classic_active;

		$settings = snp_get_settings();
		$override = $settings['editor_mode'] ?? 'auto';

		if ( 'auto' !== $override && in_array( $override, array( 'elementor', 'gutenberg', 'classic' ), true ) ) {
			$resolved = $override;
		} elseif ( $elementor_active ) {
			$resolved = 'elementor';
		} elseif ( $classic_active ) {
			$resolved = 'classic';
		} else {
			$resolved = 'gutenberg';
		}

		return array(
			'resolved'         => $resolved,
			'elementor_active' => $elementor_active,
			'gutenberg_active' => $gutenberg_active,
			'classic_active'   => $classic_active,
			'wpbakery_active'  => $wpbakery_active,
			'divi_active'      => $divi_active,
		);
	}

	/**
	 * Format article sections and gallery IDs for the active WordPress editor.
	 *
	 * @param array  $article     Structured article array.
	 * @param int[]  $gallery_ids Attachment IDs to render in an editable gallery below the article.
	 * @param string $lang        'uk' or 'en'.
	 * @return array ['post_content' => string, 'meta_input' => array, 'editor_used' => string]
	 */
	public static function format_post_payload( array $article, array $gallery_ids, string $lang ): array {
		$env          = self::detect_environment();
		$editor       = $env['resolved'];
		$gallery_head = ( 'uk' === $lang ) ? 'Фотогалерея за темою' : 'Photo Gallery';

		if ( 'elementor' === $editor ) {
			return self::build_elementor_payload( $article, $gallery_ids, $gallery_head );
		}

		if ( 'classic' === $editor ) {
			return self::build_classic_payload( $article, $gallery_ids, $gallery_head );
		}

		return self::build_gutenberg_payload( $article, $gallery_ids, $gallery_head );
	}

	/**
	 * Build standard WordPress Gutenberg blocks including native editable wp:gallery.
	 */
	private static function build_gutenberg_payload( array $article, array $gallery_ids, string $gallery_head ): array {
		$blocks = array();

		if ( ! empty( $article['excerpt'] ) ) {
			$blocks[] = "<!-- wp:paragraph {\"className\":\"lead\"} -->\n<p class=\"lead\">" . esc_html( $article['excerpt'] ) . "</p>\n<!-- /wp:paragraph -->";
		}

		foreach ( ( $article['sections'] ?? array() ) as $sec ) {
			if ( ! empty( $sec['heading'] ) ) {
				$blocks[] = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $sec['heading'] ) . "</h2>\n<!-- /wp:heading -->";
			}
			foreach ( ( $sec['paragraphs'] ?? array() ) as $para ) {
				$blocks[] = "<!-- wp:paragraph -->\n<p>" . wp_kses_post( $para ) . "</p>\n<!-- /wp:paragraph -->";
			}
		}

		if ( ! empty( $gallery_ids ) ) {
			$blocks[] = "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">" . esc_html( $gallery_head ) . "</h3>\n<!-- /wp:heading -->";

			$columns    = min( 3, count( $gallery_ids ) );
			$inner_imgs = array();
			foreach ( $gallery_ids as $att_id ) {
				$img_src = wp_get_attachment_image_url( $att_id, 'large' );
				$img_alt = get_post_meta( $att_id, '_wp_attachment_image_alt', true );
				if ( $img_src ) {
					$inner_imgs[] = sprintf(
						"<!-- wp:image {\"id\":%d,\"sizeSlug\":\"large\",\"linkDestination\":\"none\"} -->\n<figure class=\"wp-block-image size-large\"><img src=\"%s\" alt=\"%s\" class=\"wp-image-%d\"/></figure>\n<!-- /wp:image -->",
						$att_id,
						esc_url( $img_src ),
						esc_attr( (string) $img_alt ),
						$att_id
					);
				}
			}

			if ( ! empty( $inner_imgs ) ) {
				$blocks[] = sprintf(
					"<!-- wp:gallery {\"columns\":%d,\"linkTo\":\"none\"} -->\n<figure class=\"wp-block-gallery has-nested-images columns-%d is-cropped\">%s</figure>\n<!-- /wp:gallery -->",
					$columns,
					$columns,
					implode( "\n", $inner_imgs )
				);
			}
		}

		return array(
			'post_content' => implode( "\n\n", $blocks ),
			'meta_input'   => array(),
			'editor_used'  => 'gutenberg',
		);
	}

	/**
	 * Build Classic Editor HTML + native editable [gallery ids="..."] shortcode.
	 */
	private static function build_classic_payload( array $article, array $gallery_ids, string $gallery_head ): array {
		$html = array();

		if ( ! empty( $article['excerpt'] ) ) {
			$html[] = '<p><strong>' . esc_html( $article['excerpt'] ) . '</strong></p>';
		}

		foreach ( ( $article['sections'] ?? array() ) as $sec ) {
			if ( ! empty( $sec['heading'] ) ) {
				$html[] = '<h2>' . esc_html( $sec['heading'] ) . '</h2>';
			}
			foreach ( ( $sec['paragraphs'] ?? array() ) as $para ) {
				$html[] = '<p>' . wp_kses_post( $para ) . '</p>';
			}
		}

		if ( ! empty( $gallery_ids ) ) {
			$html[] = '<h3>' . esc_html( $gallery_head ) . '</h3>';
			$html[] = sprintf(
				'[gallery ids="%s" columns="%d" size="medium" link="file"]',
				implode( ',', array_map( 'intval', $gallery_ids ) ),
				min( 3, count( $gallery_ids ) )
			);
		}

		return array(
			'post_content' => implode( "\n\n", $html ),
			'meta_input'   => array(),
			'editor_used'  => 'classic',
		);
	}

	/**
	 * Build Elementor-ready content + native Elementor _elementor_data JSON (text-editor + image-gallery widget).
	 */
	private static function build_elementor_payload( array $article, array $gallery_ids, string $gallery_head ): array {
		$classic = self::build_classic_payload( $article, $gallery_ids, $gallery_head );

		$body_html = '';
		foreach ( ( $article['sections'] ?? array() ) as $sec ) {
			if ( ! empty( $sec['heading'] ) ) {
				$body_html .= '<h2>' . esc_html( $sec['heading'] ) . '</h2>';
			}
			foreach ( ( $sec['paragraphs'] ?? array() ) as $para ) {
				$body_html .= '<p>' . wp_kses_post( $para ) . '</p>';
			}
		}

		$widgets = array(
			array(
				'id'         => wp_generate_password( 7, false ),
				'elType'     => 'widget',
				'widgetType' => 'text-editor',
				'settings'   => array(
					'editor' => $body_html,
				),
			),
		);

		if ( ! empty( $gallery_ids ) ) {
			$wp_gallery = array();
			foreach ( $gallery_ids as $att_id ) {
				$url = wp_get_attachment_url( $att_id );
				if ( $url ) {
					$wp_gallery[] = array(
						'id'  => $att_id,
						'url' => $url,
					);
				}
			}

			$widgets[] = array(
				'id'         => wp_generate_password( 7, false ),
				'elType'     => 'widget',
				'widgetType' => 'heading',
				'settings'   => array(
					'title'       => $gallery_head,
					'header_size' => 'h3',
				),
			);
			$widgets[] = array(
				'id'         => wp_generate_password( 7, false ),
				'elType'     => 'widget',
				'widgetType' => 'image-gallery',
				'settings'   => array(
					'wp_gallery'      => $wp_gallery,
					'gallery_columns' => (string) min( 3, count( $wp_gallery ) ),
					'thumbnail_size'  => 'medium_large',
				),
			);
		}

		$elementor_tree = array(
			array(
				'id'       => wp_generate_password( 7, false ),
				'elType'   => 'section',
				'elements' => array(
					array(
						'id'       => wp_generate_password( 7, false ),
						'elType'   => 'column',
						'settings' => array( '_column_size' => 100 ),
						'elements' => $widgets,
					),
				),
			),
		);

		return array(
			'post_content' => $classic['post_content'],
			'meta_input'   => array(
				'_elementor_edit_mode' => 'builder',
				'_elementor_data'      => wp_slash( wp_json_encode( $elementor_tree ) ),
			),
			'editor_used'  => 'elementor',
		);
	}
}
