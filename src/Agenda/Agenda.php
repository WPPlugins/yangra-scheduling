<?php
/**
 * One calendar's agenda for one day.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Agenda;

use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * What the owner has to deal with on one local day: bookings awaiting approval and the day's appointments. Immutable.
 */
final class Agenda {

	/**
	 * Calendar.
	 *
	 * @var Calendar
	 */
	private $calendar;

	/**
	 * The day, "Y-m-d", in the calendar's timezone.
	 *
	 * @var string
	 */
	private $date;

	/**
	 * Bookings awaiting approval, by start: the first AgendaBuilder::AWAITING_CAP.
	 *
	 * @var list<Booking>
	 */
	private $awaiting;

	/**
	 * How many bookings await approval in all, listed or not.
	 *
	 * @var int
	 */
	private $awaiting_total;

	/**
	 * The day's appointments, by start.
	 *
	 * @var list<Booking>
	 */
	private $today;

	/**
	 * Constructor.
	 *
	 * @param Calendar  $calendar Calendar.
	 * @param string    $date     The day, "Y-m-d", in the calendar's timezone.
	 * @param Booking[] $awaiting       Bookings awaiting approval, by start: those listed.
	 * @param Booking[] $today          The day's appointments, by start.
	 * @param int|null  $awaiting_total How many await approval in all; null when every one is listed.
	 * @phpstan-param list<Booking> $awaiting
	 * @phpstan-param list<Booking> $today
	 */
	public function __construct( Calendar $calendar, string $date, array $awaiting, array $today, ?int $awaiting_total = null ) {
		$this->calendar       = $calendar;
		$this->date           = $date;
		$this->awaiting       = $awaiting;
		$this->today          = $today;
		$this->awaiting_total = max( count( $awaiting ), (int) $awaiting_total );
	}

	/**
	 * Calendar.
	 *
	 * @return Calendar
	 */
	public function calendar(): Calendar {
		return $this->calendar;
	}

	/**
	 * The day, "Y-m-d", in the calendar's timezone.
	 *
	 * @return string
	 */
	public function date(): string {
		return $this->date;
	}

	/**
	 * Bookings awaiting approval, by start: the first AgendaBuilder::AWAITING_CAP.
	 *
	 * @return list<Booking>
	 */
	public function awaiting(): array {
		return $this->awaiting;
	}

	/**
	 * How many bookings await approval in all, including those past the cap.
	 *
	 * @return int
	 */
	public function awaiting_total(): int {
		return $this->awaiting_total;
	}

	/**
	 * How many bookings await approval beyond those listed.
	 *
	 * @return int
	 */
	public function awaiting_more(): int {
		return $this->awaiting_total - count( $this->awaiting );
	}

	/**
	 * The day's appointments, by start: neither cancelled nor rejected.
	 *
	 * @return list<Booking>
	 */
	public function today(): array {
		return $this->today;
	}

	/**
	 * Whether there is nothing to send.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return array() === $this->awaiting && array() === $this->today;
	}
}
