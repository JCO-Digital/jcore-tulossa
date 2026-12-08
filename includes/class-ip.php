<?php
/**
 * IP addresses and ranges for the allowlist.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Matches an address against single addresses and CIDR ranges, IPv4 and IPv6.
 */
final class Ip {

	/**
	 * The visitor's address: REMOTE_ADDR only. Headers such as X-Forwarded-For can be set by
	 * anyone; behind a proxy the server must put the real address in REMOTE_ADDR.
	 *
	 * @return string
	 */
	public static function visitor(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * The shortest prefix a range may have, by address length in bytes: /8 for IPv4, /16 for
	 * IPv6. Anything wider ("0.0.0.0/0", "::/0") would let most of the internet in.
	 */
	private const MIN_PREFIX = array(
		4  => 8,
		16 => 16,
	);

	/**
	 * Whether a rule is an address or a CIDR range with a prefix length that fits it, and is
	 * no wider than MIN_PREFIX allows.
	 *
	 * @param string $rule The rule.
	 *
	 * @return bool
	 */
	public static function valid_rule( string $rule ): bool {
		$parts = explode( '/', trim( $rule ), 2 );
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.
		if ( false === $net ) {
			return false;
		}
		if ( ! isset( $parts[1] ) ) {
			return true;
		}

		return ctype_digit( $parts[1] ) && (int) $parts[1] <= strlen( $net ) * 8 && (int) $parts[1] >= self::MIN_PREFIX[ strlen( $net ) ];
	}

	/**
	 * Whether an address matches any of the rules.
	 *
	 * @param string   $ip    The address.
	 * @param string[] $rules Addresses and CIDR ranges.
	 *
	 * @return bool
	 */
	public static function allowed( string $ip, array $rules ): bool {
		foreach ( $rules as $rule ) {
			if ( self::matches( $ip, $rule ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an address matches one rule: an address ("192.0.2.5", "2001:db8::1") or a range
	 * ("192.0.2.0/24", "2001:db8::/32").
	 *
	 * @param string $ip   The address.
	 * @param string $rule The rule.
	 *
	 * @return bool
	 */
	public static function matches( string $ip, string $rule ): bool {
		$rule = trim( $rule );
		$addr = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.
		if ( false === $addr || '' === $rule ) {
			return false;
		}
		$bits = null;
		if ( str_contains( $rule, '/' ) ) {
			list( $rule, $bits ) = explode( '/', $rule, 2 );
			if ( ! ctype_digit( $bits ) ) {
				return false;
			}
			$bits = (int) $bits;
		}
		$net = @inet_pton( $rule ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As above.
		if ( false === $net || strlen( $net ) !== strlen( $addr ) ) {
			return false;
		}
		$length = strlen( $addr ) * 8;
		$bits   = null === $bits ? $length : $bits;
		// A range wider than valid_rule() allows never matches, also if it was stored before.
		if ( $bits < self::MIN_PREFIX[ strlen( $addr ) ] || $bits > $length ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		if ( substr( $addr, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;

		return ( ord( $addr[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask );
	}
}
