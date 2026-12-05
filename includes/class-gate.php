<?php
/**
 * The gate: while the site is closed, visitors get the coming soon or maintenance page
 * instead of the site.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides on each front-end request whether the visitor sees the site or the page, and serves
 * the page: the theme's own template on a block theme, a plain page on a classic one.
 */
final class Gate {

	/**
	 * Paths that always reach WordPress itself: the admin, logging in, the REST API, cron and
	 * the files browsers and crawlers ask for. Most of them never reach template_redirect
	 * anyway; they are listed so a path rule can't shut them out by accident.
	 */
	private const ALWAYS = array(
		'/wp-admin',
		'/wp-login.php',
		'/wp-json',
		'/wp-cron.php',
		'/xmlrpc.php',
		'/robots.txt',
		'/favicon.ico',
	);

	/**
	 * Query argument of the administrators' preview.
	 */
	public const PREVIEW_ARG = 'jcore-tulossa-preview';

	/**
	 * Hooks the gate. On template_redirect, before anything else there (core's sitemaps
	 * render on it too), so nothing of the site is served while it is closed.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_close' ), 0 );
		// No sitemaps while closed: core's (wp-sitemap.xml) and Yoast's (sitemap_index.xml).
		add_filter( 'wp_sitemaps_enabled', array( self::class, 'sitemaps_enabled' ) );
		add_filter( 'wpseo_enable_xml_sitemap', array( self::class, 'sitemaps_enabled' ) );
	}

	/**
	 * Sitemaps only while the site is open.
	 *
	 * @param bool $enabled Whether they are on.
	 *
	 * @return bool
	 */
	public static function sitemaps_enabled( $enabled ): bool {
		return Settings::is_closed() ? false : (bool) $enabled;
	}

	/**
	 * Serves the page when the site is closed and the visitor isn't let through.
	 *
	 * @return void
	 */
	public static function maybe_close(): void {
		$preview = self::preview_mode();
		if ( $preview ) {
			self::serve( $preview );
		}
		if ( ! self::applies() ) {
			return;
		}
		self::serve( Settings::mode() );
	}

	/**
	 * The mode an administrator asked to preview with ?jcore-tulossa-preview=<mode>, or null.
	 * Administrators always see the real site, so this is how they see the page.
	 *
	 * @return string|null
	 */
	public static function preview_mode(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a page, to administrators.
		if ( ! isset( $_GET[ self::PREVIEW_ARG ] ) || ! current_user_can( 'manage_options' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		$mode = sanitize_key( wp_unslash( $_GET[ self::PREVIEW_ARG ] ) );

		return in_array( $mode, array( Settings::COMING_SOON, Settings::MAINTENANCE ), true ) ? $mode : null;
	}

	/**
	 * The address that previews the page in a mode.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function preview_url( string $mode ): string {
		return add_query_arg( self::PREVIEW_ARG, $mode, home_url( '/' ) );
	}

	/**
	 * Whether this request gets the page.
	 *
	 * @return bool
	 */
	public static function applies(): bool {
		if ( ! Settings::is_closed() || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( is_robots() || is_favicon() ) {
			return false;
		}
		if ( self::reachable( self::path(), Settings::lines( 'paths' ) ) ) {
			return false;
		}

		return ! self::let_through();
	}

	/**
	 * Whether the visitor sees the real site: logged in with the capability, with a valid
	 * preview link cookie, or from an allowed address.
	 *
	 * @return bool
	 */
	public static function let_through(): bool {
		$settings = Settings::get();
		if ( is_user_logged_in() && current_user_can( (string) $settings['capability'] ) ) {
			return true;
		}
		if ( Links::has_valid_cookie() ) {
			return true;
		}
		$ip = Ip::visitor();

		/**
		 * Filters whether a visitor sees the real site while it is closed.
		 *
		 * @param bool   $through Whether they do (false here: none of the plugin's own rules let them).
		 * @param string $ip      The visitor's address.
		 */
		return ( '' !== $ip && Ip::allowed( $ip, Settings::lines( 'ips' ) ) ) || (bool) apply_filters( 'jcore_tulossa_let_through', false, $ip );
	}

	/**
	 * Whether a path stays reachable: one of WordPress's own, or one of the paths in the
	 * settings (each matched from the start: "/wp-json/jcore-kauppa" lets the shop's callbacks
	 * through, "/privacy" the privacy page).
	 *
	 * @param string   $path  The request's path, from the site's root, starting with "/".
	 * @param string[] $rules The paths in the settings.
	 *
	 * @return bool
	 */
	public static function reachable( string $path, array $rules ): bool {
		foreach ( array_merge( self::ALWAYS, $rules ) as $rule ) {
			$rule = '/' . ltrim( trim( $rule ), '/' );
			if ( '/' === $rule ) {
				continue; // "/" alone would open the whole site.
			}
			if ( str_starts_with( $path, $rule ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The request's path from the site's root (a site in a subfolder drops the folder).
	 *
	 * @return string
	 */
	public static function path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}

		return '/' . ltrim( $path, '/' );
	}

	/**
	 * The status and headers of the page in a mode.
	 *
	 * @param string $mode   coming_soon or maintenance.
	 * @param int    $launch Launch time (Unix time), 0 without one.
	 *
	 * @return array{status: int, headers: array<string, string>}
	 */
	public static function response( string $mode, int $launch = 0 ): array {
		$headers = array(
			'X-Robots-Tag'  => 'noindex, nofollow',
			// Never from a cache: the page must not outlive the launch.
			'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
		);
		if ( Settings::MAINTENANCE === $mode ) {
			$headers['Retry-After'] = (string) ( $launch > time() ? $launch - time() : HOUR_IN_SECONDS );

			return array(
				'status'  => 503,
				'headers' => $headers,
			);
		}

		return array(
			'status'  => 200,
			'headers' => $headers,
		);
	}

	/**
	 * Sends the page and stops.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return void
	 */
	private static function serve( string $mode ): void {
		$response = self::response( $mode, Settings::launch_timestamp() );
		nocache_headers();
		status_header( $response['status'] );
		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		// Caching plugins and hosts that read this constant leave the page alone.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' own constant.
		}
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter(
			'document_title_parts',
			static function ( array $parts ) use ( $mode ): array {
				$parts['title'] = Settings::MAINTENANCE === $mode ? __( 'Under maintenance', 'jcore-tulossa' ) : __( 'Coming soon', 'jcore-tulossa' );
				unset( $parts['page'] );

				return $parts;
			}
		);

		/**
		 * Fires before the coming soon or maintenance page is sent.
		 *
		 * @param string $mode coming_soon or maintenance.
		 */
		do_action( 'jcore_tulossa_before_page', $mode );

		$template = wp_is_block_theme() ? Templates::find( $mode ) : null;
		if ( $template ) {
			global $_wp_current_template_content, $_wp_current_template_id;
			$_wp_current_template_content = $template->content; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- How core renders a block template.
			$_wp_current_template_id      = $template->id; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- As above.
			require ABSPATH . WPINC . '/template-canvas.php';
		} else {
			require JCORE_TULOSSA_PATH . 'views/standalone.php';
		}
		exit;
	}
}
