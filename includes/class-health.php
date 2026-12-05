<?php
/**
 * Site Health: a site still closed long after it should have opened, and an open site that
 * still asks search engines to stay away.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the plugin's tests to Tools → Site Health.
 */
final class Health {

	/**
	 * Days a site may stay closed without a launch time before Site Health asks about it.
	 */
	public const CLOSED_DAYS = 30;

	/**
	 * Hooks the tests.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
	}

	/**
	 * Adds the direct tests.
	 *
	 * @param array<string, mixed> $tests Site Health's tests.
	 *
	 * @return array<string, mixed>
	 */
	public static function tests( $tests ): array {
		$tests                                   = (array) $tests;
		$tests['direct']['jcore_tulossa_closed'] = array(
			'label' => __( 'The site is open to visitors', 'jcore-tulossa' ),
			'test'  => array( self::class, 'closed_test' ),
		);
		$tests['direct']['jcore_tulossa_search'] = array(
			'label' => __( 'Search engines may index the open site', 'jcore-tulossa' ),
			'test'  => array( self::class, 'search_test' ),
		);

		return $tests;
	}

	/**
	 * Whether the site has been closed too long: past its launch time (the constant keeps it
	 * closed), or for 30 days without a launch time.
	 *
	 * @return array<string, mixed>
	 */
	public static function closed_test(): array {
		$result = self::result( 'jcore_tulossa_closed', __( 'The site is open to visitors', 'jcore-tulossa' ), __( 'Visitors see the site.', 'jcore-tulossa' ) );
		if ( ! Settings::is_closed() ) {
			return $result;
		}
		$launch = Settings::launch_timestamp();
		$since  = (int) Settings::get()['since'];
		if ( $launch && $launch < time() ) {
			$problem = __( 'The launch time has passed, but the site is still closed. JCORE_TULOSSA_MODE in wp-config.php keeps it closed.', 'jcore-tulossa' );
		} elseif ( ! $launch && $since && time() - $since > self::CLOSED_DAYS * DAY_IN_SECONDS ) {
			/* translators: %d: number of days. */
			$problem = sprintf( __( 'The site has been closed for more than %d days, with no launch time set.', 'jcore-tulossa' ), self::CLOSED_DAYS );
		} else {
			return $result;
		}

		return array_merge(
			$result,
			array(
				'status'      => 'recommended',
				'label'       => __( 'The site is still closed to visitors', 'jcore-tulossa' ),
				'description' => '<p>' . esc_html( $problem ) . '</p>',
				'actions'     => sprintf( '<a href="%s">%s</a>', esc_url( Admin\Menu::url() ), esc_html__( 'Open the Tulossa settings', 'jcore-tulossa' ) ),
			)
		);
	}

	/**
	 * Whether an open production site still asks search engines not to index it (Settings →
	 * Reading), often left on after a launch.
	 *
	 * @return array<string, mixed>
	 */
	public static function search_test(): array {
		$result = self::result( 'jcore_tulossa_search', __( 'Search engines may index the open site', 'jcore-tulossa' ), __( 'Search engines are allowed to index the site.', 'jcore-tulossa' ) );
		if ( Settings::is_closed() || '0' !== (string) get_option( 'blog_public' ) || 'production' !== wp_get_environment_type() ) {
			return $result;
		}

		return array_merge(
			$result,
			array(
				'status'      => 'recommended',
				'label'       => __( 'The site is open, but search engines are asked not to index it', 'jcore-tulossa' ),
				'description' => '<p>' . esc_html__( '"Discourage search engines from indexing this site" is still on in Settings → Reading, though the site is open. Turn it off once the site has launched.', 'jcore-tulossa' ) . '</p>',
				'actions'     => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-reading.php' ) ), esc_html__( 'Reading settings', 'jcore-tulossa' ) ),
			)
		);
	}

	/**
	 * A passing result.
	 *
	 * @param string $test        Test ID.
	 * @param string $label       Label.
	 * @param string $description Description.
	 *
	 * @return array<string, mixed>
	 */
	private static function result( string $test, string $label, string $description ): array {
		return array(
			'label'       => $label,
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Tulossa', 'jcore-tulossa' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => '',
			'test'        => $test,
		);
	}
}
