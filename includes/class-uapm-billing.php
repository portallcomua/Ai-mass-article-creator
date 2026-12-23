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

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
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
	 * Check whether a confirmed Pro license is currently active.
	 *
	 * An expires value of 0 means no fixed expiry (for example, an active
	 * PayBox whitelist entry). Expired licenses are never treated as Pro.
	 */
	public static function is_pro_active(): bool {
		$state = get_option( self::CACHE_LICENSE_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state['active_pro'] ) ) {
			return false;
		}

		$expires = absint( $state['expires'] ?? 0 );
		return 0 === $expires || $expires > time();
	}

	/**
	 * Return a normalized license state for the admin dashboard.
	 */
	public static function get_license_summary(): array {
		$state = get_option( self::CACHE_LICENSE_OPTION, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}

		$active_pro = self::is_pro_active();
		return wp_parse_args(
			$state,
			array(
				'active_pro'     => $active_pro,
				'plan'           => $active_pro ? 'pro' : 'free_trial',
				'synced_at'      => '',
				'message'        => '',
				'source'         => '',
				'environment'    => '',
				'expires'        => 0,
				'days_left'      => 0,
				'remote_checked' => false,
				'http_code'      => 0,
				'check_error'    => '',
			)
		) + array( 'active_pro' => $active_pro );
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
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$base_url     = rtrim( SNP_UAPM_BASE_URL, '/' );
		$service_id   = (int) SNP_UAPM_SERVICE_ID;
		$project_slug = defined( 'SNP_UAPM_PROJECT_SLUG' ) ? SNP_UAPM_PROJECT_SLUG : strtolower( SNP_PLUGIN_SLUG );
		$api_key      = defined( 'SNP_UAPM_API_KEY' ) ? trim( (string) SNP_UAPM_API_KEY ) : '';

		$common_query = array(
			'site'   => home_url(),
			'domain' => wp_parse_url( home_url(), PHP_URL_HOST ),
		);
		if ( '' !== $api_key ) {
			$common_query['api_key'] = $api_key;
		}

		$endpoints = array(
			add_query_arg( array_merge( $common_query, array( 'id' => $service_id ) ), $base_url . '/wp-json/upb/v1/service' ),
			add_query_arg( array_merge( $common_query, array( 'service_id' => $service_id ) ), $base_url . '/wp-json/upb/v1/service' ),
			add_query_arg( array_merge( $common_query, array( 'service' => $service_id ) ), $base_url . '/wp-json/upb/v1/service' ),
			add_query_arg( array_merge( $common_query, array( 'slug' => $project_slug ) ), $base_url . '/wp-json/upb/v1/service' ),
			$base_url . '/wp-json/uapm/v1/project-config/' . rawurlencode( $project_slug ),
		);

		$remote_data = array();
		$source      = 'fallback_pending_paybox_sync';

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
						isset( $candidate['price'] ) ||
						isset( $candidate['amount'] ) ||
						isset( $candidate['freemius_plugin_id'] ) ||
						isset( $candidate['freemius_checkout_url'] ) ||
						isset( $candidate['checkout_url'] ) ||
						isset( $candidate['payment_url'] ) ||
						isset( $candidate['buy_url'] )
					) {
						$remote_data = $candidate;
						$source      = 'uapm_paybox_live';
						break;
					}
				}
			}
		}

		$freemius_plugin_id = (string) ( $remote_data['freemius_plugin_id'] ?? $remote_data['fs_plugin_id'] ?? ( defined( 'SNP_FREEMIUS_PLUGIN_ID' ) ? SNP_FREEMIUS_PLUGIN_ID : '' ) );
		$raw_price          = (float) ( $remote_data['price'] ?? $remote_data['amount'] ?? 0 );
		$raw_currency       = strtoupper( sanitize_text_field( (string) ( $remote_data['currency'] ?? 'USD' ) ) );
		$period             = sanitize_text_field( (string) ( $remote_data['billing_cycle'] ?? $remote_data['period'] ?? 'year' ) );
		$checkout_url       = '';

		// Prefer direct configured Freemius Checkout URL or URL returned by PayBox.
		if ( defined( 'SNP_FREEMIUS_CHECKOUT_URL' ) && '' !== trim( (string) SNP_FREEMIUS_CHECKOUT_URL ) ) {
			$checkout_url = esc_url_raw( trim( (string) SNP_FREEMIUS_CHECKOUT_URL ) );
		} elseif ( ! empty( $remote_data['freemius_checkout_url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['freemius_checkout_url'] );
		} elseif ( ! empty( $remote_data['checkout_url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['checkout_url'] );
		} elseif ( ! empty( $remote_data['payment_url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['payment_url'] );
		} elseif ( ! empty( $remote_data['buy_url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['buy_url'] );
		} elseif ( ! empty( $remote_data['freemius_url'] ) ) {
			$checkout_url = esc_url_raw( (string) $remote_data['freemius_url'] );
		}

		// Extract plugin ID from Freemius URL if not explicitly provided.
		if ( '' === trim( $freemius_plugin_id ) && '' !== $checkout_url && preg_match( '#/plugin/(\d+)#', $checkout_url, $m ) ) {
			$freemius_plugin_id = $m[1];
		}

		// Query Freemius public REST API (no SDK) for authoritative live plan price & checkout URL.
		if ( '' !== trim( $freemius_plugin_id ) && ctype_digit( trim( $freemius_plugin_id ) ) ) {
			$fs_pricing = self::fetch_freemius_public_pricing( trim( $freemius_plugin_id ) );
			if ( ! empty( $fs_pricing['price'] ) && (float) $fs_pricing['price'] > 0 ) {
				$raw_price    = (float) $fs_pricing['price'];
				$raw_currency = strtoupper( (string) $fs_pricing['currency'] );
				$period       = (string) $fs_pricing['period'];
				$source       = 'freemius_and_uapm_synced';
			}
			if ( '' === $checkout_url ) {
				$plan_id      = ! empty( $fs_pricing['plan_id'] ) ? $fs_pricing['plan_id'] : '';
				$checkout_url = $plan_id
					? sprintf( 'https://checkout.freemius.com/plugin/%s/plan/%s/', trim( $freemius_plugin_id ), $plan_id )
					: sprintf( 'https://checkout.freemius.com/plugin/%s/', trim( $freemius_plugin_id ) );
			}
		}

		if ( $raw_price <= 0 ) {
			$raw_price = 29.0;
		}
		if ( '' === $checkout_url ) {
			$checkout_url = 'https://checkout.freemius.com/';
		}

		$pricing = array(
			'service_id'         => $service_id,
			'freemius_plugin_id' => $freemius_plugin_id,
			'raw_price'          => $raw_price,
			'raw_currency'       => $raw_currency,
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
			$rate      = ( 'UAH' === $curr ) ? 1.0 : self::get_nbu_uah_rate( $curr );
			$uah_price = (int) round( $amount * $rate );
			return array(
				'display_price'  => number_format( $uah_price, 0, '.', ' ' ) . ' грн',
				'original_price' => ( 'UAH' !== $curr ) ? sprintf( '(%s %s з Freemius за курсом НБУ %.2f)', $amount, $curr, $rate ) : '',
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

		$is_pro  = false;
		$plan    = 'free_trial';
		$message = '';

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

		// 3. Query PayBox by canonical project slug and normalized site domain.
		// PayBox's /status endpoint resolves the service from the "service" parameter.
		$remote_checked = false;
		$check_error    = '';
		$http_code      = 0;
		$environment    = $is_pro ? 'uapm_local' : '';
		$expires        = 0;
		$days_left      = 0;
		$query_args     = array(
			'service'    => $project_slug,
			'service_id' => $service_id,
			'email'      => $email,
			'site'       => home_url(),
			'domain'     => wp_parse_url( home_url(), PHP_URL_HOST ),
		);
		if ( '' !== $api_key ) {
			$query_args['api_key'] = $api_key;
		}

		$res = wp_remote_get(
			add_query_arg( $query_args, $base_url . '/wp-json/upb/v1/status' ),
			array(
				'timeout' => 15,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $res ) ) {
			$check_error = $res->get_error_message();
		} else {
			$http_code = (int) wp_remote_retrieve_response_code( $res );
			$body      = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( 200 === $http_code && is_array( $body ) && ( array_key_exists( 'premium', $body ) || array_key_exists( 'valid', $body ) || isset( $body['state'] ) ) ) {
				$remote_checked = true;
				$remote_pro     = ! empty( $body['premium'] )
					|| ! empty( $body['valid'] )
					|| in_array( (string) ( $body['state'] ?? '' ), array( 'pro', 'active', 'unlimited' ), true );

				if ( $remote_pro ) {
					$is_pro      = true;
					$plan        = 'pro';
					$environment = sanitize_key( (string) ( $body['environment'] ?? 'production' ) );
					$expires     = absint( $body['expires'] ?? 0 );
					$days_left   = (int) ( $body['days_left'] ?? 0 );
					$message     = ( 'whitelist' === $environment )
						? 'PRO активовано через білий список PayBox.'
						: 'PRO-версія активна.';
				} elseif ( ! $is_pro ) {
					$plan        = 'free_trial';
					$environment = '';
					$message     = sanitize_text_field( (string) ( $body['message'] ?? 'PayBox підтвердив: PRO для цього домену не активовано.' ) );
				}
			} else {
				$check_error = ( 200 === $http_code )
					? 'PayBox повернув неочікувану відповідь.'
					: sprintf( 'PayBox HTTP %d', $http_code );
			}
		}

		if ( ! $remote_checked && ! $is_pro && '' !== $check_error ) {
			$message = 'Не вдалося перевірити статус PayBox: ' . $check_error;
		}

		// A temporary PayBox/network failure must never downgrade a previously confirmed PRO site.
		$previous = get_option( self::CACHE_LICENSE_OPTION, array() );
		if ( ! $remote_checked && ! $is_pro && is_array( $previous ) && ! empty( $previous['active_pro'] ) ) {
			$is_pro      = true;
			$plan        = 'pro';
			$environment = (string) ( $previous['environment'] ?? 'production' );
			$expires     = absint( $previous['expires'] ?? 0 );
			$days_left   = (int) ( $previous['days_left'] ?? 0 );
			$message     = (string) ( $previous['message'] ?? 'Раніше підтверджений PRO доступ збережено.' );
		}

		$state = array(
			'active_pro'    => $is_pro,
			'plan'          => $is_pro ? 'pro' : $plan,
			'synced_at'     => current_time( 'mysql' ),
			'message'       => $message,
			'source'        => $environment,
			'environment'   => $environment,
			'expires'       => $expires,
			'days_left'     => $days_left,
			'remote_checked'=> $remote_checked,
			'http_code'     => $http_code,
			'check_error'   => $check_error,
		);

		update_option( self::CACHE_LICENSE_OPTION, $state );
		return $state;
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
