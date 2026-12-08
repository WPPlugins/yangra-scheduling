<?php
/**
 * A bookable time.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * One generated slot and the seats it has left. Times are UTC. Immutable.
 */
final class Slot {

	/**
	 * Start, UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private $start;

	/**
	 * End, UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private $end;

	/**
	 * Seats not yet booked.
	 *
	 * @var int
	 */
	private $seats_left;

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $start      Start, UTC.
	 * @param DateTimeImmutable $end        End, UTC.
	 * @param int               $seats_left Seats not yet booked.
	 */
	public function __construct( DateTimeImmutable $start, DateTimeImmutable $end, int $seats_left ) {
		$this->start      = $start;
		$this->end        = $end;
		$this->seats_left = $seats_left;
	}

	/**
	 * Returns a copy with a different number of seats left.
	 *
	 * @param int $seats_left Seats not yet booked.
	 * @return Slot
	 */
	public function with_seats_left( int $seats_left ): Slot {
		return new self( $this->start, $this->end, $seats_left );
	}

	/**
	 * Start, UTC.
	 *
	 * @return DateTimeImmutable
	 */
	public function start(): DateTimeImmutable {
		return $this->start;
	}

	/**
	 * End, UTC.
	 *
	 * @return DateTimeImmutable
	 */
	public function end(): DateTimeImmutable {
		return $this->end;
	}

	/**
	 * Seats not yet booked.
	 *
	 * @return int
	 */
	public function seats_left(): int {
		return $this->seats_left;
	}
}
