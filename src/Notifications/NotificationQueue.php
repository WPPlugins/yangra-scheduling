<?php
/**
 * Background email jobs.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

use DateTimeImmutable;
use RuntimeException;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\Storage;
use Yangra\Scheduling\Protection\Sealer;

defined( 'ABSPATH' ) || exit;

/**
 * Queues booking emails as Action Scheduler jobs and sends them when the jobs run, so a booking request only
 * writes to the database. Each job sends one email about one booking. A send wp_mail() refuses is queued again
 * after 1, 5 and then 15 minutes, then given up.
 *
 * The visitor's confirmation carries their manage link. The bookings table keeps only the token's hash, so the
 * job carries the token itself, sealed: Action Scheduler keeps job arguments in the database, and a sealed token
 * can't be read from there without the site's secret keys.
 *
 * The visitor's reminder is a job too, scheduled for the global offset before the booking starts, and carries the
 * manage link the same way. A calendar with its own reminder schedule gets one job per reminder instead,
 * each left out when the booking was made inside its offset. Cancelling the booking unschedules them all. A reminder
 * whose time comes anyway is skipped when the booking is no longer active, has already started, or reminders have
 * been turned off since.
 *
 * When the owner resends the confirmation, the booking has a new token: the confirmation is queued again with it,
 * and a pending reminder is replaced by one carrying it.
 *
 * Approval: a pending booking sends the visitor a "request received" email instead of the confirmation, and
 * no reminder. Approving it gives it a new token: the visitor gets an approval email with the new link, and the
 * reminder is scheduled then. Rejecting it sends the visitor a rejection email.
 *
 * Reschedule: a moved booking has a new token. Both sides get a rescheduled email, whose job also carries
 * where the booking started before (`from`, Unix time). The reminder for the old time is unscheduled, and a
 * confirmed booking gets one for the new time with the new link.
 */
class NotificationQueue {

	/**
	 * Action Scheduler hook a job runs on.
	 */
	const HOOK = 'yangra_scheduling_send_email';

	/**
	 * Action Scheduler group for the plugin's jobs, shown under Tools → Scheduled Actions.
	 */
	const GROUP = 'yangra-scheduling';

	const ADMIN_NEW_BOOKING    = 'admin_new_booking';
	const VISITOR_CONFIRMATION = 'visitor_confirmation';
	const ADMIN_CANCELLED      = 'admin_cancelled';
	const VISITOR_CANCELLED    = 'visitor_cancelled';
	const VISITOR_REMINDER     = 'visitor_reminder';
	const VISITOR_PENDING      = 'visitor_pending';
	const VISITOR_APPROVED     = 'visitor_approved';
	const VISITOR_REJECTED     = 'visitor_rejected';
	const ADMIN_RESCHEDULED    = 'admin_rescheduled';
	const VISITOR_RESCHEDULED  = 'visitor_rescheduled';

	/**
	 * Emails to the visitor, skipped once the booking is anonymized: there is no address left to send them to.
	 */
	const TO_VISITOR = array(
		self::VISITOR_CONFIRMATION,
		self::VISITOR_CANCELLED,
		self::VISITOR_REMINDER,
		self::VISITOR_PENDING,
		self::VISITOR_APPROVED,
		self::VISITOR_REJECTED,
		self::VISITOR_RESCHEDULED,
	);

	/**
	 * The statuses a booking must be in when each email is sent. A job that runs after the booking has moved on,
	 * such as a request email after the owner already approved it, is skipped.
	 */
	const SENT_WHILE = array(
		self::ADMIN_NEW_BOOKING    => Booking::ACTIVE_STATUSES,
		self::VISITOR_CONFIRMATION => array( Booking::STATUS_CONFIRMED ),
		self::VISITOR_REMINDER     => array( Booking::STATUS_CONFIRMED ),
		self::VISITOR_PENDING      => array( Booking::STATUS_PENDING ),
		self::VISITOR_APPROVED     => array( Booking::STATUS_CONFIRMED ),
		self::VISITOR_REJECTED     => array( Booking::STATUS_REJECTED ),
		self::ADMIN_CANCELLED      => array( Booking::STATUS_CANCELLED ),
		self::VISITOR_CANCELLED    => array( Booking::STATUS_CANCELLED ),
		self::ADMIN_RESCHEDULED    => Booking::ACTIVE_STATUSES,
		self::VISITOR_RESCHEDULED  => Booking::ACTIVE_STATUSES,
	);

