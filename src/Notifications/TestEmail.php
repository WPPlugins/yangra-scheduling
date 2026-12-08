<?php
/**
 * The owner's "Send test email".
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

use DateTimeImmutable;
use DateTimeZone;
use WP_Error;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the visitor's confirmation email for a made-up booking to one address, straight away, so the owner can
 * check their mail setup, and their template, without booking. Nothing is stored, queued or announced: the
 * sample booking has ID 0 and its manage link carries a token that matches no booking.
 */
final class TestEmail {

	/**
	 * What the subject starts with.
	 */
	const SUBJECT_PREFIX = '[Test] ';

	/**
	 * The token in the sample's manage link. No booking has it: real tokens are long random strings.
	 */
	const SAMPLE_TOKEN = 'test';

	/**
	 * The sample's start time when the calendar has no opening hours at all.
	 */
	const FALLBACK_TIME = '09:00';

	/**
	 * Writes the email.
	 *
	 * @var BookingEmails
	 */
	private $emails;

	/**
	 * Sends it.
	 *
	 * @var Mailer
	 */
	private $mailer;

	/**
	 * Turns a manage token into the link the visitor opens.
	 *
	 * @var callable(string): string
	 */
	private $manage_url;

	/**
	 * Constructor.
	 *
	 * @param BookingEmails $emails     Writes the email.
	 * @param Mailer        $mailer     Sends it.
	 * @param callable      $manage_url Turns a manage token into the link the visitor opens.
	 * @phpstan-param callable(string): string $manage_url
	 */
	public function __construct( BookingEmails $emails, Mailer $mailer, callable $manage_url ) {
		$this->emails     = $emails;
		$this->mailer     = $mailer;
		$this->manage_url = $manage_url;
	}

	/**
	 * Sends the test email.
	 *
	 * @param Calendar          $calendar Calendar whose confirmation (and template) it uses.
	 * @param string            $to       Address to send it to.
	 * @param DateTimeImmutable $now      Now.
	 * @return string|null Null when wp_mail() accepted it; otherwise why not, from the mailer when it said, or empty.
	 */
	public function send( Calendar $calendar, string $to, DateTimeImmutable $now ): ?string {
		$email = $this->email( $calendar, $to, $now );

		$reason = '';
		$listen = static function ( $error ) use ( &$reason ): void {
			if ( $error instanceof WP_Error ) {
				$reason = $error->get_error_message();
			}
		};

		add_action( 'wp_mail_failed', $listen );
		try {
			$sent = $this->mailer->send( $email );
		} finally {
			remove_action( 'wp_mail_failed', $listen );
		}

		return $sent ? null : $reason;
	}

	/**
	 * The test email: the calendar's confirmation for the sample booking, to one address, its subject marked.
	 *
	 * @param Calendar          $calendar Calendar.
	 * @param string            $to       Address.
	 * @param DateTimeImmutable $now      Now.
	 * @return Email
	 */
	public function email( Calendar $calendar, string $to, DateTimeImmutable $now ): Email {
		$confirmation = $this->emails->visitor_confirmation( self::sample( $calendar, $to, $now ), $calendar, (string) ( $this->manage_url )( self::SAMPLE_TOKEN ) );

		return new Email( array( $to ), self::SUBJECT_PREFIX . $confirmation->subject(), $confirmation->body(), '', $confirmation->ics() );
	}

	/**
	 * A made-up confirmed booking: tomorrow in the calendar's timezone, at its first opening time that day, or the
	 * earliest it opens on any weekday when it is closed tomorrow, one slot long. The visitor is a sample person
	 * with the given address, in the calendar's timezone.
	 *
	 * @param Calendar          $calendar Calendar.
	 * @param string            $email    The sample visitor's address.
	 * @param DateTimeImmutable $now      Now.
	 * @return Booking
	 */
	public static function sample( Calendar $calendar, string $email, DateTimeImmutable $now ): Booking {
		$zone                  = $calendar->timezone();
		$tomorrow              = $now->setTimezone( $zone )->modify( 'tomorrow' );
		$time                  = self::first_opening( $calendar, (int) $tomorrow->format( 'N' ) );
		list( $hour, $minute ) = array_map( 'intval', explode( ':', $time ) );

		$start = $tomorrow->setTime( $hour, $minute )->setTimezone( new DateTimeZone( 'UTC' ) );

		return new Booking(
			0,
			$calendar->id(),
			$start,
			$start->modify( '+' . $calendar->slot_minutes() . ' minutes' ),
			Booking::STATUS_CONFIRMED,
			new Visitor(
				__( 'Sample Visitor', 'yangra-scheduling' ),
				$email,
				$zone->getName(),
				'+1 555 0100',
				__( 'This is a test email. No booking was made.', 'yangra-scheduling' )
			),
			$now
		);
	}

	/**
	 * When the calendar first opens on a weekday, "H:i"; the earliest it opens on any day when that one is closed.
	 *
	 * @param Calendar $calendar Calendar.
	 * @param int      $weekday  ISO weekday.
	 * @return string
	 */
	private static function first_opening( Calendar $calendar, int $weekday ): string {
		$ranges = $calendar->hours_on( $weekday );
		if ( array() === $ranges ) {
			$ranges = array_merge( array(), ...array_values( $calendar->weekly_hours() ) );
		}

		$starts = array_column( $ranges, 0 );
		sort( $starts );

		// "24:00" only ever ends a range, so a start is a valid time of day.
		return $starts[0] ?? self::FALLBACK_TIME;
	}
}
