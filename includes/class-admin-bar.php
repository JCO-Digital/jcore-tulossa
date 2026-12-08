<?php
/**
 * The admin bar badge: "Tulossa: <mode>", coloured while the site is closed, with a quick
 * switch between open and closed.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the badge for those who manage the site, and handles its switch.
 */
final class Admin_Bar {

	/**
	 * The admin-post.php action of the switch.
	 */
	private const ACTION = 'jcore_tulossa_toggle';

	/**
	 * Hooks the badge, its style and the switch.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_bar_menu', array( self::class, 'add_node' ), 100 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'style' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'style' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'toggle' ) );
	}

	/**
	 * The modes' names.
	 *
	 * @return array<string, string>
	 */
	public static function mode_names(): array {
		return array(
			Settings::OFF         => __( 'Off', 'jcore-tulossa' ),
			Settings::COMING_SOON => __( 'Coming soon', 'jcore-tulossa' ),
			Settings::MAINTENANCE => __( 'Maintenance', 'jcore-tulossa' ),
		);
	}

	/**
	 * The badge's texts for the mode in force: its title, whether the site is closed (red),
	 * and the switch's text (null when wp-config.php sets the mode). The settings screen gets
	 * these after a save, to update the badge without a reload.
	 *
	 * @return array{title: string, closed: bool, toggle: string|null}
	 */
	public static function state(): array {
		$mode = Settings::mode();

		return array(
			/* translators: %s: the mode, e.g. Coming soon. */
			'title'  => sprintf( __( 'Tulossa: %s', 'jcore-tulossa' ), self::mode_names()[ $mode ] ),
			'closed' => Settings::OFF !== $mode,
			'toggle' => null !== Settings::forced_mode() ? null : ( Settings::OFF === $mode ? __( 'Close the site (coming soon)', 'jcore-tulossa' ) : __( 'Open the site', 'jcore-tulossa' ) ),
		);
	}

	/**
	 * Adds the badge and its menu.
	 *
	 * @param \WP_Admin_Bar $bar The admin bar.
	 *
	 * @return void
	 */
	public static function add_node( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = self::state();
		$bar->add_node(
			array(
				'id'    => 'jcore-tulossa',
				'title' => esc_html( $state['title'] ),
				'href'  => Admin\Menu::url(),
				'meta'  => array( 'class' => $state['closed'] ? 'is-on' : 'is-off' ),
			)
		);
		if ( null === $state['toggle'] ) {
			$bar->add_node(
				array(
					'parent' => 'jcore-tulossa',
					'id'     => 'jcore-tulossa-locked',
					'title'  => esc_html__( 'Set in wp-config.php (JCORE_TULOSSA_MODE)', 'jcore-tulossa' ),
				)
			);
			return;
		}
		$bar->add_node(
			array(
				'parent' => 'jcore-tulossa',
				'id'     => 'jcore-tulossa-toggle',
				'title'  => esc_html( $state['toggle'] ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION ),
			)
		);
	}

	/**
	 * The badge's colour: red while the site is closed, so no one forgets.
	 *
	 * @return void
	 */
	public static function style(): void {
		if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_inline_style( 'admin-bar', '#wpadminbar #wp-admin-bar-jcore-tulossa.is-on > .ab-item{background:#b32d2e;color:#fff}' );
	}

	/**
	 * The switch: open a closed site, or close an open one as coming soon. Back to where the
	 * click came from.
	 *
	 * @return void
	 */
	public static function toggle(): void {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'jcore-tulossa' ), 403 );
		}
		if ( null === Settings::forced_mode() ) {
			Settings::update( array( 'mode' => Settings::is_closed() ? Settings::OFF : Settings::COMING_SOON ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
