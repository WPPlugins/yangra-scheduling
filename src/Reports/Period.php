<?php
/**
 * A report period.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * A run of whole local dates in a timezone, from midnight on its first date to midnight after its last. Immutable.
 *
 * Four kinds:
 *
 * - Day: one date.
 * - Week: seven dates starting on the WordPress "Week starts on" day.
 * - Month: a calendar month.
 * - Custom: any first and last date.
 *
 * Boundaries are local midnights, so a period that crosses a DST change is an hour short or long. Date arithmetic
 * is done on UTC dates, where no DST change happens.
 */
final class Period {

	const DAY    = 'day';
	const WEEK   = 'week';
	const MONTH  = 'month';
	const CUSTOM = 'custom';

	/**
	 * Every kind.
	 */
	const KINDS = array( self::DAY, self::WEEK, self::MONTH, self::CUSTOM );

	/**
	 * How many days "Coming up" covers after a month.
	 */
	const MONTH_AHEAD_DAYS = 30;

	/**
	 * The kind.
	 *
	 * @var string
	 */
	private $kind;

	/**
	 * First local date, "Y-m-d".
	 *
	 * @var string
	 */
	private $first_date;

	/**
	 * Last local date, "Y-m-d", inclusive.
	 *
	 * @var string
	 */
	private $last_date;

	/**
	 * Timezone the dates are in.
	 *
	 * @var DateTimeZone
	 */
	private $timezone;

	/**
	 * Constructor. Use the named constructors, which line the dates up with the kind.
	 *
	 * @param string       $kind       The kind.
	 * @param string       $first_date First local date, "Y-m-d".
	 * @param string       $last_date  Last local date, "Y-m-d", inclusive.
	 * @param DateTimeZone $timezone   Timezone.
	 */
	private function __construct( string $kind, string $first_date, string $last_date, DateTimeZone $timezone ) {
		$this->kind       = $kind;
		$this->first_date = $first_date;
		$this->last_date  = $last_date;
		$this->timezone   = $timezone;
	}

	/**
	 * The day, week or month holding a local date.
	 *
	 * @param string       $kind          self::DAY, self::WEEK or self::MONTH.
	 * @param string       $date          Local date, "Y-m-d".
	 * @param DateTimeZone $timezone      Timezone.
	 * @param int          $start_of_week First weekday, 0 (Sunday) to 6, as WordPress's `start_of_week` option.
	 * @return Period|null Null when the date is not a real "Y-m-d" date, or the kind is not one of the three.
	 */
	public static function of( string $kind, string $date, DateTimeZone $timezone, int $start_of_week ): ?Period {
		switch ( $kind ) {
			case self::DAY:
				return self::day_of( $date, $timezone );
			case self::WEEK:
				return self::week_of( $date, $timezone, $start_of_week );
			case self::MONTH:
				return self::month_of( $date, $timezone );
			default:
				return null;
		}
	}

	/**
	 * One local date.
	 *
	 * @param string       $date     Local date, "Y-m-d".
	 * @param DateTimeZone $timezone Timezone.
	 * @return Period|null Null when the date is not a real "Y-m-d" date.
	 */
	public static function day_of( string $date, DateTimeZone $timezone ): ?Period {
		return null === self::date( $date ) ? null : new self( self::DAY, $date, $date, $timezone );
	}

	/**
	 * The week holding a local date.
	 *
	 * @param string       $date          Local date, "Y-m-d".
	 * @param DateTimeZone $timezone      Timezone.
	 * @param int          $start_of_week First weekday, 0 (Sunday) to 6, as WordPress's `start_of_week` option.
	 * @return Period|null Null when the date is not a real "Y-m-d" date.
	 */
	public static function week_of( string $date, DateTimeZone $timezone, int $start_of_week ): ?Period {
		$day = self::date( $date );
		if ( null === $day ) {
			return null;
		}

		$back  = ( (int) $day->format( 'w' ) - ( ( $start_of_week % 7 + 7 ) % 7 ) + 7 ) % 7;
		$first = $day->modify( "-{$back} days" );

		return new self( self::WEEK, $first->format( 'Y-m-d' ), $first->modify( '+6 days' )->format( 'Y-m-d' ), $timezone );
	}

