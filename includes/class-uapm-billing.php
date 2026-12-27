<?php
/**
 * Freemius (SDK-free Direct Link) + UA Project Manager PayBox Billing Integration (Service ID: 14).
 *
 * - Free Trial: 10 days of 100% full Pro functionality from activation.
 * - Direct Payment Link: Opens the configured Freemius checkout URL directly on "Перейти на PRO".
 * - Live Pricing & UAH Conversion: Syncs price from Freemius / UA Project Manager PayBox and converts to UAH via NBU on Ukrainian sites.
 * - Background PayBox Sync: Syncs checkout returns and site status with UA Project Manager PayBox without any manual license-key form.
 *
 * @package Ai_Mass_Article_Creator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_UAPM_Billing {

	const CACHE_LICENSE_OPTION = 'snp_uapm_license_state';
	const CACHE_PRICING_KEY    = 'snp_uapm_paybox_service_14';
	const CACHE_NBU_KEY        = 'snp_nbu_exchange_rate_';
	const TRIAL_STARTED_OPTION = 'snp_trial_started_at';
	const CRON_HOOK            = 'snp_uapm_daily_license_sync';
	const FREE_TRIAL_DAYS      = 10;

	/**
	 * Ensure 10-day free full-featured trial start time is recorded once.
	 */
	public static function ensure_trial_started(): int {
		$started = (int) get_option( self::TRIAL_STARTED_OPTION, 0 );
		if ( $started <= 0 ) {
			$started = time();
			update_option( self::TRIAL_STARTED_OPTION, $started, false );
		}
		return $started;
	}

	/**
	 * Register daily background status sync & trial timestamp.
	 */
	public static function init(): void {
		self::ensure_trial_started();

		add_action( 'uapm_license_updated', array( __CLASS__, 'sync_license_now' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'sync_license_now' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_background_sync' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Periodically sync license / domain whitelist status when admin dashboard is opened.
	 */
	public static function maybe_background_sync(): void {
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( get_transient( 'snp_uapm_sync_throttle' ) ) {
			return;
		}
		set_transient( 'snp_uapm_sync_throttle', '1', 5 * MINUTE_IN_SECONDS );
		self::sync_license_now();
	}

	/**
	 * Clear scheduled events on deactivation (keeps trial timestamp to prevent trial reset).
	 */
	public static function deactivate(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	/**
	 * Return detailed 10-day Free Full Trial status.
	 */
	public static function get_trial_status(): array {
		$started_at = self::ensure_trial_started();
		$expires_at = $started_at + ( self::FREE_TRIAL_DAYS * DAY_IN_SECONDS );
		$remaining  = max( 0, $expires_at - time() );
		$is_active  = $remaining > 0;
		$days_left  = (int) ceil( $remaining / DAY_IN_SECONDS );
		$hours_left = (int) ceil( $remaining / HOUR_IN_SECONDS );

		return array(
			'started_at' => $started_at,
			'expires_at' => $expires_at,
			'remaining'  => $remaining,
			'days_left'  => $days_left,
			'hours_left' => $hours_left,
			'is_active'  => $is_active,
			'is_expired' => ! $is_active,
			'total_days' => self::FREE_TRIAL_DAYS,
		);
	}

	/**
	 * Check whether 10-day Free Full Trial is currently active.
	 */
	public static function is_trial_active(): bool {
		$status = self::get_trial_status();
		return ! empty( $status['is_active'] );
	}

	/**
	 * Check whether site has full plugin access (Pro active OR within 10-day Free Full Trial).
	 */
	public static function has_full_access(): bool {
		return self::is_pro_active() || self::is_trial_active();
	}

	/**
	 * Check whether article generation is currently allowed.
	 */
	public static function can_generate_article(): bool {
		return self::has_full_access();
	}

	/**
	 * Fetch Pro pricing & direct Freemius checkout URL from PayBox / Freemius.
	 *
	 * @param bool $force Bypass transient cache.
	 * @return array
	 */
	public static function get_paybox_pricing( bool $force = false ): array {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_PRICING_KEY );
			if ( is_array( $cached ) && ! empty( $cached['checkout_url'] ) ) {
				return $cached;
			}
		}

		$base_url     = rtrim( SNP_UAPM_BASE_URL, '/' );
		$service_id   = (int) SNP_UAPM_SERVICE_ID;
		$project_slug = defined( 'SNP_UAPM_PROJECT_SLUG' ) ? SNP_UAPM_PROJECT_SLUG : strtolower( SNP_PLUGIN_SLUG );
		$api_key      = defined( 'SNP_UAPM_API_KEY' ) ? trim( (string) SNP_UAPM_API_KEY ) : '';
		$domain_host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$common_query = array(
			'domain' => $domain_host,
			'site'   => home_url(),
		);
		if ( '' !== $api_key ) {
			$common_query['api_key'] = $api_key;
		}

		// UA Project Manager PayBox exposes /wp-json/upb/v1/service?service=14.
		$endpoints = array(
			add_query_arg( array_merge( $common_query, array( 'service' => $service_id ) ), $base_url . '/wp-json/upb/v1/service' ),
			add_query_arg( array_merge( $common_query, array( 'service' => $service_id ) ), $base_url . '/wp-json/upb/v1/status' ),
			add_query_arg( array_merge( $common_query, array( 'id' => $service_id ) ), $base_url . '/wp-json/upb/v1/service' ),
		);

		$remote_data = array();
		$source      = 'fallback_default';

		foreach ( $endpoints as $url ) {
			$res = wp_remote_get(
				$url,
				array(
					'timeout' => 10,
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);
			if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
				$json = json_decode( wp_remote_retrieve_body( $res ), true );
				if ( is_array( $json ) ) {
					$candidate = isset( $json['service'] ) && is_array( $json['service'] ) ? $json['service'] : $json;
					if (
						isset( $candidate['price_usd'] ) ||
						isset( $candidate['price_uah'] ) ||
						isset( $candidate['price'] ) ||
						isset( $candidate['amount'] ) ||
						isset( $candidate['checkout_url'] ) ||
						isset( $candidate['url'] )
					) {
						$remote_data = $candidate;
						$source      = 'uapm_paybox_live';
						break;
					}
				}
			}
		}

		$freemius_plugin_id = (string) ( $remote_data['freemius_plugin_id'] ?? $remote_data['fs_plugin_id'] ?? ( defined( 'SNP_FREEMIUS_PLUGIN_ID' ) ? SNP_FREEMIUS_PLUGIN_ID : '' ) );
		$raw_price          = 0.0;
		if ( isset( $remote_data['price_usd'] ) && is_numeric( $remote_data['price_usd'] ) ) {
			$raw_price = (float) $remote_data['price_usd'];
		} elseif ( isset( $remote_data['amount'] ) && is_numeric( $remote_data['amount'] ) ) {
			$raw_price = (float) $remote_data['amount'];
		} elseif ( isset( $remote_data['price'] ) ) {
			$numeric_str = preg_replace( '/[^0-9.]/', '', (string) $remote_data['price'] );
			$raw_price   = is_numeric( $numeric_str ) ? (float) $numeric_str : 0.0;
		}

		$raw_currency = strtoupper( sanitize_text_field( (string) ( $remote_data['currency'] ?? 'USD' ) ) );
		$paybox_uah   = isset( $remote_data['price_uah'] ) && is_numeric( $remote_data['price_uah'] ) ? (int) round( (float) $remote_data['price_uah'] ) : 0;
		$paybox_rate  = isset( $remote_data['exchange_rate'] ) && is_numeric( $remote_data['exchange_rate'] ) ? (float) $remote_data['exchange_rate'] : 0.0;

		if ( ! empty( $remote_data['lifetime'] ) ) {
			$period = 'lifetime';
		} else {
			$period = sanitize_text_field( (string) ( $remote_data['billing_cycle'] ?? $remote_data['period'] ?? 'lifetime' ) );
		}

		$checkout_url = '';
		if ( ! empty( $remote_data['checkout_url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['checkout_url'] );
		} elseif ( ! empty( $remote_data['url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['url'] );
		} elseif ( ! empty( $remote_data['freemius_checkout_url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['freemius_checkout_url'] );
		} elseif ( defined( 'SNP_FREEMIUS_CHECKOUT_URL' ) && '' !== trim( (string) SNP_FREEMIUS_CHECKOUT_URL ) ) {
			$checkout_url = esc_url_raw( trim( (string) SNP_FREEMIUS_CHECKOUT_URL ) );
		}

		if ( '' === trim( $freemius_plugin_id ) && '' !== $checkout_url && preg_match( '#/(?:plugin|product)/(\d+)#', $checkout_url, $m ) ) {
			$freemius_plugin_id = $m[1];
		}

		if ( $raw_price <= 0 ) {
			$raw_price = 49.0;
		}
		if ( '' === $checkout_url ) {
			$checkout_url = 'https://checkout.freemius.com/product/47580/plan/83774/';
		}

		$pricing = array(
			'service_id'         => $service_id,
			'freemius_plugin_id' => $freemius_plugin_id,
			'raw_price'          => $raw_price,
			'raw_currency'       => $raw_currency,
			'paybox_uah'         => $paybox_uah,
			'paybox_rate'        => $paybox_rate,
			'period'             => $period,
			'checkout_url'       => $checkout_url,
			'webhook_url'        => sprintf( '%s/wp-json/upb/v1/freemius/webhook/%d', $base_url, $service_id ),
			'source'             => $source,
		);

		set_transient( self::CACHE_PRICING_KEY, $pricing, 30 * MINUTE_IN_SECONDS );
		return $pricing;
	}

	/**
	 * Fetch Pro plan price directly from Freemius public REST API (no SDK required).
	 */
	private static function fetch_freemius_public_pricing( string $plugin_id ): array {
		$url = sprintf( 'https://api.freemius.com/v1/plugins/%s/pricing.json?is_Sandbox=false', rawurlencode( $plugin_id ) );
		$res = wp_remote_get( $url, array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $data['plans'] ) || ! is_array( $data['plans'] ) ) {
			return array();
		}

		foreach ( $data['plans'] as $plan ) {
			if ( empty( $plan['is_free'] ) && ! empty( $plan['pricing'] ) && is_array( $plan['pricing'] ) ) {
				$first = $plan['pricing'][0];
				if ( ! empty( $first['annual_price'] ) ) {
					return array(
						'plan_id'  => (string) ( $plan['id'] ?? '' ),
						'price'    => (float) $first['annual_price'],
						'currency' => strtoupper( (string) ( $first['currency'] ?? 'USD' ) ),
						'period'   => 'year',
					);
				}
				if ( ! empty( $first['monthly_price'] ) ) {
					return array(
						'plan_id'  => (string) ( $plan['id'] ?? '' ),
						'price'    => (float) $first['monthly_price'],
						'currency' => strtoupper( (string) ( $first['currency'] ?? 'USD' ) ),
						'period'   => 'month',
					);
				}
				if ( ! empty( $first['lifetime_price'] ) ) {
					return array(
						'plan_id'  => (string) ( $plan['id'] ?? '' ),
						'price'    => (float) $first['lifetime_price'],
						'currency' => strtoupper( (string) ( $first['currency'] ?? 'USD' ) ),
						'period'   => 'lifetime',
					);
				}
			}
		}

		return array();
	}

	/**
	 * Fetch official National Bank of Ukraine (NBU) exchange rate to UAH.
	 */
	public static function get_nbu_uah_rate( string $currency = 'USD' ): float {
		$currency = strtoupper( preg_replace( '/[^A-Z]/', '', $currency ) );
		if ( 'UAH' === $currency ) {
			return 1.0;
		}
		if ( '' === $currency ) {
			$currency = 'USD';
		}

		$cache_key = self::CACHE_NBU_KEY . $currency;
		$cached    = get_transient( $cache_key );
		if ( is_numeric( $cached ) && (float) $cached > 0 ) {
			return (float) $cached;
		}

		$url = add_query_arg(
			array(
				'valcode' => $currency,
				'json'    => '',
			),
			'https://bank.gov.ua/NBUStatService/v1/statdirectory/exchange'
		);

		$res = wp_remote_get( $url, array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
			$data = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! empty( $data[0]['rate'] ) && (float) $data[0]['rate'] > 0 ) {
				$rate = (float) $data[0]['rate'];
				set_transient( $cache_key, $rate, 12 * HOUR_IN_SECONDS );
				return $rate;
			}
		}

		return ( 'EUR' === $currency ) ? 47.5 : 45.0;
	}

	/**
	 * Format Pro price automatically: converted to UAH (грн) via NBU rate on Ukrainian sites, original currency otherwise.
	 */
	public static function get_localized_pro_price( string $lang = 'uk', bool $force = false ): array {
		$pricing = self::get_paybox_pricing( $force );
		$amount  = (float) $pricing['raw_price'];
		$curr    = (string) $pricing['raw_currency'];

		if ( 'uk' === $lang ) {
			$rate      = ! empty( $pricing['paybox_rate'] )
				? (float) $pricing['paybox_rate']
				: ( ( 'UAH' === $curr ) ? 1.0 : self::get_nbu_uah_rate( $curr ) );
			$uah_price = ! empty( $pricing['paybox_uah'] )
				? (int) $pricing['paybox_uah']
				: (int) round( $amount * $rate );
			return array(
				'display_price'  => number_format( $uah_price, 0, '.', ' ' ) . ' грн',
				'original_price' => ( 'UAH' !== $curr ) ? sprintf( '(%s %s · курс %.2f грн)', $amount, $curr, $rate ) : '',
				'currency'       => 'UAH',
				'uah_amount'     => $uah_price,
				'nbu_rate'       => $rate,
				'period_label'   => self::translate_period( $pricing['period'], true ),
				'checkout_url'   => $pricing['checkout_url'],
				'webhook_url'    => $pricing['webhook_url'],
				'source'         => $pricing['source'],
			);
		}

		$symbol = ( 'EUR' === $curr ) ? '€' : ( ( 'USD' === $curr ) ? '$' : $curr . ' ' );
		return array(
			'display_price'  => $symbol . number_format( $amount, 2, '.', '' ),
			'original_price' => '',
			'currency'       => $curr,
			'uah_amount'     => 0,
			'nbu_rate'       => 1.0,
			'period_label'   => self::translate_period( $pricing['period'], false ),
			'checkout_url'   => $pricing['checkout_url'],
			'webhook_url'    => $pricing['webhook_url'],
			'source'         => $pricing['source'],
		);
	}

	private static function translate_period( string $period, bool $is_uk ): string {
		$p = strtolower( $period );
		if ( 'month' === $p || 'monthly' === $p ) {
			return $is_uk ? '/ місяць' : '/ month';
		}
		if ( 'lifetime' === $p || 'once' === $p ) {
			return $is_uk ? '(одноразово)' : '(one-time)';
		}
		return $is_uk ? '/ рік' : '/ year';
	}

	/**
	 * Silently synchronize Pro status with local or remote UA Project Manager PayBox (no manual license form required).
	 */
	public static function sync_license_now( string $email = '', string $license_key = '', array $checkout_meta = array() ): array {
		$email        = $email ? sanitize_email( $email ) : sanitize_email( (string) get_option( 'admin_email' ) );
		$base_url     = rtrim( SNP_UAPM_BASE_URL, '/' );
		$service_id   = (int) SNP_UAPM_SERVICE_ID;
		$project_slug = defined( 'SNP_UAPM_PROJECT_SLUG' ) ? SNP_UAPM_PROJECT_SLUG : strtolower( SNP_PLUGIN_SLUG );
		$api_key      = defined( 'SNP_UAPM_API_KEY' ) ? trim( (string) SNP_UAPM_API_KEY ) : '';
		$domain_host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$domain_bare  = preg_replace( '/^www\./', '', $domain_host );

		$is_pro      = false;
		$plan        = 'free_trial';
		$message     = '';
		$environment = '';

		// 1. If returning from Freemius checkout link, log buyer into PayBox Freemius webhook automatically.
		if ( ! empty( $checkout_meta['payment_id'] ) || ! empty( $checkout_meta['snp_freemius_return'] ) ) {
			$pricing         = self::get_paybox_pricing();
			$webhook_payload = array(
				'type'    => 'payment.created',
				'id'      => sanitize_text_field( (string) ( $checkout_meta['payment_id'] ?? '' ) ),
				'objects' => array(
					'user'    => array( 'email' => $email ),
					'license' => array(
						'secret_key' => sanitize_text_field( $license_key ),
						'plan_id'    => sanitize_text_field( (string) ( $checkout_meta['plan_id'] ?? '' ) ),
					),
					'payment' => array(
						'id'       => sanitize_text_field( (string) ( $checkout_meta['payment_id'] ?? '' ) ),
						'gross'    => (float) ( $checkout_meta['total'] ?? $pricing['raw_price'] ),
						'currency' => strtolower( sanitize_text_field( (string) ( $checkout_meta['currency'] ?? $pricing['raw_currency'] ) ) ),
						'source'   => 'freemius_link',
						'site_url' => home_url(),
						'domain'   => $domain_bare,
					),
				),
			);

			wp_remote_post(
				sprintf( '%s/wp-json/upb/v1/freemius/webhook/%d', $base_url, $service_id ),
				array(
					'timeout' => 12,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $webhook_payload ),
				)
			);
		}

		// 2. Check local UA Project Manager plugin if installed on the same site.
		if ( function_exists( 'uapm_is_pro_active' ) && uapm_is_pro_active( $project_slug ) ) {
			$is_pro  = true;
			$plan    = 'pro';
			$message = 'PRO-версія активна.';
		}

		// 3. Query remote UA Project Manager PayBox status using exact `domain=` + `service=14` contract (supports whitelist & paid domains).
		if ( ! $is_pro ) {
			$query_args = array(
				'service' => $service_id,
				'domain'  => $domain_bare,
				'email'   => $email,
				'site'    => home_url(),
			);
			if ( '' !== $api_key ) {
				$query_args['api_key'] = $api_key;
			}

			$status_endpoints = array(
				add_query_arg( $query_args, $base_url . '/wp-json/upb/v1/status' ),
				add_query_arg( $query_args, $base_url . '/wp-json/upb/v1/license/status' ),
			);

			foreach ( $status_endpoints as $endpoint_url ) {
				$res = wp_remote_get( $endpoint_url, array( 'timeout' => 10 ) );
				if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
					continue;
				}
				$body = json_decode( wp_remote_retrieve_body( $res ), true );
				if ( ! is_array( $body ) ) {
					continue;
				}
				$state_val = strtolower( (string) ( $body['state'] ?? ( $body['status'] ?? '' ) ) );
				if (
					! empty( $body['premium'] ) ||
					! empty( $body['valid'] ) ||
					in_array( $state_val, array( 'pro', 'unlimited', 'active' ), true ) ||
					( isset( $body['environment'] ) && 'whitelist' === $body['environment'] )
				) {
					$is_pro      = true;
					$plan        = 'pro';
					$environment = sanitize_text_field( (string) ( $body['environment'] ?? 'paybox' ) );
					$message     = 'whitelist' === $environment ? 'PRO активна (Whitelist).' : 'PRO-версія активна.';
					break;
				}
			}
		}

		$state = array(
			'active_pro'  => $is_pro,
			'plan'        => $plan,
			'environment' => $environment,
			'domain'      => $domain_bare,
			'synced_at'   => current_time( 'mysql' ),
			'message'     => $message,
		);

		update_option( self::CACHE_LICENSE_OPTION, $state );
		return $state;
	}

	/**
	 * Check whether Pro plan is active.
	 */
	public static function is_pro_active(): bool {
		$cached = get_option( self::CACHE_LICENSE_OPTION, array() );
		return ! empty( $cached['active_pro'] );
	}

	/**
	 * Return current license summary.
	 */
	public static function get_license_summary(): array {
		$cached = get_option( self::CACHE_LICENSE_OPTION, null );
		if ( ! is_array( $cached ) ) {
			return array(
				'active_pro' => false,
				'plan'       => 'free_trial',
				'synced_at'  => '',
				'message'    => '',
			);
		}
		return $cached;
	}

	/**
	 * Return structured Free (10-day full trial) vs Pro comparison rows for the buyer UI.
	 */
	public static function get_plans_comparison( string $lang = 'uk' ): array {
		$is_uk = ( 'uk' === $lang );
		$trial = self::get_trial_status();

		$defaults = array(
			'free' => array(
				'title'    => $is_uk ? 'Free (10 днів повного доступу)' : 'Free (10-Day Full Trial)',
				'price'    => $is_uk ? '0 грн / 10 днів' : '$0 / 10 days',
				'subtitle' => $trial['is_active']
					? ( $is_uk
						? sprintf( 'Залишилось %d дн. (%d год.) безкоштовного тестування всього функціоналу', $trial['days_left'], $trial['hours_left'] )
						: sprintf( '%d days (%d hrs) remaining in full-featured trial', $trial['days_left'], $trial['hours_left'] ) )
					: ( $is_uk ? '10-денний безкоштовний період завершено' : '10-day free trial expired' ),
				'features' => $is_uk
					? array(
						'10 днів безкоштовно: 100% повна версія з усім функціоналом без обмежень',
						'Усі 23 платні й безкоштовні API (OpenAI, Claude, Gemini, Perplexity, Serper, Google Places та ін.)',
						'Двоетапний глибокий рерайт із контролем 4-gram унікальності (90%+)',
						'100% релевантний підбір фото: 1 головне + редагована галерея (3–6+ фото)',
						'Повна автоадаптація під Elementor, Gutenberg і Classic Editor',
						'Перевірка валідності API-ключів та експорт/імпорт усіх API на інший сайт',
					)
					: array(
						'10 days free: 100% full Pro functionality unlocked without limits',
						'All 23 free & paid APIs (OpenAI, Claude, Gemini, Perplexity, Serper, Google Places, etc.)',
						'Two-pass deep semantic rewrite with 4-gram uniqueness gate (90%+)',
						'100% relevant media matching: 1 Featured Image + editable 3–6+ photo gallery',
						'Full Elementor, Gutenberg & Classic Editor auto-adaptation',
						'Live API key verifier and cross-site API bundle export/import',
					),
			),
			'pro'  => array(
				'title'    => 'PRO',
				'features' => $is_uk
					? array(
						'Постійний безлімітний доступ після завершення 10-денного пробного періоду',
						'Весь функціонал плагіна на постійній основі (2 режими генерації, масова робота, Elementor)',
						'Пряма оплата через Freemius із фіксацією покупки в UA Project Manager PayBox (Платежі)',
						'Автоматична ціна в гривнях за актуальним курсом НБУ на українських сайтах',
						'Фонові автооновлення та пріоритетна підтримка',
					)
					: array(
						'Permanent unlimited access after the 10-day free trial ends',
						'Every plugin capability unlocked permanently (both modes, deep rewrite, Elementor galleries)',
						'Direct Freemius checkout synced with UA Project Manager PayBox',
						'Automatic localized pricing & background WordPress updates',
					),
			),
		);

		return apply_filters( 'ai_mass_article_creator_plans', $defaults, $lang );
	}
}
