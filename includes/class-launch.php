<?php
/**
 * The scheduled launch: at the launch time the site opens by itself.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opens the site at its launch time: a cron event at that moment, and a cheap check on every
 * request in case cron runs late (or only on visits, as it does without a server cron).
 */
final class Launch {

	/**
	 * The single cron event, at the launch time.
	 */
	public const CRON_HOOK = 'jcore_tulossa_launch';

	/**
	 * Hooks the cron event and the per-request check.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::CRON_HOOK, array( self::class, 'maybe_launch' ) );
		// Before the gate decides (template_redirect), so a visitor after the launch time sees
		// the site, not the page.
		add_action( 'init', array( self::class, 'maybe_launch' ), 1 );
	}

	/**
	 * Opens the site when its launch time has come. The constant's mode is never overridden.
	 *
	 * @return bool Whether the site was opened now.
	 */
	public static function maybe_launch(): bool {
		$launch = Settings::launch_timestamp();
		if ( ! $launch || $launch > time() ) {
			return false;
		}
		$settings = Settings::get();
		if ( Settings::OFF === $settings['mode'] ) {
			return false;
		}
		Settings::update(
			array(
				'mode'   => Settings::OFF,
				'launch' => '',
			)
		);

		/**
		 * The site opened at its launch time.
		 *
		 * @param int $launch The launch time (Unix time).
		 */
		do_action( 'jcore_tulossa_launched', $launch );

		return true;
	}

	/**
	 * Schedules the cron event at the launch time, or clears it without one.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		$launch = Settings::launch_timestamp();
		if ( $launch > time() ) {
			wp_schedule_single_event( $launch, self::CRON_HOOK );
		}
	}
}
