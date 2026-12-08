<?php
/**
 * The booking emails.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Yangra\Scheduling\AnswerText;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the emails sent about a booking from templates with placeholders:
 *
 * - `{name}`, `{email}`, `{phone}`, `{notes}`: what the visitor gave.
 * - `{field:<key>}`, such as `{field:company}`: the answer to a custom field, checkboxes as Yes or No, dates
 *   in the site's date format; empty when left unanswered. `{custom_fields}`: every answer, a "Label: answer" line
 *   each. The admin's new-booking email includes it.
 * - `{calendar}`, `{site_name}`.
 * - `{date}`, `{time}` (start–end), `{timezone}`: in the calendar's timezone.
 * - `{visitor_date}`, `{visitor_time}`, `{visitor_timezone}`: in the timezone the visitor saw, or the calendar's
 *   when unknown.
 * - `{status}`: the booking's status in words, such as "Awaiting approval".
 * - `{manage_url}`: where the visitor can manage the booking, or empty.
 * - `{booking_url}`: the booking on the Bookings screen, or empty.
 * - `{cancel_reason}`: why the owner cancelled it, or empty.
 * - `{previous_date}`, `{previous_time}` (start only): when a rescheduled booking started before it moved, in the
 *   calendar's timezone. `{visitor_previous_date}`, `{visitor_previous_time}`: the same where the visitor is.
 *
 * Dates and times use the site's date and time formats, in the site's language.
 *
 * The built-in emails leave out lines that don't apply, such as the phone line when the visitor gave none. A
 * calendar can replace any email's subject and body with its own plain text (Calendar::email_template()).
 * Those are filled in the same way, and a line whose placeholders are all empty is left out, so "Phone: {phone}"
 * disappears like the built-in one does. Recipients, the reply-to address and the calendar file stay as built in.
 */
final class BookingEmails {

	/**
	 * Site name.
	 *
	 * @var string
	 */
	private $site_name;

	/**
	 * Site host, for event UIDs.
	 *
	 * @var string
	 */
	private $host;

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
	 * The Bookings screen's address, or empty.
	 *
	 * @var string
	 */
	private $bookings_url;

	/**
	 * Constructor.
	 *
	 * @param string $site_name    Site name.
	 * @param string $host         Site host, such as `example.org`.
	 * @param string $date_format  PHP date format.
	 * @param string $time_format  PHP time format.
	 * @param string $bookings_url The Bookings screen's address, for links to a booking, or empty for none.
	 */
	public function __construct( string $site_name, string $host, string $date_format, string $time_format, string $bookings_url = '' ) {
		$this->site_name    = $site_name;
		$this->host         = $host;
		$this->date_format  = $date_format;
		$this->time_format  = $time_format;
		$this->bookings_url = $bookings_url;
	}

	/**
	 * The email telling the calendar's recipients about a new booking. Replies go to the visitor. For a pending
	 * booking awaiting approval, it says the booking awaits their approval and links to it on the Bookings screen.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return Email|null Null when the calendar has no recipients.
	 */
	public function admin_new_booking( Booking $booking, Calendar $calendar ): ?Email {
		if ( ! $calendar->notification_emails() ) {
			return null;
		}

		list( $subject, $body ) = $this->write( NotificationQueue::ADMIN_NEW_BOOKING, $booking, $calendar );

		return new Email( $calendar->notification_emails(), $subject, $body, $booking->visitor()->email() );
	}

	/**
	 * The email confirming a booking to the visitor, with the booking as an iCalendar attachment. Shows the time
	 * in the calendar's timezone, and in the visitor's too when it is a different time there.
	 *
	 * @param Booking  $booking    Booking.
	 * @param Calendar $calendar   Its calendar.
	 * @param string   $manage_url Where the visitor can manage the booking, or empty.
	 * @return Email
	 */
	public function visitor_confirmation( Booking $booking, Calendar $calendar, string $manage_url = '' ): Email {
		list( $subject, $body ) = $this->write( NotificationQueue::VISITOR_CONFIRMATION, $booking, $calendar, $manage_url );

		return new Email( array( $booking->visitor()->email() ), $subject, $body, '', $this->calendar_file( $booking, $calendar ) );
	}