	/**
	 * The calendar month holding a local date.
	 *
	 * @param string       $date     Local date, "Y-m-d".
	 * @param DateTimeZone $timezone Timezone.
	 * @return Period|null Null when the date is not a real "Y-m-d" date.
	 */
	public static function month_of( string $date, DateTimeZone $timezone ): ?Period {
		$day = self::date( $date );
		if ( null === $day ) {
			return null;
		}

		return new self( self::MONTH, $day->format( 'Y-m-01' ), $day->format( 'Y-m-t' ), $timezone );
	}

	/**
	 * Any run of dates.
	 *
	 * @param string       $first_date First local date, "Y-m-d".
	 * @param string       $last_date  Last local date, "Y-m-d", inclusive.
	 * @param DateTimeZone $timezone   Timezone.
	 * @return Period|null Null when either is not a real "Y-m-d" date, or the last is before the first.
	 */
	public static function custom( string $first_date, string $last_date, DateTimeZone $timezone ): ?Period {
		if ( null === self::date( $first_date ) || null === self::date( $last_date ) || $last_date < $first_date ) {
			return null;
		}

		return new self( self::CUSTOM, $first_date, $last_date, $timezone );
	}

	/**
	 * The day, week or month holding an instant, by its local date.
	 *
	 * @param string            $kind          self::DAY, self::WEEK or self::MONTH.
	 * @param DateTimeImmutable $instant       Instant.
	 * @param DateTimeZone      $timezone      Timezone.
	 * @param int               $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return Period A week for any other kind.
	 */
	public static function containing( string $kind, DateTimeImmutable $instant, DateTimeZone $timezone, int $start_of_week ): Period {
		$date = $instant->setTimezone( $timezone )->format( 'Y-m-d' );

		return self::of( $kind, $date, $timezone, $start_of_week )
			?? self::week_of( $date, $timezone, $start_of_week )
			?? new self( self::WEEK, '1970-01-01', '1970-01-07', $timezone );
	}

	/**
	 * The week holding an instant, by its local date.
	 *
	 * @param DateTimeImmutable $instant       Instant.
	 * @param DateTimeZone      $timezone      Timezone.
	 * @param int               $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return Period
	 */
	public static function week_containing( DateTimeImmutable $instant, DateTimeZone $timezone, int $start_of_week ): Period {
		return self::containing( self::WEEK, $instant, $timezone, $start_of_week );
	}

	/**
	 * The latest day, week or month that has ended by an instant: the one before the one holding it.
	 *
	 * @param string            $kind          self::DAY, self::WEEK or self::MONTH.
	 * @param DateTimeImmutable $now           Now.
	 * @param DateTimeZone      $timezone      Timezone.
	 * @param int               $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return Period
	 */
	public static function last_complete( string $kind, DateTimeImmutable $now, DateTimeZone $timezone, int $start_of_week ): Period {
		return self::containing( $kind, $now, $timezone, $start_of_week )->previous();
	}

	/**
	 * The latest week that has ended by an instant: the one before the week holding it.
	 *
	 * @param DateTimeImmutable $now           Now.
	 * @param DateTimeZone      $timezone      Timezone.
	 * @param int               $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return Period
	 */
	public static function last_complete_week( DateTimeImmutable $now, DateTimeZone $timezone, int $start_of_week ): Period {
		return self::last_complete( self::WEEK, $now, $timezone, $start_of_week );
	}

	/**
	 * The kind of period.
	 *
	 * @return string One of self::KINDS.
	 */
	public function kind(): string {
		return $this->kind;
	}

	/**
	 * Timezone the dates are in.
	 *
	 * @return DateTimeZone
	 */
	public function timezone(): DateTimeZone {
		return $this->timezone;
	}

	/**
	 * First local date, "Y-m-d".
	 *
	 * @return string
	 */
	public function first_date(): string {
		return $this->first_date;
	}

