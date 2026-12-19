<?php
/**
 * Failed-login counter and lockout state.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Security;

use WPShieldSpeed\Settings\Options;

/**
 * Counts failures per client in transients and locks the client out once the
 * configured limit is reached. Clients are stored hashed.
 *
 * An IPv4 address is one client. An IPv6 client normally controls a whole /64
 * (often far more), so IPv6 addresses are grouped by their /64 prefix; counting
 * single IPv6 addresses would let an attacker rotate through 2^64 of them and
 * never be locked out.
 */
class LoginGuard {

	public const TRANSIENT_PREFIX = 'wpss_login_';

	/**
	 * Default IPv6 prefix length that counts as one client.
	 */
	public const IPV6_PREFIX = 64;

	/**
	 * Clock (injectable for tests).
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param Options               $options Settings.
	 * @param (callable():int)|null $clock   Returns the current Unix time.
	 */
	public function __construct( private Options $options, ?callable $clock = null ) {
		$this->clock = $clock ?? static fn(): int => time();
	}

	/**
	 * Record one failed login. Returns the remaining attempts (0 when now locked).
	 *
	 * @param string $ip Client IP.
	 */
	public function record_failure( string $ip ): int {
		$now   = ( $this->clock )();
		$state = $this->state( $ip );
		if ( $state['locked_until'] > $now ) {
			return 0;
		}

		$max    = (int) $this->options->get( 'login.max_attempts' );
		$window = (int) $this->options->get( 'login.lockout_minutes' ) * MINUTE_IN_SECONDS;

		$state['count'] = $state['count'] + 1;
		if ( $state['count'] >= $max ) {
			$state['locked_until'] = $now + $window;
			$state['count']        = 0;
			/**
			 * Fires when a client IP is locked out.
			 *
			 * @param string $ip           Client IP.
			 * @param int    $locked_until Unix time the lockout ends.
			 */
			do_action( 'wpss_login_lockout', $ip, $state['locked_until'] );
		}

		set_transient( $this->key( $ip ), $state, $window );
		return $state['locked_until'] > $now ? 0 : max( 0, $max - $state['count'] );
	}

	/**
	 * Seconds left in a lockout, or 0.
	 *
	 * @param string $ip Client IP.
	 */
	public function lockout_remaining( string $ip ): int {
		return max( 0, $this->state( $ip )['locked_until'] - ( $this->clock )() );
	}

	/**
	 * Forget an IP (after a successful login).
	 *
	 * @param string $ip Client IP.
	 */
	public function clear( string $ip ): void {
		delete_transient( $this->key( $ip ) );
	}

	/**
	 * The requesting client's IP. Only REMOTE_ADDR is trusted; sites behind a
	 * proxy can supply the real IP through the wpss_client_ip filter.
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filters the client IP used for login limiting.
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'wpss_client_ip', $ip );
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/**
	 * The unit lockouts are counted in: the IPv4 address itself, or the IPv6
	 * network (`2001:db8:1:2::/64`). IPv4-mapped IPv6 addresses count as IPv4.
	 * Anything that is not an IP is returned unchanged.
	 *
	 * @param string $ip Client IP.
	 */
	public static function bucket( string $ip ): string {
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $ip;
		}
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $ip;
		}
		$packed = inet_pton( $ip );
		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return $ip;
		}
		if ( str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return (string) inet_ntop( substr( $packed, 12 ) );
		}

		/**
		 * Filters how many leading bits of an IPv6 address identify one client
		 * for login limiting. Clamped to 32–128; default 64.
		 *
		 * @param int $prefix Prefix length in bits.
		 */
		$prefix = (int) apply_filters( 'wpss_login_ipv6_prefix', self::IPV6_PREFIX );
		$prefix = max( 32, min( 128, $prefix ) );

		$mask = str_repeat( "\xff", intdiv( $prefix, 8 ) );
		if ( 0 !== $prefix % 8 ) {
			$mask .= chr( ( 0xff << ( 8 - $prefix % 8 ) ) & 0xff );
		}
		$mask = str_pad( $mask, 16, "\0" );

		return inet_ntop( $packed & $mask ) . '/' . $prefix;
	}

	/**
	 * Stored state for an IP.
	 *
	 * @param string $ip Client IP.
	 * @return array{count: int, locked_until: int}
	 */
	private function state( string $ip ): array {
		$state = get_transient( $this->key( $ip ) );
		return array(
			'count'        => is_array( $state ) && isset( $state['count'] ) ? (int) $state['count'] : 0,
			'locked_until' => is_array( $state ) && isset( $state['locked_until'] ) ? (int) $state['locked_until'] : 0,
		);
	}

	/**
	 * Transient key for an IP.
	 *
	 * @param string $ip Client IP.
	 */
	private function key( string $ip ): string {
		return self::TRANSIENT_PREFIX . substr( hash( 'sha256', wp_salt( 'auth' ) . self::bucket( $ip ) ), 0, 32 );
	}
}
