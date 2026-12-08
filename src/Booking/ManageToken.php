<?php
/**
 * Manage tokens.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * The secret in a booking's manage link. It is random, shown to the visitor once (on the success screen and in
 * the confirmation email), and stored only as its hash, so the bookings table alone can't open any booking.
 */
final class ManageToken {

	/**
	 * A token: 43 URL-safe base64 characters, 256 random bits.
	 */
	const PATTERN = '/^[A-Za-z0-9_-]{43}$/';

	/**
	 * A new random token.
	 *
	 * @return string
	 */
	public static function generate(): string {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes random bytes for a URL.
	}

	/**
	 * The hash stored for a token and looked up by: SHA-256, as 64 hex characters. The token is random and long,
	 * so a fast unsalted hash is enough.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Whether a string has a token's shape, so lookups skip anything that can't be one.
	 *
	 * @param string $token Candidate.
	 * @return bool
	 */
	public static function is_well_formed( string $token ): bool {
		return 1 === preg_match( self::PATTERN, $token );
	}
}
