<?php
/**
 * The page's block templates: "tulossa" (coming soon) and "tulossa-maintenance".
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's templates (WordPress 6.7+). A theme overrides one with its own
 * templates/tulossa.html (or tulossa-maintenance.html), and either can be edited in the Site
 * Editor under Templates; the edited version is then used.
 */
final class Templates {

	/**
	 * Template slug per mode.
	 */
	public const SLUGS = array(
		Settings::COMING_SOON => 'tulossa',
		Settings::MAINTENANCE => 'tulossa-maintenance',
	);

	/**
	 * Hooks the registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_templates' ) );
	}

	/**
	 * Registers both templates, for pages. They are blank (no header or footer) and only show
	 * the page's content: the plugin's pages use them, and any page can.
	 *
	 * @return void
	 */
	public static function register_templates(): void {
		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}
		$templates = array(
			'tulossa'             => array(
				'title'       => __( 'Coming soon', 'jcore-tulossa' ),
				'description' => __( 'What visitors see while the site is closed as coming soon (JCORE Tulossa): the Coming soon page, without header or footer.', 'jcore-tulossa' ),
			),
			'tulossa-maintenance' => array(
				'title'       => __( 'Under maintenance', 'jcore-tulossa' ),
				'description' => __( 'What visitors see while the site is closed for maintenance (JCORE Tulossa): the Maintenance page, without header or footer.', 'jcore-tulossa' ),
			),
		);
		foreach ( $templates as $slug => $template ) {
			$file = JCORE_TULOSSA_PATH . 'templates/' . $slug . '.html';
			if ( ! is_readable( $file ) ) {
				continue;
			}
			register_block_template(
				'jcore-tulossa//' . $slug,
				array(
					'title'       => $template['title'],
					'description' => $template['description'],
					'post_types'  => array( 'page' ),
					'content'     => (string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of the plugin.
				)
			);
		}
	}

	/**
	 * The template for a mode: the given one (the page's own) if it exists, else the mode's,
	 * edited or the theme's own when there is one, else the plugin's. Maintenance falls back to
	 * the coming soon template.
	 *
	 * @param string $mode coming_soon or maintenance.
	 * @param string $slug A template to use first, such as the one chosen for the page.
	 *
	 * @return \WP_Block_Template|null
	 */
	public static function find( string $mode, string $slug = '' ): ?\WP_Block_Template {
		$slugs = array_unique( array_filter( array( $slug, self::SLUGS[ $mode ] ?? 'tulossa', 'tulossa' ) ) );
		foreach ( $slugs as $slug ) {
			$found = get_block_templates( array( 'slug__in' => array( $slug ) ), 'wp_template' );
			// Not always indexed from 0: core filters the list without reindexing it.
			$template = reset( $found );
			if ( $template instanceof \WP_Block_Template ) {
				return $template;
			}
		}

		return null;
	}

	/**
	 * Where the template for a mode is edited in the Site Editor, or '' on a classic theme.
	 *
	 * @param string $mode coming_soon or maintenance.
	 *
	 * @return string
	 */
	public static function edit_url( string $mode ): string {
		$template = wp_is_block_theme() ? self::find( $mode ) : null;
		if ( ! $template ) {
			return '';
		}

		return add_query_arg(
			array(
				'postType' => 'wp_template',
				'postId'   => rawurlencode( $template->id ),
				'canvas'   => 'edit',
			),
			admin_url( 'site-editor.php' )
		);
	}
}
