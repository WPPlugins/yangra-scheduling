<?php
/**
 * Slot generation.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Derives a calendar's slots from its weekly hours and date overrides. A pure function of the calendar, its
 * overrides and the range: it knows nothing of bookings or the current time.
 *
 * An override replaces the weekly hours for its whole date, in the calendar's timezone: no ranges closes the
 * date, and ranges open it with those hours instead, even on a weekday that is normally closed.
 *
 * Within each range, slots start at the range start and step by slot length plus buffer; a slot is offered
 * only if it ends by the range end. Hours are wall-clock times in the calendar's timezone, and slots are
 * returned in UTC.
 */
final class SlotGenerator {

	/**
	 * Generates the slots starting in a range, in order, each with every seat free.
	 *
	 * @param Calendar                                         $calendar  Calendar.
	 * @param DateTimeImmutable                                $from      Range start, inclusive.
	 * @param DateTimeImmutable                                $to        Range end, exclusive.
	 * @param array<string, list<array{0: string, 1: string}>> $overrides Ranges by local date ("Y-m-d"); an empty
	 *                                                                    list closes the date.
	 * @return list<Slot>
	 */
	public function generate( Calendar $calendar, DateTimeImmutable $from, DateTimeImmutable $to, array $overrides = array() ): array {
		$utc     = new DateTimeZone( 'UTC' );
		$length  = $calendar->slot_minutes() * 60;
		$step    = $length + $calendar->buffer_minutes() * 60;
		$from_ts = $from->getTimestamp();
		$to_ts   = $to->getTimestamp();
		$slots   = array();

		if ( $length <= 0 ) {
			return $slots;
		}

		$day  = $from->setTimezone( $calendar->timezone() )->setTime( 0, 0 );
		$last = $to->setTimezone( $calendar->timezone() )->setTime( 0, 0 );

		while ( $day <= $last ) {
			$ranges = $overrides[ $day->format( 'Y-m-d' ) ] ?? $calendar->hours_on( (int) $day->format( 'N' ) );

			foreach ( $ranges as $range ) {
				$range_end = $this->at( $day, $range[1] )->getTimestamp();

				for ( $start = $this->at( $day, $range[0] )->getTimestamp(); $start + $length <= $range_end; $start += $step ) {
					if ( $start >= $from_ts && $start < $to_ts ) {
						$slots[] = new Slot(
							( new DateTimeImmutable( '@' . $start ) )->setTimezone( $utc ),
							( new DateTimeImmutable( '@' . ( $start + $length ) ) )->setTimezone( $utc ),
							$calendar->capacity()
						);
					}
				}
			}

			$day = $day->modify( '+1 day' )->setTime( 0, 0 );
		}

		return $slots;
	}

	/**
	 * A wall-clock time on a day, such as "09:30", or "24:00" for the end of the day. A time the clocks skip
	 * when they spring forward becomes the moment they jump, the first moment at or after it.
	 *
	 * @param DateTimeImmutable $day  Midnight of the day, in the calendar's timezone.
	 * @param string            $time Hours and minutes.
	 * @return DateTimeImmutable
	 */
	private function at( DateTimeImmutable $day, string $time ): DateTimeImmutable {
		list( $hours, $minutes ) = array_map( 'intval', explode( ':', $time ) + array( 0, 0 ) );
		$at                      = $day->setTime( $hours, $minutes );

		// PHP moves a skipped time forward by the length of the gap, past the jump.
		if ( $hours < 24 && $at->format( 'G:i' ) !== sprintf( '%d:%02d', $hours, $minutes ) ) {
			$transitions = $day->getTimezone()->getTransitions( $at->getTimestamp() - 86400, $at->getTimestamp() );

			if ( $transitions ) {
				$at = $at->setTimestamp( end( $transitions )['ts'] );
			}
		}

		return $at;
	}
}
