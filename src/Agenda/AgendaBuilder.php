<?php
/**
 * Agenda builder.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Agenda;

use DateTimeImmutable;
use DateTimeZone;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a calendar's agenda for one local day.
 *
 * - Today: every appointment starting between that day's midnight and the next, in the calendar's timezone (23 or
 *   25 hours on a DST day), by start, no cap. Cancelled and rejected bookings are left out; pending ones stay. Each
 *   booking is one visitor, so a slot with several seats taken lists each of them.
 * - Awaiting approval: every pending booking of the calendar still to start, on any date,
 *   by start. The first AWAITING_CAP are listed, and the rest counted.
 *
 * Nothing is stored.
 */
final class AgendaBuilder {

	/**
	 * Most bookings awaiting approval listed.
	 */
	const AWAITING_CAP = 25;

	/**
	 * Where bookings come from.
	 *
	 * @var AgendaSource
	 */
	private $source;

	/**
	 * Constructor.
	 *
	 * @param AgendaSource $source Where bookings come from.
	 */
	public function __construct( AgendaSource $source ) {
		$this->source = $source;
	}

	/**
	 * Builds an agenda.
	 *
	 * @param Calendar               $calendar Calendar.
	 * @param string                 $date     The day, "Y-m-d", in the calendar's timezone.
	 * @param DateTimeImmutable|null $now      Now, which bookings awaiting approval must start after. Without it,
	 *                                         none are listed.
	 * @return Agenda
	 */
	public function build( Calendar $calendar, string $date, ?DateTimeImmutable $now = null ): Agenda {
		$from = self::midnight( $date, $calendar->timezone() );
		// Date arithmetic on a UTC date never meets a DST change.
		$next = ( new DateTimeImmutable( $date, new DateTimeZone( 'UTC' ) ) )->modify( '+1 day' )->format( 'Y-m-d' );
		$to   = self::midnight( $next, $calendar->timezone() );

		$today = self::by_start(
			array_filter(
				$this->source->agenda_bookings( $calendar->id(), $from, $to ),
				static function ( Booking $booking ) use ( $calendar, $from, $to ): bool {
					return $booking->calendar_id() === $calendar->id()
						&& $booking->start() >= $from
						&& $booking->start() < $to
						&& in_array( $booking->status(), Booking::ACTIVE_STATUSES, true );
				}
			)
		);

		$awaiting = array();
		if ( null !== $now ) {
			$awaiting = self::by_start(
				array_filter(
					$this->source->pending_bookings( $calendar->id(), $now ),
					static function ( Booking $booking ) use ( $calendar, $now ): bool {
						return $booking->calendar_id() === $calendar->id()
							&& $booking->start() > $now
							&& Booking::STATUS_PENDING === $booking->status();
					}
				)
			);
		}

		return new Agenda( $calendar, $date, array_slice( $awaiting, 0, self::AWAITING_CAP ), $today, count( $awaiting ) );
	}

	/**
	 * Bookings by start, then ID.
	 *
	 * @param Booking[] $bookings Bookings.
	 * @return list<Booking>
	 */
	private static function by_start( array $bookings ): array {
		$bookings = array_values( $bookings );
		usort(
			$bookings,
			static function ( Booking $a, Booking $b ): int {
				return array( $a->start()->getTimestamp(), $a->id() ) <=> array( $b->start()->getTimestamp(), $b->id() );
			}
		);

		return $bookings;
	}

	/**
	 * The first moment of a local day.
	 *
	 * @param string       $date     Date, "Y-m-d".
	 * @param DateTimeZone $timezone Timezone.
	 * @return DateTimeImmutable
	 */
	private static function midnight( string $date, DateTimeZone $timezone ): DateTimeImmutable {
		return new DateTimeImmutable( $date . ' 00:00:00', $timezone );
	}
}
