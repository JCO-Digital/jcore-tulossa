<?php
/**
 * The schedule: at the launch time the site opens by itself, at the closing time it closes.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opens the site at its launch time and closes it at its closing time: a cron event at each
 * moment, and a cheap check on every request in case cron runs late (or only on visits, as it
 * does without a server cron).
 */
final class Launch {

	/**
	 * The single cron event, at the launch time.
	 */
	public const CRON_HOOK = 'jcore_tulossa_launch';

	/**
	 * The single cron event, at the closing time.
	 */
	public const CLOSE_CRON_HOOK = 'jcore_tulossa_close';

	/**
	 * Hooks the cron events and the per-request check.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::CRON_HOOK, array( self::class, 'run' ) );
		add_action( self::CLOSE_CRON_HOOK, array( self::class, 'run' ) );
		// Before the gate decides (template_redirect), so a visitor after the launch time sees
		// the site, not the page, and one after the closing time the page.
		add_action( 'init', array( self::class, 'run' ), 1 );
	}

	/**
	 * Does what is due, the earlier time first: when no request came between the two times,
	 * the later one decides whether the site is open.
	 *
	 * @return void
	 */
	public static function run(): void {
		$launch = Settings::launch_timestamp();
		if ( $launch && $launch <= Settings::close_timestamp() ) {
			self::maybe_launch();
			self::maybe_close();
			return;
		}
		self::maybe_close();
		self::maybe_launch();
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
	 * Closes the site (coming soon) when its closing time has come. The time is used up also
	 * when the site is closed already, so opening it by hand later doesn't close it again.
	 * When a launch time after it has passed too, the site stays open. The constant's mode is
	 * never overridden.
	 *
	 * @return bool Whether the site was closed now.
	 */
	public static function maybe_close(): bool {
		$close = Settings::close_timestamp();
		if ( ! $close || $close > time() ) {
			return false;
		}
		$launch  = Settings::launch_timestamp();
		$closes  = Settings::OFF === Settings::get()['mode'] && ( $launch <= $close || $launch > time() );
		$changes = array( 'close' => '' );
		if ( $closes ) {
			$changes['mode'] = Settings::COMING_SOON;
		}
		Settings::update( $changes );
		if ( ! $closes ) {
			return false;
		}

		/**
		 * The site closed at its closing time.
		 *
		 * @param int $close The closing time (Unix time).
		 */
		do_action( 'jcore_tulossa_closed', $close );

		return true;
	}

	/**
	 * Schedules the cron events at the launch and closing times, or clears them without one.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		$launch = Settings::launch_timestamp();
		if ( $launch > time() ) {
			wp_schedule_single_event( $launch, self::CRON_HOOK );
		}
		wp_clear_scheduled_hook( self::CLOSE_CRON_HOOK );
		$close = Settings::close_timestamp();
		if ( $close > time() ) {
			wp_schedule_single_event( $close, self::CLOSE_CRON_HOOK );
		}
	}
}