	/**
	 * Last local date, "Y-m-d", inclusive.
	 *
	 * @return string
	 */
	public function last_date(): string {
		return $this->last_date;
	}

	/**
	 * How many dates the period has.
	 *
	 * @return int
	 */
	public function days(): int {
		$first = self::date( $this->first_date );
		$last  = self::date( $this->last_date );

		return null === $first || null === $last ? 1 : (int) $first->diff( $last )->days + 1;
	}

	/**
	 * The first instant: midnight at the start of the first date, local.
	 *
	 * @return DateTimeImmutable In the period's timezone.
	 */
	public function start(): DateTimeImmutable {
		return self::midnight( $this->first_date, $this->timezone );
	}

	/**
	 * The instant after the last: midnight at the end of the last date, local. Exclusive.
	 *
	 * @return DateTimeImmutable In the period's timezone.
	 */
	public function end(): DateTimeImmutable {
		return self::midnight( self::shift( $this->last_date, 1 ), $this->timezone );
	}

	/**
	 * Whether an instant falls in the period: from start(), inclusive, to end(), exclusive.
	 *
	 * @param DateTimeImmutable $instant Instant.
	 * @return bool
	 */
	public function contains( DateTimeImmutable $instant ): bool {
		return $instant >= $this->start() && $instant < $this->end();
	}

	/**
	 * The period before, of the same kind: the day, week or month before, or as many dates just before.
	 *
	 * @return Period
	 */
	public function previous(): Period {
		if ( self::MONTH === $this->kind ) {
			return self::month_of( self::shift( $this->first_date, -1 ), $this->timezone ) ?? $this;
		}

		$days = $this->days();

		return new self( $this->kind, self::shift( $this->first_date, -$days ), self::shift( $this->last_date, -$days ), $this->timezone );
	}

	/**
	 * The period after, of the same kind: the day, week or month after, or as many dates just after.
	 *
	 * @return Period
	 */
	public function next(): Period {
		if ( self::MONTH === $this->kind ) {
			return self::month_of( self::shift( $this->last_date, 1 ), $this->timezone ) ?? $this;
		}

		$days = $this->days();

		return new self( $this->kind, self::shift( $this->first_date, $days ), self::shift( $this->last_date, $days ), $this->timezone );
	}

	/**
	 * What a report's "Coming up" covers: the period after, except after a month, which looks MONTH_AHEAD_DAYS
	 * days ahead rather than to the end of the next month.
	 *
	 * @return Period
	 */
	public function ahead(): Period {
		if ( self::MONTH === $this->kind ) {
			$first = self::shift( $this->last_date, 1 );

			return new self( self::CUSTOM, $first, self::shift( $first, self::MONTH_AHEAD_DAYS - 1 ), $this->timezone );
		}

		return $this->next();
	}

	/**
	 * A date moved by whole days, counted on the calendar rather than in hours.
	 *
	 * @param string $date "Y-m-d".
	 * @param int    $days Days, negative for earlier.
	 * @return string "Y-m-d".
	 */
	public static function shift( string $date, int $days ): string {
		$day = self::date( $date );

		return null === $day ? $date : $day->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' );
	}

	/**
	 * A "Y-m-d" date as midnight UTC, checked: date arithmetic there never meets a DST change.
	 *
	 * @param string $date Date.
	 * @return DateTimeImmutable|null Null when it is not a real date.
	 */
	private static function date( string $date ): ?DateTimeImmutable {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );

		return false !== $parsed && $parsed->format( 'Y-m-d' ) === $date ? $parsed : null;
	}

	/**
	 * The first instant of a local date. Where a DST change skips midnight, that is the first time the day has.
	 *
	 * @param string       $date     Date, "Y-m-d".
	 * @param DateTimeZone $timezone Timezone.
	 * @return DateTimeImmutable
	 */
	private static function midnight( string $date, DateTimeZone $timezone ): DateTimeImmutable {
		return new DateTimeImmutable( $date . ' 00:00:00', $timezone );
	}
}