	/**
	 * The email telling the visitor the owner approved their request, confirming it as visitor_confirmation()
	 * does, with the booking's new manage link.
	 *
	 * @param Booking  $booking    Approved booking.
	 * @param Calendar $calendar   Its calendar.
	 * @param string   $manage_url Where the visitor can manage the booking, or empty.
	 * @return Email
	 */
	public function visitor_approved( Booking $booking, Calendar $calendar, string $manage_url = '' ): Email {
		list( $subject, $body ) = $this->write( NotificationQueue::VISITOR_APPROVED, $booking, $calendar, $manage_url );

		return new Email( array( $booking->visitor()->email() ), $subject, $body, '', $this->calendar_file( $booking, $calendar ) );
	}

	/**
	 * The email telling the visitor their booking request was received and awaits approval. No calendar
	 * file: the time isn't theirs yet.
	 *
	 * @param Booking  $booking    Pending booking.
	 * @param Calendar $calendar   Its calendar.
	 * @param string   $manage_url Where the visitor can view or withdraw the request, or empty.
	 * @return Email
	 */
	public function visitor_pending( Booking $booking, Calendar $calendar, string $manage_url = '' ): Email {
		list( $subject, $body ) = $this->write( NotificationQueue::VISITOR_PENDING, $booking, $calendar, $manage_url );

		return new Email( array( $booking->visitor()->email() ), $subject, $body );
	}

	/**
	 * The email telling the visitor the owner rejected their request.
	 *
	 * @param Booking  $booking  Rejected booking.
	 * @param Calendar $calendar Its calendar.
	 * @return Email
	 */
	public function visitor_rejected( Booking $booking, Calendar $calendar ): Email {
		list( $subject, $body ) = $this->write( NotificationQueue::VISITOR_REJECTED, $booking, $calendar );

		return new Email( array( $booking->visitor()->email() ), $subject, $body );
	}

	/**
	 * The email reminding the visitor of their appointment, with their manage link.
	 *
	 * @param Booking  $booking    Booking.
	 * @param Calendar $calendar   Its calendar.
	 * @param string   $manage_url Where the visitor can manage the booking, or empty.
	 * @return Email
	 */
	public function visitor_reminder( Booking $booking, Calendar $calendar, string $manage_url = '' ): Email {
		list( $subject, $body ) = $this->write( NotificationQueue::VISITOR_REMINDER, $booking, $calendar, $manage_url );

		return new Email( array( $booking->visitor()->email() ), $subject, $body );
	}

	/**
	 * The email telling the calendar's recipients a booking was cancelled. Replies go to the visitor.
	 *
	 * @param Booking  $booking  Cancelled booking.
	 * @param Calendar $calendar Its calendar.
	 * @return Email|null Null when the calendar has no recipients.
	 */
	public function admin_cancelled( Booking $booking, Calendar $calendar ): ?Email {
		if ( ! $calendar->notification_emails() ) {
			return null;
		}

		list( $subject, $body ) = $this->write( NotificationQueue::ADMIN_CANCELLED, $booking, $calendar );

		return new Email( $calendar->notification_emails(), $subject, $body, $booking->visitor()->email() );
	}

	/**
	 * The email telling the visitor their booking is cancelled, whoever cancelled it.
	 *
	 * @param Booking  $booking  Cancelled booking.
	 * @param Calendar $calendar Its calendar.
	 * @return Email
	 */
	public function visitor_cancelled( Booking $booking, Calendar $calendar ): Email {
		list( $subject, $body ) = $this->write( NotificationQueue::VISITOR_CANCELLED, $booking, $calendar );

		return new Email( array( $booking->visitor()->email() ), $subject, $body );
	}

	/**
	 * The email telling the calendar's recipients a booking moved to another time. Replies go to the
	 * visitor. For a pending booking, it says the request still needs their approval.
	 *
	 * @param Booking                $booking  The booking, at its new time.
	 * @param Calendar               $calendar Its calendar.
	 * @param DateTimeImmutable|null $from     When it started before, or null when unknown.
	 * @return Email|null Null when the calendar has no recipients.
	 */
	public function admin_rescheduled( Booking $booking, Calendar $calendar, ?DateTimeImmutable $from ): ?Email {
		if ( ! $calendar->notification_emails() ) {
			return null;
		}

		list( $subject, $body ) = $this->write( NotificationQueue::ADMIN_RESCHEDULED, $booking, $calendar, '', $from );

		return new Email( $calendar->notification_emails(), $subject, $body, $booking->visitor()->email() );
	}

