<?php
/**
 * Calendar files (iCalendar).
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

use DateTimeImmutable;
use DateTimeZone;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * Writes iCalendar (RFC 5545) files, such as one booking that calendar apps can import: a booking's event, and the
 * file around events. Pure.
 */
final class Ics {

	/**
	 * Longest content line, in octets, before it is folded.
	 */
	const LINE_OCTETS = 75;

	/**
	 * One booking as a single-event calendar. Times are UTC, so every app shows them in its own timezone.
	 *
	 * @param Booking                $booking     Booking.
	 * @param Calendar               $calendar   Its calendar; its name is the event's title.
	 * @param string                 $host        The site's host, such as `example.org`, which makes the event's UID unique.
	 * @param string                 $description Event description, plain text; may span lines.
	 * @param DateTimeImmutable|null $changed When the booking last changed, such as a reschedule, or null when it hasn't:
	 *                                        it then stamps the file, and a SEQUENCE that grows with each change
	 *                                        lets calendar apps replace the event they imported before, by its UID.
	 * @return string The file, lines ending in CRLF.
	 */
	public static function booking( Booking $booking, Calendar $calendar, string $host, string $description = '', ?DateTimeImmutable $changed = null ): string {
		return self::file( array(), self::event( $booking, $host, $changed ?? $booking->created_at(), $calendar->name(), $description, $changed ) );
	}

	/**
	 * A booking's event, unfolded. Its UID is the same in every file about the booking, so calendar apps update the
	 * event they have rather than add another.
	 *
	 * @param Booking                $booking     Booking.
	 * @param string                 $host        The site's host, which makes the UID unique.
	 * @param DateTimeImmutable      $stamp       When the event was last changed (DTSTAMP).
	 * @param string                 $title       Event title, plain text.
	 * @param string                 $description Event description, plain text; may span lines; empty for none.
	 * @param DateTimeImmutable|null $changed     When the booking last changed, such as a reschedule, for a SEQUENCE
	 *                                            that grows with each change; null for none.
	 * @param string                 $status      STATUS, such as `CONFIRMED` or `TENTATIVE`; empty for none.
	 * @return string[] Lines.
	 */
	public static function event( Booking $booking, string $host, DateTimeImmutable $stamp, string $title, string $description = '', ?DateTimeImmutable $changed = null, string $status = '' ): array {
		return array_merge(
			array(
				'BEGIN:VEVENT',
				'UID:' . self::uid( $booking, $host ),
				'DTSTAMP:' . self::time( $stamp ),
				'DTSTART:' . self::time( $booking->start() ),
				'DTEND:' . self::time( $booking->end() ),
			),
			'' === $status ? array() : array( 'STATUS:' . $status ),
			array( 'SUMMARY:' . self::text( $title ) ),
			// Seconds since it was made: never smaller than an earlier change's.
			null === $changed ? array() : array( 'SEQUENCE:' . self::sequence( $booking, $changed ) ),
			'' === trim( $description ) ? array() : array( 'DESCRIPTION:' . self::text( $description ) ),
			array( 'END:VEVENT' )
		);
	}

	/**
	 * A whole file: the calendar's properties, then its events, folded and joined by CRLF.
	 *
	 * @param string[] $properties Calendar properties after the standard ones, unfolded.
	 * @param string[] $events     Event lines, unfolded.
	 * @return string The file, lines ending in CRLF.
	 */
	public static function file( array $properties, array $events ): string {
		$lines = array_merge(
			array(
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//Yangra Scheduling//EN',
				'CALSCALE:GREGORIAN',
				'METHOD:PUBLISH',
			),
			$properties,
			$events,
			array( 'END:VCALENDAR' )
		);

		return implode( "\r\n", array_map( array( self::class, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * A booking's event UID, the same in every file about it.
	 *
	 * @param Booking $booking Booking.
	 * @param string  $host    The site's host.
	 * @return string
	 */
	private static function uid( Booking $booking, string $host ): string {
		return 'booking-' . $booking->id() . '@' . self::text( $host );
	}

	/**
	 * A changed booking's SEQUENCE: seconds from when it was made to the change, so it grows with each change.
	 *
	 * @param Booking           $booking Booking.
	 * @param DateTimeImmutable $changed When it last changed.
	 * @return int
	 */
	private static function sequence( Booking $booking, DateTimeImmutable $changed ): int {
		return max( 0, $changed->getTimestamp() - $booking->created_at()->getTimestamp() );
	}

	/**
	 * A time in UTC, such as `20261102T031500Z`.
	 *
	 * @param DateTimeImmutable $time Time.
	 * @return string
	 */
	private static function time( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/**
	 * Escapes a TEXT value: backslashes, semicolons, commas and line breaks.
	 *
	 * @param string $value Plain text.
	 * @return string
	 */
	public static function text( string $value ): string {
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );

		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\\;', '\\,', '\\n' ), $value );
	}

	/**
	 * Folds a line longer than LINE_OCTETS: each continuation starts with a space. Never splits a UTF-8 character.
	 *
	 * @param string $line Unfolded line.
	 * @return string Lines joined by CRLF.
	 */
	private static function fold( string $line ): string {
		$parts = array();
		$limit = self::LINE_OCTETS;

		$length = strlen( $line );

		while ( $length > $limit ) {
			$cut = $limit;
			// Step back off UTF-8 continuation bytes (10xxxxxx), so the cut falls between characters.
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				--$cut;
			}

			$parts[] = substr( $line, 0, $cut );
			$line    = substr( $line, $cut );
			$length -= $cut;
			// Continuations carry a leading space, which counts towards their length.
			$limit = self::LINE_OCTETS - 1;
		}
		$parts[] = $line;

		return implode( "\r\n ", $parts );
	}
}
