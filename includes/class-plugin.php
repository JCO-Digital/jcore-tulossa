<?php
/**
 * Plugin bootstrap.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

use Jcore\Update\Config\UpdateConfig;
use Jcore\Update\Hooks\PluginUpdateHooks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires every component to its hooks.
 */
final class Plugin {

	/**
	 * The single instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Returns the single instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers every hook. Called once on `plugins_loaded`.
	 *
	 * @return void
	 */
	public function boot(): void {
		$this->register_updater();

		Templates::register();
		Content::register();
		Launch::register();
		Links::register();
		Gate::register();
		Admin_Bar::register();
		Health::register();

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'set_block_script_translations' ), 20 );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		if ( is_admin() ) {
			Admin\Menu::register();
			add_filter( 'plugin_action_links_' . plugin_basename( JCORE_TULOSSA_FILE ), array( $this, 'action_links' ) );
		}
	}

	/**
	 * On activation: the coming soon and maintenance pages.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Content::ensure();
	}

	/**
	 * On deactivation: no launch or closing left waiting in cron. The settings stay, so the site is
	 * closed again if the plugin comes back.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Launch::CRON_HOOK );
		wp_clear_scheduled_hook( Launch::CLOSE_CRON_HOOK );
	}

	/**
	 * Hooks the plugin into the J&Co Digital update service.
	 *
	 * The library is vendored into the release; a source checkout without a
	 * `composer install` simply runs without update checks.
	 *
	 * @return void
	 */
	private function register_updater(): void {
		if ( ! class_exists( UpdateConfig::class ) ) {
			return;
		}

		$config = new UpdateConfig(
			pluginFile: JCORE_TULOSSA_FILE,
			slug: 'jcore-tulossa',
			version: JCORE_TULOSSA_VERSION,
			apiBaseUrl: 'https://update.jcore.fi/v1',
		);

		( new PluginUpdateHooks( $config ) )->register();
	}

	/**
	 * Loads the PHP translations shipped in languages/.
	 *
	 * Just-in-time loading only looks in wp-content/languages, which these
	 * plugins never ship to, so the bundled files have to be loaded explicitly.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Not hosted on WordPress.org; translations ship in this plugin's languages/ folder.
		load_plugin_textdomain( 'jcore-tulossa', false, dirname( plugin_basename( JCORE_TULOSSA_FILE ) ) . '/languages' );
	}

	/**
	 * Registers every block listed in build/blocks-manifest.php.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		$build_dir = JCORE_TULOSSA_PATH . 'build';
		$manifest  = $build_dir . '/blocks-manifest.php';

		if ( ! is_readable( $manifest ) ) {
			return;
		}

		// WordPress 6.8+ registers the whole collection in one call.
		if ( function_exists( 'wp_register_block_types_from_metadata_collection' ) ) {
			wp_register_block_types_from_metadata_collection( $build_dir, $manifest );
			return;
		}

		wp_register_block_metadata_collection( $build_dir, $manifest );
		foreach ( array_keys( require $manifest ) as $block ) {
			register_block_type( $build_dir . '/' . $block );
		}
	}

	/**
	 * Points the block scripts at the JSON translations in languages/.
	 *
	 * Core sets script translations for blocks, but only from wp-content/languages.
	 *
	 * @return void
	 */
	public function set_block_script_translations(): void {
		foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $block_type ) {
			if ( 'jcore-tulossa' !== $block_type->textdomain ) {
				continue;
			}

			foreach ( array_merge( $block_type->editor_script_handles, $block_type->view_script_handles ) as $handle ) {
				wp_set_script_translations( $handle, 'jcore-tulossa', JCORE_TULOSSA_PATH . 'languages' );
			}
		}
	}

	/**
	 * Registers the REST routes the admin app talks to.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		( new Rest\Settings_Controller() )->register_routes();
		( new Rest\Links_Controller() )->register_routes();
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Existing action links.
	 *
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( Admin\Menu::url() ),
				esc_html__( 'Settings', 'jcore-tulossa' )
			)
		);

		return $links;
	}
}
