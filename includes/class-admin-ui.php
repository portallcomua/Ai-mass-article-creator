<?php
/**
 * Clean Commercial WordPress Admin Dashboard.
 *
 * Includes:
 * - Mass Article Generator (1–100 articles, WP Category picker) with live progress bar (%), count, and "Відкрити" button
 * - API Services Directory with per-key & batch live verification + Cross-site JSON Export/Import
 * - Free (10-day full trial) vs PRO plans synced with UA Project Manager PayBox (domain whitelist + Freemius checkout)
 *
 * @package Ai_Mass_Article_Creator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_Admin_UI {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_freemius_return_sync' ) );
		add_action( 'admin_post_snp_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_snp_export_apis', array( $this, 'handle_export_apis' ) );
		add_action( 'admin_post_snp_import_apis', array( $this, 'handle_import_apis' ) );
		add_action( 'wp_ajax_snp_plan_topics', array( $this, 'handle_ajax_plan_topics' ) );
		add_action( 'wp_ajax_snp_generate_article', array( $this, 'handle_ajax_generate' ) );
		add_action( 'wp_ajax_snp_verify_api_key', array( $this, 'handle_ajax_verify_api_key' ) );
	}

	public function register_menu(): void {
		add_menu_page(
			SNP_PLUGIN_NAME,
			SNP_PLUGIN_NAME,
			'manage_options',
			SNP_PLUGIN_SLUG,
			array( $this, 'render_page' ),
			'dashicons-edit-page',
			58
		);
	}

	/**
	 * Handle buyer return from direct Freemius checkout link and log payment into PayBox.
	 */
	public function handle_freemius_return_sync(): void {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_GET['page'] ) || SNP_PLUGIN_SLUG !== sanitize_text_field( (string) $_GET['page'] ) ) {
			return;
		}
		if ( empty( $_GET['snp_freemius_return'] ) && empty( $_GET['payment_id'] ) ) {
			return;
		}

		$payment_id = sanitize_text_field( (string) ( $_GET['payment_id'] ?? '' ) );
		$tx_lock    = 'snp_fs_synced_' . md5( $payment_id . '|' . gmdate( 'Y-m-d-H' ) );
		if ( get_transient( $tx_lock ) ) {
			return;
		}
		set_transient( $tx_lock, '1', HOUR_IN_SECONDS );

		$email = sanitize_email( (string) ( $_GET['user_email'] ?? ( $_GET['email'] ?? '' ) ) );
		$key   = trim( sanitize_text_field( (string) ( $_GET['license_key'] ?? '' ) ) );

		SNP_UAPM_Billing::sync_license_now(
			$email,
			$key,
			array(
				'snp_freemius_return' => '1',
				'payment_id'          => $payment_id,
				'plan_id'             => sanitize_text_field( (string) ( $_GET['plan_id'] ?? '' ) ),
				'total'               => sanitize_text_field( (string) ( $_GET['total'] ?? '' ) ),
				'currency'            => sanitize_text_field( (string) ( $_GET['currency'] ?? '' ) ),
			)
		);
	}

	/**
	 * Save buyer-facing API keys and generation preferences.
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'snp_save_settings_nonce' );

		$raw      = $_POST['snp'] ?? array();
		$existing = snp_get_settings();

		$api_keys = array();
		if ( ! empty( $raw['api_keys'] ) && is_array( $raw['api_keys'] ) ) {
			foreach ( $raw['api_keys'] as $k => $v ) {
				$api_keys[ sanitize_key( (string) $k ) ] = trim( sanitize_text_field( (string) $v ) );
			}
		}

		$updated = array(
			'license_email'            => $existing['license_email'] ?? '',
			'license_key'              => $existing['license_key'] ?? '',
			'editor_mode'              => in_array( $raw['editor_mode'] ?? 'auto', array( 'auto', 'elementor', 'gutenberg', 'classic' ), true ) ? $raw['editor_mode'] : 'auto',
			'default_post_status'      => in_array( $raw['default_post_status'] ?? 'draft', array( 'draft', 'publish', 'pending' ), true ) ? $raw['default_post_status'] : 'draft',
			'uniqueness_min_threshold' => max( 75, min( 98, (int) ( $raw['uniqueness_min_threshold'] ?? 88 ) ) ),
			'image_min_relevance'      => max( 50, min( 95, (int) ( $raw['image_min_relevance'] ?? 75 ) ) ),
			'enable_osm_free'          => ! empty( $raw['enable_osm_free'] ) ? '1' : '0',
			'enable_wikipedia_free'    => ! empty( $raw['enable_wikipedia_free'] ) ? '1' : '0',
			'enable_wikimedia_free'    => ! empty( $raw['enable_wikimedia_free'] ) ? '1' : '0',
			'enable_openverse_free'    => ! empty( $raw['enable_openverse_free'] ) ? '1' : '0',
			'api_keys'                 => $api_keys,
		);

		update_option( SNP_OPTION_KEY, $updated );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => SNP_PLUGIN_SLUG,
					'tab'     => sanitize_key( (string) ( $_POST['active_tab'] ?? 'providers' ) ),
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Export all filled API keys and settings as a downloadable JSON file.
	 */
	public function handle_export_apis(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'snp_export_apis_nonce' );

		$bundle   = SNP_Providers::export_api_bundle();
		$filename = 'ai-mass-article-creator-apis-' . gmdate( 'Y-m-d' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import an exported API JSON file or pasted JSON onto this WordPress site.
	 */
	public function handle_import_apis(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}
		check_admin_referer( 'snp_import_apis_nonce' );

		$json_raw = '';
		if ( ! empty( $_FILES['snp_import_file']['tmp_name'] ) && is_uploaded_file( $_FILES['snp_import_file']['tmp_name'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$json_raw = (string) file_get_contents( $_FILES['snp_import_file']['tmp_name'] );
		} elseif ( ! empty( $_POST['snp_import_json'] ) ) {
			$json_raw = wp_unslash( (string) $_POST['snp_import_json'] );
		}

		$res = SNP_Providers::import_api_bundle( $json_raw );
		if ( is_wp_error( $res ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'         => SNP_PLUGIN_SLUG,
						'tab'          => 'providers',
						'import_error' => rawurlencode( $res->get_error_message() ),
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => SNP_PLUGIN_SLUG,
					'tab'      => 'providers',
					'imported' => (int) $res,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * AJAX handler that automatically expands ONE broad topic into N distinct named subjects.
	 */
	public function handle_ajax_plan_topics(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => 'Недостатньо прав.' ), 403 );
		}
		check_ajax_referer( 'snp_generate_nonce', 'nonce' );

		$broad_topic = sanitize_text_field( wp_unslash( (string) ( $_POST['broad_topic'] ?? '' ) ) );
		$count       = max( 1, min( 100, (int) ( $_POST['count'] ?? 1 ) ) );
		$mode        = sanitize_text_field( (string) ( $_POST['mode'] ?? 'topic' ) );
		$tags        = sanitize_text_field( wp_unslash( (string) ( $_POST['tags'] ?? '' ) ) );
		$address     = sanitize_text_field( wp_unslash( (string) ( $_POST['address'] ?? '' ) ) );
		$lang        = snp_get_site_output_language();

		$items = SNP_Topic_Planner::plan_subtopics(
			$broad_topic,
			$count,
			array(
				'mode'    => $mode,
				'tags'    => $tags,
				'address' => $address,
				'lang'    => $lang,
			)
		);

		if ( is_wp_error( $items ) ) {
			wp_send_json_error( array( 'message' => $items->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'items' => $items ) );
	}

	public function handle_ajax_generate(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => 'Недостатньо прав.' ), 403 );
		}
		check_ajax_referer( 'snp_generate_nonce', 'nonce' );

		$result = SNP_Generator::create_article_post(
			array(
				'mode'                 => sanitize_text_field( (string) ( $_POST['mode'] ?? 'topic' ) ),
				'query'                => sanitize_text_field( wp_unslash( (string) ( $_POST['query'] ?? '' ) ) ),
				'broad_topic'          => sanitize_text_field( wp_unslash( (string) ( $_POST['broad_topic'] ?? '' ) ) ),
				'planned_subject'      => sanitize_text_field( wp_unslash( (string) ( $_POST['planned_subject'] ?? '' ) ) ),
				'headline_hint'        => sanitize_text_field( wp_unslash( (string) ( $_POST['headline_hint'] ?? '' ) ) ),
				'planned_angle'        => sanitize_text_field( wp_unslash( (string) ( $_POST['planned_angle'] ?? '' ) ) ),
				'tags'                 => sanitize_text_field( wp_unslash( (string) ( $_POST['tags'] ?? '' ) ) ),
				'address'              => sanitize_text_field( wp_unslash( (string) ( $_POST['address'] ?? '' ) ) ),
				'category_id'          => max( 0, (int) ( $_POST['category_id'] ?? 0 ) ),
				'comment_count'        => max( 0, min( 15, (int) ( $_POST['comment_count'] ?? 3 ) ) ),
				'comment_author_style' => sanitize_key( (string) ( $_POST['comment_author_style'] ?? 'nicknames' ) ),
				'enable_seo'           => ! empty( $_POST['enable_seo'] ),
				'batch_id'             => sanitize_key( (string) ( $_POST['batch_id'] ?? '' ) ),
				'batch_index'          => max( 1, (int) ( $_POST['batch_index'] ?? 1 ) ),
				'batch_total'          => max( 1, (int) ( $_POST['batch_total'] ?? 1 ) ),
				'status'               => sanitize_text_field( (string) ( $_POST['status'] ?? 'draft' ) ),
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler for live verification of any single API key (unsaved or saved).
	 */
	public function handle_ajax_verify_api_key(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Недостатньо прав.' ), 403 );
		}
		check_ajax_referer( 'snp_verify_key_nonce', 'nonce' );

		$provider_id = sanitize_key( (string) ( $_POST['provider_id'] ?? '' ) );
		$api_key     = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) ) : null;
		$extra_val   = isset( $_POST['extra_val'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['extra_val'] ) ) ) : null;

		$result = SNP_Providers::verify_api_key( $provider_id, $api_key, $extra_val );
		wp_send_json_success( $result );
	}

	/**
	 * Dedicated new-window view displaying all created posts in a batch (1..100 articles).
	 */
	private function render_batch_view( bool $is_uk ): void {
		$raw_ids = isset( $_GET['ids'] ) ? (string) $_GET['ids'] : '';
		$ids     = array_values( array_filter( array_map( 'absint', explode( ',', $raw_ids ) ) ) );

		$posts = ! empty( $ids )
			? get_posts(
				array(
					'post__in'       => array_slice( $ids, 0, 100 ),
					'orderby'        => 'post__in',
					'post_type'      => 'post',
					'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
					'posts_per_page' => 100,
				)
			)
			: array();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( SNP_PLUGIN_NAME ); ?> — <?php echo $is_uk ? sprintf( 'Створені статті (%d)', count( $posts ) ) : sprintf( 'Created Articles (%d)', count( $posts ) ); ?></h1>
			<p>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=post' ) ); ?>" class="button button-secondary">
					<?php echo $is_uk ? 'Перейти в Усі записи WordPress' : 'Open All WordPress Posts'; ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . SNP_PLUGIN_SLUG . '&tab=generator' ) ); ?>" class="button button-primary" style="margin-left:8px;">
					<?php echo $is_uk ? 'Повернутися в генератор' : 'Back to Generator'; ?>
				</a>
			</p>
			<div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(320px, 1fr)); gap:16px; margin-top:16px;">
				<?php foreach ( $posts as $post ) : ?>
					<?php
					$thumb     = get_the_post_thumbnail_url( $post->ID, 'medium' );
					$cats      = wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) );
					$cat_label = ! empty( $cats ) && ! is_wp_error( $cats ) ? implode( ', ', $cats ) : '';
					$seo_score = (string) get_post_meta( $post->ID, 'rank_math_seo_score', true );
					$cmt_cnt   = (int) get_comments_number( $post->ID );
					$view_url  = get_permalink( $post->ID );
					$edit_url  = get_edit_post_link( $post->ID, 'raw' );
					?>
					<div class="card" style="padding:16px; margin:0; display:flex; flex-direction:column; justify-content:space-between;">
						<div>
							<?php if ( $thumb ) : ?>
								<img src="<?php echo esc_url( $thumb ); ?>" alt="" style="width:100%; height:160px; object-fit:cover; border-radius:6px; margin-bottom:10px;" />
							<?php endif; ?>
							<?php if ( $cat_label || $seo_score ) : ?>
								<div style="font-size:11px; font-weight:600; color:#1e40af; margin-bottom:4px;">
									<?php echo esc_html( $cat_label ); ?>
									<?php if ( $seo_score ) : ?>
										· SEO: <?php echo esc_html( $seo_score ); ?>/100
									<?php endif; ?>
									· <?php echo $is_uk ? 'Коментарі' : 'Comments'; ?>: <?php echo (int) $cmt_cnt; ?>
								</div>
							<?php endif; ?>
							<h3 style="margin:0 0 8px; font-size:16px;"><?php echo esc_html( $post->post_title ); ?></h3>
							<p style="color:#475569; font-size:13px; margin:0 0 12px;"><?php echo esc_html( wp_trim_words( $post->post_excerpt ?: wp_strip_all_tags( $post->post_content ), 24, '...' ) ); ?></p>
						</div>
						<div style="display:flex; gap:8px; flex-wrap:wrap; border-top:1px solid #e2e8f0; padding-top:10px;">
							<a href="<?php echo esc_url( $view_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-small">
								<?php echo $is_uk ? 'Читати статтю' : 'Read Article'; ?>
							</a>
							<a href="<?php echo esc_url( $edit_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary button-small">
								<?php echo $is_uk ? 'Редагувати' : 'Edit'; ?>
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	public function render_page(): void {
		$lang  = snp_get_site_output_language();
		$is_uk = ( 'uk' === $lang );

		if ( ! empty( $_GET['snp_batch_view'] ) ) {
			$this->render_batch_view( $is_uk );
			return;
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( (string) $_GET['tab'] ) : 'generator';
		if ( 'plans' === $tab && ! SNP_UAPM_Billing::is_pro_active() ) {
			// Immediately re-check UAPM PayBox whitelist / Freemius status when viewing Plans tab.
			SNP_UAPM_Billing::sync_license_now();
		}

		$settings   = snp_get_settings();
		$env        = SNP_Editor_Adapter::detect_environment();
		$license    = SNP_UAPM_Billing::get_license_summary();
		$is_pro     = ! empty( $license['active_pro'] );
		$trial      = SNP_UAPM_Billing::get_trial_status();
		$pricing    = SNP_UAPM_Billing::get_localized_pro_price( $lang, 'plans' === $tab );
		$plans      = SNP_UAPM_Billing::get_plans_comparison( $lang );
		$catalog    = SNP_Providers::get_catalog( $lang );
		$categories = get_categories(
			array(
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		$default_cat = (int) get_option( 'default_category', 1 );

		if ( $is_pro ) {
			$plan_badge = ! empty( $license['environment'] ) && 'whitelist' === $license['environment']
				? 'PRO (Whitelist)'
				: 'PRO';
		} elseif ( $trial['is_active'] ) {
			$plan_badge = $is_uk
				? sprintf( 'Free Trial (%d з %d дн. — повна версія)', $trial['days_left'], $trial['total_days'] )
				: sprintf( 'Free Trial (%d/%d days left — Full Access)', $trial['days_left'], $trial['total_days'] );
		} else {
			$plan_badge = $is_uk ? 'Free Trial завершено (потрібен PRO)' : 'Trial Expired (PRO Required)';
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( SNP_PLUGIN_NAME ); ?> — v<?php echo esc_html( SNP_VERSION ); ?></h1>
			<p>
				<?php
				echo esc_html(
					sprintf(
						$is_uk
							? 'Мова генерації: Українська · Редактор сайту: %s · Доступ: %s'
							: 'Output Language: English · Site Editor: %s · Access: %s',
						strtoupper( $env['resolved'] ),
						$plan_badge
					)
				);
				?>
			</p>

			<?php if ( isset( $_GET['imported'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						echo esc_html(
							sprintf(
								$is_uk ? 'Імпортовано API-ключів: %d. Налаштування збережено.' : 'Successfully imported %d API keys.',
								(int) $_GET['imported']
							)
						);
						?>
					</p>
				</div>
			<?php endif; ?>
			<?php if ( isset( $_GET['import_error'] ) ) : ?>
				<div class="notice notice-error is-dismissible">
					<p><?php echo esc_html( sanitize_text_field( rawurldecode( (string) $_GET['import_error'] ) ) ); ?></p>
				</div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper">
				<a href="?page=<?php echo esc_attr( SNP_PLUGIN_SLUG ); ?>&tab=generator" class="nav-tab <?php echo 'generator' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo $is_uk ? 'Генератор статей' : 'Article Generator'; ?>
				</a>
				<a href="?page=<?php echo esc_attr( SNP_PLUGIN_SLUG ); ?>&tab=providers" class="nav-tab <?php echo 'providers' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo $is_uk ? 'Сервіси API, Перевірка та Експорт' : 'API Providers, Verify & Export'; ?>
				</a>
				<a href="?page=<?php echo esc_attr( SNP_PLUGIN_SLUG ); ?>&tab=plans" class="nav-tab <?php echo 'plans' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo $is_uk ? 'Тариф Free / PRO' : 'Free / PRO Plans'; ?>
				</a>
			</h2>

			<?php if ( 'generator' === $tab ) : ?>
				<div class="card" style="max-width: 860px; padding: 20px; margin-top: 20px;">
					<h3><?php echo $is_uk ? 'Створити унікальні статті з галереєю' : 'Create Unique Articles & Verified Gallery'; ?></h3>
					<form id="snp-generator-form">
						<table class="form-table">
							<tr>
								<th><label for="snp-mode"><?php echo $is_uk ? 'Тип генерації' : 'Generation Mode'; ?></label></th>
								<td>
									<select id="snp-mode" name="mode">
										<option value="topic"><?php echo $is_uk ? '1. За темою та тегами (напр. Історії успіху)' : '1. By Topic & Tags (e.g. Success Stories)'; ?></option>
										<option value="company"><?php echo $is_uk ? '2. За назвою підприємства + адреса (напр. Фабрика Грона)' : '2. By Company Name + Address'; ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th><label for="snp-query"><?php echo $is_uk ? 'Тема або назва підприємства' : 'Topic or Enterprise Name'; ?></label></th>
								<td>
									<textarea id="snp-query" name="query" rows="2" class="large-text" placeholder="<?php echo $is_uk ? 'Наприклад: Біографії відомих мільярдерів або Історії успіху відомих компаній' : 'e.g. Biographies of famous billionaires or Success stories of famous companies'; ?>" required></textarea>
									<small style="color:#64748b; display:block; margin-top:4px;">
										<?php echo $is_uk ? 'Просто введіть ОДНУ загальну тему — плагін сам підбере потрібну кількість (напр. 30) унікальних людей/компаній і сформує точні заголовки («Історія успіху Білла Гейтса», «Apple — головні події», «Сімейство Ротшильдів — повна історія»).' : 'Enter ONE broad topic — the plugin automatically selects N unique real people/companies and builds explicit named headlines for every article.'; ?>
									</small>
								</td>
							</tr>
							<tr id="snp-row-tags">
								<th><label for="snp-tags"><?php echo $is_uk ? 'Теги через кому' : 'Comma-separated Tags'; ?></label></th>
								<td>
									<input type="text" id="snp-tags" name="tags" class="regular-text" placeholder="it, технології, інновації" />
								</td>
							</tr>
							<tr id="snp-row-address" style="display:none;">
								<th><label for="snp-address"><?php echo $is_uk ? 'Адреса, місто або країна' : 'Full Address, City, or Country'; ?></label></th>
								<td>
									<input type="text" id="snp-address" name="address" class="regular-text" placeholder="<?php echo $is_uk ? 'Україна або м. Сквира, Київська область' : 'Ukraine or Kyiv, Ukraine'; ?>" />
								</td>
							</tr>
							<tr>
								<th><label for="snp-category"><?php echo $is_uk ? 'Категорія публікації' : 'Post Category'; ?></label></th>
								<td>
									<select id="snp-category" name="category_id">
										<?php foreach ( $categories as $cat ) : ?>
											<option value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php selected( (int) $cat->term_id, $default_cat ); ?>>
												<?php echo esc_html( $cat->name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th><label for="snp-count"><?php echo $is_uk ? 'Кількість статей (1–100)' : 'Number of Articles (1–100)'; ?></label></th>
								<td>
									<input type="number" id="snp-count" name="count" min="1" max="100" value="1" style="width:90px;" />
									<span style="margin-left:8px; display:inline-flex; gap:4px; vertical-align:middle;">
										<?php foreach ( array( 1, 10, 25, 50, 100 ) as $preset_num ) : ?>
											<button type="button" class="button button-small snp-count-preset" data-count="<?php echo (int) $preset_num; ?>">
												<?php echo (int) $preset_num; ?>
											</button>
										<?php endforeach; ?>
									</span>
									<small style="color:#64748b; display:block; margin-top:4px;">
										<?php echo $is_uk ? 'Для пакетів до 100 статей дослідження й пул фото кешуються, а кожна стаття отримує унікальний кут подачі та заголовок.' : 'For batches up to 100 articles, research & photo pools are cached and each post gets a fresh angle and unique title.'; ?>
									</small>
								</td>
							</tr>
							<tr>
								<th><label for="snp-status"><?php echo $is_uk ? 'Статус публікації' : 'Post Status'; ?></label></th>
								<td>
									<select id="snp-status" name="status">
										<option value="draft"><?php echo $is_uk ? 'Чернетка (Draft)' : 'Draft'; ?></option>
										<option value="publish"><?php echo $is_uk ? 'Опублікувати одразу' : 'Publish Immediately'; ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th><label for="snp-comment-count"><?php echo $is_uk ? 'Автокоментарі до кожної статті (0–15)' : 'Auto-Generated Comments (0–15)'; ?></label></th>
								<td>
									<div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
										<input type="number" id="snp-comment-count" name="comment_count" min="0" max="15" value="3" style="width:76px;" />
										<select id="snp-comment-style" name="comment_author_style">
											<option value="nicknames"><?php echo $is_uk ? 'Вигадані реалістичні логіни (andriy_k, olena_koval...)' : 'Realistic Reader Logins (alex_mercer, sarah_k...)'; ?></option>
											<option value="anonymous"><?php echo $is_uk ? 'Анонім1, Анонім2, Анонім3...' : 'Anonymous1, Anonymous2, Anonymous3...'; ?></option>
											<option value="mixed"><?php echo $is_uk ? 'Змішаний (логіни + Анонім1, 2...)' : 'Mixed (Logins + Anonymous1, 2...)'; ?></option>
										</select>
									</div>
									<small style="color:#64748b; display:block; margin-top:4px;">
										<?php echo $is_uk ? 'Коментарі створюються по суті статті з різним часом публікації (0 = без коментарів).' : 'Comments reference the article content with staggered organic timestamps (0 = disabled).'; ?>
									</small>
								</td>
							</tr>
							<tr>
								<th><?php echo $is_uk ? 'SEO-просування й індексація' : 'SEO & Indexation Boost'; ?></th>
								<td>
									<label style="display:flex; align-items:center; gap:8px;">
										<input type="checkbox" id="snp-enable-seo" name="enable_seo" value="1" checked />
										<span>
											<?php echo $is_uk ? 'Автозаповнення RankMath SEO / Yoast / AIOSEO, тегів, ЧПУ-URL (slug), Alt-фото, OpenGraph та Schema.org Article' : 'Auto-fill RankMath SEO / Yoast / AIOSEO, search tags, clean slug, Image ALT, OpenGraph & Schema.org Article'; ?>
										</span>
									</label>
								</td>
							</tr>
						</table>
						<p class="submit" style="display:flex; gap:10px; align-items:center;">
							<button type="submit" class="button button-primary" id="snp-submit-btn">
								<?php echo $is_uk ? 'Згенерувати статті, рерайт і галерею' : 'Generate Articles, Rewrite & Gallery'; ?>
							</button>
							<button type="button" class="button button-secondary" id="snp-stop-btn" style="display:none;">
								<?php echo $is_uk ? 'Зупинити' : 'Stop'; ?>
							</button>
						</p>

						<!-- Live Progress Bar & "Відкрити" Button -->
						<div id="snp-progress-wrap" style="display:none; margin-top:16px; padding:16px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px;">
							<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; font-weight:600; color:#0f172a; gap:12px; flex-wrap:wrap;">
								<span id="snp-progress-stage"><?php echo $is_uk ? 'Пошук і генерація статей...' : 'Searching and generating articles...'; ?></span>
								<span id="snp-progress-metrics" style="font-family:monospace;">0% · <?php echo $is_uk ? 'Згенеровано: 0 / 1' : 'Generated: 0 / 1'; ?></span>
							</div>
							<div style="width:100%; height:14px; background:#e2e8f0; border-radius:999px; overflow:hidden;">
								<div id="snp-progress-bar" style="width:0%; height:100%; background:#1e40af; transition:width 0.25s ease;"></div>
							</div>
							<div id="snp-view-action" style="display:none; margin-top:14px; align-items:center; gap:12px; flex-wrap:wrap;">
								<button type="button" id="snp-open-preview-btn" class="button button-primary">
									<?php echo $is_uk ? 'Відкрити' : 'Open'; ?>
								</button>
								<span id="snp-complete-summary" style="color:#047857; font-weight:600;">
									<?php echo $is_uk ? '100% завершено — натисніть «Відкрити», щоб відкрити створені статті.' : '100% complete — click Open to view created articles.'; ?>
								</span>
							</div>
						</div>

						<div id="snp-gen-result" style="margin-top:14px; max-height:420px; overflow:auto;"></div>
					</form>
				</div>
				<script>
				(function(){
					const modeEl = document.getElementById('snp-mode');
					const rowAddr = document.getElementById('snp-row-address');
					const countEl = document.getElementById('snp-count');
					modeEl.addEventListener('change', function() {
						rowAddr.style.display = this.value === 'company' ? '' : 'none';
					});
					document.querySelectorAll('.snp-count-preset').forEach(function(btn){
						btn.addEventListener('click', function(){
							countEl.value = this.dataset.count;
						});
					});

					let createdPostIds = [];
					let singleViewUrl = '';
					let stopRequested = false;

					const stopBtn = document.getElementById('snp-stop-btn');
					if (stopBtn) {
						stopBtn.addEventListener('click', function(){
							stopRequested = true;
							stopBtn.disabled = true;
						});
					}

					const previewBtn = document.getElementById('snp-open-preview-btn');
					if (previewBtn) {
						previewBtn.addEventListener('click', function() {
							if (createdPostIds.length === 1 && singleViewUrl) {
								window.open(singleViewUrl, '_blank', 'noopener,noreferrer');
								return;
							}
							if (createdPostIds.length > 0) {
								const batchUrl = '<?php echo esc_js( admin_url( 'admin.php?page=' . SNP_PLUGIN_SLUG . '&snp_batch_view=1&ids=' ) ); ?>' + createdPostIds.join(',');
								window.open(batchUrl, '_blank', 'noopener,noreferrer');
							}
						});
					}

					document.getElementById('snp-generator-form').addEventListener('submit', async function(e) {
						e.preventDefault();
						const formEl = this;
						const btn = document.getElementById('snp-submit-btn');
						const out = document.getElementById('snp-gen-result');
						const wrap = document.getElementById('snp-progress-wrap');
						const stageEl = document.getElementById('snp-progress-stage');
						const metricsEl = document.getElementById('snp-progress-metrics');
						const barEl = document.getElementById('snp-progress-bar');
						const viewActionEl = document.getElementById('snp-view-action');

						const rawLines = document.getElementById('snp-query').value.split(/\r?\n/).map(s => s.trim()).filter(Boolean);
						const requestedCount = Math.max(1, Math.min(100, parseInt(countEl.value || '1', 10)));
						const broadTopic = rawLines[0] || '';
						const batchId = 'b' + Date.now().toString(36);
						const nonce = '<?php echo esc_js( wp_create_nonce( 'snp_generate_nonce' ) ); ?>';

						createdPostIds = [];
						singleViewUrl = '';
						stopRequested = false;
						btn.disabled = true;
						stopBtn.style.display = requestedCount > 1 || rawLines.length > 1 ? 'inline-block' : 'none';
						stopBtn.disabled = false;
						out.innerHTML = '';
						wrap.style.display = 'block';
						viewActionEl.style.display = 'none';
						barEl.style.background = '#1e40af';
						barEl.style.width = '2%';

						let queue = [];
						if (rawLines.length > 1) {
							queue = rawLines.slice(0, 100).map(line => ({
								subject: line,
								headline_hint: '',
								angle: '',
							}));
						} else if (requestedCount > 1 && broadTopic) {
							stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Підбір конкретних героїв / компаній для теми' : 'Planning unique subjects for topic' ); ?> «' + broadTopic + '» (' + requestedCount + ')...';
							metricsEl.textContent = '2% · <?php echo esc_js( $is_uk ? 'Планування тем...' : 'Planning...' ); ?>';

							try {
								const pfd = new FormData();
								pfd.append('action', 'snp_plan_topics');
								pfd.append('nonce', nonce);
								pfd.append('broad_topic', broadTopic);
								pfd.append('count', String(requestedCount));
								pfd.append('mode', modeEl.value);
								pfd.append('tags', document.getElementById('snp-tags').value || '');
								pfd.append('address', document.getElementById('snp-address').value || '');

								const pres = await fetch(ajaxurl, { method: 'POST', body: pfd });
								const pjson = await pres.json();
								if (pjson && pjson.success && pjson.data && Array.isArray(pjson.data.items) && pjson.data.items.length > 0) {
									queue = pjson.data.items.slice(0, requestedCount);
									const previewNames = queue.slice(0, 8).map(it => it.subject).join(', ') + (queue.length > 8 ? ' ...' : '');
									out.innerHTML = '<div class="notice notice-info" style="margin:6px 0;"><p><strong><?php echo esc_js( $is_uk ? 'Автоматично підібрано підтем' : 'Auto-planned subjects' ); ?> (' + queue.length + '):</strong> ' + previewNames + '</p></div>';
								} else {
									const errMsg = (pjson && pjson.data && pjson.data.message) ? pjson.data.message : 'Planning error';
									out.innerHTML = '<div class="notice notice-error" style="margin:6px 0;"><p>' + errMsg + '</p></div>';
									btn.disabled = false;
									stopBtn.style.display = 'none';
									barEl.style.background = '#b91c1c';
									stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Не вдалося підібрати підтеми' : 'Could not plan sub-topics' ); ?>';
									return;
								}
							} catch (perr) {
								out.innerHTML = '<div class="notice notice-error" style="margin:6px 0;"><p>Network error while planning topics</p></div>';
								btn.disabled = false;
								stopBtn.style.display = 'none';
								barEl.style.background = '#b91c1c';
								return;
							}
						} else {
							queue = [{ subject: broadTopic, headline_hint: '', angle: '' }];
						}

						const total = queue.length;
						stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Запуск генерації статей' : 'Starting article generation' ); ?> (0/' + total + ')...';
						metricsEl.textContent = '5% · <?php echo esc_js( $is_uk ? 'Згенеровано' : 'Generated' ); ?>: 0 / ' + total;
						barEl.style.width = '5%';

						let processedCount = 0;
						let generatedCount = 0;
						const listHtml = [];

						const runTask = async (idx) => {
							const item = queue[idx];
							const makeBody = () => {
								const fd = new FormData(formEl);
								fd.set('query', item.subject);
								fd.set('broad_topic', broadTopic);
								fd.set('planned_subject', item.subject);
								fd.set('headline_hint', item.headline_hint || '');
								fd.set('planned_angle', item.angle || '');
								fd.set('batch_id', batchId);
								fd.set('batch_index', String(idx + 1));
								fd.set('batch_total', String(total));
								fd.append('action', 'snp_generate_article');
								fd.append('nonce', nonce);
								return fd;
							};

							let ok = false;
							let lastErr = 'Network error';
							for (let attempt = 0; attempt < 2; attempt++) {
								try {
									const resp = await fetch(ajaxurl, { method: 'POST', body: makeBody() });
									const res = await resp.json();
									if (res && res.success && res.data) {
										const d = res.data;
										generatedCount++;
										if (d.post_id) createdPostIds.push(d.post_id);
										singleViewUrl = d.view_url || d.edit_url || '';
										listHtml.unshift(
											'<div class="notice notice-success" style="margin:6px 0;"><p><strong>#' + (idx + 1) + ' ' + d.title + '</strong> · ' + (d.category_name ? d.category_name + ' · ' : '') + 'Унікальність: ' + d.uniqueness_score + '% · Фото: ' + d.gallery_count + (d.seo_score ? ' · SEO: ' + d.seo_score + '/100' : '') + ' · Коментарі: ' + (d.comments_added || 0) + ' (<a href="' + singleViewUrl + '" target="_blank" rel="noopener noreferrer"><?php echo esc_js( $is_uk ? 'Відкрити' : 'Open' ); ?></a> | <a href="' + d.edit_url + '" target="_blank" rel="noopener noreferrer"><?php echo esc_js( $is_uk ? 'Редагувати' : 'Edit' ); ?></a>)</p></div>'
										);
										ok = true;
										break;
									}
									lastErr = (res && res.data && res.data.message) ? res.data.message : 'Error';
									if (attempt === 0 && /429|timeout|limit/i.test(lastErr)) {
										await new Promise(r => setTimeout(r, 1200));
										continue;
									}
									break;
								} catch (err) {
									lastErr = 'Network error';
									if (attempt === 0) {
										await new Promise(r => setTimeout(r, 1000));
									}
								}
							}

							if (!ok) {
								listHtml.unshift('<div class="notice notice-error" style="margin:6px 0;"><p>#' + (idx + 1) + ' ' + item.subject + ': ' + lastErr + '</p></div>');
							}

							processedCount++;
							const pct = Math.max(5, Math.round((processedCount / total) * 100));
							barEl.style.width = pct + '%';
							stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Обробка та генерація' : 'Generating' ); ?>: "' + item.subject + '" (' + processedCount + '/' + total + ')';
							metricsEl.textContent = pct + '% · <?php echo esc_js( $is_uk ? 'Згенеровано' : 'Generated' ); ?>: ' + generatedCount + ' / ' + total;
							out.innerHTML = listHtml.slice(0, 100).join('');
						};

						// Prime index 0 first, then run 2 parallel workers for articles 2..100.
						if (total > 0 && !stopRequested) {
							await runTask(0);
						}

						if (total > 1 && !stopRequested) {
							let cursor = 1;
							const workers = Array.from({ length: Math.min(2, total - 1) }, async () => {
								while (cursor < total && !stopRequested) {
									const nextIdx = cursor++;
									await runTask(nextIdx);
								}
							});
							await Promise.all(workers);
						}

						btn.disabled = false;
						stopBtn.style.display = 'none';
						barEl.style.width = '100%';
						barEl.style.background = generatedCount > 0 ? '#047857' : '#b91c1c';
						stageEl.textContent = stopRequested
							? '<?php echo esc_js( $is_uk ? 'Генерацію зупинено користувачем' : 'Generation stopped' ); ?>'
							: '<?php echo esc_js( $is_uk ? 'Генерацію завершено' : 'Generation completed' ); ?>';
						metricsEl.textContent = '100% · <?php echo esc_js( $is_uk ? 'Згенеровано' : 'Generated' ); ?>: ' + generatedCount + ' / ' + total;
						if (createdPostIds.length > 0) {
							viewActionEl.style.display = 'flex';
						}
					});
				})();
				</script>
			<?php elseif ( 'providers' === $tab ) : ?>
				<!-- Cross-Site API Export / Import Card -->
				<div class="card" style="max-width: 1100px; padding: 18px 20px; margin-top: 20px;">
					<h3 style="margin-top:0;"><?php echo $is_uk ? 'Експорт та імпорт усіх API-ключів (перенос на інший сайт)' : 'Export & Import All APIs (Site Migration)'; ?></h3>
					<p><?php echo $is_uk ? 'Вивантажте всі заповнені API-ключі та налаштування одним JSON-файлом, щоб за 1 клік перенести їх на інший WordPress-сайт.' : 'Export all filled API keys and formatting preferences as JSON to transfer to another WordPress site in one click.'; ?></p>
					<div style="display:flex; flex-wrap:wrap; gap:16px; align-items:center;">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
							<input type="hidden" name="action" value="snp_export_apis" />
							<?php wp_nonce_field( 'snp_export_apis_nonce' ); ?>
							<button type="submit" class="button button-secondary">
								<?php echo $is_uk ? 'Експортувати всі API (.json)' : 'Export All APIs (.json)'; ?>
							</button>
						</form>

						<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:0;">
							<input type="hidden" name="action" value="snp_import_apis" />
							<?php wp_nonce_field( 'snp_import_apis_nonce' ); ?>
							<input type="file" name="snp_import_file" accept=".json,application/json" />
							<button type="submit" class="button button-primary">
								<?php echo $is_uk ? 'Імпортувати API з файлу' : 'Import APIs from File'; ?>
							</button>
						</form>
					</div>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="snp_save_settings" />
					<input type="hidden" name="active_tab" value="providers" />
					<?php wp_nonce_field( 'snp_save_settings_nonce' ); ?>

					<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; max-width:1100px; margin-top: 18px; gap:12px;">
						<p style="margin:0;">
							<strong><?php echo $is_uk ? 'Важливо: API використовується ТІЛЬКИ якщо заповнено його поле ключа.' : 'Rule: An API is called ONLY when its key field is filled in.'; ?></strong>
						</p>
						<div style="display:flex; align-items:center; gap:10px;">
							<button type="button" class="button button-secondary" id="snp-verify-all-btn">
								<?php echo $is_uk ? 'Перевірити всі заповнені ключі' : 'Verify All Filled Keys'; ?>
							</button>
							<span id="snp-verify-all-summary" style="font-weight:600;"></span>
						</div>
					</div>

					<h3><?php echo $is_uk ? 'Загальні параметри форматування' : 'General Formatting Settings'; ?></h3>
					<table class="form-table" style="max-width: 820px;">
						<tr>
							<th><?php echo $is_uk ? 'Формат редактора' : 'Editor Format'; ?></th>
							<td>
								<select name="snp[editor_mode]">
									<option value="auto" <?php selected( $settings['editor_mode'], 'auto' ); ?>><?php echo $is_uk ? 'Автовизначення (Elementor / Gutenberg / Classic)' : 'Auto-detect (Elementor / Gutenberg / Classic)'; ?></option>
									<option value="elementor" <?php selected( $settings['editor_mode'], 'elementor' ); ?>>Elementor</option>
									<option value="gutenberg" <?php selected( $settings['editor_mode'], 'gutenberg' ); ?>>Gutenberg Block Editor</option>
									<option value="classic" <?php selected( $settings['editor_mode'], 'classic' ); ?>>Classic Editor</option>
								</select>
							</td>
						</tr>
					</table>

					<?php
					$group_titles = array(
						'ai_text'  => $is_uk ? '1. Сервіси генерації та рерайту тексту (AI)' : '1. AI Text & Rewrite Services',
						'research' => $is_uk ? '2. Сервіси пошуку підприємств і фактів' : '2. Web & Enterprise Research Services',
						'images'   => $is_uk ? '3. Сервіси пошуку та верифікації фотографій' : '3. Image Search & Visual Verification APIs',
					);
					foreach ( $group_titles as $group_key => $group_label ) :
						?>
						<h3><?php echo esc_html( $group_label ); ?></h3>
						<table class="widefat striped" style="max-width: 1100px; margin-bottom: 24px;">
							<thead>
								<tr>
									<th><?php echo $is_uk ? 'Сервіс і посилання на API' : 'Service & API Key Link'; ?></th>
									<th><?php echo $is_uk ? 'Тариф і вартість' : 'Pricing & Tier'; ?></th>
									<th><?php echo $is_uk ? 'Якість результату' : 'Quality Assessment'; ?></th>
									<th><?php echo $is_uk ? 'API-ключ і перевірка стану' : 'API Key & Live Check'; ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $catalog[ $group_key ] as $item ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $item['name'] ); ?></strong><br />
											<a href="<?php echo esc_url( $item['api_url'] ); ?>" target="_blank" rel="noopener noreferrer">
												<?php echo $is_uk ? 'Отримати API ключ →' : 'Get API Key →'; ?>
											</a>
										</td>
										<td>
											<strong><?php echo esc_html( $item['tier_label'] ); ?></strong><br />
											<small><?php echo esc_html( $item['pricing'] ); ?></small>
										</td>
										<td><?php echo esc_html( $item['quality'] ); ?></td>
										<td style="min-width:300px;">
											<?php if ( ! empty( $item['no_key'] ) ) : ?>
												<span><?php echo $is_uk ? 'Працює без ключа (безкоштовно)' : 'Active without key (free)'; ?></span>
											<?php else : ?>
												<?php $val = $settings['api_keys'][ $item['id'] ] ?? ''; ?>
												<div style="display:flex; gap:6px; align-items:center;">
													<input type="password" id="snp-key-<?php echo esc_attr( $item['id'] ); ?>" data-provider-id="<?php echo esc_attr( $item['id'] ); ?>" name="snp[api_keys][<?php echo esc_attr( $item['id'] ); ?>]" value="<?php echo esc_attr( $val ); ?>" class="regular-text snp-api-key-input" placeholder="<?php echo esc_attr( $item['placeholder'] ?? '' ); ?>" />
													<button type="button" class="button button-small snp-verify-single-btn" data-provider-id="<?php echo esc_attr( $item['id'] ); ?>">
														<?php echo $is_uk ? 'Перевірити' : 'Verify'; ?>
													</button>
												</div>
												<?php if ( ! empty( $item['extra_field'] ) ) : ?>
													<?php $extra = $settings['api_keys'][ $item['extra_field'] ] ?? ''; ?>
													<input type="text" id="snp-extra-<?php echo esc_attr( $item['id'] ); ?>" name="snp[api_keys][<?php echo esc_attr( $item['extra_field'] ); ?>]" value="<?php echo esc_attr( $extra ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $item['extra_label'] ?? '' ); ?>" style="margin-top:6px;" />
												<?php endif; ?>
												<div id="snp-status-<?php echo esc_attr( $item['id'] ); ?>" style="margin-top:4px; font-size:12px; color:#475569;">
													<?php echo '' !== $val ? ( $is_uk ? 'Збережено · натисніть «Перевірити»' : 'Saved · click Verify' ) : ( $is_uk ? 'Вимкнено (поле порожнє)' : 'Disabled (empty)' ); ?>
												</div>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endforeach; ?>

					<?php submit_button( $is_uk ? 'Зберегти налаштування' : 'Save Settings' ); ?>
				</form>

				<script>
				(function(){
					const verifyNonce = '<?php echo esc_js( wp_create_nonce( 'snp_verify_key_nonce' ) ); ?>';
					async function verifyOne(providerId) {
						const input = document.getElementById('snp-key-' + providerId);
						const extra = document.getElementById('snp-extra-' + providerId);
						const box = document.getElementById('snp-status-' + providerId);
						if (!input || !box) return null;

						const keyVal = input.value.trim();
						if (!keyVal) {
							box.style.color = '#64748b';
							box.textContent = 'Порожнє поле (не перевіряється)';
							return { status: 'empty' };
						}

						box.style.color = '#1e40af';
						box.textContent = 'Перевіряється зʼєднання з API...';

						const fd = new FormData();
						fd.append('action', 'snp_verify_api_key');
						fd.append('nonce', verifyNonce);
						fd.append('provider_id', providerId);
						fd.append('api_key', keyVal);
						if (extra) fd.append('extra_val', extra.value.trim());

						const res = await fetch(ajaxurl, { method: 'POST', body: fd });
						const json = await res.json();
						const d = json && json.data ? json.data : {};

						if (d.status === 'valid') {
							box.style.color = '#047857';
							box.textContent = '✓ ' + d.message + (d.latency_ms ? ' (' + d.latency_ms + ' ms)' : '');
						} else if (d.status === 'quota_exceeded') {
							box.style.color = '#b45309';
							box.textContent = '! ' + d.message;
						} else {
							box.style.color = '#b91c1c';
							box.textContent = '✕ ' + (d.message || 'Помилка перевірки');
						}
						return d;
					}

					document.querySelectorAll('.snp-verify-single-btn').forEach(btn => {
						btn.addEventListener('click', () => verifyOne(btn.dataset.providerId));
					});

					const allBtn = document.getElementById('snp-verify-all-btn');
					const summaryEl = document.getElementById('snp-verify-all-summary');
					if (allBtn) {
						allBtn.addEventListener('click', async () => {
							allBtn.disabled = true;
							summaryEl.textContent = 'Перевірка...';
							let ok = 0, bad = 0, quota = 0;
							const inputs = Array.from(document.querySelectorAll('.snp-api-key-input'));
							for (const inp of inputs) {
								if (!inp.value.trim()) continue;
								const r = await verifyOne(inp.dataset.providerId);
								if (r && r.status === 'valid') ok++;
								else if (r && r.status === 'quota_exceeded') quota++;
								else if (r && r.status !== 'empty') bad++;
							}
							allBtn.disabled = false;
							summaryEl.textContent = 'Працюють: ' + ok + ' | Без балансу/ліміту: ' + quota + ' | Помилка/невірні: ' + bad;
						});
					}
				})();
				</script>
			<?php else : ?>
				<!-- Buyer-Facing Free (10-Day Full Trial) vs PRO Plans (Direct Freemius Link Only) -->
				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; max-width: 980px; margin-top: 20px;">
					<div class="card" style="padding: 22px; margin: 0;">
						<h2><?php echo esc_html( $plans['free']['title'] ); ?></h2>
						<p style="color:#1e40af; font-weight:600; margin-top:-6px;"><?php echo esc_html( $plans['free']['subtitle'] ); ?></p>
						<ul style="list-style: disc; margin-left: 18px;">
							<?php foreach ( $plans['free']['features'] as $feat ) : ?>
								<li><?php echo esc_html( $feat ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>

					<div class="card" style="padding: 22px; margin: 0; border-top: 3px solid #1e40af;">
						<h2>
							<?php echo esc_html( $plans['pro']['title'] ); ?> —
							<?php echo esc_html( $pricing['display_price'] . ' ' . $pricing['period_label'] ); ?>
						</h2>
						<?php if ( ! empty( $pricing['original_price'] ) ) : ?>
							<p style="color: #475569; margin-top: -6px;"><small><?php echo esc_html( $pricing['original_price'] ); ?></small></p>
						<?php endif; ?>
						<p><strong><?php echo $is_uk ? 'Умови PRO-версії:' : 'PRO Plan Conditions:'; ?></strong></p>
						<ul style="list-style: disc; margin-left: 18px;">
							<?php foreach ( $plans['pro']['features'] as $feat ) : ?>
								<li><?php echo esc_html( $feat ); ?></li>
							<?php endforeach; ?>
						</ul>
						<?php if ( ! $is_pro ) : ?>
							<p style="margin-top: 16px;">
								<a href="<?php echo esc_url( $pricing['checkout_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
									<?php echo $is_uk ? 'Перейти на PRO' : 'Upgrade to PRO'; ?>
								</a>
							</p>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
