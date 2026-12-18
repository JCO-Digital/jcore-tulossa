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
	 * Headers in which a proxy passes on the address it got the request from.
	 */
	private const PROXY_HEADERS = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP' );

	/**
	 * Whether the visitor's address (visitor()) looks like a proxy's rather than the visitor's
	 * own: a private or reserved address (a load balancer, a container network), or one the
	 * headers a proxy adds don't mention (a CDN whose real visitor address the server doesn't
	 * take over). Behind such a proxy every visitor has that address, so allowing it would open
	 * the site to everyone. Only for warning the administrator: the headers are never trusted
	 * for the allowlist itself.
	 *
	 * @return bool
	 */
	public static function visitor_is_proxy(): bool {
		$ip = self::visitor();
		if ( '' === $ip ) {
			return false;
		}
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return true;
		}
		$addr = self::packed( $ip );
		foreach ( self::PROXY_HEADERS as $header ) {
			if ( empty( $_SERVER[ $header ] ) ) {
				continue;
			}
			$listed = array_map(
				static fn( string $address ): ?string => self::packed( $address ),
				explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) )
			);
			if ( ! in_array( $addr, $listed, true ) ) {
				return true;
			}
		}

		return false;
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
	 * The first 96 bits of an IPv4-mapped IPv6 address (::ffff:192.0.2.5).
	 */
	private const MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

	/**
	 * Whether a rule is an address or a CIDR range with a prefix length that fits it, and is
	 * no wider than MIN_PREFIX allows.
	 *
	 * @param string $rule The rule.
	 *
	 * @return bool
	 */
	public static function valid_rule( string $rule ): bool {
		$parsed = self::parse_rule( $rule );

		return null !== $parsed && $parsed['bits'] >= self::MIN_PREFIX[ strlen( $parsed['net'] ) ];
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
		$addr   = self::packed( $ip );
		$parsed = self::parse_rule( $rule );
		if ( null === $addr || null === $parsed || strlen( $parsed['net'] ) !== strlen( $addr ) ) {
			return false;
		}
		$net  = $parsed['net'];
		$bits = $parsed['bits'];
		// A range wider than valid_rule() allows never matches, also if it was stored before.
		if ( $bits < self::MIN_PREFIX[ strlen( $addr ) ] ) {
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

	/**
	 * An address in binary, or null when it isn't one. An IPv4-mapped IPv6 address, as a
	 * dual-stack server may report an IPv4 visitor, is the IPv4 address it holds: it is
	 * compared with IPv4 rules, and never with an IPv6 range wide enough to hold every one of
	 * them ("::/16").
	 *
	 * @param string $ip The address.
	 *
	 * @return string|null
	 */
	private static function packed( string $ip ): ?string {
		$packed = @inet_pton( trim( $ip ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.
		if ( false === $packed ) {
			return null;
		}

		return 16 === strlen( $packed ) && str_starts_with( $packed, self::MAPPED_PREFIX ) ? substr( $packed, 12 ) : $packed;
	}

	/**
	 * A rule's network in binary and its prefix length, or null when the rule isn't an address
	 * or a range that fits it. A range of IPv4-mapped addresses is the IPv4 range it holds
	 * ("::ffff:192.0.2.0/120" is "192.0.2.0/24"), so MIN_PREFIX applies to it as to any IPv4
	 * range: "::ffff:0:0/96" is all of IPv4.
	 *
	 * @param string $rule The rule.
	 *
	 * @return array{net: string, bits: int}|null
	 */
	private static function parse_rule( string $rule ): ?array {
		$parts = explode( '/', trim( $rule ), 2 );
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.
		if ( false === $net ) {
			return null;
		}
		$length = strlen( $net ) * 8;
		$bits   = $length;
		if ( isset( $parts[1] ) ) {
			if ( ! ctype_digit( $parts[1] ) || (int) $parts[1] > $length ) {
				return null;
			}
			$bits = (int) $parts[1];
		}
		if ( 16 === strlen( $net ) && $bits >= 96 && str_starts_with( $net, self::MAPPED_PREFIX ) ) {
			return array(
				'net'  => substr( $net, 12 ),
				'bits' => $bits - 96,
			);
		}

		return array(
			'net'  => $net,
			'bits' => $bits,
		);
	}
}
