<?php
/**
 * Booking rate limits.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Protection;

defined( 'ABSPATH' ) || exit;

/**
 * Counts bookings per IP address and per email in transients, and says when either has made too many in the
 * last hour. The hour starts with the first booking counted. Only bookings that were made count; failed attempts
 * are the nonce's and the CAPTCHA's to stop. Keys hold hashes, never the address or email itself.
 */
class RateLimiter {

	/**
	 * Most bookings allowed in a window.
	 */
	const LIMIT = 5;

	/**
	 * Window length in seconds.
	 */
	const WINDOW = 3600;

	/**
	 * What every transient's name starts with.
	 */
	const PREFIX = 'yangra_scheduling_rate_';

	/**
	 * Whether another booking from this IP and email is allowed now.
	 *
	 * @param string $ip    IP address, or empty when unknown (then only the email counts).
	 * @param string $email Email address as submitted.
	 * @param int    $now   Unix time.
	 * @return bool
	 */
	public function allows( string $ip, string $email, int $now ): bool {
		foreach ( self::keys( $ip, $email ) as $key ) {
			if ( self::count( $key, $now ) >= self::LIMIT ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Counts a booking that was made.
	 *
	 * @param string $ip    IP address, or empty when unknown.
	 * @param string $email Email address the booking was made with.
	 * @param int    $now   Unix time.
	 * @return void
	 */
	public function record( string $ip, string $email, int $now ): void {
		foreach ( self::keys( $ip, $email ) as $key ) {
			$window = get_transient( $key );
			$count  = self::count( $key, $now );
			$until  = $count > 0 && is_array( $window ) ? (int) $window['until'] : $now + self::WINDOW;

			set_transient(
				$key,
				array(
					'count' => $count + 1,
					'until' => $until,
				),
				max( 1, $until - $now )
			);
		}
	}

	/**
	 * Bookings counted under a key in its current window.
	 *
	 * @param string $key Transient name.
	 * @param int    $now Unix time.
	 * @return int 0 once the window has passed.
	 */
	private static function count( string $key, int $now ): int {
		$window = get_transient( $key );

		if ( ! is_array( $window ) || ! isset( $window['count'], $window['until'] ) || (int) $window['until'] <= $now ) {
			return 0;
		}

		return (int) $window['count'];
	}

	/**
	 * Transient names for an IP and an email. The email is compared without regard to case.
	 *
	 * @param string $ip    IP address, or empty.
	 * @param string $email Email address.
	 * @return list<string>
	 */
	private static function keys( string $ip, string $email ): array {
		$keys  = array();
		$email = strtolower( trim( $email ) );

		if ( '' !== $ip ) {
			$keys[] = self::PREFIX . 'ip_' . md5( $ip );
		}
		if ( '' !== $email ) {
			$keys[] = self::PREFIX . 'email_' . md5( $email );
		}

		return $keys;
	}
}
