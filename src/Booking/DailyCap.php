<?php
/**
 * One day's booking cap.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * The most active bookings one calendar day may hold, and when that day starts and ends. The day is a date in
 * the calendar's timezone, so it can last 23 or 25 hours across a DST change. Immutable.
 */
final class DailyCap {

	/**
	 * Most active bookings the day may hold.
	 *
	 * @var int
	 */
	private $limit;

	/**
	 * Start of the day, UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private $from;

	/**
	 * Start of the next day, UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private $to;

	/**
	 * Constructor.
	 *
	 * @param int               $limit Most active bookings the day may hold.
	 * @param DateTimeImmutable $from  Start of the day, inclusive.
	 * @param DateTimeImmutable $to    Start of the next day, exclusive.
	 */
	public function __construct( int $limit, DateTimeImmutable $from, DateTimeImmutable $to ) {
		$utc         = new DateTimeZone( 'UTC' );
		$this->limit = $limit;
		$this->from  = $from->setTimezone( $utc );
		$this->to    = $to->setTimezone( $utc );
	}

	/**
	 * The cap on the calendar day, in the calendar's timezone, that a moment falls on.
	 *
	 * @param Calendar          $calendar Calendar, with a daily cap.
	 * @param DateTimeImmutable $moment   Any moment of the day, such as a slot's start.
	 * @return DailyCap
	 */
	public static function on( Calendar $calendar, DateTimeImmutable $moment ): DailyCap {
		list( $from, $to ) = self::day_of( $calendar->timezone(), $moment );

		return new self( $calendar->daily_cap(), $from, $to );
	}

	/**
	 * When the date a moment falls on, in a timezone, starts and ends.
	 *
	 * @param DateTimeZone      $timezone Timezone.
	 * @param DateTimeImmutable $moment   Moment.
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable} Start of that date, and of the next one.
	 */
	public static function day_of( DateTimeZone $timezone, DateTimeImmutable $moment ): array {
		$from = $moment->setTimezone( $timezone )->setTime( 0, 0 );

		return array( $from, $from->modify( '+1 day' )->setTime( 0, 0 ) );
	}

	/**
	 * Most active bookings the day may hold.
	 *
	 * @return int
	 */
	public function limit(): int {
		return $this->limit;
	}

	/**
	 * Start of the day, UTC, inclusive.
	 *
	 * @return DateTimeImmutable
	 */
	public function from(): DateTimeImmutable {
		return $this->from;
	}

	/**
	 * Start of the next day, UTC, exclusive.
	 *
	 * @return DateTimeImmutable
	 */
	public function to(): DateTimeImmutable {
		return $this->to;
	}
}
