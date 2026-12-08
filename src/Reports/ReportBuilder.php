<?php
/**
 * Report builder.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Clock;
use Yangra\Scheduling\Booking\SystemClock;

defined( 'ABSPATH' ) || exit;

/**
 * Computes a report from bookings, on demand. The Reports screen and the report emails all call it, so they never
 * disagree. Nothing is stored.
 *
 * - New bookings: created in the period, whatever became of them.
 * - Cancellations: cancelled in the period, whenever they were made. Rejections are not cancellations.
 * - Appointments held: starting in the period, neither cancelled nor rejected.
 * - Coming up: appointments starting in what Period::ahead() covers, neither cancelled nor rejected, by start.
 *
 * ReportDetails adds:
 *
 * - Approved and rejected: decided in the period (`decided_at`). A booking approved and later cancelled still
 *   counts as approved.
 * - Rescheduled: moved in the period (`rescheduled_at`, the latest move).
 * - The same six counts for the period before (Period::previous()), for the change.
 * - Awaiting approval now: pending bookings still to start.
 * - Cancellations by visitor, owner or unknown, and the owner's latest reasons.
 * - The busiest local weekdays and start hours among appointments held.
 * - For every calendar together, a row per calendar.
 *
 * A period runs from its start, inclusive, to its end, exclusive.
 */
final class ReportBuilder {

	/**
	 * Most appointments "Coming up" lists; the rest are counted.
	 */
	const COMING_UP_LIMIT = 25;

	/**
	 * Where bookings come from.
	 *
	 * @var ReportSource
	 */
	private $source;

	/**
	 * Clock, for what's awaiting approval now.
	 *
	 * @var Clock
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param ReportSource $source Where bookings come from.
	 * @param Clock|null   $clock  Clock; the system's when null.
	 */
	public function __construct( ReportSource $source, ?Clock $clock = null ) {
		$this->source = $source;
		$this->clock  = $clock ?? new SystemClock();
	}

	/**
	 * Builds a report.
	 *
	 * @param int|null $calendar_id Calendar ID, or null for every calendar.
	 * @param Period   $period      Period to report on, in the calendar's timezone (the site's for every calendar).
	 * @return Report
	 */
	public function build( ?int $calendar_id, Period $period ): Report {
		$ahead    = $period->ahead();
		$bookings = $this->only( $calendar_id, $this->source->report_bookings( $calendar_id, $period->start(), $period->end(), $ahead->end() ) );
		$counts   = self::counts( $bookings, $period );

		$coming_up = array_values(
			array_filter(
				$bookings,
				static function ( Booking $booking ) use ( $ahead ): bool {
					return self::kept( $booking ) && $ahead->contains( $booking->start() );
				}
			)
		);
		usort( $coming_up, array( self::class, 'by_start' ) );

		return new Report(
			$calendar_id,
			$period,
			$counts['new_bookings'],
			$counts['cancellations'],
			$counts['held'],
			array_slice( $coming_up, 0, self::COMING_UP_LIMIT ),
			count( $coming_up ),
			$this->details( $calendar_id, $period, $bookings )
		);
	}

	/**
	 * The details: changes, approvals, who cancelled, busiest times and the row per calendar.
	 *
	 * @param int|null  $calendar_id Calendar ID, or null for every calendar.
	 * @param Period    $period      Period.
	 * @param Booking[] $bookings    The period's bookings, as build() read them.
	 * @return ReportDetails
	 */
	private function details( ?int $calendar_id, Period $period, array $bookings ): ReportDetails {
		$current = self::merge( $bookings, $this->only( $calendar_id, $this->source->changed_bookings( $calendar_id, $period->start(), $period->end() ) ) );

		$before   = $period->previous();
		$previous = self::merge(
			$this->only( $calendar_id, $this->source->report_bookings( $calendar_id, $before->start(), $before->end(), $before->end() ) ),
			$this->only( $calendar_id, $this->source->changed_bookings( $calendar_id, $before->start(), $before->end() ) )
		);

		$now     = $this->clock->now();
		$pending = array_filter(
			$this->only( $calendar_id, $this->source->report_pending( $calendar_id, $now ) ),
			static function ( Booking $booking ) use ( $now ): bool {
				return $booking->is_pending() && $booking->start() > $now;
			}
		);

		$cancelled = array_filter(
			$current,
			static function ( Booking $booking ) use ( $period ): bool {
				$when = $booking->cancelled_at();
				return null !== $when && $period->contains( $when );
			}
		);

		$held = array_filter(
			$current,
			static function ( Booking $booking ) use ( $period ): bool {
				return self::kept( $booking ) && $period->contains( $booking->start() );
			}
		);

		return new ReportDetails(
			self::counts( $current, $period ),
			self::counts( $previous, $before ),
			count( $pending ),
			self::cancelled_by( $cancelled ),
			self::reasons( $cancelled ),
			self::busiest( $held, $period, 'w' ),
			self::busiest( $held, $period, 'G' ),
			null === $calendar_id ? self::calendars( $bookings, $period ) : array()
		);
	}

