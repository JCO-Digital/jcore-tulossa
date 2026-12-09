<?php
/**
 * The page's content: a private page per mode, "Coming soon" and "Under maintenance", edited
 * and translated like any page. Their template is the plugin's (templates/), which shows the
 * page's content.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the pages with a default content, creates them again when one is deleted, labels
 * them in the page list, and finds the one to show, in the visitor's language on a Polylang
 * site.
 */
final class Content {

	/**
	 * Option with the page ID per mode, like WooCommerce's woocommerce_cart_page_id.
	 */
	public const OPTION = 'jcore_tulossa_pages';

	/**
	 * Statuses a page is shown in. Private by default: out of sitemaps, search and menus, and
	 * not reachable at its own address by visitors; editors see it like any page.
	 */
	private const SHOWN_STATUSES = array( 'publish', 'private' );

	/**
	 * Hooks the page labels and the re-creation.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'display_post_states', array( self::class, 'post_states' ), 10, 2 );
		add_action( 'trashed_post', array( self::class, 'page_removed' ) );
		add_action( 'deleted_post', array( self::class, 'page_removed' ) );
		add_action( 'admin_init', array( self::class, 'ensure_in_admin' ) );
	}

	/**
	 * The page ID per mode as stored.
	 *
	 * @return array<string, int>
	 */
	private static function ids(): array {
		$ids = get_option( self::OPTION, array() );

		return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
	}

	/**
	 * The page of a mode in the site's default language, unless it is missing or trashed.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return \WP_Post|null
	 */
	public static function page( string $mode ): ?\WP_Post {
		$id   = self::ids()[ $mode ] ?? 0;
		$page = $id ? get_post( $id ) : null;

		return $page && 'page' === $page->post_type && 'trash' !== $page->post_status ? $page : null;
	}

	/**
	 * The page to show for a mode: in the visitor's language when it has been translated
	 * (Polylang), and only when it is published or private, so a draft never goes out.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return \WP_Post|null
	 */
	public static function shown_page( string $mode ): ?\WP_Post {
		$page = self::page( $mode );
		if ( ! $page ) {
			return null;
		}
		if ( function_exists( 'pll_get_post' ) ) {
			$translation = pll_get_post( $page->ID );
			$translation = $translation ? get_post( $translation ) : null;
			if ( $translation && in_array( $translation->post_status, self::SHOWN_STATUSES, true ) ) {
				return $translation;
			}
		}

		return in_array( $page->post_status, self::SHOWN_STATUSES, true ) ? $page : null;
	}

	/**
	 * The mode a page is the content of (the page itself or one of its translations), or null.
	 *
	 * @param int $post_id The page ID.
	 *
	 * @return string|null coming_soon or maintenance.
	 */
	public static function mode_of( int $post_id ): ?string {
		foreach ( self::ids() as $mode => $id ) {
			if ( $id === $post_id ) {
				return $mode;
			}
			if ( function_exists( 'pll_get_post_translations' ) && in_array( $post_id, array_map( 'intval', pll_get_post_translations( $id ) ), true ) ) {
				return $mode;
			}
		}

		return null;
	}

	/**
	 * Labels the pages in the page list, like "Front Page" or "Cart Page".
	 *
	 * @param array<string, string> $states The post's states.
	 * @param \WP_Post              $post   The post.
	 *
	 * @return array<string, string>
	 */
	public static function post_states( $states, $post ): array {
		$states = (array) $states;
		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type ) {
			return $states;
		}
		$mode = self::mode_of( $post->ID );
		if ( Settings::COMING_SOON === $mode ) {
			$states['jcore_tulossa'] = __( 'Coming soon page', 'jcore-tulossa' );
		} elseif ( Settings::MAINTENANCE === $mode ) {
			$states['jcore_tulossa'] = __( 'Maintenance page', 'jcore-tulossa' );
		}

