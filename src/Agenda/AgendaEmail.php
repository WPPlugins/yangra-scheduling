<?php
/**
 * The daily agenda email.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Agenda;

use DateTimeImmutable;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Notifications\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Writes an agenda as a plain-text email:
 *
 * - An Awaiting approval section, when anything awaits it: one entry per booking with its date and time, the
 *   visitor, and Approve and Reject links into the Bookings screen, where the owner confirms. Past the listed ones,
 *   "and N more" links to the pending bookings.
 * - A Today section with one line per appointment (time, name, email, phone when there is one, status and a link to
 *   the booking on the Bookings screen).
 * - A footer linking to where these emails are turned off.
 *
 * Times are in the calendar's timezone, in the site's date and time formats.
 */
final class AgendaEmail {

	/**
	 * PHP date format, from Settings → General.
	 *
	 * @var string
	 */
	private $date_format;

	/**
	 * PHP time format, from Settings → General.
	 *
	 * @var string
	 */
	private $time_format;

	/**
	 * A booking's address on the Bookings screen.
	 *
	 * @var callable(int): string
	 */
	private $booking_url;

	/**
	 * Where the owner turns a calendar's agenda off.
	 *
	 * @var callable(Calendar): string
	 */
	private $settings_url;

	/**
	 * A booking's address on the Bookings screen, ready for a decision ("approve" or "reject").
	 *
	 * @var callable(int, string): string
	 */
	private $decision_url;

	/**
	 * The Bookings screen filtered to a calendar's pending bookings.
	 *
	 * @var callable(Calendar): string
	 */
	private $pending_url;

	/**
	 * Constructor.
	 *
	 * @param string   $date_format  PHP date format.
	 * @param string   $time_format  PHP time format.
	 * @param callable $booking_url  Takes a booking ID, returns its address on the Bookings screen.
	 * @param callable $settings_url Takes a calendar, returns where its agenda is turned off.
	 * @param callable $decision_url Takes a booking ID and "approve" or "reject", returns the booking's address
	 *                               ready for that decision.
	 * @param callable $pending_url  Takes a calendar, returns the Bookings screen filtered to its pending bookings.
	 * @phpstan-param callable(int): string $booking_url
	 * @phpstan-param callable(Calendar): string $settings_url
	 * @phpstan-param callable(int, string): string $decision_url
	 * @phpstan-param callable(Calendar): string $pending_url
	 */
	public function __construct( string $date_format, string $time_format, callable $booking_url, callable $settings_url, callable $decision_url, callable $pending_url ) {
		$this->date_format  = $date_format;
		$this->time_format  = $time_format;
		$this->booking_url  = $booking_url;
		$this->settings_url = $settings_url;
		$this->decision_url = $decision_url;
		$this->pending_url  = $pending_url;
	}

