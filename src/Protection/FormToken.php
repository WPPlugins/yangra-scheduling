<?php
/**
 * Signed form timestamps.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Protection;

defined( 'ABSPATH' ) || exit;

/**
 * A token holding when the widget loaded, signed so it can't be made up. The widget gets one with the calendar's
 * public config and sends it back with the booking; a booking sent too soon after, with no token, or with a
 * forged one is a bot's. Pure: the key and the time are passed in.
 */
final class FormToken {

	/**
	 * Fewest seconds between loading the widget and booking. Picking a day, a time and filling in the form takes
	 * a person longer.
	 */
	const MIN_SECONDS = 3;

	/**
	 * Most seconds a token stays good: about as long as the page's nonce.
	 */
	const MAX_SECONDS = 43200;

	const OK       = 'ok';
	const TOO_FAST = 'too_fast';
	const EXPIRED  = 'expired';
	const INVALID  = 'invalid';

	/**
	 * Signing key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Constructor.
	 *
	 * @param string $key Signing key, secret to the site.
	 */
	public function __construct( string $key ) {
		$this->key = $key;
	}

	/**
	 * A token for now.
	 *
	 * @param int $now Unix time.
	 * @return string Such as `1793667600.3f9c…`.
	 */
	public function issue( int $now ): string {
		return $now . '.' . $this->signature( $now );
	}

	/**
	 * Checks a token sent with a booking.
	 *
	 * @param mixed $token Token as sent.
	 * @param int   $now   Unix time.
	 * @return string OK; TOO_FAST under MIN_SECONDS old; EXPIRED past MAX_SECONDS; INVALID when missing, malformed,
	 *                forged or from the future.
	 */
	public function check( $token, int $now ): string {
		if ( ! is_string( $token ) || 1 !== preg_match( '/^(\d{1,12})\.([0-9a-f]{64})$/', $token, $parts ) ) {
			return self::INVALID;
		}

		$issued = (int) $parts[1];
		if ( ! hash_equals( $this->signature( $issued ), $parts[2] ) || $issued > $now ) {
			return self::INVALID;
		}

		$age = $now - $issued;
		if ( $age < self::MIN_SECONDS ) {
			return self::TOO_FAST;
		}

		return $age > self::MAX_SECONDS ? self::EXPIRED : self::OK;
	}

	/**
	 * The signature of a time.
	 *
	 * @param int $time Unix time.
	 * @return string Hex.
	 */
	private function signature( int $time ): string {
		return hash_hmac( 'sha256', 'yangra-scheduling-form|' . $time, $this->key );
	}
}
