<?php
/**
 * Plugin Name:       Ai mass article creator
 * Plugin URI:        https://uaserver.pp.ua/
 * Description:       Генерація та глибокий рерайт унікальних статей (1–100 за раз із автопідбором конкретних героїв/компаній за загальною темою, вибір категорії, SEO для RankMath/теги, автогенерація коментарів) зі 100% релевантним підбором фото, автогалереєю, адаптацією під Elementor/Gutenberg, перевіркою й експортом API та монетизацією Freemius + UA Project Manager PayBox.
 * Version:           2.3.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            portallcomua
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       Ai-mass-article-creator
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SNP_VERSION', '2.3.0' );
define( 'SNP_PLUGIN_SLUG', 'Ai-mass-article-creator' );
define( 'SNP_PLUGIN_NAME', 'Ai mass article creator' );
define( 'SNP_PLUGIN_FILE', __FILE__ );
define( 'SNP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SNP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SNP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SNP_OPTION_KEY', 'snp_plugin_settings' );

// Internal UA Project Manager PayBox, Freemius (link-based, no SDK) & background auto-update coordinates.
define( 'SNP_UAPM_BASE_URL', 'https://uaserver.pp.ua' );
define( 'SNP_UAPM_SERVICE_ID', 14 );
define( 'SNP_UAPM_PROJECT_SLUG', 'ai-mass-article-creator' );
if ( ! defined( 'SNP_UAPM_API_KEY' ) ) {
	define( 'SNP_UAPM_API_KEY', '' );
}
if ( ! defined( 'SNP_FREEMIUS_PLUGIN_ID' ) ) {
	define( 'SNP_FREEMIUS_PLUGIN_ID', '47580' );
}
if ( ! defined( 'SNP_FREEMIUS_CHECKOUT_URL' ) ) {
	define( 'SNP_FREEMIUS_CHECKOUT_URL', 'https://checkout.freemius.com/product/47580/plan/83774/' );
}
define( 'SNP_GITHUB_OWNER', 'portallcomua' );
define( 'SNP_GITHUB_REPO', 'Ai-mass-article-creator' );

require_once SNP_PLUGIN_DIR . 'includes/class-uapm-billing.php';
require_once SNP_PLUGIN_DIR . 'includes/class-github-updater.php';
require_once SNP_PLUGIN_DIR . 'includes/class-providers.php';
require_once SNP_PLUGIN_DIR . 'includes/class-researcher.php';
require_once SNP_PLUGIN_DIR . 'includes/class-rewriter.php';
require_once SNP_PLUGIN_DIR . 'includes/class-image-matcher.php';
require_once SNP_PLUGIN_DIR . 'includes/class-editor-adapter.php';
require_once SNP_PLUGIN_DIR . 'includes/class-seo-comments.php';
require_once SNP_PLUGIN_DIR . 'includes/class-topic-planner.php';
require_once SNP_PLUGIN_DIR . 'includes/class-generator.php';
require_once SNP_PLUGIN_DIR . 'includes/class-admin-ui.php';

/**
 * Determine active output language based on WordPress site locale.
 * Rule: Ukrainian ('uk') if site language is Ukrainian; English ('en') for ANY other language.
 */
function snp_get_site_output_language(): string {
	$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();

	if ( function_exists( 'pll_current_language' ) ) {
		$pll = pll_current_language( 'locale' );
		if ( is_string( $pll ) && '' !== $pll ) {
			$locale = $pll;
		}
	} elseif ( defined( 'ICL_LANGUAGE_CODE' ) && ICL_LANGUAGE_CODE ) {
		$locale = ICL_LANGUAGE_CODE;
	}

	$normalized = strtolower( substr( (string) $locale, 0, 2 ) );
	return ( 'uk' === $normalized ) ? 'uk' : 'en';
}

/**
 * Retrieve buyer-facing plugin settings merged with clean internal defaults.
 */
function snp_get_settings(): array {
	$full_access = class_exists( 'SNP_UAPM_Billing' ) ? SNP_UAPM_Billing::has_full_access() : true;

	$defaults = array(
		'github_owner'             => SNP_GITHUB_OWNER,
		'github_repo'              => SNP_GITHUB_REPO,
		'github_token'             => '',
		'license_email'            => '',
		'license_key'              => '',
		'editor_mode'              => 'auto',
		'default_post_status'      => 'draft',
		'gallery_min_images'       => $full_access ? 3 : 2,
		'gallery_max_images'       => $full_access ? 6 : 2,
		'uniqueness_min_threshold' => 88,
		'image_min_relevance'      => 75,
		'enable_osm_free'          => '1',
		'enable_wikipedia_free'    => '1',
		'enable_wikimedia_free'    => '1',
		'enable_openverse_free'    => '1',
		'api_keys'                 => array(),
	);

	$saved = get_option( SNP_OPTION_KEY, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$merged                 = wp_parse_args( $saved, $defaults );
	$merged['api_keys']     = isset( $saved['api_keys'] ) && is_array( $saved['api_keys'] ) ? $saved['api_keys'] : array();
	$merged['github_owner'] = SNP_GITHUB_OWNER;
	$merged['github_repo']  = SNP_GITHUB_REPO;

	return $merged;
}

/**
 * Bootstrap plugin modules after plugins_loaded.
 */
function snp_bootstrap_plugin(): void {
	load_plugin_textdomain( SNP_PLUGIN_SLUG, false, dirname( SNP_PLUGIN_BASENAME ) . '/languages' );

	SNP_UAPM_Billing::init();
	SNP_SEO_Comments::init();
	new SNP_GitHub_Updater();

	if ( is_admin() ) {
		new SNP_Admin_UI();
	}
}
add_action( 'plugins_loaded', 'snp_bootstrap_plugin' );

register_activation_hook(
	__FILE__,
	function () {
		SNP_UAPM_Billing::ensure_trial_started();
		if ( false === get_option( SNP_OPTION_KEY ) ) {
			add_option( SNP_OPTION_KEY, snp_get_settings() );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		SNP_UAPM_Billing::deactivate();
	}
);
