<?php
/**
 * The plugin's settings: the mode, who sees the real site, the launch and closing times and
 * the lists of IP addresses and paths that are let through.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the `jcore_tulossa_settings` option.
 */
final class Settings {

	/**
	 * Option holding the settings array (autoload on: it is read on every front-end request).
	 */
	public const OPTION = 'jcore_tulossa_settings';

	/**
	 * Option holding the mode in force when it was last checked (check_mode()), so a change
	 * made by JCORE_TULOSSA_MODE is noticed too.
	 */
	public const SEEN_OPTION = 'jcore_tulossa_mode_seen';

	/**
	 * The site is open.
	 */
	public const OFF = 'off';

	/**
	 * Visitors see the coming soon page (HTTP 200, not indexed).
	 */
	public const COMING_SOON = 'coming_soon';

	/**
	 * Visitors see the maintenance page (HTTP 503, search engines come back later).
	 */
	public const MAINTENANCE = 'maintenance';

	/**
	 * Every mode.
	 */
	public const MODES = array( self::OFF, self::COMING_SOON, self::MAINTENANCE );

	/**
	 * Default value of every setting. Only these keys are stored.
	 *
	 * - mode:       off, coming_soon or maintenance.
	 * - capability: logged-in users with it see the real site.
	 * - launch:     when the site opens by itself, local time "Y-m-d\TH:i", or ''.
	 * - close:      when the site closes by itself (coming soon), local time as launch, or ''.
	 * - ips:        addresses and CIDR ranges that see the real site, one per line.
	 * - paths:      pages that stay open, one per line, with the pages below them; a path
	 *               under /wp-json keeps those REST routes open.
	 * - since:      when the site was last closed (Unix time), for Site Health.
	 */
	private const DEFAULTS = array(
		'mode'       => self::OFF,
		'capability' => 'edit_posts',
		'launch'     => '',
		'close'      => '',
		'ips'        => '',
		'paths'      => '',
		'since'      => 0,
	);

	/**
	 * The settings, merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );

		return array_merge( self::DEFAULTS, is_array( $stored ) ? array_intersect_key( $stored, self::DEFAULTS ) : array() );
	}

	/**
	 * Saves some settings. Unknown keys are dropped and every value is sanitised; closing the
	 * site records when, and a new launch or closing time (re)schedules its cron event.
	 *
	 * @param array<string, mixed> $changes Settings to change.
	 *
	 * @return array<string, mixed> The settings after the change.
	 */
	public static function update( array $changes ): array {
		$before   = self::mode();
		$old      = self::get();
		$settings = $old;
		foreach ( array_intersect_key( $changes, self::DEFAULTS ) as $key => $value ) {
			$settings[ $key ] = self::sanitize( $key, $value );
		}
		if ( self::OFF === $old['mode'] && self::OFF !== $settings['mode'] ) {
			$settings['since'] = time();
			// A launch time that passed while the site was open is over: left in place, it would
			// open the site again on the next request.
			if ( self::local_to_timestamp( $settings['launch'] ) <= time() ) {
				$settings['launch'] = '';
			}
			Content::ensure();
		}
		update_option( self::OPTION, $settings, true );

		if ( $old['launch'] !== $settings['launch'] || $old['close'] !== $settings['close'] ) {
			Launch::schedule();
		}
		self::check_mode( $before );

		return $settings;
	}

