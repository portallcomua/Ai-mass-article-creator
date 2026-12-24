<?php
/**
 * Clean Commercial WordPress Admin Dashboard.
 *
 * Includes:
 * - Mass Article Generator with live progress bar (%), generated count, and "Перегляд" button opening created posts in a new window
 * - API Services Directory with per-key & batch live verification + Cross-site JSON Export/Import
 * - Free (10-day full trial) vs PRO plans with direct Freemius checkout button ("Перейти на PRO") and NBU UAH pricing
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
		add_action( 'wp_ajax_snp_generate_article', array( $this, 'handle_ajax_generate' ) );
		add_action( 'wp_ajax_snp_plan_topics', array( $this, 'handle_ajax_plan_topics' ) );
		add_action( 'wp_ajax_snp_generate_comments', array( $this, 'handle_ajax_generate_comments' ) );
		add_action( 'wp_ajax_snp_verify_api_key', array( $this, 'handle_ajax_verify_api_key' ) );
		add_action( 'wp_ajax_snp_check_pro_status', array( $this, 'handle_ajax_check_pro_status' ) );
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

	public function handle_ajax_generate(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => 'Недостатньо прав.' ), 403 );
		}
		check_ajax_referer( 'snp_generate_nonce', 'nonce' );

		$result = SNP_Generator::create_article_post(
			array(
				'mode'           => sanitize_text_field( (string) ( $_POST['mode'] ?? 'topic' ) ),
				'category_id'    => absint( $_POST['category_id'] ?? 0 ),
				'additional_images' => max( 0, min( 10, absint( $_POST['additional_images'] ?? 2 ) ) ),
				'query'          => sanitize_text_field( (string) ( $_POST['query'] ?? '' ) ),
				'tags'           => sanitize_text_field( (string) ( $_POST['tags'] ?? '' ) ),
				'address'        => sanitize_text_field( (string) ( $_POST['address'] ?? '' ) ),
				'status'         => sanitize_text_field( (string) ( $_POST['status'] ?? 'draft' ) ),
				'auto_comments'  => ! empty( $_POST['auto_comments'] ),
				'comments_count' => absint( $_POST['comments_count'] ?? 3 ),
				'comments_style' => sanitize_key( (string) ( $_POST['comments_style'] ?? 'discussion' ) ),
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}


	/**
	 * Build a list of distinct, real entities for a broad topic before batch generation.
	 */
	public function handle_ajax_plan_topics(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => 'Недостатньо прав.' ), 403 );
		}
		check_ajax_referer( 'snp_plan_topics_nonce', 'nonce' );
		$topic = sanitize_text_field( (string) ( $_POST['topic'] ?? '' ) );
		$count = max( 1, min( 20, absint( $_POST['count'] ?? 10 ) ) );
		if ( '' === $topic ) {
			wp_send_json_error( array( 'message' => 'Вкажіть широку тему для підбору.' ), 400 );
		}
		$existing = get_posts( array(
			'post_type' => 'post', 'post_status' => array( 'publish', 'draft', 'pending' ),
			'numberposts' => 60, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC',
		) );
		$existing_titles = array();
		foreach ( $existing as $existing_id ) { $existing_titles[] = get_the_title( $existing_id ); }
		$lang = snp_get_site_output_language();
		$language = 'uk' === $lang ? 'українською' : 'English';
		$system = 'You are a careful editorial researcher. Return only valid JSON, no markdown.';
		$prompt = sprintf(
			"Create exactly %d distinct article subjects for a series about: %s.\nOutput language: %s.\nSelect real, identifiable people or companies that genuinely fit this theme. Every item must be a different named entity, not an abstract angle or generic title. Prefer a balanced range of well-documented subjects. Exclude these entities/titles already used on this WordPress site: %s. Do not invent people or companies. Return only a JSON array of strings containing the entity names, one per article. No numbering or explanations.",
			$count, $topic, $language, implode( '; ', array_slice( $existing_titles, 0, 60 ) )
		);
		$result = SNP_Providers::generate_text( $system, $prompt );
		if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ); }
		$raw = trim( (string) ( $result['text'] ?? '' ) );
		$raw = preg_replace( '/^\x60\x60\x60(?:json)?\s*|\s*\x60\x60\x60$/i', '', $raw );
		$items = json_decode( $raw, true );
		if ( ! is_array( $items ) && preg_match( '/\[[\s\S]*\]/', $raw, $match ) ) { $items = json_decode( $match[0], true ); }
		if ( ! is_array( $items ) ) { wp_send_json_error( array( 'message' => 'AI не повернув коректний список тем. Спробуйте ще раз або введіть об’єкти вручну.' ), 422 ); }
		$subjects = array();
		$seen = array();
		foreach ( $items as $item ) {
			if ( ! is_string( $item ) ) { continue; }
			$item = sanitize_text_field( $item );
			$key = sanitize_title( remove_accents( $item ) );
			if ( '' === $item || isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true;
			$subjects[] = $item;
			if ( count( $subjects ) >= $count ) { break; }
		}
		if ( count( $subjects ) < $count ) { wp_send_json_error( array( 'message' => 'Отримано недостатньо різних об’єктів. Зменште кількість або введіть список вручну.' ), 422 ); }
		wp_send_json_success( array( 'subjects' => $subjects ) );
	}

	/**
	 * Generate AI comment drafts for a published post.
	 */
	public function handle_ajax_generate_comments(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Недостатньо прав.' ), 403 );
		}
		check_ajax_referer( 'snp_generate_comments_nonce', 'nonce' );

		$post_ids = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] )
			? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ) ) ) )
			: array( absint( $_POST['post_id'] ?? 0 ) );
		$post_ids = array_slice( $post_ids, 0, 200 );
		$count    = max( 1, min( 5, absint( $_POST['count'] ?? 3 ) ) );
		$style    = sanitize_key( (string) ( $_POST['style'] ?? 'discussion' ) );

		if ( empty( $post_ids ) || ( count( $post_ids ) === 1 && 0 === $post_ids[0] ) ) {
			wp_send_json_error( array( 'message' => 'Оберіть хоча б одну статтю.' ), 400 );
		}

		$results = array();
		foreach ( $post_ids as $post_id ) {
			$result = SNP_Comments::generate_for_post( (int) $post_id, $count, $style );
			if ( is_wp_error( $result ) ) {
				$results[] = array( 'post_id' => (int) $post_id, 'title' => get_the_title( $post_id ), 'error' => $result->get_error_message() );
			} else {
				$results[] = $result;
			}
		}
		wp_send_json_success( array(
			'results' => $results,
			'total_comments' => array_sum( array_map( function( $item ) { return (int) ( $item['count'] ?? 0 ); }, $results ) ),
		) );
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
	 * Force an immediate PayBox / whitelist verification from the plugin dashboard.
	 */
	public function handle_ajax_check_pro_status(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Недостатньо прав.' ), 403 );
		}
		check_ajax_referer( 'snp_check_pro_status_nonce', 'nonce' );
		$state = SNP_UAPM_Billing::sync_license_now();
		wp_send_json_success( $state );
	}

	public function render_page(): void {
		// Refresh PayBox status every time the plugin dashboard is opened so whitelist access is immediate.
		SNP_UAPM_Billing::sync_license_now();
		$lang     = snp_get_site_output_language();
		$is_uk    = ( 'uk' === $lang );
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( (string) $_GET['tab'] ) : 'generator';
		$settings = snp_get_settings();
		$env      = SNP_Editor_Adapter::detect_environment();
		$license  = SNP_UAPM_Billing::get_license_summary();
		$is_pro   = ! empty( $license['active_pro'] );
		if ( $is_pro && 'plans' === $tab ) {
			$tab = 'generator';
		}
		$trial    = SNP_UAPM_Billing::get_trial_status();
		$pricing  = SNP_UAPM_Billing::get_localized_pro_price( $lang );
		$plans    = SNP_UAPM_Billing::get_plans_comparison( $lang );
		$catalog  = SNP_Providers::get_catalog( $lang );

		if ( $is_pro ) {
			$plan_badge = 'PRO';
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
			<p style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
				<button type="button" class="button button-secondary" id="snp-check-pro-status"><?php echo $is_uk ? 'Перевірити PRO / білий список PayBox' : 'Verify PRO / PayBox whitelist'; ?></button>
				<span id="snp-check-pro-result" role="status" aria-live="polite"></span>
			</p>
			<script>
			(function(){
				var btn=document.getElementById('snp-check-pro-status');
				var out=document.getElementById('snp-check-pro-result');
				if(!btn||!out)return;
				btn.addEventListener('click',async function(){
					btn.disabled=true; out.textContent='<?php echo esc_js( $is_uk ? 'Перевіряю домен у PayBox…' : 'Checking domain with PayBox…' ); ?>';
					var fd=new FormData(); fd.append('action','snp_check_pro_status'); fd.append('nonce','<?php echo esc_js( wp_create_nonce( 'snp_check_pro_status_nonce' ) ); ?>');
					try{
						var response=await fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:fd});
						var json=await response.json(); var state=json&&json.data?json.data:{};
						if(!response.ok||!json.success) throw new Error(state.message||'PayBox check failed');
						out.style.color=state.active_pro?'#047857':'#b91c1c';
						out.textContent=state.message||(state.active_pro?'PRO active':'PRO inactive');
						window.location.reload();
					}catch(error){out.style.color='#b91c1c';out.textContent=error.message||'Connection error';btn.disabled=false;}
				});
			})();
			</script>
			<?php if ( $is_pro ) : ?>
				<p><span style="display:inline-block;background:#dcfce7;color:#166534;border:1px solid #86efac;border-radius:4px;padding:6px 10px;font-weight:700;">PRO <?php echo $is_uk ? 'активовано — без обмежень' : 'activated — unlimited access'; ?></span></p>
			<?php else : ?>
				<p><?php echo esc_html( sprintf( $is_uk ? 'Мова генерації: Українська · Редактор сайту: %s · Доступ: %s' : 'Output Language: English · Site Editor: %s · Access: %s', strtoupper( $env['resolved'] ), $plan_badge ) ); ?></p>
			<?php endif; ?>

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
				<?php if ( ! $is_pro ) : ?>
				<a href="?page=<?php echo esc_attr( SNP_PLUGIN_SLUG ); ?>&tab=plans" class="nav-tab <?php echo 'plans' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo $is_uk ? 'Тариф Free / PRO' : 'Free / PRO Plans'; ?>
				</a>
				<?php endif; ?>
				<a href="?page=<?php echo esc_attr( SNP_PLUGIN_SLUG ); ?>&tab=comments" class="nav-tab <?php echo 'comments' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo $is_uk ? 'Коментарі' : 'Comments'; ?>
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
								<th><label for="snp-query"><?php echo $is_uk ? 'Тема або назва підприємства (або список через новий рядок)' : 'Topic or Enterprise Name (one per line for batch)'; ?></label></th>
								<td>
									<textarea id="snp-query" name="query" rows="3" class="large-text" placeholder="<?php echo $is_uk ? 'Наприклад: Історії успіху або Фабрика Грона' : 'e.g. Success Stories or Grona Factory'; ?>" required></textarea>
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
								<th><label for="snp-category"><?php echo $is_uk ? 'Категорія статей' : 'Article Category'; ?></label></th>
								<td>
									<select id="snp-category" name="category_id" class="regular-text">
										<option value="0"><?php echo $is_uk ? 'Без категорії (за замовчуванням)' : 'Default category'; ?></option>
										<?php foreach ( get_categories( array( 'hide_empty' => false, 'taxonomy' => 'category' ) ) as $category ) : ?>
											<option value="<?php echo esc_attr( $category->term_id ); ?>"><?php echo esc_html( $category->name ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php echo $is_uk ? 'Усі створені статті буде додано до вибраної категорії.' : 'All generated articles will be assigned to this category.'; ?></p>
								</td>
							</tr>
							<tr>
								<th><label for="snp-additional-images"><?php echo $is_uk ? 'Додаткові фото в статті' : 'Additional in-article photos'; ?></label></th>
								<td>
									<input type="number" id="snp-additional-images" name="additional_images" min="0" max="10" value="2" style="width:90px;" />
									<p class="description"><?php echo $is_uk ? 'Кількість фото всередині статті. Головне (мініатюра) зображення додається окремо. Можна вибрати від 0 до 10.' : 'Images inside the article. The featured image is separate. Choose 0 to 10.'; ?></p>
								</td>
							</tr>
							<tr>
								<th><label for="snp-count"><?php echo $is_uk ? 'Кількість статей' : 'Number of Articles'; ?></label></th>
								<td>
									<input type="number" id="snp-count" name="count" min="1" max="20" value="1" style="width:90px;" />
									<small style="color:#64748b; margin-left:8px;">
										<?php echo $is_uk ? '(Якщо вказано 1 тему, створиться обрана кількість унікальних статей)' : '(Generates N unique variations or 1 per line)'; ?>
									</small>
									<p style="margin:8px 0 0;"><label><input type="checkbox" id="snp-auto-subjects" checked /> <?php echo $is_uk ? 'Автоматично підібрати різних реальних людей або компанії для широкої теми (рекомендовано)' : 'Automatically select distinct real people or companies for a broad topic (recommended)'; ?></label></p>
									<p class="description"><?php echo $is_uk ? 'Якщо введено кілька рядків — кожен рядок використовується окремо. Для однієї широкої теми AI спочатку сформує список різних конкретних об’єктів.' : 'If multiple lines are entered, each line is used as provided. For one broad topic, AI first selects distinct named entities.'; ?></p>
								</td>
							</tr>
							<tr>
								<th><?php echo $is_uk ? 'Коментарі до нових статей' : 'Comments for new articles'; ?></th>
								<td>
									<label><input type="checkbox" id="snp-auto-comments" name="auto_comments" value="1" /> <?php echo $is_uk ? 'Автоматично створювати коментарі до кожної нової статті' : 'Automatically generate comments for each new article'; ?></label>
									<div style="margin-top:8px;">
										<label><?php echo $is_uk ? 'Кількість' : 'Count'; ?>
											<input type="number" name="comments_count" min="1" max="5" value="3" style="width:70px;" />
										</label>
										<label style="margin-left:12px;"><?php echo $is_uk ? 'Стиль' : 'Style'; ?>
											<select name="comments_style">
												<option value="discussion"><?php echo $is_uk ? 'Для обговорення' : 'Discussion'; ?></option>
												<option value="supportive"><?php echo $is_uk ? 'Доброзичливі' : 'Supportive'; ?></option>
												<option value="question"><?php echo $is_uk ? 'Із запитаннями' : 'Questions'; ?></option>
												<option value="neutral"><?php echo $is_uk ? 'Нейтральні' : 'Neutral'; ?></option>
											</select>
										</label>
									</div>
									<p class="description"><?php echo $is_uk ? 'Для кожної нової статті коментарі генеруються автоматично — вибирати статтю не потрібно.' : 'Comments are generated automatically for every new article; no article selection is needed.'; ?></p>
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
						</table>
						<p class="submit">
							<button type="submit" class="button button-primary" id="snp-submit-btn">
								<?php echo $is_uk ? 'Згенерувати статті, рерайт і галерею' : 'Generate Articles, Rewrite & Gallery'; ?>
							</button>
						</p>

						<!-- Live Progress Bar & "Перегляд" Button -->
						<div id="snp-progress-wrap" style="display:none; margin-top:16px; padding:16px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px;">
							<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; font-weight:600; color:#0f172a;">
								<span id="snp-progress-stage"><?php echo $is_uk ? 'Пошук і генерація статей...' : 'Searching and generating articles...'; ?></span>
								<span id="snp-progress-metrics" style="font-family:monospace;">0% · <?php echo $is_uk ? 'Згенеровано: 0 / 1' : 'Generated: 0 / 1'; ?></span>
							</div>
							<div style="width:100%; height:12px; background:#e2e8f0; border-radius:999px; overflow:hidden;">
								<div id="snp-progress-bar" style="width:0%; height:100%; background:#1e40af; transition:width 0.3s ease;"></div>
							</div>
							<div id="snp-view-action" style="display:none; margin-top:14px; display:none; align-items:center; gap:12px; flex-wrap:wrap;">
								<button type="button" id="snp-open-preview-btn" class="button button-primary">
									<?php echo $is_uk ? 'Перегляд' : 'Preview'; ?>
								</button>
								<span style="color:#047857; font-weight:600;">
									<?php echo $is_uk ? '100% завершено — натисніть «Перегляд», щоб відкрити створені статті у новому вікні.' : '100% complete — click Preview to open created articles in a new window.'; ?>
								</span>
							</div>
						</div>

						<div id="snp-gen-result" style="margin-top:14px;"></div>
					</form>
				</div>
				<script>
				(function(){
					const modeEl = document.getElementById('snp-mode');
					const rowAddr = document.getElementById('snp-row-address');
					modeEl.addEventListener('change', function() {
						rowAddr.style.display = this.value === 'company' ? '' : 'none';
					});

					let createdViewUrls = [];
					const previewBtn = document.getElementById('snp-open-preview-btn');
					if (previewBtn) {
						previewBtn.addEventListener('click', function() {
							createdViewUrls.forEach(function(url) {
								if (url) {
									window.open(url, '_blank', 'noopener,noreferrer');
								}
							});
						});
					}

					document.getElementById('snp-generator-form').addEventListener('submit', async function(e) {
						e.preventDefault();
						const btn = document.getElementById('snp-submit-btn');
						const out = document.getElementById('snp-gen-result');
						const wrap = document.getElementById('snp-progress-wrap');
						const stageEl = document.getElementById('snp-progress-stage');
						const metricsEl = document.getElementById('snp-progress-metrics');
						const barEl = document.getElementById('snp-progress-bar');
						const viewActionEl = document.getElementById('snp-view-action');

						const rawLines = document.getElementById('snp-query').value.split(/\r?\n/).map(s => s.trim()).filter(Boolean);
						const requestedCount = Math.max(1, Math.min(20, parseInt(document.getElementById('snp-count').value || '1', 10)));
						let queue = rawLines.length > 1 ? rawLines : Array.from({ length: requestedCount }, () => rawLines[0] || '');
						if (rawLines.length === 1 && requestedCount > 1 && modeEl.value === 'topic' && document.getElementById('snp-auto-subjects').checked) {
							stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Підбираємо різних реальних людей і компанії...' : 'Selecting distinct real people and companies...' ); ?>';
							const planData = new FormData();
							planData.append('action', 'snp_plan_topics');
							planData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'snp_plan_topics_nonce' ) ); ?>');
							planData.append('topic', rawLines[0]);
							planData.append('count', requestedCount);
							try {
								const planResp = await fetch(ajaxurl, { method: 'POST', body: planData });
								const plan = await planResp.json();
								if (!plan.success || !plan.data || !Array.isArray(plan.data.subjects)) { throw new Error(plan.data && plan.data.message ? plan.data.message : 'Не вдалося підібрати різні теми.'); }
								queue = plan.data.subjects;
							} catch (err) {
								btn.disabled = false;
								wrap.style.display = 'none';
								out.textContent = err.message || 'Помилка підбору тем.';
								return;
							}
						}
						const total = queue.length;

						createdViewUrls = [];
						btn.disabled = true;
						out.innerHTML = '';
						wrap.style.display = 'block';
						viewActionEl.style.display = 'none';
						barEl.style.width = '5%';
						stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Пошук джерел та верифікація даних...' : 'Searching sources & verifying data...' ); ?>';
						metricsEl.textContent = '5% · <?php echo esc_js( $is_uk ? 'Згенеровано' : 'Generated' ); ?>: 0 / ' + total;

						let generatedCount = 0;
						const listHtml = [];

						for (let i = 0; i < total; i++) {
							const itemQuery = queue[i];
							const basePct = Math.round((i / total) * 100);
							const midPct = Math.min(95, Math.max(basePct + 10, Math.round(((i + 0.45) / total) * 100)));

							barEl.style.width = midPct + '%';
							stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Пошук, рерайт і добір фото для' : 'Researching, rewriting & matching photos for' ); ?>: "' + itemQuery + '" (' + (i + 1) + '/' + total + ')';
							metricsEl.textContent = midPct + '% · <?php echo esc_js( $is_uk ? 'Згенеровано' : 'Generated' ); ?>: ' + generatedCount + ' / ' + total;

							const fd = new FormData(this);
							fd.set('query', itemQuery);
							fd.append('action', 'snp_generate_article');
							fd.append('nonce', '<?php echo esc_js( wp_create_nonce( 'snp_generate_nonce' ) ); ?>');

							try {
								const resp = await fetch(ajaxurl, { method: 'POST', body: fd });
								const res = await resp.json();
								if (!res.success) {
									listHtml.push('<div class="notice notice-error"><p>' + itemQuery + ': ' + (res.data && res.data.message ? res.data.message : 'Error') + '</p></div>');
								} else {
									generatedCount++;
									const d = res.data;
									const openUrl = d.view_url || d.edit_url;
									if (openUrl) createdViewUrls.push(openUrl);
									listHtml.push(
										'<div class="notice notice-success"><p><strong>' + d.title + '</strong> · ' + (d.source_check_available ? ('Унікальність щодо джерел: ' + d.uniqueness_score + '%') : 'Перевірка за зовнішніми джерелами: немає даних') + ' · Унікальність щодо матеріалів сайту: ' + (d.site_uniqueness_score || 0) + '% · SEO: ' + (d.seo_score || 0) + '/100 · Редактор: ' + d.editor_used + ' · Фото: ' + d.gallery_count + ' · Коментарі: ' + (d.comments_count || 0) + ' (<a href="' + openUrl + '" target="_blank" rel="noopener noreferrer"><?php echo esc_js( $is_uk ? 'Відкрити статтю' : 'View Post' ); ?></a> | <a href="' + d.edit_url + '" target="_blank" rel="noopener noreferrer"><?php echo esc_js( $is_uk ? 'Редагувати' : 'Edit' ); ?></a>)</p></div>'
									);
								}
							} catch (err) {
								listHtml.push('<div class="notice notice-error"><p>' + itemQuery + ': Network error</p></div>');
							}

							const donePct = Math.round(((i + 1) / total) * 100);
							barEl.style.width = donePct + '%';
							metricsEl.textContent = donePct + '% · <?php echo esc_js( $is_uk ? 'Згенеровано' : 'Generated' ); ?>: ' + generatedCount + ' / ' + total;
							out.innerHTML = listHtml.join('');
						}

						btn.disabled = false;
						barEl.style.width = '100%';
						stageEl.textContent = '<?php echo esc_js( $is_uk ? 'Генерацію завершено' : 'Generation completed' ); ?>';
						metricsEl.textContent = '100% · <?php echo esc_js( $is_uk ? 'Згенеровано' : 'Generated' ); ?>: ' + generatedCount + ' / ' + total;
						if (createdViewUrls.length > 0) {
							viewActionEl.style.display = 'flex';
						}
					});
				})();
				</script>
			<?php elseif ( 'comments' === $tab ) : ?>
				<?php
				$comment_posts = get_posts(
					array(
						'post_type'        => 'post',
						'post_status'      => 'publish',
						'numberposts'      => -1,
						'orderby'          => 'title',
						'order'            => 'ASC',
						'suppress_filters' => false,
					)
				);
				?>
				<div class="card" style="max-width: 1000px; padding: 20px; margin-top: 20px;">
					<h3><?php echo $is_uk ? 'Коментарі до вже створених статей' : 'Comments for Existing Articles'; ?></h3>
					<p><?php echo $is_uk ? 'Позначте одну, декілька статей або натисніть «Вибрати всі». Для кожної обраної статті буде створено вказану кількість коментарів.' : 'Select one, several, or all published articles. The selected number of comments will be generated for each article.'; ?></p>
					<p><label for="snp-comments-search"><strong><?php echo $is_uk ? 'Пошук за назвою статті' : 'Search articles by title'; ?></strong></label><br /><input type="search" id="snp-comments-search" class="regular-text" style="width:100%;max-width:520px;" placeholder="<?php echo esc_attr( $is_uk ? 'Почніть вводити назву…' : 'Start typing a title…' ); ?>" /></p>
					<p><label><input type="checkbox" id="snp-comments-select-all" /> <strong><?php echo $is_uk ? 'Вибрати всі знайдені статті' : 'Select all visible articles'; ?></strong></label> <span id="snp-comments-visible-count" class="description"></span></p>
					<div style="max-height:360px; overflow:auto; border:1px solid #dcdcde; padding:10px; background:#fff;">
						<?php if ( empty( $comment_posts ) ) : ?>
							<p><?php echo $is_uk ? 'Опублікованих статей поки немає.' : 'There are no published articles yet.'; ?></p>
						<?php else : ?>
							<?php foreach ( $comment_posts as $comment_post ) : ?>
								<label class="snp-comments-post-row" data-title="<?php echo esc_attr( $comment_post->post_title ); ?>" style="display:block; padding:5px 0; border-bottom:1px solid #f0f0f1;">
									<input type="checkbox" class="snp-comments-post-checkbox" name="post_ids[]" value="<?php echo (int) $comment_post->ID; ?>" />
									<?php echo esc_html( $comment_post->post_title ); ?>
								</label>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
					<form id="snp-comments-form">
						<table class="form-table">
							<tr>
								<th><label for="snp-comments-count"><?php echo $is_uk ? 'Коментарів до кожної статті' : 'Comments per article'; ?></label></th>
								<td><input type="number" id="snp-comments-count" name="count" min="1" max="5" value="3" /></td>
							</tr>
							<tr>
								<th><label for="snp-comments-style"><?php echo $is_uk ? 'Стиль коментарів' : 'Comment style'; ?></label></th>
								<td>
									<select id="snp-comments-style" name="style">
										<option value="discussion"><?php echo $is_uk ? 'Для обговорення' : 'Discussion'; ?></option>
										<option value="supportive"><?php echo $is_uk ? 'Доброзичливі' : 'Supportive'; ?></option>
										<option value="question"><?php echo $is_uk ? 'Із запитаннями' : 'Questions'; ?></option>
										<option value="neutral"><?php echo $is_uk ? 'Нейтральні' : 'Neutral'; ?></option>
									</select>
								</td>
							</tr>
						</table>
						<p><button type="submit" class="button button-primary" id="snp-comments-submit"><?php echo $is_uk ? 'Згенерувати коментарі для вибраних статей' : 'Generate comments for selected articles'; ?></button></p>
						<div id="snp-comments-result" aria-live="polite"></div>
					</form>
				</div>
				<script>
				(function(){
					const form = document.getElementById('snp-comments-form');
					if (!form) return;
					const all = document.getElementById('snp-comments-select-all');
					const search = document.getElementById('snp-comments-search');
					const rows = Array.from(document.querySelectorAll('.snp-comments-post-row'));
					const checks = Array.from(document.querySelectorAll('.snp-comments-post-checkbox'));
					const visibleChecks = function(){ return rows.filter(function(row){ return row.style.display !== 'none'; }).map(function(row){ return row.querySelector('.snp-comments-post-checkbox'); }).filter(Boolean); };
					const updateVisibleCount = function(){ const visible=visibleChecks(); const el=document.getElementById('snp-comments-visible-count'); if(el) el.textContent='('+visible.length+')'; if(all){ all.checked=visible.length>0 && visible.every(function(box){return box.checked;}); all.indeterminate=visible.some(function(box){return box.checked;}) && !all.checked; } };
					if(search) search.addEventListener('input',function(){ const q=search.value.trim().toLocaleLowerCase(); rows.forEach(function(row){ row.style.display=row.dataset.title.toLocaleLowerCase().includes(q)?'block':'none'; }); updateVisibleCount(); });
					if(all) all.addEventListener('change',function(){ visibleChecks().forEach(function(box){box.checked=all.checked;}); updateVisibleCount(); });
					checks.forEach(function(box){box.addEventListener('change',updateVisibleCount);});
					updateVisibleCount();
					form.addEventListener('submit', async function(e){
						e.preventDefault();
						const selected = checks.filter(function(box){ return box.checked; }).map(function(box){ return box.value; });
						const output = document.getElementById('snp-comments-result');
						const button = document.getElementById('snp-comments-submit');
						if (!selected.length) { output.textContent = '<?php echo esc_js( $is_uk ? 'Спочатку виберіть хоча б одну статтю.' : 'Select at least one article first.' ); ?>'; return; }
						button.disabled = true;
						output.textContent = '<?php echo esc_js( $is_uk ? 'Генерація коментарів…' : 'Generating comments…' ); ?>';
						const data = new FormData(form);
						selected.forEach(function(id){ data.append('post_ids[]', id); });
						data.append('action', 'snp_generate_comments');
						data.append('nonce', '<?php echo esc_js( wp_create_nonce( 'snp_generate_comments_nonce' ) ); ?>');
						try {
							const response = await fetch(ajaxurl, { method: 'POST', body: data });
							const result = await response.json();
							output.replaceChildren();
							if (!result.success) { output.textContent = result.data && result.data.message ? result.data.message : 'Generation failed'; return; }
							const summary = document.createElement('p');
							summary.textContent = '<?php echo esc_js( $is_uk ? 'Створено коментарів: ' : 'Comments created: ' ); ?>' + result.data.total_comments;
							output.appendChild(summary);
							result.data.results.forEach(function(item){
								const block = document.createElement('div');
								block.style.cssText = 'padding:10px;margin:10px 0;background:#f6f7f7;border-left:3px solid ' + (item.error ? '#b91c1c' : '#2271b1') + ';';
								const title = document.createElement('strong');
								title.textContent = item.title || ('#' + item.post_id);
								block.appendChild(title);
								if (item.error) {
									const err = document.createElement('p'); err.textContent = item.error; block.appendChild(err);
								} else {
									const count = document.createElement('p'); count.textContent = item.count + ' <?php echo esc_js( $is_uk ? 'коментарів опубліковано' : 'comments published' ); ?>'; block.appendChild(count);
									item.created.forEach(function(comment){ const p = document.createElement('p'); p.textContent = comment.content; block.appendChild(p); });
								}
								output.appendChild(block);
							});
							const link = document.createElement('a');
							link.href = '<?php echo esc_js( admin_url( 'edit-comments.php' ) ); ?>';
							link.textContent = '<?php echo esc_js( $is_uk ? 'Переглянути коментарі' : 'View comments' ); ?>';
							output.appendChild(link);
						} catch (error) {
							output.textContent = '<?php echo esc_js( $is_uk ? 'Помилка з’єднання. Спробуйте ще раз.' : 'Connection error. Please try again.' ); ?>';
						} finally { button.disabled = false; }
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