	/**
	 * Seconds to wait before each retry; one entry per retry.
	 */
	const RETRY_DELAYS = array( 60, 300, 900 );

	/**
	 * Storage.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Writes the emails.
	 *
	 * @var BookingEmails
	 */
	private $emails;

	/**
	 * Sends them.
	 *
	 * @var Mailer
	 */
	private $mailer;

	/**
	 * Seals manage tokens in job arguments.
	 *
	 * @var Sealer
	 */
	private $sealer;

	/**
	 * Turns a manage token into the link the visitor opens.
	 *
	 * @var callable(string): string
	 */
	private $manage_url;

	/**
	 * The reminders a calendar's bookings get, read when they are needed.
	 *
	 * @var callable(Calendar): ReminderSchedule
	 */
	private $reminders;

	/**
	 * Constructor.
	 *
	 * @param Storage       $storage    Storage.
	 * @param BookingEmails $emails     Writes the emails.
	 * @param Mailer        $mailer     Sends them.
	 * @param Sealer        $sealer     Seals manage tokens in job arguments.
	 * @param callable      $manage_url Turns a manage token into the link the visitor opens.
	 * @param callable      $reminders  Returns the reminders a calendar's bookings get.
	 * @phpstan-param callable(string): string $manage_url
	 * @phpstan-param callable(Calendar): ReminderSchedule $reminders
	 */
	public function __construct( Storage $storage, BookingEmails $emails, Mailer $mailer, Sealer $sealer, callable $manage_url, callable $reminders ) {
		$this->storage    = $storage;
		$this->emails     = $emails;
		$this->mailer     = $mailer;
		$this->sealer     = $sealer;
		$this->manage_url = $manage_url;
		$this->reminders  = $reminders;
	}

	/**
	 * Queues the emails a new booking sends: one to the calendar's recipients, and one to the visitor, with their
	 * manage link when the booking carries its token. Schedules the visitor's reminder too, unless reminders are
	 * off or the booking starts too soon for one. A pending booking sends the visitor their request email instead,
	 * and gets its reminder once approved.
	 *
	 * @param Booking $booking The stored booking, as book() returned it.
	 * @return void
	 */
	public function booking_created( Booking $booking ): void {
		$link = $this->sealed_link( $booking );

		as_enqueue_async_action( self::HOOK, self::args( $booking->id(), self::ADMIN_NEW_BOOKING, 0 ), self::GROUP );

		if ( $booking->is_pending() ) {
			as_enqueue_async_action( self::HOOK, self::args( $booking->id(), self::VISITOR_PENDING, 0, $link ), self::GROUP );
			return;
		}

		as_enqueue_async_action( self::HOOK, self::args( $booking->id(), self::VISITOR_CONFIRMATION, 0, $link ), self::GROUP );
		$this->schedule_reminders( $booking, $link );
	}

	/**
	 * Queues the visitor's approval email, with the booking's new manage link, and schedules their reminder.
	 *
	 * @param Booking $booking The approved booking, carrying its new manage token.
	 * @return void
	 */
	public function booking_approved( Booking $booking ): void {
		$link = $this->sealed_link( $booking );

		as_enqueue_async_action( self::HOOK, self::args( $booking->id(), self::VISITOR_APPROVED, 0, $link ), self::GROUP );
		$this->schedule_reminders( $booking, $link );
	}

