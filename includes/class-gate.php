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
		// The REST API would hand out the closed site's content (posts, pages, media, users).
		add_filter( 'rest_pre_dispatch', array( self::class, 'rest_closed' ), 10, 3 );
	}

	/**
	 * REST namespaces that serve the site's content, closed to visitors while the site is.
	 */
	private const REST_CONTENT = array( '/wp/v2', '/oembed/1.0' );

	/**
	 * While the site is closed, a visitor who isn't logged in and isn't let through gets no
	 * content from the REST API (core's wp/v2 and oEmbed routes). Logged-in users keep it:
	 * the editor runs on it, and WordPress checks their own permissions. A route under one of
	 * the open paths ("/wp-json/wp/v2/...") stays open.
	 *
	 * @param mixed            $result  A response already decided, or null.
	 * @param \WP_REST_Server  $server  The REST server.
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return mixed
	 */
	public static function rest_closed( $result, $server, $request ) {
		if ( null !== $result || ! Settings::is_closed() || is_user_logged_in() ) {
			return $result;
		}
		$route = '/' . ltrim( (string) $request->get_route(), '/' );
		$match = static fn( string $prefix ): bool => $route === $prefix || str_starts_with( $route, $prefix . '/' );
		if ( ! array_filter( self::REST_CONTENT, $match ) ) {
			return $result;
		}
		if ( self::matches_any( '/wp-json' . $route, Settings::lines( 'paths' ) ) || self::let_through() ) {
			return $result;
		}

		return new \WP_Error(
			'jcore_tulossa_closed',
			__( 'The site is not open yet.', 'jcore-tulossa' ),
			array( 'status' => rest_authorization_required_code() )
		);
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
		if ( ! Settings::is_closed() ) {
			return;
		}
		if ( ! self::applies() ) {
			// Someone let through sees the real site. A page cache must not keep that copy
			// and serve it to everyone else: caches that skip logged-in users don't know
			// the preview cookie or the allowed addresses. An open path is public anyway.
			if ( self::let_through() ) {
				self::no_cache();
			}
			return;
		}
		self::serve( Settings::mode() );
	}

	/**
	 * Tells browsers, proxies and caching plugins not to store this response.
	 *
	 * @return void
	 */
	private static function no_cache(): void {
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' own constant.
		}
	}

	/**
	 * The mode an administrator asked to preview with ?jcore-tulossa-preview=<mode>, or null.
	 * Administrators always see the real site, so this is how they see the page. Someone who
	 * may edit the page's Global Content previews it from the editor too.
	 *
	 * @return string|null
	 */
	public static function preview_mode(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a page, to administrators, or to the editor of the page's content.
		if ( ! isset( $_GET[ self::PREVIEW_ARG ] ) || ! ( current_user_can( 'manage_options' ) || Content::preview_post() ) ) {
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
	 * settings.
	 *
	 * @param string   $path  The request's path, from the site's root, starting with "/".
	 * @param string[] $rules The paths in the settings.
	 *
	 * @return bool
	 */
	public static function reachable( string $path, array $rules ): bool {
		return self::matches_any( $path, array_merge( self::ALWAYS, $rules ) );
	}

	/**
	 * Whether a path is one of the rules or below one, a whole path segment at a time:
	 * "/wp-json/jcore-kauppa" lets the shop's callbacks through, "/privacy" the privacy page
	 * and its subpages, but not "/privacy-secret". A path with "." or ".." segments never
	 * matches, so "/privacy/../secret" can't slip past.
	 *
	 * @param string   $path  The path, starting with "/".
	 * @param string[] $rules Paths.
	 *
	 * @return bool
	 */
	public static function matches_any( string $path, array $rules ): bool {
		if ( preg_match( '#(^|/)\.{1,2}(/|$)#', rawurldecode( $path ) ) ) {
			return false;
		}
		foreach ( $rules as $rule ) {
			$rule = rtrim( '/' . ltrim( trim( $rule ), '/' ), '/' );
			if ( '' === $rule ) {
				continue; // "/" alone would open the whole site.
			}
			// A file ("/robots.txt", "/wp-login.php") matches only itself and its query.
			if ( $path === $rule || str_starts_with( $path, $rule . '/' ) ) {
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