	/**
	 * The counts of a period, from bookings with no repeats.
	 *
	 * @param Booking[] $bookings Bookings.
	 * @param Period    $period   Period.
	 * @return array<string, int> By ReportDetails::COUNTS key.
	 */
	private static function counts( array $bookings, Period $period ): array {
		$counts = array_fill_keys( ReportDetails::COUNTS, 0 );

		foreach ( $bookings as $booking ) {
			if ( $period->contains( $booking->created_at() ) ) {
				++$counts['new_bookings'];
			}

			$cancelled = $booking->cancelled_at();
			if ( null !== $cancelled && $period->contains( $cancelled ) ) {
				++$counts['cancellations'];
			}

			if ( self::kept( $booking ) && $period->contains( $booking->start() ) ) {
				++$counts['held'];
			}

			$decided = $booking->decided_at();
			if ( null !== $decided && $period->contains( $decided ) ) {
				++$counts[ Booking::STATUS_REJECTED === $booking->status() ? 'rejected' : 'approved' ];
			}

			$moved = $booking->rescheduled_at();
			if ( null !== $moved && $period->contains( $moved ) ) {
				++$counts['rescheduled'];
			}
		}

		return $counts;
	}

	/**
	 * Cancellations by who made them.
	 *
	 * @param Booking[] $cancelled Bookings cancelled in the period.
	 * @return array{visitor: int, owner: int, unknown: int}
	 */
	private static function cancelled_by( array $cancelled ): array {
		$by = array(
			'visitor' => 0,
			'owner'   => 0,
			'unknown' => 0,
		);

		foreach ( $cancelled as $booking ) {
			switch ( $booking->cancelled_by() ) {
				case Booking::CANCELLED_BY_VISITOR:
					++$by['visitor'];
					break;
				case Booking::CANCELLED_BY_OWNER:
					++$by['owner'];
					break;
				default:
					++$by['unknown'];
			}
		}

		return $by;
	}

	/**
	 * The owner's latest cancellations that gave a reason, latest first.
	 *
	 * @param Booking[] $cancelled Bookings cancelled in the period.
	 * @return list<Booking>
	 */
	private static function reasons( array $cancelled ): array {
		$reasons = array_values(
			array_filter(
				$cancelled,
				static function ( Booking $booking ): bool {
					return Booking::CANCELLED_BY_OWNER === $booking->cancelled_by() && '' !== trim( $booking->cancel_reason() );
				}
			)
		);

		usort(
			$reasons,
			static function ( Booking $a, Booking $b ): int {
				return array( self::time( $b->cancelled_at() ), $b->id() ) <=> array( self::time( $a->cancelled_at() ), $a->id() );
			}
		);

		return array_slice( $reasons, 0, ReportDetails::REASONS );
	}

