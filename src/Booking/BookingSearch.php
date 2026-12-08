<?php
/**
 * Bookings list port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Finds bookings for the owner's bookings list. Reads only, so it sits beside BookingService rather than in it.
 */
interface BookingSearch {

	/**
	 * One page of the bookings that match a query, by start, then ID, with their answers to custom fields.
	 *
	 * @param BookingQuery $query Filters, search and page.
	 * @return array{0: list<Booking>, 1: int} The page, and how many bookings match in all.
	 */
	public function search_bookings( BookingQuery $query ): array;
}