	/**
	 * Announces a change of the mode in force, whatever changed it: the setting, the launch
	 * or closing time, or JCORE_TULOSSA_MODE in wp-config.php (noticed on the next request). The mode last seen
	 * is kept in an option; a setting that changes under the constant changes nothing visitors
	 * see, so it isn't announced.
	 *
	 * @param string|null $before The mode in force before a change made in this request
	 *                            (update()), for when none has been seen yet.
	 *
	 * @return void
	 */
	public static function check_mode( ?string $before = null ): void {
		$mode = self::mode();
		$seen = get_option( self::SEEN_OPTION, false );
		$seen = false === $seen && null !== $before ? $before : $seen;
		if ( $mode === $seen ) {
			return;
		}
		update_option( self::SEEN_OPTION, $mode, true );
		if ( false === $seen ) {
			// First request since the plugin was installed or updated: no change known.
			return;
		}

		/**
		 * The mode in force changed (the site closed, opened, or switched between coming soon
		 * and maintenance). Gate empties the known page caches here.
		 *
		 * @param string $mode The new mode.
		 * @param string $old  The mode before.
		 */
		do_action( 'jcore_tulossa_mode_changed', $mode, (string) $seen );
	}

	/**
	 * One setting's value, cleaned.
	 *
	 * @param string $key   Setting name.
	 * @param mixed  $value Value given.
	 *
	 * @return mixed
	 */
	private static function sanitize( string $key, $value ) {
		switch ( $key ) {
			case 'mode':
				return in_array( $value, self::MODES, true ) ? $value : self::OFF;
			case 'capability':
				$capability = sanitize_key( (string) $value );
				return '' !== $capability ? $capability : self::DEFAULTS['capability'];
			case 'launch':
			case 'close':
				return self::local_to_timestamp( (string) $value ) ? (string) $value : '';
			case 'ips':
			case 'paths':
				$lines = array_map( 'trim', explode( "\n", str_replace( "\r", '', sanitize_textarea_field( (string) $value ) ) ) );
				return implode( "\n", array_values( array_filter( $lines, 'strlen' ) ) );
			case 'since':
				return max( 0, (int) $value );
		}

		return $value;
	}

	/**
	 * The mode forced by the `JCORE_TULOSSA_MODE` constant (wp-config.php), or null. Lets an
	 * environment stay closed (staging) or open whatever the setting says. A value that isn't
	 * a mode ("coming-soon", a typo) closes the site as coming soon: a staging site meant to be
	 * closed must not end up open.
	 *
	 * @return string|null
	 */
	public static function forced_mode(): ?string {
		if ( ! defined( 'JCORE_TULOSSA_MODE' ) ) {
			return null;
		}
		$mode = (string) constant( 'JCORE_TULOSSA_MODE' );

		return in_array( $mode, self::MODES, true ) ? $mode : self::COMING_SOON;
	}

	/**
	 * The mode in force: the constant's, or the setting's.
	 *
	 * @return string One of MODES.
	 */
	public static function mode(): string {
		return self::forced_mode() ?? (string) self::get()['mode'];
	}

	/**
	 * Whether visitors are kept out (coming soon or maintenance).
	 *
	 * @return bool
	 */
	public static function is_closed(): bool {
		return self::OFF !== self::mode();
	}

	/**
	 * The launch time as a Unix timestamp, 0 without one.
	 *
	 * @return int
	 */
	public static function launch_timestamp(): int {
		return self::local_to_timestamp( (string) self::get()['launch'] );
	}

	/**
	 * The closing time as a Unix timestamp, 0 without one.
	 *
	 * @return int
	 */
	public static function close_timestamp(): int {
		return self::local_to_timestamp( (string) self::get()['close'] );
	}

	/**
	 * A local date and time ("Y-m-d\TH:i", the site's time zone) as a Unix timestamp.
	 *
	 * @param string $local Date and time.
	 *
	 * @return int 0 when it isn't one.
	 */
	public static function local_to_timestamp( string $local ): int {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $local ) ) {
			return 0;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $local, wp_timezone() );

		return $date && $date->format( 'Y-m-d\TH:i' ) === $local ? $date->getTimestamp() : 0;
	}

	/**
	 * A setting's lines (ips, paths) as an array.
	 *
	 * @param string $key ips or paths.
	 *
	 * @return string[]
	 */
	public static function lines( string $key ): array {
		$value = (string) ( self::get()[ $key ] ?? '' );

		return '' === $value ? array() : explode( "\n", $value );
	}
}
