<?php
/**
 * Report read port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use DateTimeImmutable;
use Yangra\Scheduling\Booking\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the bookings a report counts. Reads only. The report builder sorts the bookings out, so any method may
 * return more than it is asked for without harm.
 */
interface ReportSource {

	/**
	 * Every booking a report on a period needs: those created in it, those cancelled in it, and those starting
	 * in it or before `$ahead`.
	 *
	 * @param int|null          $calendar_id Calendar ID, or null for every calendar.
	 * @param DateTimeImmutable $from        Period start, inclusive.
	 * @param DateTimeImmutable $to          Period end, exclusive.
	 * @param DateTimeImmutable $ahead       End of what "Coming up" covers, exclusive: bookings starting before it
	 *                                       count.
	 * @return list<Booking>
	 */
	public function report_bookings( ?int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $ahead ): array;

	/**
	 * Bookings approved, rejected or rescheduled in a period: `decided_at` or `rescheduled_at` in it. Only the
	 * report details read them.
	 *
	 * @param int|null          $calendar_id Calendar ID, or null for every calendar.
	 * @param DateTimeImmutable $from        Period start, inclusive.
	 * @param DateTimeImmutable $to          Period end, exclusive.
	 * @return list<Booking>
	 */
	public function changed_bookings( ?int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array;

	/**
	 * Bookings awaiting approval that start after an instant. Only the report details read them.
	 *
	 * @param int|null          $calendar_id Calendar ID, or null for every calendar.
	 * @param DateTimeImmutable $after       Instant, exclusive.
	 * @return list<Booking>
	 */
	public function report_pending( ?int $calendar_id, DateTimeImmutable $after ): array;
}
