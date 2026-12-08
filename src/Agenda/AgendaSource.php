<?php
/**
 * Agenda read port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Agenda;

use DateTimeImmutable;
use Yangra\Scheduling\Booking\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the bookings an agenda lists. Reads only.
 */
interface AgendaSource {

	/**
	 * A calendar's bookings starting in a range, whatever their status. The agenda builder sorts them out.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $from        Range start, inclusive.
	 * @param DateTimeImmutable $to          Range end, exclusive.
	 * @return list<Booking>
	 */
	public function agenda_bookings( int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array;

	/**
	 * A calendar's pending bookings starting after a moment, on any date.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $after       Only those starting after this.
	 * @return list<Booking>
	 */
	public function pending_bookings( int $calendar_id, DateTimeImmutable $after ): array;
}
