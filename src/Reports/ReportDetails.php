<?php
/**
 * A report's details.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use Yangra\Scheduling\Booking\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * What a report adds to its headline counts: the change against the period before, approvals, reschedules, who
 * cancelled and why, the busiest weekdays and start hours, and for every calendar together a row per calendar.
 * Immutable; built by ReportBuilder.
 */
final class ReportDetails {

	/**
	 * The counts compared with the period before.
	 */
	const COUNTS = array( 'new_bookings', 'cancellations', 'held', 'approved', 'rejected', 'rescheduled' );

	/**
	 * How many weekdays and start hours "busiest" lists.
	 */
	const TOP = 3;

	/**
	 * How many of the owner's latest cancel reasons are listed.
	 */
	const REASONS = 5;

	/**
	 * Most characters of a cancel reason shown.
	 */
	const REASON_LENGTH = 100;

	/**
	 * This period's counts, by COUNTS key.
	 *
	 * @var array<string, int>
	 */
	private $counts;

	/**
	 * The period before's counts, by COUNTS key.
	 *
	 * @var array<string, int>
	 */
	private $previous;

	/**
	 * Bookings awaiting approval now, still to start.
	 *
	 * @var int
	 */
	private $pending;

	/**
	 * Cancellations by who made them: `visitor`, `owner` and `unknown` (from before this was recorded).
	 *
	 * @var array{visitor: int, owner: int, unknown: int}
	 */
	private $cancelled_by;

	/**
	 * The owner's latest cancellations with a reason, latest first.
	 *
	 * @var list<Booking>
	 */
	private $reasons;

	/**
	 * The busiest local weekdays among appointments held: [ weekday 0 (Sunday) to 6, appointments ].
	 *
	 * @var list<array{0: int, 1: int}>
	 */
	private $weekdays;

	/**
	 * The busiest local start hours among appointments held: [ hour 0 to 23, appointments ].
	 *
	 * @var list<array{0: int, 1: int}>
	 */
	private $hours;

	/**
	 * For a report on every calendar, a row per calendar; empty otherwise.
	 *
	 * @var list<array{calendar_id: int, new_bookings: int, cancellations: int, held: int, coming_up: int}>
	 */
	private $calendars;

	/**
	 * Constructor.
	 *
	 * @param array<string, int> $counts       This period's counts, by COUNTS key.
	 * @param array<string, int> $previous     The period before's counts, by COUNTS key.
	 * @param int                $pending      Awaiting approval now.
	 * @param array<string, int> $cancelled_by Cancellations by who made them.
	 * @param Booking[]          $reasons      The owner's latest cancellations with a reason, latest first.
	 * @param array[]            $weekdays     Busiest weekdays.
	 * @param array[]            $hours        Busiest start hours.
	 * @param array[]            $calendars    Rows per calendar.
	 * @phpstan-param array{visitor: int, owner: int, unknown: int} $cancelled_by
	 * @phpstan-param list<Booking> $reasons
	 * @phpstan-param list<array{0: int, 1: int}> $weekdays
	 * @phpstan-param list<array{0: int, 1: int}> $hours
	 * @phpstan-param list<array{calendar_id: int, new_bookings: int, cancellations: int, held: int, coming_up: int}> $calendars
	 */
	public function __construct( array $counts, array $previous, int $pending, array $cancelled_by, array $reasons, array $weekdays, array $hours, array $calendars ) {
		$this->counts       = $counts;
		$this->previous     = $previous;
		$this->pending      = $pending;
		$this->cancelled_by = $cancelled_by;
		$this->reasons      = $reasons;
		$this->weekdays     = $weekdays;
		$this->hours        = $hours;
		$this->calendars    = $calendars;
	}

	/**
	 * Bookings approved in the period.
	 *
	 * @return int
	 */
	public function approved(): int {
		return $this->count( 'approved' );
	}

	/**
	 * Bookings rejected in the period.
	 *
	 * @return int
	 */
	public function rejected(): int {
		return $this->count( 'rejected' );
	}

	/**
	 * Bookings moved in the period, each once however often it moved.
	 *
	 * @return int
	 */
	public function rescheduled(): int {
		return $this->count( 'rescheduled' );
	}

	/**
	 * Bookings awaiting approval now, still to start.
	 *
	 * @return int
	 */
	public function pending(): int {
		return $this->pending;
	}

	/**
	 * One of this period's counts.
	 *
	 * @param string $key One of COUNTS.
	 * @return int
	 */
	public function count( string $key ): int {
		return $this->counts[ $key ] ?? 0;
	}

	/**
	 * One of the period before's counts.
	 *
	 * @param string $key One of COUNTS.
	 * @return int
	 */
	public function previous( string $key ): int {
		return $this->previous[ $key ] ?? 0;
	}

	/**
	 * How much a count changed since the period before: positive for more.
	 *
	 * @param string $key One of COUNTS.
	 * @return int
	 */
	public function change( string $key ): int {
		return $this->count( $key ) - $this->previous( $key );
	}

	/**
	 * Cancellations by who made them.
	 *
	 * @return array{visitor: int, owner: int, unknown: int}
	 */
	public function cancelled_by(): array {
		return $this->cancelled_by;
	}

	/**
	 * The owner's latest cancellations with a reason, latest first, at most REASONS.
	 *
	 * @return list<Booking>
	 */
	public function reasons(): array {
		return $this->reasons;
	}

	/**
	 * The busiest local weekdays among appointments held, busiest first, at most TOP.
	 *
	 * @return list<array{0: int, 1: int}> [ weekday 0 (Sunday) to 6, appointments ].
	 */
	public function weekdays(): array {
		return $this->weekdays;
	}

	/**
	 * The busiest local start hours among appointments held, busiest first, at most TOP.
	 *
	 * @return list<array{0: int, 1: int}> [ hour 0 to 23, appointments ].
	 */
	public function hours(): array {
		return $this->hours;
	}

	/**
	 * For a report on every calendar, a row per calendar with bookings in it, by calendar ID; empty otherwise.
	 *
	 * @return list<array{calendar_id: int, new_bookings: int, cancellations: int, held: int, coming_up: int}>
	 */
	public function calendars(): array {
		return $this->calendars;
	}

	/**
	 * A cancel reason as reports show it: one line, at most REASON_LENGTH characters, with "…" when cut.
	 *
	 * @param string $reason Reason.
	 * @return string
	 */
	public static function excerpt( string $reason ): string {
		$line = trim( (string) preg_replace( '/\s+/u', ' ', $reason ) );
		// WordPress supplies mb_strlen() and mb_substr() where PHP lacks mbstring.
		return mb_strlen( $line ) > self::REASON_LENGTH ? rtrim( mb_substr( $line, 0, self::REASON_LENGTH - 1 ) ) . '…' : $line;
	}
}