	/**
	 * Queues the visitor's rejection email.
	 *
	 * @param Booking $booking The rejected booking.
	 * @return void
	 */
	public function booking_rejected( Booking $booking ): void {
		as_enqueue_async_action( self::HOOK, self::args( $booking->id(), self::VISITOR_REJECTED, 0 ), self::GROUP );
	}

	/**
	 * Queues the emails a reschedule sends: one to the calendar's recipients, one to the visitor with the
	 * booking's new manage link. The reminder for the old time is unscheduled; a confirmed booking gets one for
	 * the new time, unless reminders are off or it starts too soon for one. A pending booking gets its reminder
	 * once approved.
	 *
	 * @param Booking $booking The moved booking, carrying its new manage token and where it started before.
	 * @return void
	 */
	public function booking_rescheduled( Booking $booking ): void {
		$link = $this->sealed_link( $booking );
		$from = null === $booking->rescheduled_from() ? 0 : $booking->rescheduled_from()->getTimestamp();

		as_enqueue_async_action( self::HOOK, self::args( $booking->id(), self::ADMIN_RESCHEDULED, 0, '', $from ), self::GROUP );
		as_enqueue_async_action( self::HOOK, self::args( $booking->id(), self::VISITOR_RESCHEDULED, 0, $link, $from ), self::GROUP );

		$this->unschedule_reminders( $booking->id() );
		if ( ! $booking->is_pending() ) {
			$this->schedule_reminders( $booking, $link );
		}
	}

	/**
	 * Schedules the visitor's reminders, one job each, leaving out any the booking starts too soon for. None when
	 * reminders are off or the calendar is gone.
	 *
	 * @param Booking $booking Booking.
	 * @param string  $link    Sealed manage token, or empty.
	 * @return void
	 */
	private function schedule_reminders( Booking $booking, string $link ): void {
		$calendar = $this->storage->find_calendar( $booking->calendar_id() );
		if ( null === $calendar ) {
			return;
		}

		foreach ( ( $this->reminders )( $calendar )->send_times( $booking->start(), time() ) as $remind_at ) {
			as_schedule_single_action( $remind_at, self::HOOK, self::args( $booking->id(), self::VISITOR_REMINDER, 0, $link ), self::GROUP );
		}
	}

	/**
	 * The booking's manage token, sealed for a job's arguments.
	 *
	 * @param Booking $booking Booking, carrying its token or not.
	 * @return string Empty when it carries none.
	 */
	private function sealed_link( Booking $booking ): string {
		$token = $booking->manage_token();

		return null === $token ? '' : $this->sealer->seal( $token );
	}

	/**
	 * Queues the emails a cancellation sends: one to the calendar's recipients, one to the visitor. Unschedules
	 * the visitor's reminder.
	 *
	 * @param Booking $booking The cancelled booking.
	 * @return void
	 */
	public function booking_cancelled( Booking $booking ): void {
		foreach ( array( self::ADMIN_CANCELLED, self::VISITOR_CANCELLED ) as $kind ) {
			as_enqueue_async_action( self::HOOK, self::args( $booking->id(), $kind, 0 ), self::GROUP );
		}

		$this->unschedule_reminders( $booking->id() );
	}

	/**
	 * Queues the visitor's confirmation again, with the booking's new manage link, or for a pending booking their
	 * request email. The old link no longer opens, so a pending reminder is replaced by one at the same time
	 * carrying the new link.
	 *
	 * @param Booking $booking The booking, carrying its new manage token.
	 * @return void
	 */
	public function confirmation_resent( Booking $booking ): void {
		$link = $this->sealed_link( $booking );
		$kind = $booking->is_pending() ? self::VISITOR_PENDING : self::VISITOR_CONFIRMATION;

		as_enqueue_async_action( self::HOOK, self::args( $booking->id(), $kind, 0, $link ), self::GROUP );

		foreach ( $this->pending_reminders( $booking->id() ) as $action ) {
			$args     = $action->get_args();
			$schedule = $action->get_schedule();
			$date     = method_exists( $schedule, 'get_date' ) ? $schedule->get_date() : null;

			as_unschedule_action( self::HOOK, $args, self::GROUP );
			as_schedule_single_action(
				null === $date ? time() : $date->getTimestamp(),
				self::HOOK,
				self::args( $booking->id(), self::VISITOR_REMINDER, (int) ( $args['attempt'] ?? 0 ), $link ),
				self::GROUP
			);
		}
	}