	/**
	 * The busiest local weekdays or start hours among appointments, busiest first. Ties go to the earlier
	 * weekday (Monday first) or hour.
	 *
	 * @param Booking[] $held   Appointments held.
	 * @param Period    $period Period, for its timezone.
	 * @param string    $part   "w" for weekdays, "G" for hours.
	 * @return list<array{0: int, 1: int}>
	 */
	private static function busiest( array $held, Period $period, string $part ): array {
		$counts = array();
		foreach ( $held as $booking ) {
			$key            = (int) $booking->start()->setTimezone( $period->timezone() )->format( $part );
			$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
		}

		$order = static function ( int $key ) use ( $part ): int {
			return 'w' === $part ? ( $key + 6 ) % 7 : $key;
		};

		$top = array();
		foreach ( $counts as $key => $count ) {
			$top[] = array( (int) $key, $count );
		}
		usort(
			$top,
			static function ( array $a, array $b ) use ( $order ): int {
				return array( $b[1], $order( $a[0] ) ) <=> array( $a[1], $order( $b[0] ) );
			}
		);

		return array_slice( $top, 0, ReportDetails::TOP );
	}

	/**
	 * A row per calendar, for a report on every calendar: only calendars with something to count, by ID.
	 *
	 * @param Booking[] $bookings The period's bookings.
	 * @param Period    $period   Period.
	 * @return list<array{calendar_id: int, new_bookings: int, cancellations: int, held: int, coming_up: int}>
	 */
	private static function calendars( array $bookings, Period $period ): array {
		$ahead = $period->ahead();
		$by_id = array();
		foreach ( $bookings as $booking ) {
			$by_id[ $booking->calendar_id() ][] = $booking;
		}
		ksort( $by_id );

		$rows = array();
		foreach ( $by_id as $id => $calendar_bookings ) {
			$counts    = self::counts( $calendar_bookings, $period );
			$coming_up = count(
				array_filter(
					$calendar_bookings,
					static function ( Booking $booking ) use ( $ahead ): bool {
						return self::kept( $booking ) && $ahead->contains( $booking->start() );
					}
				)
			);

			if ( 0 === $counts['new_bookings'] + $counts['cancellations'] + $counts['held'] + $coming_up ) {
				continue;
			}

			$rows[] = array(
				'calendar_id'   => (int) $id,
				'new_bookings'  => $counts['new_bookings'],
				'cancellations' => $counts['cancellations'],
				'held'          => $counts['held'],
				'coming_up'     => $coming_up,
			);
		}

		return $rows;
	}

	/**
	 * Bookings on the calendar asked for, the source's extras dropped.
	 *
	 * @param int|null  $calendar_id Calendar ID, or null for every calendar.
	 * @param Booking[] $bookings    Bookings.
	 * @return list<Booking>
	 */
	private function only( ?int $calendar_id, array $bookings ): array {
		return array_values(
			array_filter(
				$bookings,
				static function ( Booking $booking ) use ( $calendar_id ): bool {
					return null === $calendar_id || $booking->calendar_id() === $calendar_id;
				}
			)
		);
	}

	/**
	 * Two lists of bookings as one, each booking once.
	 *
	 * @param Booking[] $first  Bookings.
	 * @param Booking[] $second More bookings.
	 * @return list<Booking>
	 */
	private static function merge( array $first, array $second ): array {
		$by_id = array();
		foreach ( array_merge( $first, $second ) as $booking ) {
			$by_id[ $booking->id() ] = $by_id[ $booking->id() ] ?? $booking;
		}

		return array_values( $by_id );
	}

	/**
	 * Orders bookings by start, then ID.
	 *
	 * @param Booking $a A booking.
	 * @param Booking $b Another.
	 * @return int
	 */
	private static function by_start( Booking $a, Booking $b ): int {
		return array( $a->start()->getTimestamp(), $a->id() ) <=> array( $b->start()->getTimestamp(), $b->id() );
	}

	/**
	 * A time's Unix timestamp, 0 for none.
	 *
	 * @param \DateTimeImmutable|null $time Time.
	 * @return int
	 */
	private static function time( ?\DateTimeImmutable $time ): int {
		return null === $time ? 0 : $time->getTimestamp();
	}

	/**
	 * Whether a booking's appointment stands: it was neither cancelled nor rejected.
	 *
	 * @param Booking $booking Booking.
	 * @return bool
	 */
	private static function kept( Booking $booking ): bool {
		return ! in_array( $booking->status(), array( Booking::STATUS_CANCELLED, Booking::STATUS_REJECTED ), true );
	}
}