	/**
	 * The email telling the visitor their booking moved to another time, whoever moved it, with their new
	 * manage link. A confirmed booking's carries the booking as an iCalendar attachment, with the same UID as
	 * before, so calendar apps move the event they imported. A pending request's says it still awaits approval,
	 * and has no calendar file.
	 *
	 * @param Booking                $booking    The booking, at its new time.
	 * @param Calendar               $calendar   Its calendar.
	 * @param DateTimeImmutable|null $from       When it started before, or null when unknown.
	 * @param string                 $manage_url Where the visitor can manage the booking, or empty.
	 * @return Email
	 */
	public function visitor_rescheduled( Booking $booking, Calendar $calendar, ?DateTimeImmutable $from, string $manage_url = '' ): Email {
		list( $subject, $body ) = $this->write( NotificationQueue::VISITOR_RESCHEDULED, $booking, $calendar, $manage_url, $from );

		return new Email(
			array( $booking->visitor()->email() ),
			$subject,
			$body,
			'',
			$booking->is_pending() ? '' : $this->calendar_file( $booking, $calendar, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )
		);
	}

	/**
	 * The booking as an iCalendar file, as the visitor's emails attach it and the manage link downloads it: the
	 * calendar's name as its title and its description as the event's, with a UID that stays the same, so calendar
	 * apps never import the booking twice.
	 *
	 * @param Booking                $booking  Booking.
	 * @param Calendar               $calendar Its calendar.
	 * @param DateTimeImmutable|null $changed  When it last moved, or null when it hasn't (see Ics::booking()).
	 * @return string
	 */
	public function calendar_file( Booking $booking, Calendar $calendar, ?DateTimeImmutable $changed = null ): string {
		return Ics::booking( $booking, $calendar, $this->host, $calendar->description(), $changed );
	}

