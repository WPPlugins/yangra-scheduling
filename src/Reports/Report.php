<?php
/**
 * A report.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use Yangra\Scheduling\Booking\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * What happened on a calendar in a period, and what's coming up in the next. Immutable; built by ReportBuilder.
 */
final class Report {

	/**
	 * Calendar ID, or null for every calendar.
	 *
	 * @var int|null
	 */
	private $calendar_id;

	/**
	 * The period reported on.
	 *
	 * @var Period
	 */
	private $period;

	/**
	 * Bookings created in the period, whatever became of them.
	 *
	 * @var int
	 */
	private $new_bookings;

	/**
	 * Bookings cancelled in the period, whenever they were made.
	 *
	 * @var int
	 */
	private $cancellations;

	/**
	 * Appointments starting in the period that were neither cancelled nor rejected.
	 *
	 * @var int
	 */
	private $held;

	/**
	 * The first appointments in the next period, by start.
	 *
	 * @var list<Booking>
	 */
	private $coming_up;

	/**
	 * How many appointments the next period has in all.
	 *
	 * @var int
	 */
	private $coming_up_total;

	/**
	 * The details: changes, approvals, who cancelled, busiest times.
	 *
	 * @var ReportDetails
	 */
	private $details;

	/**
	 * Constructor.
	 *
	 * @param int|null      $calendar_id     Calendar ID, or null for every calendar.
	 * @param Period        $period          The period reported on.
	 * @param int           $new_bookings    Bookings created in the period.
	 * @param int           $cancellations   Bookings cancelled in the period.
	 * @param int           $held            Appointments held in the period.
	 * @param Booking[]     $coming_up       The first appointments in the next period, by start.
	 * @param int           $coming_up_total How many appointments the next period has in all.
	 * @param ReportDetails $details         Changes, approvals, who cancelled, busiest times.
	 * @phpstan-param list<Booking> $coming_up
	 */
	public function __construct( ?int $calendar_id, Period $period, int $new_bookings, int $cancellations, int $held, array $coming_up, int $coming_up_total, ReportDetails $details ) {
		$this->calendar_id     = $calendar_id;
		$this->period          = $period;
		$this->new_bookings    = $new_bookings;
		$this->cancellations   = $cancellations;
		$this->held            = $held;
		$this->coming_up       = $coming_up;
		$this->coming_up_total = $coming_up_total;
		$this->details         = $details;
	}

	/**
	 * Calendar ID, or null for every calendar.
	 *
	 * @return int|null
	 */
	public function calendar_id(): ?int {
		return $this->calendar_id;
	}

	/**
	 * The period reported on.
	 *
	 * @return Period
	 */
	public function period(): Period {
		return $this->period;
	}

	/**
	 * The period "Coming up" lists: the one after, or the next 30 days after a month (see Period::ahead()).
	 *
	 * @return Period
	 */
	public function coming_up_period(): Period {
		return $this->period->ahead();
	}

	/**
	 * Bookings created in the period, whatever became of them.
	 *
	 * @return int
	 */
	public function new_bookings(): int {
		return $this->new_bookings;
	}

	/**
	 * Bookings cancelled in the period, whenever they were made.
	 *
	 * @return int
	 */
	public function cancellations(): int {
		return $this->cancellations;
	}

	/**
	 * Cancellations ÷ new bookings. Above 1 when more older bookings were cancelled than new ones made.
	 *
	 * @return float|null Null with no new bookings.
	 */
	public function cancel_rate(): ?float {
		return 0 === $this->new_bookings ? null : $this->cancellations / $this->new_bookings;
	}

	/**
	 * Appointments starting in the period that were neither cancelled nor rejected.
	 *
	 * @return int
	 */
	public function held(): int {
		return $this->held;
	}

	/**
	 * The first appointments in the next period, by start, at most ReportBuilder::COMING_UP_LIMIT.
	 *
	 * @return list<Booking>
	 */
	public function coming_up(): array {
		return $this->coming_up;
	}

	/**
	 * How many appointments the next period has in all.
	 *
	 * @return int
	 */
	public function coming_up_total(): int {
		return $this->coming_up_total;
	}

	/**
	 * How many appointments in the next period coming_up() leaves out: the "and N more".
	 *
	 * @return int
	 */
	public function coming_up_more(): int {
		return max( 0, $this->coming_up_total - count( $this->coming_up ) );
	}

	/**
	 * The details: changes, approvals, who cancelled, busiest times.
	 *
	 * @return ReportDetails
	 */
	public function details(): ReportDetails {
		return $this->details;
	}

	/**
	 * Whether there's nothing to report: no activity in the period (no new bookings, cancellations,
	 * appointments held, approvals, rejections or reschedules) and nothing coming up.
	 *
	 * @param bool $with_coming_up Whether Coming up is part of it; a daily report sent beside the daily agenda
	 *                             leaves it out.
	 * @return bool
	 */
	public function is_empty( bool $with_coming_up = true ): bool {
		$activity = $this->new_bookings + $this->cancellations + $this->held
			+ $this->details->approved() + $this->details->rejected() + $this->details->rescheduled();

		return 0 === $activity + ( $with_coming_up ? $this->coming_up_total : 0 );
	}
}
