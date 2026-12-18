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
		// No sitemaps while closed: core's (wp-sitemap.xml) and Yoast's (sitemap_index.xml,
		// switched on by its own option; Yoast serves it before template_redirect).
		add_filter( 'wp_sitemaps_enabled', array( self::class, 'sitemaps_enabled' ) );
		add_filter( 'option_wpseo', array( self::class, 'yoast_sitemap_off' ) );
		// The REST API would hand out the closed site's content (posts, pages, media, users).
		add_filter( 'rest_dispatch_request', array( self::class, 'rest_closed' ), 10, 3 );
		// Pages kept by a page cache while the site was open must go when it closes, and the
		// placeholder when it opens. The check runs on every request (one autoloaded option),
		// after a launch (Launch, init 1), so a change made by JCORE_TULOSSA_MODE counts too.
		add_action( 'init', array( Settings::class, 'check_mode' ), 2, 0 );
		add_action( 'jcore_tulossa_mode_changed', array( self::class, 'purge_page_caches' ) );
	}

	/**
	 * While the site is closed, the REST API answers only those who see the site: anyone let
	 * through (Gate::let_through()), logged-in users who can edit (the editor runs on the
	 * API, and WordPress checks their own permissions), and routes under an open path
	 * ("/wp-json/jcore-kauppa" for a shop's callbacks). Every namespace is closed, not just
	 * core's, so no plugin's public API hands out the site.
	 *
	 * Runs once WordPress has matched the route (its own matching ignores letter case), just
	 * before the callback, so "/WP/V2/posts" is the same route as "/wp/v2/posts" here.
	 *
	 * @param mixed            $result  A response already decided, or null.
	 * @param \WP_REST_Request $request The request.
	 * @param string           $route   The matched route's pattern.
	 *
	 * @return mixed
	 */
	public static function rest_closed( $result, $request, $route ) {
		if ( null !== $result || ! Settings::is_closed() ) {
			return $result;
		}
		if ( ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) || self::let_through() ) {
			return $result;
		}
		$rules = array_map( 'strtolower', Settings::lines( 'paths' ) );
		foreach ( array( (string) $request->get_route(), (string) $route ) as $path ) {
			if ( self::matches_any( '/wp-json/' . ltrim( strtolower( $path ), '/' ), $rules ) ) {
				return $result;
			}
		}

		return new \WP_Error(
			'jcore_tulossa_closed',
			__( 'The site is not open yet.', 'jcore-tulossa' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Yoast's XML sitemaps off while the site is closed.
	 *
	 * @param mixed $options Yoast's main options.
	 *
	 * @return mixed
	 */
	public static function yoast_sitemap_off( $options ) {
		if ( is_array( $options ) && Settings::is_closed() ) {
			$options['enable_xml_sitemap'] = false;
		}

		return $options;
	}

	/**
	 * Empties the page caches the plugin knows (SpinupWP, Nginx Helper, WP Rocket, LiteSpeed,
	 * W3 Total Cache, WP Super Cache) when the mode changes. Hosts with their own cache hook in
	 * on `jcore_tulossa_mode_changed`.
	 *
	 * @return void
	 */
	public static function purge_page_caches(): void {
		if ( function_exists( 'spinupwp_purge_site' ) ) {
			spinupwp_purge_site();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		do_action( 'rt_nginx_helper_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Nginx Helper's own hook.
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
	 * Tells browsers, proxies and caching plugins not to store this response. X-Accel-Expires
	 * is for nginx's FastCGI cache, which many WordPress hosts set to ignore Cache-Control
	 * (fastcgi_ignore_headers) and to skip only for WordPress's own cookies: without it, a page
	 * shown to someone with a preview link would be cached and served to every visitor.
	 *
	 * @return void
	 */
	public static function no_cache(): void {
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'X-Accel-Expires: 0' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' own constant.
		}
	}

	/**
	 * The mode an administrator asked to preview with ?jcore-tulossa-preview=<mode>, or null.
	 * Administrators always see the real site, so this is how they see the page. (Editors see
	 * the page itself with the editor's own preview.)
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
		if ( self::open_page( Settings::lines( 'paths' ) ) ) {
			return false;
		}

		return ! self::let_through();
	}

	/**
	 * Whether the request is a page or post under one of the open paths. Only a single page or
	 * post, at its own address: WordPress builds a page from the query string as well as the
	 * path, so "/privacy-policy/?s=x", "?feed=rss2" or "?p=12" under an open path would
	 * otherwise show the site's search, feeds or other posts. Both the requested path and the
	 * page's own permalink must be under the rule.
	 *
	 * @param string[] $rules The open paths in the settings.
	 *
	 * @return bool
	 */
	public static function open_page( array $rules ): bool {
		if ( ! $rules || ! is_singular() || is_feed() || is_search() || is_embed() || is_preview() ) {
			return false;
		}
		$object = get_queried_object();
		if ( ! $object instanceof \WP_Post ) {
			return false;
		}
		$permalink = self::relative( (string) wp_parse_url( (string) get_permalink( $object ), PHP_URL_PATH ) );

		return self::matches_any( self::path(), $rules ) && self::matches_any( $permalink, $rules );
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
		// Cut at "?" rather than parsing it as a URL: "//x/page" is a path here, not a host.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared with the open paths, never output.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';

		return self::relative( (string) strtok( $uri, '?#' ) );
	}

	/**
	 * A path from the server's root as a path from the site's root (a site in a subfolder
	 * drops the folder), starting with "/".
	 *
	 * @param string $path The path.
	 *
	 * @return string
	 */
	private static function relative( string $path ): string {
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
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
			'X-Robots-Tag'    => 'noindex, nofollow',
			// Never from a cache: the page must not outlive the launch.
			'Cache-Control'   => 'no-store, no-cache, must-revalidate, max-age=0, private',
			// Also not from nginx's FastCGI cache where it ignores Cache-Control (see no_cache()).
			'X-Accel-Expires' => '0',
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
	 * Makes the main query the mode's page, so the template shows it and the page tells
	 * nothing about the address that was asked for (no title, IDs or body classes of the hidden
	 * post). Without the page, the query is empty. The head's links to the post (canonical,
	 * shortlink, its feed, REST and oEmbed) and Yoast's meta are dropped.
	 *
	 * @param \WP_Post|null $page The page to show.
	 *
	 * @return void
	 */
	private static function show_page( ?\WP_Post $page ): void {
		global $wp_query, $wp_the_query, $post;
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Replacing the main query on purpose.
		$wp_the_query = $page
			? new \WP_Query(
				array(
					'page_id'     => $page->ID,
					// Asked for by status, a private page is found for visitors too.
					'post_status' => $page->post_status,
					'lang'        => '', // Polylang: this page, already in the visitor's language.
				)
			)
			: new \WP_Query();
		$wp_query     = $wp_the_query;
		$post         = $page;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		foreach ( array( 'rel_canonical', 'wp_shortlink_wp_head', 'feed_links', 'feed_links_extra', 'rest_output_link_wp_head', 'wp_oembed_add_discovery_links', 'adjacent_posts_rel_link_wp_head' ) as $callback ) {
			$priority = has_action( 'wp_head', $callback );
			if ( false !== $priority ) {
				remove_action( 'wp_head', $callback, (int) $priority );
			}
		}
		add_filter( 'wpseo_frontend_presenters', '__return_empty_array' );
		add_filter( 'wpseo_json_ld_output', '__return_false' );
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
		// HTML, also where the request was for a feed or a sitemap.
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		// Caching plugins and hosts that read this constant leave the page alone.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' own constant.
		}
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		$page = Content::shown_page( $mode );
		add_filter(
			'document_title_parts',
			static function ( array $parts ) use ( $mode, $page ): array {
				$parts['title'] = $page ? $page->post_title : Content::title( $mode );
				unset( $parts['page'] );

				return $parts;
			}
		);
		// SEO plugins (Yoast) put their own title here; this page's title is the one above.
		add_filter( 'pre_get_document_title', '__return_empty_string', PHP_INT_MAX );
		// One <title>, printed here: Yoast removes WordPress's title tag, and its own head output
		// is off on this page (show_page()), so with Yoast there would be none.
		remove_action( 'wp_head', '_wp_render_title_tag', 1 );
		remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
		add_action( 'wp_head', array( self::class, 'title_tag' ), 1 );

		self::show_page( $page );
		if ( ! $page ) {
			// The page was just deleted (it is created again in the admin): the default content.
			add_filter(
				'render_block_core/post-content',
				static function ( $content ) use ( $mode ): string {
					return '' === trim( (string) $content ) ? do_blocks( Content::default_markup( $mode ) ) : (string) $content;
				}
			);
		}

		/**
		 * Fires before the coming soon or maintenance page is sent.
		 *
		 * @param string $mode coming_soon or maintenance.
		 */
		do_action( 'jcore_tulossa_before_page', $mode );

		$template = wp_is_block_theme() ? Templates::find( $mode, $page ? (string) get_page_template_slug( $page ) : '' ) : null;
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

	/**
	 * Prints the page's <title> (hooked to wp_head by serve()).
	 *
	 * @return void
	 */
	public static function title_tag(): void {
		echo '<title>' . esc_html( wp_get_document_title() ) . "</title>\n";
	}
}