	/**
	 * The email.
	 *
	 * @param Agenda   $agenda     The agenda.
	 * @param string[] $recipients Who gets it.
	 * @return Email
	 * @phpstan-param list<string> $recipients
	 */
	public function daily( Agenda $agenda, array $recipients ): Email {
		$calendar = $agenda->calendar();
		$count    = count( $agenda->today() );
		$awaiting = $agenda->awaiting_total();
		// Noon, so no DST change can tip it onto another date.
		$noon = ( new DateTimeImmutable( $agenda->date() . ' 12:00:00', $calendar->timezone() ) )->getTimestamp();

		$lines = array(
			/* translators: %s: calendar name. */
			sprintf( __( 'Today at %s', 'yangra-scheduling' ), $calendar->name() ),
			(string) wp_date( $this->date_format, $noon, $calendar->timezone() ),
		);

		if ( $awaiting > 0 ) {
			$lines[] = '';
			/* translators: %d: how many bookings await approval. */
			$lines[] = sprintf( __( 'AWAITING APPROVAL (%d)', 'yangra-scheduling' ), $awaiting );
			foreach ( $agenda->awaiting() as $booking ) {
				array_push( $lines, ...$this->awaiting_entry( $booking, $calendar ) );
			}
			if ( $agenda->awaiting_more() > 0 ) {
				$lines[] = sprintf(
					/* translators: 1: how many more bookings await approval, 2: link to every pending booking. */
					__( 'and %1$d more — review all: %2$s', 'yangra-scheduling' ),
					$agenda->awaiting_more(),
					( $this->pending_url )( $calendar )
				);
			}
		}

		$lines[] = '';
		$lines[] = __( 'TODAY', 'yangra-scheduling' );
		foreach ( $agenda->today() as $booking ) {
			$lines[] = $this->line( $booking, $calendar );
		}
		if ( 0 === $count ) {
			$lines[] = __( 'No appointments today.', 'yangra-scheduling' );
		}

		$lines[] = '';
		/* translators: %s: link to the settings screen. */
		$lines[] = sprintf( __( 'Turn off these emails: %s', 'yangra-scheduling' ), ( $this->settings_url )( $calendar ) );

		$subject = sprintf(
			/* translators: 1: calendar name, 2: how many appointments there are today. */
			_n( 'Today at %1$s: %2$d appointment', 'Today at %1$s: %2$d appointments', $count, 'yangra-scheduling' ),
			$calendar->name(),
			$count
		);
		if ( $awaiting > 0 ) {
			$subject = sprintf(
				/* translators: 1: "Today at <calendar>: N appointments", 2: how many bookings await approval. */
				_n( '%1$s, %2$d awaiting approval', '%1$s, %2$d awaiting approval', $awaiting, 'yangra-scheduling' ),
				$subject,
				$awaiting
			);
		}

		return new Email( $recipients, $subject, implode( "\n", $lines ) . "\n" );
	}

	/**
	 * One booking awaiting approval: its date, time and visitor, then its Approve and Reject links.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return list<string>
	 */
	private function awaiting_entry( Booking $booking, Calendar $calendar ): array {
		$timezone = $calendar->timezone();

		return array(
			sprintf(
				/* translators: 1: date, 2: start time, 3: end time, 4: visitor's name, email and phone. */
				__( '%1$s %2$s–%3$s %4$s', 'yangra-scheduling' ),
				wp_date( $this->date_format, $booking->start()->getTimestamp(), $timezone ),
				wp_date( $this->time_format, $booking->start()->getTimestamp(), $timezone ),
				wp_date( $this->time_format, $booking->end()->getTimestamp(), $timezone ),
				self::who( $booking )
			),
			/* translators: %s: link that opens the booking to approve it. */
			'  ' . sprintf( __( 'Approve: %s', 'yangra-scheduling' ), ( $this->decision_url )( $booking->id(), 'approve' ) ),
			/* translators: %s: link that opens the booking to reject it. */
			'  ' . sprintf( __( 'Reject: %s', 'yangra-scheduling' ), ( $this->decision_url )( $booking->id(), 'reject' ) ),
		);
	}

	/**
	 * One appointment: time, name, email, phone when there is one, status, link.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return string
	 */
	private function line( Booking $booking, Calendar $calendar ): string {
		$timezone = $calendar->timezone();

		return sprintf(
			/* translators: 1: start time, 2: end time, 3: visitor's name, email and phone, 4: status, such as (confirmed), 5: link to the booking. */
			__( '%1$s–%2$s %3$s %4$s: %5$s', 'yangra-scheduling' ),
			wp_date( $this->time_format, $booking->start()->getTimestamp(), $timezone ),
			wp_date( $this->time_format, $booking->end()->getTimestamp(), $timezone ),
			self::who( $booking ),
			Booking::STATUS_PENDING === $booking->status() ? __( '(pending)', 'yangra-scheduling' ) : __( '(confirmed)', 'yangra-scheduling' ),
			( $this->booking_url )( $booking->id() )
		);
	}

	/**
	 * The visitor: name, email and phone when there is one.
	 *
	 * @param Booking $booking Booking.
	 * @return string
	 */
	private static function who( Booking $booking ): string {
		$visitor = $booking->visitor();
		$name    = $visitor->name();

		$who = array( '' === $name ? __( '(no name)', 'yangra-scheduling' ) : $name );
		foreach ( array( $visitor->email(), $visitor->phone() ) as $detail ) {
			if ( '' !== $detail ) {
				$who[] = $detail;
			}
		}

		return implode( ', ', $who );
	}
}
