<?php
/**
 * Client preview links: secret addresses that let someone without an account see the real
 * site while it is closed.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the links (only a hash of each token), turns a visit with a token into a signed
 * cookie, and checks that cookie on later visits. Revoking a link makes its cookies invalid.
 */
final class Links {

	/**
	 * Option holding the links: id => name, hash, created, expires, last_used.
	 */
	public const OPTION = 'jcore_tulossa_links';

	/**
	 * Option holding when each link was last used: id => Unix time. Kept apart from the links
	 * so a visit never rewrites the links themselves: a visit at the moment an administrator
	 * revokes a link can't bring it back.
	 */
	public const USED_OPTION = 'jcore_tulossa_links_used';

	/**
	 * The query argument a link carries.
	 */
	public const QUERY_ARG = 'tulossa';

	/**
	 * The cookie set by a link: "id|expires|signature". On a multisite network the site's ID
	 * is added to the name (cookie_name()).
	 */
	public const COOKIE = 'jcore_tulossa_preview';

	/**
	 * Longest a cookie lives when its link never expires.
	 */
	private const COOKIE_DAYS = 30;

	/**
	 * Hooks the token check: early, before the gate decides.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'handle_token' ), -10 );
	}

	/**
	 * Every link, without the hashes, newest first.
	 *
	 * @return array<int, array{id: string, name: string, created: int, expires: int, last_used: int, expired: bool}>
	 */
	public static function all(): array {
		$links = array();
		$used  = self::used();
		foreach ( self::stored() as $id => $link ) {
			$links[] = array(
				'id'        => (string) $id,
				'name'      => (string) $link['name'],
				'created'   => (int) $link['created'],
				'expires'   => (int) $link['expires'],
				'last_used' => max( (int) ( $link['last_used'] ?? 0 ), (int) ( $used[ $id ] ?? 0 ) ),
				'expired'   => self::is_expired( $link ),
			);
		}
		usort( $links, static fn( array $a, array $b ): int => $b['created'] <=> $a['created'] );

		return $links;
	}

	/**
	 * Creates a link. The token is returned once and never stored, only its hash.
	 *
	 * @param string $name Who the link is for.
	 * @param int    $days Days it works, 0 for no end.
	 *
	 * @return array{id: string, token: string, url: string}
	 */
	public static function create( string $name, int $days = 0 ): array {
		$id    = bin2hex( random_bytes( 6 ) );
		$token = bin2hex( random_bytes( 20 ) );
		$links = self::stored();

		$links[ $id ] = array(
			'name'      => sanitize_text_field( $name ),
			'hash'      => self::hash( $token ),
			'created'   => time(),
			'expires'   => $days > 0 ? time() + $days * DAY_IN_SECONDS : 0,
			'last_used' => 0,
		);
		update_option( self::OPTION, $links, false );

		return array(
			'id'    => $id,
			'token' => $token,
			'url'   => self::url( $token ),
		);
	}

	/**
	 * Removes a link; cookies it set stop working.
	 *
	 * @param string $id Link ID.
	 *
	 * @return bool Whether there was such a link.
	 */
	public static function revoke( string $id ): bool {
		$links = self::stored();
		if ( ! isset( $links[ $id ] ) ) {
			return false;
		}
		unset( $links[ $id ] );
		update_option( self::OPTION, $links, false );

		return true;
	}

	/**
	 * The address a token opens the site with.
	 *
	 * @param string $token The token.
	 *
	 * @return string
	 */
	public static function url( string $token ): string {
		return add_query_arg( self::QUERY_ARG, $token, home_url( '/' ) );
	}

	/**
	 * The link a token belongs to, if it exists and hasn't expired.
	 *
	 * @param string $token The token from the address.
	 *
	 * @return string|null Link ID.
	 */
	public static function find( string $token ): ?string {
		if ( ! preg_match( '/^[a-f0-9]{40}$/', $token ) ) {
			return null;
		}
		$hash = self::hash( $token );
		foreach ( self::stored() as $id => $link ) {
			if ( hash_equals( (string) $link['hash'], $hash ) && ! self::is_expired( $link ) ) {
				return (string) $id;
			}
		}

		return null;
	}

