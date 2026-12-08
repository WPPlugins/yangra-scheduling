<?php
/**
 * Today's remaining bookings, for the dashboard widget.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Agenda;

use DateTimeImmutable;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the bookings still to come today across every calendar, each calendar's "today" being its own local day
 * as in the daily agenda, and, when none are left, the next booking after today. Active bookings only: cancelled
 * and rejected ones are left out. Pure apart from the read port.
 */
final class TodayList {

	/**
	 * Most bookings listed; the rest are counted.
	 */
	const LIMIT = 5;

	/**
	 * How far ahead to look for the next booking, in days, nearest first: a busy calendar is answered by the first
	 * small range, and an idle one costs at most one query per range.
	 */
	const NEXT_RANGES = array( 7, 60, 731 );

	/**
	 * Read port.
	 *
	 * @var AgendaSource
	 */
	private $source;

	/**
	 * Constructor.
	 *
	 * @param AgendaSource $source Read port.
	 */
	public function __construct( AgendaSource $source ) {
		$this->source = $source;
	}

	/**
	 * Today's remaining bookings.
	 *
	 * @param Calendar[]        $calendars Every calendar.
	 * @param DateTimeImmutable $now       Now.
	 * @return array{shown: list<array{booking: Booking, calendar: Calendar}>, more: int, next: array{booking: Booking, calendar: Calendar}|null}
	 *         `shown`: at most LIMIT, by start; `more`: how many more today; `next`: the first booking after
	 *         today, only when none are left today.
	 */
	public function build( array $calendars, DateTimeImmutable $now ): array {
		$builder = new AgendaBuilder( $this->source );
		$left    = array();

		foreach ( $calendars as $calendar ) {
			$date = $now->setTimezone( $calendar->timezone() )->format( 'Y-m-d' );

			foreach ( $builder->build( $calendar, $date )->today() as $booking ) {
				if ( $booking->start() >= $now ) {
					$left[] = self::entry( $booking, $calendar );
				}
			}
		}

		$left = self::by_start( $left );

		return array(
			'shown' => array_slice( $left, 0, self::LIMIT ),
			'more'  => max( 0, count( $left ) - self::LIMIT ),
			'next'  => array() === $left ? $this->next( $calendars, $now ) : null,
		);
	}

	/**
	 * The first active booking starting at or after now, across every calendar, looking ever further ahead.
	 *
	 * @param Calendar[]        $calendars Every calendar.
	 * @param DateTimeImmutable $now       Now.
	 * @return array{booking: Booking, calendar: Calendar}|null
	 */
	private function next( array $calendars, DateTimeImmutable $now ): ?array {
		$from = $now;

		foreach ( self::NEXT_RANGES as $days ) {
			$to    = $now->modify( '+' . $days . ' days' );
			$found = array();

			foreach ( $calendars as $calendar ) {
				foreach ( $this->source->agenda_bookings( $calendar->id(), $from, $to ) as $booking ) {
					if ( $booking->calendar_id() === $calendar->id()
						&& $booking->start() >= $from && $booking->start() < $to
						&& in_array( $booking->status(), Booking::ACTIVE_STATUSES, true ) ) {
						$found[] = self::entry( $booking, $calendar );
					}
				}
			}

			if ( array() !== $found ) {
				return self::by_start( $found )[0];
			}

			$from = $to;
		}

		return null;
	}

	/**
	 * A booking with its calendar.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return array{booking: Booking, calendar: Calendar}
	 */
	private static function entry( Booking $booking, Calendar $calendar ): array {
		return array(
			'booking'  => $booking,
			'calendar' => $calendar,
		);
	}

	/**
	 * Entries by start, then booking ID.
	 *
	 * @param list<array{booking: Booking, calendar: Calendar}> $entries Entries.
	 * @return list<array{booking: Booking, calendar: Calendar}>
	 */
	private static function by_start( array $entries ): array {
		usort(
			$entries,
			static function ( array $a, array $b ): int {
				return array( $a['booking']->start()->getTimestamp(), $a['booking']->id() )
					<=> array( $b['booking']->start()->getTimestamp(), $b['booking']->id() );
			}
		);

		return $entries;
	}
}
