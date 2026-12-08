<?php
/**
 * What the visitor sees after booking.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * The after-booking choice made concrete for one booking: the address to send the visitor to, or the owner's
 * message to show. Pure: no WordPress, no database.
 *
 * The address may hold these placeholders, none of them personal, each URL-encoded:
 *
 * - `{booking_id}`: the booking's ID. Knowing it grants nothing: every booking route needs the admin capability
 *   or the manage token.
 * - `{calendar}`: the calendar's name.
 * - `{date}`: `YYYY-MM-DD` and `{time}`: `HH:MM`, 24-hour, both in the calendar's timezone.
 * - `{status}`: `confirmed`, or `pending` while it awaits approval.
 *
 * Anything else in braces is left as written, as in email templates. The message is filled in by the widget,
 * in the visitor's display timezone, so it is returned as written.
 */
final class AfterBooking {

	/**
	 * Placeholders an after-booking address may use.
	 */
	const URL_PLACEHOLDERS = array( 'booking_id', 'calendar', 'date', 'time', 'status' );

	/**
	 * Where to send the visitor after this booking.
	 *
	 * @param Calendar $calendar The booking's calendar.
	 * @param Booking  $booking  The booking just made.
	 * @return string The address with its placeholders filled in, or empty unless the calendar redirects.
	 */
	public static function redirect_url( Calendar $calendar, Booking $booking ): string {
		if ( Calendar::AFTER_REDIRECT !== $calendar->after_booking() || '' === $calendar->after_booking_url() ) {
			return '';
		}

		$local  = $booking->start()->setTimezone( $calendar->timezone() );
		$values = array(
			'booking_id' => (string) $booking->id(),
			'calendar'   => $calendar->name(),
			'date'       => $local->format( 'Y-m-d' ),
			'time'       => $local->format( 'H:i' ),
			'status'     => $booking->status(),
		);

		$pairs = array();
		foreach ( $values as $name => $value ) {
			$pairs[ '{' . $name . '}' ] = rawurlencode( $value );
		}

		// One pass, so a calendar name holding "{date}" isn't filled in again.
		return strtr( $calendar->after_booking_url(), $pairs );
	}

	/**
	 * The owner's message to show under the confirmation.
	 *
	 * @param Calendar $calendar The booking's calendar.
	 * @return string As written, placeholders unfilled; empty unless the calendar shows a message.
	 */
	public static function message( Calendar $calendar ): string {
		return Calendar::AFTER_MESSAGE === $calendar->after_booking() ? $calendar->after_booking_text() : '';
	}

	/**
	 * Whether an address may be saved: http or https with a host, no spaces or control characters, and valid once
	 * its placeholders are filled in. Rules out `javascript:`, `data:` and the like.
	 *
	 * @param string $url Address as the owner wrote it.
	 * @return bool
	 */
	public static function is_valid_url( string $url ): bool {
		if ( '' === $url || strlen( $url ) > Calendar::MAX_AFTER_BOOKING_URL || 1 === preg_match( '/[\s\x00-\x1f\x7f]/', $url ) ) {
			return false;
		}

		$pairs = array();
		foreach ( self::URL_PLACEHOLDERS as $name ) {
			$pairs[ '{' . $name . '}' ] = '0';
		}
		// Non-ASCII, such as a page slug in another script, is fine once encoded, as browsers do.
		$sample = (string) preg_replace_callback(
			'/[^\x00-\x7f]+/',
			static function ( array $found ): string {
				return rawurlencode( $found[0] );
			},
			strtr( $url, $pairs )
		);

		$scheme = strtolower( (string) parse_url( $sample, PHP_URL_SCHEME ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure class, no WordPress.
		$host   = (string) parse_url( $sample, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure class, no WordPress.

		return in_array( $scheme, array( 'http', 'https' ), true )
			&& '' !== $host
			&& false !== filter_var( $sample, FILTER_VALIDATE_URL );
	}
}