	/**
	 * Unschedules a booking's pending reminder jobs, retries included.
	 *
	 * @param int $booking_id Booking ID.
	 * @return void
	 */
	private function unschedule_reminders( int $booking_id ): void {
		foreach ( $this->pending_reminders( $booking_id ) as $action ) {
			as_unschedule_action( self::HOOK, $action->get_args(), self::GROUP );
		}
	}

	/**
	 * A booking's pending reminder jobs, retries included. A job's arguments carry a sealed link no one else
	 * knows, so they are found by the start of their arguments, which also covers jobs whose arguments were too
	 * long for Action Scheduler's index, then checked exactly. Each can be unscheduled by its exact arguments.
	 *
	 * @param int $booking_id Booking ID.
	 * @return list<\ActionScheduler_Action>
	 */
	private function pending_reminders( int $booking_id ): array {
		$actions = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'group'    => self::GROUP,
				'status'   => 'pending', // ActionScheduler_Store::STATUS_PENDING.
				// Ends at the comma after the ID, so booking 5 never matches booking 50.
				'search'   => sprintf( '"booking_id":%d,"kind":"%s"', $booking_id, self::VISITOR_REMINDER ),
				'per_page' => -1,
			)
		);

		return array_values(
			array_filter(
				$actions,
				static function ( $action ) use ( $booking_id ): bool {
					$args = $action->get_args();

					return (int) ( $args['booking_id'] ?? 0 ) === $booking_id && self::VISITOR_REMINDER === ( $args['kind'] ?? '' );
				}
			)
		);
	}

	/**
	 * Sends one email. Does nothing when the booking or its calendar is gone, or there is nobody to send it to.
	 * An email is skipped unless the booking is in a status SENT_WHILE lists for it: a booking email once the
	 * booking is cancelled, a cancellation email unless it is, and so on. A reminder
	 * is skipped once the booking has started, or when reminders have been turned off. An email to the visitor is
	 * skipped once the booking is anonymized.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $kind       Which email: one of the kind constants.
	 * @param int    $attempt    Retries so far.
	 * @param string $link       For the visitor confirmation, request, approval, reschedule and reminder: the sealed
	 *                           manage token, or empty for none. A token that no longer opens (the site's keys
	 *                           changed) leaves the link out.
	 * @param int    $from       For the rescheduled emails: when the booking started before it moved, Unix time,
	 *                           or 0 when unknown.
	 * @return void
	 * @throws RuntimeException When wp_mail() refuses it, so Action Scheduler logs the failure. A retry is
	 *                          queued first, unless this was the last.
	 */
	public function send( $booking_id, $kind, $attempt = 0, $link = '', $from = 0 ): void {
		$booking  = $this->storage->find_booking( (int) $booking_id );
		$calendar = null === $booking ? null : $this->storage->find_calendar( $booking->calendar_id() );

		if ( null === $booking || null === $calendar
			|| ! in_array( $booking->status(), self::SENT_WHILE[ $kind ] ?? array(), true )
			|| ( null !== $booking->anonymized_at() && in_array( $kind, self::TO_VISITOR, true ) ) ) {
			return;
		}

		switch ( $kind ) {
			case self::ADMIN_NEW_BOOKING:
				$email = $this->emails->admin_new_booking( $booking, $calendar );
				break;
			case self::VISITOR_CONFIRMATION:
				$email = $this->emails->visitor_confirmation( $booking, $calendar, $this->manage_link( (string) $link ) );
				break;
			case self::ADMIN_CANCELLED:
				$email = $this->emails->admin_cancelled( $booking, $calendar );
				break;
			case self::VISITOR_CANCELLED:
				$email = $this->emails->visitor_cancelled( $booking, $calendar );
				break;
			case self::VISITOR_PENDING:
				$email = $this->emails->visitor_pending( $booking, $calendar, $this->manage_link( (string) $link ) );
				break;
			case self::VISITOR_APPROVED:
				$email = $this->emails->visitor_approved( $booking, $calendar, $this->manage_link( (string) $link ) );
				break;
			case self::VISITOR_REJECTED:
				$email = $this->emails->visitor_rejected( $booking, $calendar );
				break;
			case self::ADMIN_RESCHEDULED:
				$email = $this->emails->admin_rescheduled( $booking, $calendar, self::moment( (int) $from ) );
				break;
			case self::VISITOR_RESCHEDULED:
				$email = $this->emails->visitor_rescheduled( $booking, $calendar, self::moment( (int) $from ), $this->manage_link( (string) $link ) );
				break;
			case self::VISITOR_REMINDER:
				if ( ! ( $this->reminders )( $calendar )->enabled() || $booking->start()->getTimestamp() <= time() ) {
					return;
				}
				$email = $this->emails->visitor_reminder( $booking, $calendar, $this->manage_link( (string) $link ) );
				break;
			default:
				return;
		}

		if ( null === $email || $this->mailer->send( $email ) ) {
			return;
		}

		$attempt = (int) $attempt;
		if ( $attempt < count( self::RETRY_DELAYS ) ) {
			as_schedule_single_action( time() + self::RETRY_DELAYS[ $attempt ], self::HOOK, self::args( $booking->id(), (string) $kind, $attempt + 1, (string) $link, (int) $from ), self::GROUP );

			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by Action Scheduler, never shown raw.
			throw new RuntimeException( sprintf( 'The %s email for booking %d was not sent. Retry %d of %d is queued.', $kind, $booking->id(), $attempt + 1, count( self::RETRY_DELAYS ) ) );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by Action Scheduler, never shown raw.
		throw new RuntimeException( sprintf( 'The %s email for booking %d was not sent after %d retries. Giving up.', $kind, $booking->id(), count( self::RETRY_DELAYS ) ) );
	}

	/**
	 * The manage link a sealed token opens.
	 *
	 * @param string $sealed Sealed token, or empty.
	 * @return string The link, or empty when there is none or it won't open.
	 */
	private function manage_link( string $sealed ): string {
		$token = '' === $sealed ? null : $this->sealer->open( $sealed );

		return null === $token ? '' : (string) ( $this->manage_url )( $token );
	}

	/**
	 * A Unix time as a UTC time.
	 *
	 * @param int $timestamp Unix time, or 0.
	 * @return DateTimeImmutable|null Null for 0.
	 */
	private static function moment( int $timestamp ): ?DateTimeImmutable {
		return $timestamp > 0 ? new DateTimeImmutable( '@' . $timestamp ) : null;
	}

	/**
	 * A job's arguments, in the order send() takes them, as Action Scheduler passes them positionally. `link` only
	 * when there is one, or a `from` follows it; `from` only when there is one. Other jobs keep the shape they
	 * always had.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $kind       Which email.
	 * @param int    $attempt    Retries so far.
	 * @param string $link       Sealed manage token, or empty.
	 * @param int    $from       For the rescheduled emails: the old start, Unix time, or 0.
	 * @return array{booking_id: int, kind: string, attempt: int, link?: string, from?: int}
	 */
	private static function args( int $booking_id, string $kind, int $attempt, string $link = '', int $from = 0 ): array {
		$args = array(
			'booking_id' => $booking_id,
			'kind'       => $kind,
			'attempt'    => $attempt,
		);

		if ( '' !== $link || $from > 0 ) {
			$args['link'] = $link;
		}
		if ( $from > 0 ) {
			$args['from'] = $from;
		}

		return $args;
	}
}
