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
	 * Query argument of the editor's preview: the Global Content post to show, with its
	 * unsaved changes (the autosave).
	 */
	public const PREVIEW_POST_ARG = 'jcore-tulossa-post';

	/**
	 * Hooks the fallback and the editor's preview.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'render_block', array( self::class, 'fallback' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
	}

	/**
	 * The mode a Global Content post is the content of, from its slug: "tulossa",
	 * "tulossa-maintenance", or either with the number a translation may get. A draft without
	 * a slug yet goes by its title (the title is the slug).
	 *
	 * @param \WP_Post $post The post.
	 *
	 * @return string|null coming_soon, maintenance, or null.
	 */
	public static function mode_of( \WP_Post $post ): ?string {
		$slug = '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
		if ( preg_match( '/^tulossa-maintenance(-\d+)?$/', $slug ) ) {
			return Settings::MAINTENANCE;
		}
		if ( preg_match( '/^tulossa(-\d+)?$/', $slug ) ) {
			return Settings::COMING_SOON;
		}

		return null;
	}

	/**
	 * The Global Content post the editor's preview asks for, if the user may edit it, or null.
	 *
	 * @return \WP_Post|null
	 */
	public static function preview_post(): ?\WP_Post {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a post its editor may see.
		$id = isset( $_GET[ self::PREVIEW_POST_ARG ] ) ? absint( $_GET[ self::PREVIEW_POST_ARG ] ) : 0;
		if ( ! $id || ! self::available() || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}
		$post = get_post( $id );

		return $post && (string) constant( 'JCORE_MAAILMA_POST_TYPE' ) === $post->post_type && self::mode_of( $post ) ? $post : null;
	}

	/**
	 * The editor's preview item, on the Global Content edit screen.
	 *
	 * @return void
	 */
	public static function editor_assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! self::available() || (string) constant( 'JCORE_MAAILMA_POST_TYPE' ) !== $screen->post_type ) {
			return;
		}
		$asset_file = JCORE_TULOSSA_PATH . 'build/editor-preview.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_script( 'jcore-tulossa-editor-preview', JCORE_TULOSSA_URL . 'build/editor-preview.js', $asset['dependencies'], $asset['version'], true );
		wp_add_inline_script(
			'jcore-tulossa-editor-preview',
			'window.jcoreTulossaPreview = ' . wp_json_encode(
				array(
					'url'     => home_url( '/' ),
					'modeArg' => Gate::PREVIEW_ARG,
					'postArg' => self::PREVIEW_POST_ARG,
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'jcore-tulossa-editor-preview', 'jcore-tulossa', JCORE_TULOSSA_PATH . 'languages' );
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
	 * Fills in one of the plugin's Global Content blocks that rendered nothing. Maailma before
	 * 1.6.6 only finds the post by ID (selectedPostId), not by the slug the templates give, so
	 * the published post is fetched here by its slug. The default content stands in when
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
		if ( 'jco/global-content' !== ( $block['blockName'] ?? '' ) ) {
			return $content;
		}
		$mode = array_search( $block['attrs']['selectedSlug'] ?? '', self::SLUGS, true );
		if ( false === $mode ) {
			return $content;
		}
		// The editor's preview: the post being edited, with its unsaved changes.
		$preview = self::preview_post();
		if ( $preview && self::mode_of( $preview ) === $mode ) {
			$autosave = wp_get_post_autosave( $preview->ID, get_current_user_id() );
			$newer    = $autosave && strtotime( $autosave->post_modified_gmt ) >= strtotime( $preview->post_modified_gmt );

			return do_blocks( $newer ? $autosave->post_content : $preview->post_content );
		}
		if ( '' !== trim( $content ) ) {
			return $content;
		}
		$post = self::post( (string) $mode );
		if ( $post && 'publish' === $post->post_status && function_exists( '\Jcore\Maailma\get_global_content' ) ) {
			// Maailma's own lookup: by slug, in the visitor's language on a Polylang site.
			$html = (string) \Jcore\Maailma\get_global_content( self::SLUGS[ $mode ] );
			if ( '' !== trim( $html ) ) {
				return $html;
			}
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