		return $states;
	}

	/**
	 * Creates a page again right after it was trashed or deleted.
	 *
	 * @param int $post_id The trashed or deleted post.
	 *
	 * @return void
	 */
	public static function page_removed( $post_id ): void {
		if ( in_array( (int) $post_id, self::ids(), true ) ) {
			// On deleted_post the deleted page is still in the object cache.
			clean_post_cache( (int) $post_id );
			self::ensure();
		}
	}

	/**
	 * Creates missing pages when someone who can edit pages is in the admin, so the pages are
	 * there on every site of a network too, where activation runs on one site only.
	 *
	 * @return void
	 */
	public static function ensure_in_admin(): void {
		if ( current_user_can( 'edit_pages' ) && ! wp_doing_ajax() ) {
			self::ensure();
		}
	}

	/**
	 * Creates the pages that are missing or trashed: private, with the default content and the
	 * plugin's template, in the default language on a Polylang site.
	 *
	 * @return void
	 */
	public static function ensure(): void {
		$ids     = self::ids();
		$changed = false;
		foreach ( array( Settings::COMING_SOON, Settings::MAINTENANCE ) as $mode ) {
			if ( self::page( $mode ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_title'     => self::title( $mode ),
					'post_status'    => 'private',
					'post_content'   => self::default_markup( $mode ),
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				),
				true
			);
			if ( is_wp_error( $id ) || ! $id ) {
				continue;
			}
			// Set here, not as page_template above: core checks that against the theme's page
			// templates only after inserting, and where the template isn't one (a classic theme)
			// it returns an error for a page it already created.
			update_post_meta( (int) $id, '_wp_page_template', Templates::SLUGS[ $mode ] );
			if ( function_exists( 'pll_set_post_language' ) && function_exists( 'pll_default_language' ) ) {
				pll_set_post_language( $id, (string) pll_default_language() );
			}
			$ids[ $mode ] = (int) $id;
			$changed      = true;
		}
		if ( $changed ) {
			update_option( self::OPTION, $ids, true );
		}
	}

	/**
	 * Where a mode's page is edited, or '' without it.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function edit_url( string $mode ): string {
		$page = self::page( $mode );

		return $page ? (string) get_edit_post_link( $page->ID, 'raw' ) : '';
	}

	/**
	 * The page's content as HTML (classic themes, which have no template to show it in): the
	 * page's, or the default.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function html( string $mode ): string {
		$page = self::shown_page( $mode );
		if ( ! $page ) {
			return do_blocks( self::default_markup( $mode ) );
		}

		return (string) apply_filters( 'the_content', $page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter.
	}

	/**
	 * The default title of a mode's page.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function title( string $mode ): string {
		return Settings::MAINTENANCE === $mode ? __( 'Under maintenance', 'jcore-tulossa' ) : __( 'Coming soon', 'jcore-tulossa' );
	}

	/**
	 * The default content of a mode: logo, heading, text and the countdown,
	 * centred on the page.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string Block markup.
	 */
	public static function default_markup( string $mode ): string {
		$maintenance = Settings::MAINTENANCE === $mode;

		/**
		 * Filters the default heading of the page (the content a new page gets).
		 *
		 * @param string $heading The heading.
		 * @param string $mode    coming_soon or maintenance.
		 */
		$heading = (string) apply_filters( 'jcore_tulossa_heading', self::title( $mode ), $mode );

		/**
		 * Filters the default text of the page (the content a new page gets).
		 *
		 * @param string $text The text.
		 * @param string $mode coming_soon or maintenance.
		 */
		$text = (string) apply_filters(
			'jcore_tulossa_text',
			$maintenance
				? __( 'The site is being updated and will be back shortly. Thank you for your patience.', 'jcore-tulossa' )
				: __( 'We are putting the finishing touches to the site. Welcome back soon!', 'jcore-tulossa' ),
			$mode
		);

		$file = JCORE_TULOSSA_PATH . 'content/page.html';

		return str_replace(
			array( '{{heading}}', '{{text}}' ),
			array( esc_html( $heading ), esc_html( $text ) ),
			is_readable( $file ) ? (string) file_get_contents( $file ) : '' // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of the plugin.
		);
	}
}