	/**
	 * The built-in subject and body of an email as one template that covers every case, for the template editor
	 * to start from: every optional line is in, written for a confirmed booking, with times in the calendar's
	 * timezone.
	 *
	 * @param string $kind One of Calendar::EMAIL_KINDS.
	 * @return array{subject: string, body: string} Empty strings for an unknown kind.
	 */
	public function default_template( string $kind ): array {
		list( $subject, $body ) = $this->built_in(
			$kind,
			array(
				'pending'       => false,
				'phone'         => true,
				'notes'         => true,
				'custom_fields' => true,
				'differs'       => false,
				'manage_url'    => true,
				'booking_url'   => true,
				'cancel_reason' => true,
				'from'          => true,
			)
		);

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Every placeholder a template can use, without braces, with what it is replaced with. `{field:<key>}` comes
	 * from the calendar's custom fields and isn't listed.
	 *
	 * @return array<string, string>
	 */
	public static function placeholders(): array {
		return array(
			'name'                  => __( 'Visitor’s name', 'yangra-scheduling' ),
			'email'                 => __( 'Visitor’s email', 'yangra-scheduling' ),
			'phone'                 => __( 'Visitor’s phone, if given', 'yangra-scheduling' ),
			'notes'                 => __( 'Visitor’s notes, if given', 'yangra-scheduling' ),
			'custom_fields'         => __( 'Every custom field answer, one “Label: answer” line each', 'yangra-scheduling' ),
			'calendar'              => __( 'Calendar name', 'yangra-scheduling' ),
			'site_name'             => __( 'Site name', 'yangra-scheduling' ),
			'date'                  => __( 'Date, in the calendar’s timezone', 'yangra-scheduling' ),
			'time'                  => __( 'Start and end time, in the calendar’s timezone', 'yangra-scheduling' ),
			'timezone'              => __( 'The calendar’s timezone', 'yangra-scheduling' ),
			'visitor_date'          => __( 'Date, in the visitor’s timezone', 'yangra-scheduling' ),
			'visitor_time'          => __( 'Start and end time, in the visitor’s timezone', 'yangra-scheduling' ),
			'visitor_timezone'      => __( 'The visitor’s timezone', 'yangra-scheduling' ),
			'status'                => __( 'Booking status, such as Confirmed or Awaiting approval', 'yangra-scheduling' ),
			'manage_url'            => __( 'Link where the visitor can view, cancel or change the booking', 'yangra-scheduling' ),
			'booking_url'           => __( 'Link to the booking on the Bookings screen', 'yangra-scheduling' ),
			'cancel_reason'         => __( 'Why the booking was cancelled, if a reason was given', 'yangra-scheduling' ),
			'previous_date'         => __( 'Rescheduled emails: the old date, in the calendar’s timezone', 'yangra-scheduling' ),
			'previous_time'         => __( 'Rescheduled emails: the old start time, in the calendar’s timezone', 'yangra-scheduling' ),
			'visitor_previous_date' => __( 'Rescheduled emails: the old date, in the visitor’s timezone', 'yangra-scheduling' ),
			'visitor_previous_time' => __( 'Rescheduled emails: the old start time, in the visitor’s timezone', 'yangra-scheduling' ),
		);
	}

	/**
	 * An email's subject and body, filled in: the calendar's own template when it has one, else the built-in.
	 *
	 * @param string                 $kind       One of Calendar::EMAIL_KINDS.
	 * @param Booking                $booking    Booking.
	 * @param Calendar               $calendar   Its calendar.
	 * @param string                 $manage_url Where the visitor can manage the booking, or empty.
	 * @param DateTimeImmutable|null $from       When a rescheduled booking started before, or null.
	 * @return array{0: string, 1: string} Subject and body; the body ends with one newline.
	 */
	private function write( string $kind, Booking $booking, Calendar $calendar, string $manage_url = '', ?DateTimeImmutable $from = null ): array {
		$values = $this->values( $booking, $calendar, $manage_url, $from );
		$custom = $calendar->email_template( $kind );

		if ( null !== $custom ) {
			return array(
				Placeholders::render( $custom['subject'], $values ),
				rtrim( Placeholders::render_lines( $custom['body'], $values ) ) . "\n",
			);
		}

		$visitor                = $booking->visitor();
		list( $subject, $body ) = $this->built_in(
			$kind,
			array(
				'pending'       => $booking->is_pending(),
				'phone'         => '' !== $visitor->phone(),
				'notes'         => '' !== $visitor->notes(),
				'custom_fields' => array() !== $visitor->answers(),
				'differs'       => $this->differs( $booking, $calendar ),
				'manage_url'    => '' !== $manage_url,
				'booking_url'   => '' !== $this->bookings_url,
				'cancel_reason' => '' !== $booking->cancel_reason(),
				'from'          => null !== $from,
			)
		);

		return array( Placeholders::render( $subject, $values ), Placeholders::render( $body, $values ) . "\n" );
	}

	/**
	 * A built-in email's subject and body templates, with only the lines that apply.
	 *
	 * @param string              $kind One of Calendar::EMAIL_KINDS.
	 * @param array<string, bool> $has  What applies: `pending` (the booking awaits approval), `phone`, `notes` and
	 *                                  `custom_fields` (the visitor gave them), `differs` (it is another time where
	 *                                  the visitor is), `manage_url`, `booking_url`, `cancel_reason` and `from` (the
	 *                                  value is known).
	 * @return array{0: string, 1: string} Subject and body, without a final newline; empty for an unknown kind.
	 */
	private function built_in( string $kind, array $has ): array {
		/* translators: {visitor_date}, {visitor_time} and {visitor_timezone} are replaced with the booking's date and time in the visitor's timezone. Keep the braces. */
		$your_time = __( 'Your time: {visitor_date}, {visitor_time} ({visitor_timezone})', 'yangra-scheduling' );
		$greeting  = array(
			/* translators: {name} is replaced with the visitor's name. Keep the braces. */
			__( 'Hi {name},', 'yangra-scheduling' ),
			'',
		);
		$when      = array( '', '{calendar}', '{date}, {time} ({timezone})' );

		switch ( $kind ) {
			case NotificationQueue::ADMIN_NEW_BOOKING:
				$lines = array(
					$has['pending']
						/* translators: {calendar} is replaced with the calendar name. Keep the braces. */
						? __( 'New booking request for {calendar}. It needs your approval.', 'yangra-scheduling' )
						/* translators: {calendar} is replaced with the calendar name. Keep the braces. */
						: __( 'New booking for {calendar}.', 'yangra-scheduling' ),
					'',
					/* translators: {date}, {time} and {timezone} are replaced with the booking's date, time and timezone. Keep the braces. */
					__( 'When: {date}, {time} ({timezone})', 'yangra-scheduling' ),
				);
				$lines = array_merge( $lines, $this->visitor_lines( $has ) );
				if ( $has['differs'] ) {
					/* translators: {visitor_date}, {visitor_time} and {visitor_timezone} are replaced with the booking's date and time where the visitor is. Keep the braces. */
					$lines[] = __( 'Their time: {visitor_date}, {visitor_time} ({visitor_timezone})', 'yangra-scheduling' );
				}
				if ( $has['notes'] ) {
					$lines[] = '';
					$lines[] = __( 'Notes:', 'yangra-scheduling' );
					$lines[] = '{notes}';
				}
				if ( $has['custom_fields'] ) {
					$lines[] = '';
					$lines[] = '{custom_fields}';
				}
				if ( $has['pending'] ) {
					$lines[] = '';
					$lines[] = __( 'The time is held until you decide. The visitor is emailed either way.', 'yangra-scheduling' );
					if ( $has['booking_url'] ) {
						/* translators: {booking_url} is replaced with a link. Keep the braces. */
						$lines[] = __( 'Approve or reject it: {booking_url}', 'yangra-scheduling' );
					}
				}

				$subject = $has['pending']
					/* translators: {calendar}, {date} and {time} are replaced with the calendar name and the booking's date and time. Keep the braces. */
					? __( 'Booking request to approve: {calendar} on {date} at {time}', 'yangra-scheduling' )
					/* translators: {calendar}, {date} and {time} are replaced with the calendar name and the booking's date and time. Keep the braces. */
					: __( 'New booking: {calendar} on {date} at {time}', 'yangra-scheduling' );
				break;

			case NotificationQueue::VISITOR_CONFIRMATION:
			case NotificationQueue::VISITOR_APPROVED:
				$approved = NotificationQueue::VISITOR_APPROVED === $kind;
				$lines    = array_merge(
					$greeting,
					array(
						$approved
							? __( 'Good news: your booking request has been approved, and your booking is confirmed.', 'yangra-scheduling' )
							: __( 'Your booking is confirmed.', 'yangra-scheduling' ),
					),
					$when
				);
				if ( $has['differs'] ) {
					$lines[] = $your_time;
				}
				if ( $has['manage_url'] ) {
					$lines[] = '';
					/* translators: {manage_url} is replaced with a link. Keep the braces. */
					$lines[] = __( 'To view or cancel your booking, visit: {manage_url}', 'yangra-scheduling' );
				}
				$lines[] = '';
				$lines[] = __( 'The attached file adds this booking to your calendar.', 'yangra-scheduling' );
				$lines[] = '';
				$lines[] = '{site_name}';

				$subject = $approved
					/* translators: {calendar} and {date} are replaced with the calendar name and the booking's date. Keep the braces. */
					? __( 'Your booking is approved: {calendar} on {date}', 'yangra-scheduling' )
					/* translators: {calendar} and {date} are replaced with the calendar name and the booking's date. Keep the braces. */
					: __( 'Your booking is confirmed: {calendar} on {date}', 'yangra-scheduling' );
				break;

			case NotificationQueue::VISITOR_PENDING:
				$lines = array_merge(
					$greeting,
					array( __( 'We’ve received your booking request. It isn’t confirmed yet: we’ll email you once it has been reviewed.', 'yangra-scheduling' ) ),
					$when
				);
				if ( $has['differs'] ) {
					$lines[] = $your_time;
				}
				if ( $has['manage_url'] ) {
					$lines[] = '';
					/* translators: {manage_url} is replaced with a link. Keep the braces. */
					$lines[] = __( 'To view or cancel your request, visit: {manage_url}', 'yangra-scheduling' );
				}
				$lines[] = '';
				$lines[] = '{site_name}';

				/* translators: {calendar} and {date} are replaced with the calendar name and the booking's date. Keep the braces. */
				$subject = __( 'Booking request received: {calendar} on {date}', 'yangra-scheduling' );
				break;

			case NotificationQueue::VISITOR_REJECTED:
				$lines = array_merge(
					$greeting,
					array( __( 'Sorry, your booking request could not be accepted.', 'yangra-scheduling' ) ),
					$when
				);
				if ( $has['differs'] ) {
					$lines[] = $your_time;
				}
				$lines[] = '';
				$lines[] = __( 'You’re welcome to book another time.', 'yangra-scheduling' );
				$lines[] = '';
				$lines[] = '{site_name}';

				/* translators: {calendar} and {date} are replaced with the calendar name and the booking's date. Keep the braces. */
				$subject = __( 'Your booking request was declined: {calendar} on {date}', 'yangra-scheduling' );
				break;

			case NotificationQueue::VISITOR_REMINDER:
				$lines = array_merge(
					$greeting,
					array( __( 'This is a reminder of your upcoming booking.', 'yangra-scheduling' ) ),
					$when
				);
				if ( $has['differs'] ) {
					$lines[] = $your_time;
				}
				if ( $has['manage_url'] ) {
					$lines[] = '';
					/* translators: {manage_url} is replaced with a link. Keep the braces. */
					$lines[] = __( 'To view or cancel your booking, visit: {manage_url}', 'yangra-scheduling' );
				}
				$lines[] = '';
				$lines[] = '{site_name}';

				/* translators: {calendar}, {date} and {time} are replaced with the calendar name and the booking's date and time. Keep the braces. */
				$subject = __( 'Reminder: {calendar} on {date} at {time}', 'yangra-scheduling' );
				break;

			case NotificationQueue::ADMIN_CANCELLED:
				$lines = array_merge(
					array(
						/* translators: {calendar} is replaced with the calendar name. Keep the braces. */
						__( 'A booking for {calendar} was cancelled. The time is free again.', 'yangra-scheduling' ),
						'',
						/* translators: {date}, {time} and {timezone} are replaced with the booking's date, time and timezone. Keep the braces. */
						__( 'When: {date}, {time} ({timezone})', 'yangra-scheduling' ),
					),
					$this->visitor_lines( $has )
				);
				if ( $has['cancel_reason'] ) {
					/* translators: {cancel_reason} is replaced with why the booking was cancelled. Keep the braces. */
					$lines[] = __( 'Reason: {cancel_reason}', 'yangra-scheduling' );
				}

				/* translators: {calendar}, {date} and {time} are replaced with the calendar name and the booking's date and time. Keep the braces. */
				$subject = __( 'Booking cancelled: {calendar} on {date} at {time}', 'yangra-scheduling' );
				break;

			case NotificationQueue::VISITOR_CANCELLED:
				$lines = array_merge(
					$greeting,
					array( __( 'Your booking has been cancelled.', 'yangra-scheduling' ) ),
					$when
				);
				if ( $has['differs'] ) {
					$lines[] = $your_time;
				}
				if ( $has['cancel_reason'] ) {
					$lines[] = '';
					/* translators: {cancel_reason} is replaced with why the booking was cancelled. Keep the braces. */
					$lines[] = __( 'Reason: {cancel_reason}', 'yangra-scheduling' );
				}
				$lines[] = '';
				$lines[] = '{site_name}';

				/* translators: {calendar} and {date} are replaced with the calendar name and the booking's date. Keep the braces. */
				$subject = __( 'Your booking is cancelled: {calendar} on {date}', 'yangra-scheduling' );
				break;

			case NotificationQueue::ADMIN_RESCHEDULED:
				$lines = array(
					/* translators: {calendar} is replaced with the calendar name. Keep the braces. */
					__( 'A booking for {calendar} was moved to a new time.', 'yangra-scheduling' ),
					'',
					/* translators: {date}, {time} and {timezone} are replaced with the booking's new date, time and timezone. Keep the braces. */
					__( 'New time: {date}, {time} ({timezone})', 'yangra-scheduling' ),
				);
				if ( $has['from'] ) {
					/* translators: {previous_date} and {previous_time} are replaced with the date and start time the booking had before. Keep the braces. */
					$lines[] = __( 'Was: {previous_date} at {previous_time}', 'yangra-scheduling' );
				}
				$lines = array_merge( $lines, $this->visitor_lines( $has ) );
				if ( $has['pending'] ) {
					$lines[] = '';
					$lines[] = __( 'It is still a request that needs your approval.', 'yangra-scheduling' );
					if ( $has['booking_url'] ) {
						/* translators: {booking_url} is replaced with a link. Keep the braces. */
						$lines[] = __( 'Approve or reject it: {booking_url}', 'yangra-scheduling' );
					}
				}

				/* translators: {calendar}, {date} and {time} are replaced with the calendar name and the booking's new date and time. Keep the braces. */
				$subject = __( 'Booking rescheduled: {calendar}, now {date} at {time}', 'yangra-scheduling' );
				break;

			case NotificationQueue::VISITOR_RESCHEDULED:
				$pending = $has['pending'];
				$lines   = array_merge(
					$greeting,
					array(
						$pending
							? __( 'Your booking request has been moved to a new time. It still isn’t confirmed: we’ll email you once it has been reviewed.', 'yangra-scheduling' )
							: __( 'Your booking has been moved to a new time.', 'yangra-scheduling' ),
					),
					$when
				);
				if ( $has['differs'] ) {
					$lines[] = $your_time;
				}
				if ( $has['from'] ) {
					$lines[] = '';
					$lines[] = $has['differs']
						/* translators: {visitor_previous_date} and {visitor_previous_time} are replaced with the date and start time the booking had before, in the visitor's timezone. Keep the braces. */
						? __( 'It was: {visitor_previous_date} at {visitor_previous_time} (your time)', 'yangra-scheduling' )
						/* translators: {previous_date} and {previous_time} are replaced with the date and start time the booking had before. Keep the braces. */
						: __( 'It was: {previous_date} at {previous_time}', 'yangra-scheduling' );
				}
				if ( $has['manage_url'] ) {
					$lines[] = '';
					$lines[] = $pending
						/* translators: {manage_url} is replaced with a link. Keep the braces. */
						? __( 'To view or cancel your request, visit: {manage_url}', 'yangra-scheduling' )
						/* translators: {manage_url} is replaced with a link. Keep the braces. */
						: __( 'To view or change your booking, visit: {manage_url}', 'yangra-scheduling' );
					$lines[] = __( 'Links in earlier emails about this booking no longer work.', 'yangra-scheduling' );
				}
				if ( ! $pending ) {
					$lines[] = '';
					$lines[] = __( 'The attached file updates this booking in your calendar.', 'yangra-scheduling' );
				}
				$lines[] = '';
				$lines[] = '{site_name}';

				$subject = $pending
					/* translators: {calendar} and {date} are replaced with the calendar name and the booking's new date. Keep the braces. */
					? __( 'Your booking request has moved: {calendar} on {date}', 'yangra-scheduling' )
					/* translators: {calendar} and {date} are replaced with the calendar name and the booking's new date. Keep the braces. */
					: __( 'Your booking has moved: {calendar} on {date}', 'yangra-scheduling' );
				break;

			default:
				return array( '', '' );
		}

		return array( $subject, implode( "\n", $lines ) );
	}

	/**
	 * The admin emails' lines about the visitor: name, email, and phone when given.
	 *
	 * @param array<string, bool> $has What applies, as built_in() takes it.
	 * @return list<string>
	 */
	private function visitor_lines( array $has ): array {
		$lines = array(
			/* translators: {name} is replaced with the visitor's name. Keep the braces. */
			__( 'Name: {name}', 'yangra-scheduling' ),
			/* translators: {email} is replaced with the visitor's email. Keep the braces. */
			__( 'Email: {email}', 'yangra-scheduling' ),
		);

		if ( $has['phone'] ) {
			/* translators: {phone} is replaced with the visitor's phone number. Keep the braces. */
			$lines[] = __( 'Phone: {phone}', 'yangra-scheduling' );
		}

		return $lines;
	}

	/**
	 * Every placeholder's value for a booking.
	 *
	 * @param Booking                $booking    Booking.
	 * @param Calendar               $calendar   Its calendar.
	 * @param string                 $manage_url Where the visitor can manage the booking, or empty.
	 * @param DateTimeImmutable|null $from       When a rescheduled booking started before, or null.
	 * @return array<string, string>
	 */
	public function values( Booking $booking, Calendar $calendar, string $manage_url = '', ?DateTimeImmutable $from = null ): array {
		$visitor       = $booking->visitor();
		$theirs        = $this->visitor_timezone( $booking, $calendar );
		$calendar_zone = $calendar->timezone();
		$start_format  = $this->time_format;

		// The form's fields first, so one left unanswered reads as empty rather than as its placeholder.
		$answers = array();
		$lines   = array();
		foreach ( $calendar->form()->fields() as $field ) {
			$answers[ 'field:' . $field->key() ] = '';
		}
		foreach ( $visitor->answers() as $answer ) {
			$text                                 = AnswerText::of( $answer );
			$answers[ 'field:' . $answer->key() ] = $text;
			$lines[]                              = $answer->label() . ': ' . $text;
		}

		return array(
			'name'                  => $visitor->name(),
			'email'                 => $visitor->email(),
			'phone'                 => $visitor->phone(),
			'notes'                 => $visitor->notes(),
			'calendar'              => $calendar->name(),
			'site_name'             => $this->site_name,
			'date'                  => $this->date( $booking->start(), $calendar_zone ),
			'time'                  => $this->time_range( $booking, $calendar_zone ),
			'timezone'              => self::timezone_label( $calendar_zone ),
			'visitor_date'          => $this->date( $booking->start(), $theirs ),
			'visitor_time'          => $this->time_range( $booking, $theirs ),
			'visitor_timezone'      => self::timezone_label( $theirs ),
			'manage_url'            => $manage_url,
			'cancel_reason'         => $booking->cancel_reason(),
			'previous_date'         => null === $from ? '' : $this->date( $from, $calendar_zone ),
			'previous_time'         => null === $from ? '' : (string) wp_date( $start_format, $from->getTimestamp(), $calendar_zone ),
			'visitor_previous_date' => null === $from ? '' : $this->date( $from, $theirs ),
			'visitor_previous_time' => null === $from ? '' : (string) wp_date( $start_format, $from->getTimestamp(), $theirs ),
			'custom_fields'         => implode( "\n", $lines ),
			'status'                => self::status( $booking->status() ),
			'booking_url'           => '' === $this->bookings_url ? '' : $this->bookings_url . '&booking=' . $booking->id(),
		) + $answers;
	}

	/**
	 * A status in words.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function status( string $status ): string {
		switch ( $status ) {
			case Booking::STATUS_CONFIRMED:
				return __( 'Confirmed', 'yangra-scheduling' );
			case Booking::STATUS_PENDING:
				return __( 'Awaiting approval', 'yangra-scheduling' );
			case Booking::STATUS_CANCELLED:
				return __( 'Cancelled', 'yangra-scheduling' );
			case Booking::STATUS_REJECTED:
				return __( 'Declined', 'yangra-scheduling' );
			default:
				return $status;
		}
	}

	/**
	 * Whether the booking starts at a different wall-clock time where the visitor is than in the calendar.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return bool False when the visitor's timezone is unknown, or has the same offset then.
	 */
	private function differs( Booking $booking, Calendar $calendar ): bool {
		$start = $booking->start();

		return $start->setTimezone( $this->visitor_timezone( $booking, $calendar ) )->getOffset()
			!== $start->setTimezone( $calendar->timezone() )->getOffset();
	}

	/**
	 * The timezone the visitor saw times in, or the calendar's when unknown.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return DateTimeZone
	 */
	private function visitor_timezone( Booking $booking, Calendar $calendar ): DateTimeZone {
		$name = $booking->visitor()->timezone();

		if ( '' === $name ) {
			return $calendar->timezone();
		}

		try {
			return new DateTimeZone( $name );
		} catch ( Exception $e ) {
			return $calendar->timezone();
		}
	}

	/**
	 * A date in a timezone, in the site's format and language.
	 *
	 * @param DateTimeImmutable $time     Time.
	 * @param DateTimeZone      $timezone Timezone.
	 * @return string
	 */
	private function date( DateTimeImmutable $time, DateTimeZone $timezone ): string {
		return (string) wp_date( $this->date_format, $time->getTimestamp(), $timezone );
	}

	/**
	 * The booking's start and end times in a timezone, such as `9:30 am – 10:00 am`.
	 *
	 * @param Booking      $booking  Booking.
	 * @param DateTimeZone $timezone Timezone.
	 * @return string
	 */
	private function time_range( Booking $booking, DateTimeZone $timezone ): string {
		return wp_date( $this->time_format, $booking->start()->getTimestamp(), $timezone )
			. ' – '
			. wp_date( $this->time_format, $booking->end()->getTimestamp(), $timezone );
	}

	/**
	 * A timezone's name for people: `Asia/Kathmandu`, or `UTC+05:45` for a bare offset.
	 *
	 * @param DateTimeZone $timezone Timezone.
	 * @return string
	 */
	private static function timezone_label( DateTimeZone $timezone ): string {
		$name = $timezone->getName();

		return 1 === preg_match( '/^[+-]\d{2}:\d{2}$/', $name ) ? 'UTC' . $name : $name;
	}
}