	/**
	 * A visit with ?tulossa=<token>: a valid token sets the cookie and sends the visitor on to
	 * the same address without the token (so it doesn't end up in history or analytics).
	 *
	 * @return void
	 */
	public static function handle_token(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the credential.
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		$token = sanitize_key( wp_unslash( $_GET[ self::QUERY_ARG ] ) );
		$id    = self::find( $token );
		if ( $id ) {
			$cookie = self::cookie_value( $id );
			setcookie(
				self::cookie_name(),
				$cookie['value'],
				array(
					'expires'  => $cookie['expires'],
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					// Also where a proxy ends TLS and doesn't tell WordPress (is_ssl() is false).
					'secure'   => is_ssl() || 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$_COOKIE[ self::cookie_name() ] = $cookie['value'];
			self::touch( $id );
		}
		// The redirect carries the cookie: no cache may keep it and hand it to others.
		Gate::no_cache();
		header( 'Referrer-Policy: no-referrer' );
		wp_safe_redirect( wp_validate_redirect( remove_query_arg( self::QUERY_ARG ), home_url( '/' ) ) );
		exit;
	}

	/**
	 * The cookie for a link: its value and when it expires (the link's end, at most 30 days).
	 *
	 * @param string $id Link ID.
	 *
	 * @return array{value: string, expires: int}
	 */
	public static function cookie_value( string $id ): array {
		$link    = self::stored()[ $id ] ?? array( 'expires' => 0 );
		$expires = time() + self::COOKIE_DAYS * DAY_IN_SECONDS;
		if ( (int) $link['expires'] > 0 ) {
			$expires = min( $expires, (int) $link['expires'] );
		}
		$payload = $id . '|' . $expires;

		return array(
			'value'   => $payload . '|' . self::sign( $payload ),
			'expires' => $expires,
		);
	}

	/**
	 * Whether the visitor's cookie is a valid one: signed by this site, not expired, and its
	 * link still there and still valid.
	 *
	 * @param string|null $value Cookie value, or null for the request's cookie.
	 *
	 * @return bool
	 */
	public static function has_valid_cookie( ?string $value = null ): bool {
		if ( null === $value ) {
			$name  = self::cookie_name();
			$value = isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';
		}
		$parts = explode( '|', $value );
		if ( 3 !== count( $parts ) ) {
			return false;
		}
		list( $id, $expires, $signature ) = $parts;
		if ( ! hash_equals( self::sign( $id . '|' . $expires ), $signature ) ) {
			return false;
		}
		if ( (int) $expires < time() ) {
			return false;
		}
		$link = self::stored()[ $id ] ?? null;

		return null !== $link && ! self::is_expired( $link );
	}

	/**
	 * Records that a link was used (at most once an hour, to keep writes few).
	 *
	 * @param string $id Link ID.
	 *
	 * @return void
	 */
	private static function touch( string $id ): void {
		$links = self::stored();
		$used  = self::used();
		if ( isset( $links[ $id ] ) && time() - (int) ( $used[ $id ] ?? 0 ) > HOUR_IN_SECONDS ) {
			// Only ids that still have a link: no record grows for revoked ones.
			$used        = array_intersect_key( $used, $links );
			$used[ $id ] = time();
			update_option( self::USED_OPTION, $used, false );
		}
	}

	/**
	 * When each link was last used.
	 *
	 * @return array<string, int>
	 */
	private static function used(): array {
		$used = get_option( self::USED_OPTION, array() );

		return is_array( $used ) ? $used : array();
	}

	/**
	 * Whether a stored link has expired.
	 *
	 * @param array<string, mixed> $link Stored link.
	 *
	 * @return bool
	 */
	private static function is_expired( array $link ): bool {
		return (int) $link['expires'] > 0 && (int) $link['expires'] < time();
	}

	/**
	 * The cookie's name: on a multisite network one per site, so a client can hold preview
	 * links to several sites at once (on a subdirectory network they share the cookie path).
	 *
	 * @return string
	 */
	public static function cookie_name(): string {
		return is_multisite() ? self::COOKIE . '_' . get_current_blog_id() : self::COOKIE;
	}

	/**
	 * A cookie's signature. Signs the site's ID too, so a cookie is only ever valid on the
	 * site that set it, and is kept apart from the token hashes by its "cookie|" prefix.
	 *
	 * @param string $payload "id|expires".
	 *
	 * @return string
	 */
	private static function sign( string $payload ): string {
		return hash_hmac( 'sha256', 'cookie|' . get_current_blog_id() . '|' . $payload, wp_salt( 'auth' ) );
	}

	/**
	 * A token's hash, keyed with the site's salt.
	 *
	 * @param string $token Token.
	 *
	 * @return string
	 */
	private static function hash( string $token ): string {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * The stored links.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function stored(): array {
		$links = get_option( self::OPTION, array() );

		return is_array( $links ) ? $links : array();
	}
}
