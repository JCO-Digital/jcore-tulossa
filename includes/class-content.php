<?php
/**
 * The page's content: a Global Content post (jcore-maailma) per mode, "tulossa" and
 * "tulossa-maintenance", which the templates place with the jco/global-content block.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the Global Content posts with a default content, finds them for the settings
 * screen, and stands in for them with that default when Maailma is off or a post isn't
 * published, so a closed site never shows an empty page.
 */
final class Content {

	/**
	 * Global Content slug per mode. The post's title is the slug: Maailma names the slug after
	 * the title on save.
	 */
	public const SLUGS = array(
		Settings::COMING_SOON => 'tulossa',
		Settings::MAINTENANCE => 'tulossa-maintenance',
	);

	/**
	 * Hooks the fallback.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'render_block', array( self::class, 'fallback' ), 10, 2 );
	}

	/**
	 * Whether jcore-maailma's Global Content is there to use.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return defined( 'JCORE_MAAILMA_POST_TYPE' ) && post_type_exists( (string) constant( 'JCORE_MAAILMA_POST_TYPE' ) );
	}

	/**
	 * The Global Content post of a mode, in any status (a trashed one too: an editor put it
	 * there, so it isn't created again).
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return \WP_Post|null
	 */
	public static function post( string $mode ): ?\WP_Post {
		if ( ! self::available() || ! isset( self::SLUGS[ $mode ] ) ) {
			return null;
		}
		$posts = get_posts(
			array(
				'post_type'        => (string) constant( 'JCORE_MAAILMA_POST_TYPE' ),
				'name'             => self::SLUGS[ $mode ],
				'post_status'      => 'any,trash',
				'numberposts'      => 1,
				'suppress_filters' => true, // Polylang: the post in any language.
				'lang'             => '',
			)
		);

		return $posts ? $posts[0] : null;
	}

	/**
	 * Creates the posts that don't exist yet, published, with the default content.
	 *
	 * @return void
	 */
	public static function ensure(): void {
		if ( ! self::available() ) {
			return;
		}
		foreach ( self::SLUGS as $mode => $slug ) {
			if ( self::post( $mode ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => (string) constant( 'JCORE_MAAILMA_POST_TYPE' ),
					'post_title'   => $slug,
					'post_name'    => $slug,
					'post_status'  => 'publish',
					'post_content' => self::default_markup( $mode ),
				)
			);
			if ( $id && ! is_wp_error( $id ) && function_exists( 'pll_set_post_language' ) && function_exists( 'pll_default_language' ) ) {
				pll_set_post_language( $id, pll_default_language() );
			}
		}
	}

	/**
	 * Where the content of a mode is edited, or '' without the post.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function edit_url( string $mode ): string {
		$post = self::post( $mode );
		if ( ! $post || 'trash' === $post->post_status ) {
			return '';
		}

		return (string) get_edit_post_link( $post->ID, 'raw' );
	}

	/**
	 * The page's content as HTML: the Global Content, or the default.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function html( string $mode ): string {
		return do_blocks( self::block( $mode ) );
	}

	/**
	 * The block that places a mode's Global Content.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function block( string $mode ): string {
		return sprintf( '<!-- wp:jco/global-content {"selectedSlug":"%s"} /-->', self::SLUGS[ $mode ] ?? self::SLUGS[ Settings::COMING_SOON ] );
	}

	/**
	 * Fills in the default for one of the plugin's Global Content blocks that rendered nothing:
	 * Maailma isn't active (the block isn't registered), or the post is missing, trashed or a
	 * draft.
	 *
	 * @param string               $content The block's output.
	 * @param array<string, mixed> $block   The parsed block.
	 *
	 * @return string
	 */
	public static function fallback( $content, $block ): string {
		$content = (string) $content;
		if ( 'jco/global-content' !== ( $block['blockName'] ?? '' ) || '' !== trim( $content ) ) {
			return $content;
		}
		$mode = array_search( $block['attrs']['selectedSlug'] ?? '', self::SLUGS, true );
		if ( false === $mode ) {
			return $content;
		}

		return do_blocks( self::default_markup( (string) $mode ) );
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
		 * Filters the default heading of the page (used until the Global Content exists).
		 *
		 * @param string $heading The heading.
		 * @param string $mode    coming_soon or maintenance.
		 */
		$heading = (string) apply_filters( 'jcore_tulossa_heading', $maintenance ? __( 'Under maintenance', 'jcore-tulossa' ) : __( 'Coming soon', 'jcore-tulossa' ), $mode );

		/**
		 * Filters the default text of the page (used until the Global Content exists).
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
