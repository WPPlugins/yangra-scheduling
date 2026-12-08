<?php
/**
 * Calendar storage port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Where the calendar service keeps calendars.
 */
interface CalendarStore {

	/**
	 * Every calendar.
	 *
	 * @return list<Calendar> In ID order.
	 */
	public function all_calendars(): array;

	/**
	 * Finds a calendar.
	 *
	 * @param int $id Calendar ID.
	 * @return Calendar|null Null when there is no such calendar.
	 */
	public function find_calendar( int $id ): ?Calendar;

	/**
	 * Stores a new calendar.
	 *
	 * @param Calendar $calendar Unsaved calendar (ID 0).
	 * @return Calendar The stored calendar with its ID.
	 */
	public function insert_calendar( Calendar $calendar ): Calendar;

	/**
	 * Replaces a stored calendar's settings.
	 *
	 * @param Calendar $calendar Calendar with its ID.
	 * @return void
	 */
	public function update_calendar( Calendar $calendar ): void;

	/**
	 * Every date override of a calendar.
	 *
	 * @param int $calendar_id Calendar ID.
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by local date ("Y-m-d"), in date order; an
	 *                                                          empty list closes the date.
	 */
	public function all_overrides( int $calendar_id ): array;

	/**
	 * A calendar's date overrides on the dates from `$first` to `$last`, inclusive.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $first       First local date, "Y-m-d".
	 * @param string $last        Last local date, "Y-m-d".
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by date; an empty list closes the date.
	 */
	public function overrides_between( int $calendar_id, string $first, string $last ): array;

	/**
	 * Adds or replaces the override for one date.
	 *
	 * @param int                               $calendar_id Calendar ID.
	 * @param string                            $date        Local date, "Y-m-d".
	 * @param list<array{0: string, 1: string}> $ranges      Ranges in order; empty closes the date.
	 * @return void
	 */
	public function save_override( int $calendar_id, string $date, array $ranges ): void;

	/**
	 * Removes the override for one date, if there is one.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Local date, "Y-m-d".
	 * @return void
	 */
	public function delete_override( int $calendar_id, string $date ): void;

	/**
	 * Bookings holding a seat on a calendar whose slot starts in a range.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $from        Range start, inclusive.
	 * @param DateTimeImmutable $to          Range end, exclusive.
	 * @return list<Booking> In start order.
	 */
	public function active_bookings( int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array;
}
