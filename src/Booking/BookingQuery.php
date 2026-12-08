<?php
/**
 * What the owner is looking for in the bookings list.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Filters, search and one page of the bookings list. Immutable.
 *
 * Dates are local to each booking's calendar: a booking is on a date when its start falls on that date in its
 * calendar's timezone. A query with a timezone of its own reads the dates there instead, for every calendar.
 */
final class BookingQuery {

	const ORDER_ASC  = 'asc';
	const ORDER_DESC = 'desc';

	/**
	 * Status filter matching every booking that holds a seat: Booking::ACTIVE_STATUSES.
	 */
	const STATUS_ACTIVE = 'active';

	/**
	 * Most bookings on one page.
	 */
	const MAX_PER_PAGE = 100;

	/**
	 * Calendar ID, or 0 for every calendar.
	 *
	 * @var int
	 */
	private $calendar_id;

	/**
	 * One of the Booking STATUS_ constants, STATUS_ACTIVE, or empty for any.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * First date, "Y-m-d", or empty for no limit.
	 *
	 * @var string
	 */
	private $from_date;

	/**
	 * Last date, "Y-m-d", inclusive, or empty for no limit.
	 *
	 * @var string
	 */
	private $to_date;

	/**
	 * Text to find in the name or email, or empty.
	 *
	 * @var string
	 */
	private $search;

	/**
	 * Page number, from 1.
	 *
	 * @var int
	 */
	private $page;

	/**
	 * Bookings per page.
	 *
	 * @var int
	 */
	private $per_page;

	/**
	 * ORDER_ASC (soonest first) or ORDER_DESC, by start.
	 *
	 * @var string
	 */
	private $order;

	/**
	 * Timezone the dates are in, or null for each booking's calendar's.
	 *
	 * @var DateTimeZone|null
	 */
	private $timezone;

	/**
	 * Constructor. Out-of-range pages and sizes are brought into range.
	 *
	 * @param int               $calendar_id Calendar ID, or 0 for every calendar.
	 * @param string            $status      Status, STATUS_ACTIVE, or empty for any.
	 * @param string            $from_date   First local date, "Y-m-d", or empty.
	 * @param string            $to_date     Last local date, "Y-m-d", inclusive, or empty.
	 * @param string            $search      Text to find in the name or email, or empty.
	 * @param int               $page        Page number, from 1.
	 * @param int               $per_page    Bookings per page, 1 to MAX_PER_PAGE.
	 * @param string            $order       ORDER_ASC or ORDER_DESC, by start.
	 * @param DateTimeZone|null $timezone Timezone the dates are in, or null for each booking's calendar's.
	 */
	public function __construct(
		int $calendar_id = 0,
		string $status = '',
		string $from_date = '',
		string $to_date = '',
		string $search = '',
		int $page = 1,
		int $per_page = 20,
		string $order = self::ORDER_ASC,
		?DateTimeZone $timezone = null
	) {
		$this->calendar_id = max( 0, $calendar_id );
		$this->status      = $status;
		$this->from_date   = $from_date;
		$this->to_date     = $to_date;
		$this->search      = trim( $search );
		$this->page        = max( 1, $page );
		$this->per_page    = min( self::MAX_PER_PAGE, max( 1, $per_page ) );
		$this->order       = self::ORDER_DESC === $order ? self::ORDER_DESC : self::ORDER_ASC;
		$this->timezone    = $timezone;
	}

	/**
	 * Calendar ID, or 0 for every calendar.
	 *
	 * @return int
	 */
	public function calendar_id(): int {
		return $this->calendar_id;
	}

	/**
	 * Status, STATUS_ACTIVE, or empty for any.
	 *
	 * @return string
	 */
	public function status(): string {
		return $this->status;
	}

	/**
	 * First local date, "Y-m-d", or empty.
	 *
	 * @return string
	 */
	public function from_date(): string {
		return $this->from_date;
	}

	/**
	 * Last local date, "Y-m-d", inclusive, or empty.
	 *
	 * @return string
	 */
	public function to_date(): string {
		return $this->to_date;
	}

	/**
	 * Text to find in the name or email, or empty.
	 *
	 * @return string
	 */
	public function search(): string {
		return $this->search;
	}

	/**
	 * Page number, from 1.
	 *
	 * @return int
	 */
	public function page(): int {
		return $this->page;
	}

	/**
	 * Bookings per page.
	 *
	 * @return int
	 */
	public function per_page(): int {
		return $this->per_page;
	}

	/**
	 * ORDER_ASC or ORDER_DESC, by start.
	 *
	 * @return string
	 */
	public function order(): string {
		return $this->order;
	}

	/**
	 * Timezone the dates are in, or null for each booking's calendar's.
	 *
	 * @return DateTimeZone|null
	 */
	public function timezone(): ?DateTimeZone {
		return $this->timezone;
	}
}
