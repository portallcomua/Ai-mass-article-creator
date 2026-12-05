<?php
/**
 * GitHub Releases Auto-Updater for WordPress Plugins.
 *
 * @package SmartPress_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNP_GitHub_Updater {

	const CACHE_KEY = 'snp_github_latest_release';

	public function __construct() {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_post_install', array( $this, 'after_install' ), 10, 3 );
		add_filter( 'http_request_args', array( $this, 'inject_auth_header' ), 10, 2 );
	}

	/**
	 * Build direct GitHub API and direct download archive URLs.
	 */
	public static function get_release_urls(): array {
		$settings = snp_get_settings();
		$owner    = preg_replace( '/[^a-zA-Z0-9\-_.]/', '', (string) $settings['github_owner'] );
		$repo     = preg_replace( '/[^a-zA-Z0-9\-_.]/', '', (string) $settings['github_repo'] );
		$slug     = defined( 'SNP_PLUGIN_SLUG' ) ? SNP_PLUGIN_SLUG : $repo;

		return array(
			'api_latest'    => sprintf( 'https://api.github.com/repos/%s/%s/releases/latest', $owner, $repo ),
			'direct_zip'    => sprintf( 'https://github.com/%s/%s/releases/latest/download/%s.zip', $owner, $repo, $slug ),
			'releases_page' => sprintf( 'https://github.com/%s/%s/releases', $owner, $repo ),
		);
	}

	public function fetch_latest_release( bool $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$settings = snp_get_settings();
		$urls     = self::get_release_urls();

		$headers = array(
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => SNP_PLUGIN_SLUG . '/' . SNP_VERSION,
		);

		if ( ! empty( $settings['github_token'] ) ) {
			$headers['Authorization'] = 'Bearer ' . trim( (string) $settings['github_token'] );
		}

		$response = wp_remote_get(
			$urls['api_latest'],
			array(
				'timeout' => 15,
				'headers' => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error( 'snp_github_http_error', sprintf( 'GitHub API HTTP %d', $code ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
			return new WP_Error( 'snp_github_invalid_json', 'Invalid GitHub release payload.' );
		}

		$download_url = $urls['direct_zip'];
		if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if ( ! empty( $asset['browser_download_url'] ) && str_ends_with( strtolower( (string) $asset['browser_download_url'] ), '.zip' ) ) {
					$download_url = (string) $asset['browser_download_url'];
					break;
				}
			}
		} elseif ( ! empty( $data['zipball_url'] ) ) {
			$download_url = (string) $data['zipball_url'];
		}

		$release = array(
			'version'      => ltrim( (string) $data['tag_name'], 'vV' ),
			'tag_name'     => (string) $data['tag_name'],
			'download_url' => esc_url_raw( $download_url ),
			'html_url'     => ! empty( $data['html_url'] ) ? esc_url_raw( (string) $data['html_url'] ) : $urls['releases_page'],
			'changelog'    => ! empty( $data['body'] ) ? wp_kses_post( wpautop( (string) $data['body'] ) ) : '',
			'published_at' => ! empty( $data['published_at'] ) ? (string) $data['published_at'] : '',
		);

		set_transient( self::CACHE_KEY, $release, 6 * HOUR_IN_SECONDS );
		return $release;
	}

	public function check_for_update( $transient ) {
		if ( empty( $transient->checked ) ) {
			return $transient;
		}

		$release = $this->fetch_latest_release();
		if ( is_wp_error( $release ) ) {
			return $transient;
		}

		if ( version_compare( SNP_VERSION, $release['version'], '<' ) ) {
			$plugin_obj              = new stdClass();
			$plugin_obj->slug        = SNP_PLUGIN_SLUG;
			$plugin_obj->plugin      = SNP_PLUGIN_BASENAME;
			$plugin_obj->new_version = $release['version'];
			$plugin_obj->url         = $release['html_url'];
			$plugin_obj->package     = $release['download_url'];
			$plugin_obj->tested      = '6.8';
			$plugin_obj->requires    = '6.0';

			$transient->response[ SNP_PLUGIN_BASENAME ] = $plugin_obj;
		}

		return $transient;
	}

	public function plugin_info( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || SNP_PLUGIN_SLUG !== $args->slug ) {
			return $result;
		}

		$release = $this->fetch_latest_release();
		if ( is_wp_error( $release ) ) {
			return $result;
		}

		$info                = new stdClass();
		$info->name          = SNP_PLUGIN_NAME;
		$info->slug          = SNP_PLUGIN_SLUG;
		$info->version       = $release['version'];
		$info->author        = 'SmartPress Studio';
		$info->homepage      = $release['html_url'];
		$info->download_link = $release['download_url'];
		$info->last_updated  = $release['published_at'];
		$info->sections      = array(
			'description' => 'WordPress plugin for deep semantic rewriting, 100% relevant media galleries, Elementor/Gutenberg support, and UA Project Manager Pro billing.',
			'changelog'   => $release['changelog'] ? $release['changelog'] : 'Latest stable release update.',
		);

		return $info;
	}

	public function after_install( $response, array $hook_extra, array $result ) {
		global $wp_filesystem;

		if ( empty( $hook_extra['plugin'] ) || SNP_PLUGIN_BASENAME !== $hook_extra['plugin'] ) {
			return $result;
		}

		$proper_destination = WP_PLUGIN_DIR . '/' . SNP_PLUGIN_SLUG;
		if ( $wp_filesystem && $result['destination'] !== $proper_destination ) {
			$wp_filesystem->move( $result['destination'], $proper_destination, true );
			$result['destination'] = $proper_destination;
		}

		activate_plugin( SNP_PLUGIN_BASENAME );
		return $result;
	}

	public function inject_auth_header( array $args, string $url ): array {
		$settings = snp_get_settings();
		if ( empty( $settings['github_token'] ) ) {
			return $args;
		}

		if ( strpos( $url, 'github.com' ) !== false || strpos( $url, 'api.github.com' ) !== false ) {
			$args['headers']['Authorization'] = 'Bearer ' . trim( (string) $settings['github_token'] );
		}

		return $args;
	}
}
