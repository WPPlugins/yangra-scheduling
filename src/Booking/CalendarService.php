<?php
/**
 * The calendar service.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CalendarError carries a reason; adapters escape the messages they show.

/**
 * Creates, reads and changes calendars, and owns the rules for their settings and for how many calendars an
 * edition may have. Every caller (admin REST, later importers) goes through it. No WordPress, no database.
 *
 * Settings are passed as an array with any of these keys; values may come straight from a request:
 *
 * - `name`: required, at most 191 characters.
 * - `description`: plain text.
 * - `timezone`: a timezone identifier such as `Europe/London`, or a UTC offset such as `+05:45`.
 * - `slot_minutes`: 1 to 1440. `buffer_minutes`: 0 to 1440. `capacity`: 1 to 1000.
 * - `notice_minutes`: minimum notice, 0 to 525600 (a year), and shorter than the booking window.
 * - `window_days`: booking window, 1 to 730.
 * - `phone_field`, `notes_field`: `off`, `optional` or `required`.
 * - `notification_emails`: addresses told about each new booking, a list of at most 10. Blank entries and
 *   repeats are dropped; an empty list sends no admin email.
 * - `require_login`: whether only logged-in visitors may book, in the same shapes as `consent`.
 * - `consent`: whether the form has a privacy consent checkbox the visitor must tick: a boolean, or `0`/`1`,
 *   `"0"`/`"1"`, `"true"`/`"false"`.
 * - `allow_cancel`: whether visitors may cancel through their manage link, in the same shapes as `consent`.
 * - `cancel_cutoff_hours`: visitors can cancel only until this many hours before the slot, 0 to 8760 (a year);
 *   0 means until it starts.
 * - `daily_cap`: most active bookings one day may hold, 0 to 10000; 0 means no cap.
 * - `require_approval`: whether visitors' bookings wait for the owner's approval, in the same shapes as
 *   `consent`.
 * - `allow_reschedule`: whether visitors may move their booking through their manage link, until the cancel
 *   cutoff, in the same shapes as `consent`.
 * - `daily_agenda`: whether this calendar's daily agenda email goes out, in the same shapes as `consent`.
 * - `agenda_time`: local time it goes out, "H:i" from 00:00 to 23:59, in the calendar's timezone.
 * - `report_cadence`: how often this calendar's report goes out, one of Calendar::REPORT_CADENCES.
 * - `report_admin`: whether the report still goes to the site admin while the site-wide roll-up is on, in the same
 *   shapes as `consent`.
 * - `form_fields`: custom form fields, a list of at most 20, each `{ key, type, label, help, required, options }`.
 *   `type` is one of CustomField::TYPES; `label` is required, at most 191 characters; `help` at most 500;
 *   `options` (select and radio only, required there) at most 50 distinct non-blank choices of at most 191
 *   characters. `key` is kept when sent, and must be unique and match CustomField::KEY_PATTERN; a new field sends
 *   none and gets one made from its label.
 * - `reminder_minutes`: the calendar's own reminders, a list of at most Calendar::MAX_REMINDERS offsets in minutes
 *   before the appointment, each from Calendar::MIN_REMINDER_MINUTES to Calendar::MAX_REMINDER_MINUTES. Repeats are
 *   dropped and the list is kept longest first; an empty list follows the global reminder setting.
 * - `email_templates`: the calendar's own email subjects and bodies, an object by kind (one of
 *   Calendar::EMAIL_KINDS), each `{ subject, body }`: plain text, both required, the subject one line of at most
 *   Calendar::MAX_SUBJECT_LENGTH characters, the body at most Calendar::MAX_BODY_LENGTH. An email left out uses the
 *   built-in.
 * - `after_booking`: what the visitor sees after booking, one of Calendar::AFTER_BOOKING.
 * - `after_booking_text`: the owner's message under the confirmation, plain text of at most
 *   Calendar::MAX_AFTER_BOOKING_TEXT characters; required while `after_booking` is `message`.
 * - `after_booking_url`: the page to send visitors to, http or https, with AfterBooking's placeholders; required
 *   while `after_booking` is `redirect`, and checked whenever it isn't empty. The text and address are kept
 *   whatever `after_booking` is, so switching back doesn't lose them.
 * - `color`: the colour marking the calendar's bookings in views that show several calendars, "#" and six hex
 *   digits; stored lowercase. A new calendar left without one gets Calendar::next_color(). Kept for add-ons that
 *   show it.
 * - `booking_page_id`: the page the calendar's widget is on; 0 for none. A new value must be a page the page check
 *   accepts (a published page); an unchanged one is kept even if the page has since gone. Kept for add-ons that
 *   link to it.
 * - `weekly_hours`: ranges by ISO weekday (1 = Monday … 7 = Sunday), each `["09:00", "12:00"]` or
 *   `{"start": "09:00", "end": "12:00"}`, end up to `24:00`. Ranges may touch but not overlap. A weekday left
 *   out is closed.
 *
 * Date overrides replace the weekly hours on one date in the calendar's timezone: no ranges closes the date
 * (a holiday), and ranges give it those hours instead, even on a weekday that is normally closed.
 */
final class CalendarService {

	const MAX_NAME_LENGTH = 191;
	const MAX_MINUTES     = 1440;
	const MAX_CAPACITY    = 1000;
	const MAX_NOTICE      = 525600;
	const MAX_WINDOW_DAYS = 730;
	const MAX_RECIPIENTS  = 10;
	const MAX_DAILY_CAP   = 10000;

	/**
	 * Settings a new calendar starts with, before the timezone and what the owner sends.
	 */
	const DEFAULTS = array(
		'description'         => '',
		'slot_minutes'        => 30,
		'buffer_minutes'      => 0,
		'capacity'            => 1,
		'notice_minutes'      => Calendar::DEFAULT_NOTICE_MINUTES,
		'window_days'         => Calendar::DEFAULT_WINDOW_DAYS,
		'phone_field'         => BookingForm::OPTIONAL,
		'notes_field'         => BookingForm::OPTIONAL,
		'consent'             => false,
		'require_login'       => false,
		'allow_cancel'        => true,
		'cancel_cutoff_hours' => 0,
		'daily_cap'           => 0,
		'require_approval'    => false,
		'allow_reschedule'    => false,
		'form_fields'         => array(),
		'daily_agenda'        => true,
		'agenda_time'         => Calendar::DEFAULT_AGENDA_TIME,
		'report_cadence'      => Calendar::REPORT_WEEKLY,
		'report_admin'        => false,
		'reminder_minutes'    => array(),
		'email_templates'     => array(),
		'after_booking'       => Calendar::AFTER_CONFIRMATION,
		'after_booking_text'  => '',
		'after_booking_url'   => '',
		'booking_page_id'     => 0,
	);

	/**
	 * A wall-clock time from 00:00 to 24:00.
	 */
	const TIME_PATTERN = '/^(?:(?:[01]\d|2[0-3]):[0-5]\d|24:00)$/';

	/**
	 * A UTC offset, as WordPress gives for sites set to one.
	 */
	const OFFSET_PATTERN = '/^[+-](?:0\d|1[0-4]):[0-5]\d$/';

	/**
	 * A date, "Y-m-d".
	 */
	const DATE_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})$/';

	/**
	 * Storage.
	 *
	 * @var CalendarStore
	 */
	private $store;

	/**
	 * Timezone a new calendar starts in.
	 *
	 * @var DateTimeZone
	 */
	private $default_timezone;

	/**
	 * Address a new calendar sends its booking emails to: the site admin's.
	 *
	 * @var string
	 */
	private $admin_email;

	/**
	 * Whether a page ID may be a calendar's booking page.
	 *
	 * @var callable(int): bool
	 */
	private $page_check;

	/**
	 * Constructor.
	 *
	 * @param CalendarStore $store            Storage.
	 * @param DateTimeZone  $default_timezone Timezone a new calendar starts in: the site's.
	 * @param string        $admin_email      Address a new calendar sends its booking emails to; none when empty.
	 * @param callable|null $page_check       Whether a page ID may be a booking page (a published page); any
	 *                                        positive ID when null.
	 * @phpstan-param (callable(int): bool)|null $page_check
	 */
	public function __construct( CalendarStore $store, DateTimeZone $default_timezone, string $admin_email = '', ?callable $page_check = null ) {
		$this->store            = $store;
		$this->default_timezone = $default_timezone;
		$this->admin_email      = $admin_email;
		$this->page_check       = $page_check ?? static function ( int $id ): bool {
			return $id > 0;
		};
	}

	/**
	 * Every calendar.
	 *
	 * @return list<Calendar> In ID order.
	 */
	public function all(): array {
		return $this->store->all_calendars();
	}

	/**
	 * Finds a calendar.
	 *
	 * @param int $id Calendar ID.
	 * @return Calendar
	 * @throws CalendarError NOT_FOUND.
	 */
	public function get( int $id ): Calendar {
		$calendar = $this->store->find_calendar( $id );

		if ( null === $calendar ) {
			throw new CalendarError( CalendarError::NOT_FOUND );
		}

		return $calendar;
	}

	/**
	 * Creates a calendar. Settings left out take the defaults: the site's timezone, 30-minute slots, no
	 * buffer, one seat, Monday to Friday 9:00–17:00, an hour's notice, a 60-day window, optional phone and notes,
	 * no consent checkbox, guests may book, visitors may cancel until the slot starts, booking emails go to the
	 * site admin, and the palette colour fewest calendars have.
	 *
	 * @param array<string, mixed> $settings Settings; `name` is required.
	 * @return Calendar The stored calendar.
	 * @throws CalendarError VALIDATION_FAILED.
	 */
	public function create( array $settings ): Calendar {
		$defaults = self::DEFAULTS + array(
			'name'                => '',
			'timezone'            => $this->default_timezone->getName(),
			'weekly_hours'        => Calendar::default_weekly_hours(),
			'notification_emails' => '' === $this->admin_email ? array() : array( $this->admin_email ),
			'color'               => Calendar::next_color(
				array_map(
					static function ( Calendar $calendar ): string {
						return $calendar->color();
					},
					$this->store->all_calendars()
				)
			),
		);

		return $this->store->insert_calendar( $this->build( 0, $settings + $defaults, null ) );
	}

	/**
	 * Changes a calendar's settings. Settings left out keep their values. Nothing is saved unless every
	 * setting is valid.
	 *
	 * @param int                  $id       Calendar ID.
	 * @param array<string, mixed> $settings Settings to change.
	 * @return Calendar The stored calendar.
	 * @throws CalendarError NOT_FOUND or VALIDATION_FAILED.
	 */
	public function update( int $id, array $settings ): Calendar {
		$current  = $this->get( $id );
		$calendar = $this->build( $id, $settings + self::settings_of( $current ), $current );

		$this->store->update_calendar( $calendar );

		return $calendar;
	}

	/**
	 * Every date override of a calendar.
	 *
	 * @param int $id Calendar ID.
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by date ("Y-m-d"), in date order; an empty
	 *                                                          list means closed.
	 * @throws CalendarError NOT_FOUND.
	 */
	public function overrides( int $id ): array {
		$this->get( $id );

		return $this->store->all_overrides( $id );
	}

	/**
	 * Adds or replaces the override for one date. Bookings already made are never changed, but those the new
	 * hours leave off the schedule are returned so the owner can be warned.
	 *
	 * @param int   $id     Calendar ID.
	 * @param mixed $date   Date, "Y-m-d", in the calendar's timezone.
	 * @param mixed $ranges Ranges, in either shape weekly hours accept; an empty list closes the date.
	 * @return list<Booking> Active bookings on that date that no longer start on a slot, in start order.
	 * @throws CalendarError NOT_FOUND, or VALIDATION_FAILED with `date` (`invalid`) or `ranges` (`invalid`,
	 *                       `inverted` or `overlap`).
	 */
	public function set_override( int $id, $date, $ranges ): array {
		$calendar = $this->get( $id );
		$day      = self::date( $date );
		$parsed   = self::ranges( $ranges );
		$errors   = array();

		if ( null === $day ) {
			$errors['date'] = 'invalid';
		}
		if ( is_string( $parsed ) ) {
			$errors['ranges'] = $parsed;
		}
		if ( null === $day || is_string( $parsed ) ) {
			throw new CalendarError( CalendarError::VALIDATION_FAILED, $errors );
		}

		$this->store->save_override( $id, $day, $parsed );

		return $this->off_schedule( $calendar, $day, array( $day => $parsed ) );
	}

	/**
	 * Removes the override for one date, so the weekly hours apply again. Removing one that doesn't exist is
	 * not an error.
	 *
	 * @param int   $id   Calendar ID.
	 * @param mixed $date Date, "Y-m-d", in the calendar's timezone.
	 * @return list<Booking> Active bookings on that date the weekly hours leave off the schedule, in start order.
	 * @throws CalendarError NOT_FOUND, or VALIDATION_FAILED with `date` (`invalid`).
	 */
	public function remove_override( int $id, $date ): array {
		$calendar = $this->get( $id );
		$day      = self::date( $date );

		if ( null === $day ) {
			throw new CalendarError( CalendarError::VALIDATION_FAILED, array( 'date' => 'invalid' ) );
		}

		$this->store->delete_override( $id, $day );

		return $this->off_schedule( $calendar, $day, array() );
	}

	/**
	 * Active bookings on a date whose start is not one of the date's slots.
	 *
	 * @param Calendar                                         $calendar  Calendar.
	 * @param string                                           $day       Date, "Y-m-d".
	 * @param array<string, list<array{0: string, 1: string}>> $overrides The date's override, if it has one.
	 * @return list<Booking>
	 */
	private function off_schedule( Calendar $calendar, string $day, array $overrides ): array {
		$utc    = new DateTimeZone( 'UTC' );
		$next   = ( new DateTimeImmutable( $day, $utc ) )->modify( '+1 day' )->format( 'Y-m-d' );
		$from   = new DateTimeImmutable( $day, $calendar->timezone() );
		$to     = new DateTimeImmutable( $next, $calendar->timezone() );
		$starts = array();

		foreach ( ( new SlotGenerator() )->generate( $calendar, $from, $to, $overrides ) as $slot ) {
			$starts[ $slot->start()->getTimestamp() ] = true;
		}

		return array_values(
			array_filter(
				$this->store->active_bookings( $calendar->id(), $from, $to ),
				static function ( Booking $booking ) use ( $starts ): bool {
					return ! isset( $starts[ $booking->start()->getTimestamp() ] );
				}
			)
		);
	}

	/**
	 * Validates complete settings and builds the calendar.
	 *
	 * @param int                  $id       Calendar ID, 0 when new.
	 * @param array<string, mixed> $settings Every setting.
	 * @param Calendar|null        $current  The calendar being changed, if any.
	 * @return Calendar
	 * @throws CalendarError VALIDATION_FAILED, listing every problem.
	 */
	private function build( int $id, array $settings, ?Calendar $current ): Calendar {
		$errors = array();

		$name = $settings['name'];
		if ( ! is_string( $name ) ) {
			$errors['name'] = 'invalid';
		} else {
			$name = trim( $name );
			if ( '' === $name ) {
				$errors['name'] = 'required';
			} elseif ( mb_strlen( $name ) > self::MAX_NAME_LENGTH ) {
				$errors['name'] = 'too_long';
			}
		}

		$description = $settings['description'];
		if ( ! is_string( $description ) ) {
			$errors['description'] = 'invalid';
		}

		$timezone = $this->timezone( $settings['timezone'], $current );
		if ( null === $timezone ) {
			$errors['timezone'] = 'invalid';
		}

		$numbers = array(
			'slot_minutes'        => array( 1, self::MAX_MINUTES ),
			'buffer_minutes'      => array( 0, self::MAX_MINUTES ),
			'capacity'            => array( 1, self::MAX_CAPACITY ),
			'notice_minutes'      => array( 0, self::MAX_NOTICE ),
			'window_days'         => array( 1, self::MAX_WINDOW_DAYS ),
			'cancel_cutoff_hours' => array( 0, Calendar::MAX_CANCEL_CUTOFF_HOURS ),
			'daily_cap'           => array( 0, self::MAX_DAILY_CAP ),
		);
		$values  = array();
		foreach ( $numbers as $field => list( $min, $max ) ) {
			$value = self::integer( $settings[ $field ] );
			if ( null === $value ) {
				$errors[ $field ] = 'invalid';
			} elseif ( $value < $min || $value > $max ) {
				$errors[ $field ] = 'out_of_range';
			}
			$values[ $field ] = (int) $value;
		}

		if ( ! isset( $errors['notice_minutes'] ) && ! isset( $errors['window_days'] )
			&& $values['notice_minutes'] >= $values['window_days'] * 1440 ) {
			$errors['notice_minutes'] = 'beyond_window';
		}

		$hours = self::weekly_hours( $settings['weekly_hours'], $errors );

		$modes = array();
		foreach ( array( 'phone_field', 'notes_field' ) as $field ) {
			$modes[ $field ] = $settings[ $field ];
			if ( ! in_array( $modes[ $field ], BookingForm::MODES, true ) ) {
				$errors[ $field ] = 'invalid';
			}
		}

		$consent = self::boolean( $settings['consent'] );
		if ( null === $consent ) {
			$errors['consent'] = 'invalid';
		}

		$require_login = self::boolean( $settings['require_login'] );
		if ( null === $require_login ) {
			$errors['require_login'] = 'invalid';
		}

		$allow_cancel = self::boolean( $settings['allow_cancel'] );
		if ( null === $allow_cancel ) {
			$errors['allow_cancel'] = 'invalid';
		}

		$require_approval = self::boolean( $settings['require_approval'] );
		if ( null === $require_approval ) {
			$errors['require_approval'] = 'invalid';
		}

		$allow_reschedule = self::boolean( $settings['allow_reschedule'] );
		if ( null === $allow_reschedule ) {
			$errors['allow_reschedule'] = 'invalid';
		}

		$daily_agenda = self::boolean( $settings['daily_agenda'] );
		if ( null === $daily_agenda ) {
			$errors['daily_agenda'] = 'invalid';
		}

		$agenda_time = $settings['agenda_time'];
		if ( ! is_string( $agenda_time ) || ! preg_match( Calendar::AGENDA_TIME_PATTERN, $agenda_time ) ) {
			$errors['agenda_time'] = 'invalid';
		}

		$report_cadence = $settings['report_cadence'];
		if ( ! is_string( $report_cadence ) || ! in_array( $report_cadence, Calendar::REPORT_CADENCES, true ) ) {
			$errors['report_cadence'] = 'invalid';
		}

		$report_admin = self::boolean( $settings['report_admin'] );
		if ( null === $report_admin ) {
			$errors['report_admin'] = 'invalid';
		}

		$recipients = self::recipients( $settings['notification_emails'], $errors );

		$fields = self::custom_fields( $settings['form_fields'], $errors );

		$reminders = self::reminder_minutes( $settings['reminder_minutes'], $errors );

		$templates = self::email_templates( $settings['email_templates'], $errors );

		$after = self::after_booking( $settings, $errors );

		$color = $settings['color'];
		if ( ! is_string( $color ) || ! preg_match( Calendar::COLOR_PATTERN, strtolower( trim( $color ) ) ) ) {
			$errors['color'] = 'invalid';
		}

		$page_id = self::integer( $settings['booking_page_id'] );
		if ( null === $page_id || $page_id < 0 ) {
			$errors['booking_page_id'] = 'invalid';
		} elseif ( $page_id > 0 && ( null === $current || $current->booking_page_id() !== $page_id ) && ! ( $this->page_check )( $page_id ) ) {
			$errors['booking_page_id'] = 'not_published';
		}

		if ( $errors || null === $timezone ) {
			throw new CalendarError( CalendarError::VALIDATION_FAILED, $errors );
		}

		return new Calendar(
			$id,
			(string) $name,
			trim( (string) $description ),
			$timezone,
			$values['slot_minutes'],
			$values['buffer_minutes'],
			$values['capacity'],
			$hours,
			$values['notice_minutes'],
			$values['window_days'],
			new BookingForm( (string) $modes['phone_field'], (string) $modes['notes_field'], (bool) $consent, $fields ),
			(bool) $require_login,
			$recipients,
			(bool) $allow_cancel,
			$values['cancel_cutoff_hours'],
			$values['daily_cap'],
			(bool) $require_approval,
			(bool) $allow_reschedule,
			(bool) $daily_agenda,
			(string) $agenda_time,
			(string) $report_cadence,
			(bool) $report_admin,
			$reminders,
			$templates,
			$after['after_booking'],
			$after['after_booking_text'],
			$after['after_booking_url'],
			strtolower( trim( (string) $color ) ),
			(int) $page_id
		);
	}

	/**
	 * Parses a timezone: a current identifier, a UTC offset, or the calendar's own unchanged timezone (which
	 * may be an older identifier PHP still knows).
	 *
	 * @param mixed         $value   Submitted value.
	 * @param Calendar|null $current The calendar being changed, if any.
	 * @return DateTimeZone|null Null when it isn't one.
	 */
	private function timezone( $value, ?Calendar $current ): ?DateTimeZone {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = trim( $value );
		$known = in_array( $value, DateTimeZone::listIdentifiers(), true )
			|| 1 === preg_match( self::OFFSET_PATTERN, $value )
			|| ( null !== $current && $current->timezone()->getName() === $value );

		return $known ? new DateTimeZone( $value ) : null;
	}

	/**
	 * Parses a whole number from an int or a string of digits.
	 *
	 * @param mixed $value Submitted value.
	 * @return int|null Null when it isn't a whole number.
	 */
	private static function integer( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) && 1 === preg_match( '/^\s*-?\d{1,9}\s*$/', $value ) ) {
			return (int) $value;
		}

		return null;
	}

	/**
	 * Parses the notification addresses: trims them and drops blanks and repeats (ignoring case). Records
	 * problems in `$errors`: `notification_emails` (`invalid` when the shape is wrong, `too_many` past
	 * MAX_RECIPIENTS), otherwise `notification_emails.<index>` (`invalid`) for each bad address, by its position
	 * in the submitted list.
	 *
	 * @param mixed                 $value  Submitted value.
	 * @param array<string, string> $errors Problems so far; added to.
	 * @return list<string>
	 */
	private static function recipients( $value, array &$errors ): array {
		if ( ! is_array( $value ) ) {
			$errors['notification_emails'] = 'invalid';
			return array();
		}

		$emails = array();

		foreach ( array_values( $value ) as $index => $email ) {
			if ( ! is_string( $email ) ) {
				$errors[ 'notification_emails.' . $index ] = 'invalid';
				continue;
			}

			$email = trim( $email );
			if ( '' === $email ) {
				continue;
			}
			if ( false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
				$errors[ 'notification_emails.' . $index ] = 'invalid';
				continue;
			}

			$emails[ strtolower( $email ) ] = $emails[ strtolower( $email ) ] ?? $email;
		}

		if ( count( $emails ) > self::MAX_RECIPIENTS ) {
			$errors['notification_emails'] = 'too_many';
		}

		return array_values( $emails );
	}

	/**
	 * Parses the calendar's own reminder offsets. Records problems in `$errors`: `reminder_minutes` (`invalid` when
	 * it isn't a list, `too_many` past Calendar::MAX_REMINDERS once repeats are dropped), and
	 * `reminder_minutes.<index>` (`invalid` for an entry that isn't a whole number, `out_of_range`).
	 *
	 * @param mixed                 $value  Submitted value.
	 * @param array<string, string> $errors Problems so far; added to.
	 * @return list<int> Longest first, without repeats.
	 */
	private static function reminder_minutes( $value, array &$errors ): array {
		if ( ! is_array( $value ) ) {
			$errors['reminder_minutes'] = 'invalid';
			return array();
		}

		$minutes = array();
		foreach ( array_values( $value ) as $index => $entry ) {
			$number = self::integer( $entry );
			if ( null === $number ) {
				$errors[ 'reminder_minutes.' . $index ] = 'invalid';
			} elseif ( $number < Calendar::MIN_REMINDER_MINUTES || $number > Calendar::MAX_REMINDER_MINUTES ) {
				$errors[ 'reminder_minutes.' . $index ] = 'out_of_range';
			} else {
				$minutes[ $number ] = $number;
			}
		}

		if ( count( $minutes ) > Calendar::MAX_REMINDERS ) {
			$errors['reminder_minutes'] = 'too_many';
		}

		rsort( $minutes );

		return $minutes;
	}

	/**
	 * Parses the calendar's own email templates. Line endings become "\n" and the subject is trimmed. Records
	 * problems in `$errors`: `email_templates` (`invalid` when it isn't an object), `email_templates.<kind>`
	 * (`invalid` for an unknown kind or an entry that isn't `{ subject, body }`), and
	 * `email_templates.<kind>.subject` / `.body` (`required`, `too_long`; `invalid` for a subject on several lines).
	 *
	 * @param mixed                 $value  Submitted value.
	 * @param array<string, string> $errors Problems so far; added to.
	 * @return array<string, array{subject: string, body: string}> In Calendar::EMAIL_KINDS order.
	 */
	private static function email_templates( $value, array &$errors ): array {
		if ( ! is_array( $value ) ) {
			$errors['email_templates'] = 'invalid';
			return array();
		}

		$templates = array();
		foreach ( $value as $kind => $entry ) {
			$key = 'email_templates.' . $kind;
			if ( ! in_array( $kind, Calendar::EMAIL_KINDS, true ) || ! is_array( $entry )
				|| ! isset( $entry['subject'], $entry['body'] ) || ! is_string( $entry['subject'] ) || ! is_string( $entry['body'] ) ) {
				$errors[ $key ] = 'invalid';
				continue;
			}

			$subject = trim( str_replace( "\r\n", "\n", $entry['subject'] ) );
			$body    = str_replace( array( "\r\n", "\r" ), "\n", $entry['body'] );

			if ( '' === $subject ) {
				$errors[ $key . '.subject' ] = 'required';
			} elseif ( false !== strpbrk( $subject, "\r\n" ) ) {
				$errors[ $key . '.subject' ] = 'invalid';
			} elseif ( mb_strlen( $subject ) > Calendar::MAX_SUBJECT_LENGTH ) {
				$errors[ $key . '.subject' ] = 'too_long';
			}

			if ( '' === trim( $body ) ) {
				$errors[ $key . '.body' ] = 'required';
			} elseif ( mb_strlen( $body ) > Calendar::MAX_BODY_LENGTH ) {
				$errors[ $key . '.body' ] = 'too_long';
			}

			$templates[ $kind ] = array(
				'subject' => $subject,
				'body'    => $body,
			);
		}

		$ordered = array();
		foreach ( Calendar::EMAIL_KINDS as $kind ) {
			if ( isset( $templates[ $kind ] ) ) {
				$ordered[ $kind ] = $templates[ $kind ];
			}
		}

		return $ordered;
	}

	/**
	 * Parses what the visitor sees after booking. Records problems in `$errors`: `after_booking` (`invalid`),
	 * `after_booking_text` (`invalid`, `too_long`, or `required` when the message is chosen but blank) and
	 * `after_booking_url` (`invalid`, or `required` when the redirect is chosen but blank).
	 *
	 * @param array<string, mixed>  $settings Every setting.
	 * @param array<string, string> $errors   Problems so far; added to.
	 * @return array{after_booking: string, after_booking_text: string, after_booking_url: string}
	 */
	private static function after_booking( array $settings, array &$errors ): array {
		$choice = $settings['after_booking'];
		if ( ! is_string( $choice ) || ! in_array( $choice, Calendar::AFTER_BOOKING, true ) ) {
			$errors['after_booking'] = 'invalid';
			$choice                  = Calendar::AFTER_CONFIRMATION;
		}

		$text = $settings['after_booking_text'];
		if ( ! is_string( $text ) ) {
			$errors['after_booking_text'] = 'invalid';
			$text                         = '';
		}
		$text = trim( str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		if ( mb_strlen( $text ) > Calendar::MAX_AFTER_BOOKING_TEXT ) {
			$errors['after_booking_text'] = 'too_long';
		} elseif ( '' === $text && Calendar::AFTER_MESSAGE === $choice ) {
			$errors['after_booking_text'] = 'required';
		}

		$url = $settings['after_booking_url'];
		if ( ! is_string( $url ) ) {
			$errors['after_booking_url'] = 'invalid';
			$url                         = '';
		}
		$url = trim( $url );
		if ( '' === $url ) {
			if ( Calendar::AFTER_REDIRECT === $choice ) {
				$errors['after_booking_url'] = 'required';
			}
		} elseif ( ! AfterBooking::is_valid_url( $url ) ) {
			$errors['after_booking_url'] = 'invalid';
		}

		return array(
			'after_booking'      => $choice,
			'after_booking_text' => $text,
			'after_booking_url'  => $url,
		);
	}

	/**
	 * Parses the custom form fields. Records problems in `$errors`: `form_fields` (`invalid` when the shape is wrong,
	 * `too_many` past CustomField::MAX_FIELDS), otherwise `form_fields.<index>` (`invalid`) for an entry that isn't
	 * a field, and `form_fields.<index>.<part>` for a bad part: `type` (`invalid`), `label` (`required`,
	 * `too_long`), `help` (`too_long`), `required` (`invalid`), `options` (`required`, `too_many`, `too_long`) or
	 * `key` (`invalid`, `duplicate`). Fields sent without a key get one made from their label, after the keys sent,
	 * with a number added when it is taken.
	 *
	 * @param mixed                 $value  Submitted value.
	 * @param array<string, string> $errors Problems so far; added to.
	 * @return list<CustomField>
	 */
	private static function custom_fields( $value, array &$errors ): array {
		if ( ! is_array( $value ) || ( array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
			$errors['form_fields'] = 'invalid';
			return array();
		}
		if ( count( $value ) > CustomField::MAX_FIELDS ) {
			$errors['form_fields'] = 'too_many';
			return array();
		}

		$parsed = array();
		$taken  = array();

		foreach ( $value as $index => $field ) {
			$at = 'form_fields.' . $index;

			if ( ! is_array( $field ) ) {
				$errors[ $at ] = 'invalid';
				continue;
			}

			$type = $field['type'] ?? null;
			if ( ! in_array( $type, CustomField::TYPES, true ) ) {
				$errors[ $at . '.type' ] = 'invalid';
				$type                    = CustomField::TEXT;
			}

			$label = $field['label'] ?? '';
			$label = is_string( $label ) ? trim( $label ) : '';
			if ( '' === $label ) {
				$errors[ $at . '.label' ] = 'required';
			} elseif ( mb_strlen( $label ) > CustomField::MAX_LABEL_LENGTH ) {
				$errors[ $at . '.label' ] = 'too_long';
			}

			$help = $field['help'] ?? '';
			$help = is_string( $help ) ? trim( $help ) : '';
			if ( mb_strlen( $help ) > CustomField::MAX_HELP_LENGTH ) {
				$errors[ $at . '.help' ] = 'too_long';
			}

			$required = self::boolean( $field['required'] ?? false );
			if ( null === $required ) {
				$errors[ $at . '.required' ] = 'invalid';
			}

			$options = array();
			if ( in_array( $type, CustomField::CHOICE_TYPES, true ) ) {
				$options = self::options( $field['options'] ?? array(), $at . '.options', $errors );
			}

			$key = $field['key'] ?? '';
			if ( ! is_string( $key ) ) {
				$errors[ $at . '.key' ] = 'invalid';
				$key                    = '';
			} elseif ( '' !== $key ) {
				if ( 1 !== preg_match( CustomField::KEY_PATTERN, $key ) ) {
					$errors[ $at . '.key' ] = 'invalid';
				} elseif ( isset( $taken[ $key ] ) ) {
					$errors[ $at . '.key' ] = 'duplicate';
				}
				$taken[ $key ] = true;
			}

			$parsed[ $index ] = array( $key, (string) $type, $label, $help, (bool) $required, $options );
		}

		$fields = array();
		foreach ( $parsed as list( $key, $type, $label, $help, $required, $options ) ) {
			if ( '' === $key ) {
				$base = CustomField::key_from_label( $label );
				$key  = $base;
				for ( $n = 2; isset( $taken[ $key ] ); $n++ ) {
					$key = $base . '_' . $n;
				}
				$taken[ $key ] = true;
			}

			$fields[] = new CustomField( $key, $type, $label, $help, $required, $options );
		}

		return $fields;
	}

	/**
	 * Parses a select or radio field's options: trims them and drops blanks and repeats. Records the problem under
	 * `$at`: `invalid` when the shape is wrong, `required` when none are left, `too_many` past
	 * CustomField::MAX_OPTIONS, or `too_long` when one is longer than CustomField::MAX_LABEL_LENGTH.
	 *
	 * @param mixed                 $value  Submitted value.
	 * @param string                $at     Error key.
	 * @param array<string, string> $errors Problems so far; added to.
	 * @return list<string>
	 */
	private static function options( $value, string $at, array &$errors ): array {
		if ( ! is_array( $value ) ) {
			$errors[ $at ] = 'invalid';
			return array();
		}

		$options = array();
		foreach ( $value as $option ) {
			if ( ! is_string( $option ) ) {
				$errors[ $at ] = 'invalid';
				return array();
			}

			$option = trim( $option );
			if ( '' === $option ) {
				continue;
			}
			if ( mb_strlen( $option ) > CustomField::MAX_LABEL_LENGTH ) {
				$errors[ $at ] = 'too_long';
			}
			$options[ $option ] = true;
		}

		if ( array() === $options ) {
			$errors[ $at ] = 'required';
		} elseif ( count( $options ) > CustomField::MAX_OPTIONS ) {
			$errors[ $at ] = 'too_many';
		}

		return array_map( 'strval', array_keys( $options ) );
	}

	/**
	 * Parses a yes or no from a boolean, 0 or 1, or the strings "0", "1", "true" and "false".
	 *
	 * @param mixed $value Submitted value.
	 * @return bool|null Null when it isn't one.
	 */
	private static function boolean( $value ): ?bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		$known = array(
			'1'     => true,
			'0'     => false,
			'true'  => true,
			'false' => false,
		);

		return ( is_int( $value ) || is_string( $value ) ) ? ( $known[ (string) $value ] ?? null ) : null;
	}

	/**
	 * Parses weekly hours, sorting each weekday's ranges. Records problems in `$errors`: `weekly_hours` when
	 * the shape is wrong, otherwise `weekly_hours.<weekday>`.
	 *
	 * @param mixed                 $value  Submitted value.
	 * @param array<string, string> $errors Problems so far; added to.
	 * @return array<int, list<array{0: string, 1: string}>> Open weekdays only.
	 */
	private static function weekly_hours( $value, array &$errors ): array {
		if ( ! is_array( $value ) ) {
			$errors['weekly_hours'] = 'invalid';
			return array();
		}

		$hours = array();

		foreach ( $value as $weekday => $ranges ) {
			$weekday = self::integer( (string) $weekday );

			if ( null === $weekday || $weekday < 1 || $weekday > 7 || ! is_array( $ranges ) ) {
				$errors                 = array_filter(
					$errors,
					static function ( string $field ): bool {
						return 0 !== strpos( $field, 'weekly_hours.' );
					},
					ARRAY_FILTER_USE_KEY
				);
				$errors['weekly_hours'] = 'invalid';
				return array();
			}

			$parsed = self::ranges( $ranges );

			if ( is_string( $parsed ) ) {
				$errors[ 'weekly_hours.' . $weekday ] = $parsed;
				continue;
			}

			if ( $parsed ) {
				$hours[ $weekday ] = $parsed;
			}
		}

		ksort( $hours );

		return $hours;
	}

	/**
	 * Parses one day's ranges and sorts them. Ranges may touch but not overlap.
	 *
	 * @param mixed $ranges List of ranges.
	 * @return list<array{0: string, 1: string}>|string The ranges in order, or the problem: `invalid`,
	 *                                                  `inverted` or `overlap`.
	 */
	private static function ranges( $ranges ) {
		if ( ! is_array( $ranges ) ) {
			return 'invalid';
		}

		$parsed = array();

		foreach ( $ranges as $range ) {
			$range = self::range( $range );

			if ( null === $range ) {
				return 'invalid';
			}
			$parsed[] = $range;
		}

		usort(
			$parsed,
			static function ( array $a, array $b ): int {
				return strcmp( $a[0], $b[0] );
			}
		);

		foreach ( $parsed as $range ) {
			if ( $range[0] >= $range[1] ) {
				return 'inverted';
			}
		}

		foreach ( $parsed as $index => $range ) {
			if ( $index > 0 && $range[0] < $parsed[ $index - 1 ][1] ) {
				return 'overlap';
			}
		}

		return $parsed;
	}

	/**
	 * Parses a date.
	 *
	 * @param mixed $value Submitted value.
	 * @return string|null The date, "Y-m-d", or null when it isn't a real one.
	 */
	private static function date( $value ): ?string {
		if ( ! is_string( $value ) || 1 !== preg_match( self::DATE_PATTERN, $value, $parts ) ) {
			return null;
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) && (int) $parts[1] >= 1970 ? $value : null;
	}

	/**
	 * Parses one range.
	 *
	 * @param mixed $range `["09:00", "12:00"]` or `{"start": "09:00", "end": "12:00"}`.
	 * @return array{0: string, 1: string}|null Null when it isn't a range of valid times.
	 */
	private static function range( $range ): ?array {
		if ( ! is_array( $range ) ) {
			return null;
		}

		$start = $range['start'] ?? $range[0] ?? null;
		$end   = $range['end'] ?? $range[1] ?? null;

		if ( ! is_string( $start ) || ! is_string( $end )
			|| 1 !== preg_match( self::TIME_PATTERN, $start ) || 1 !== preg_match( self::TIME_PATTERN, $end ) ) {
			return null;
		}

		return array( $start, $end );
	}

	/**
	 * A calendar's settings, in the shape update() accepts.
	 *
	 * @param Calendar $calendar Calendar.
	 * @return array<string, mixed>
	 */
	private static function settings_of( Calendar $calendar ): array {
		return array(
			'name'                => $calendar->name(),
			'description'         => $calendar->description(),
			'timezone'            => $calendar->timezone()->getName(),
			'slot_minutes'        => $calendar->slot_minutes(),
			'buffer_minutes'      => $calendar->buffer_minutes(),
			'capacity'            => $calendar->capacity(),
			'weekly_hours'        => $calendar->weekly_hours(),
			'notice_minutes'      => $calendar->notice_minutes(),
			'window_days'         => $calendar->window_days(),
			'phone_field'         => $calendar->form()->phone(),
			'notes_field'         => $calendar->form()->notes(),
			'consent'             => $calendar->form()->consent(),
			'require_login'       => $calendar->requires_login(),
			'notification_emails' => $calendar->notification_emails(),
			'allow_cancel'        => $calendar->allows_cancel(),
			'cancel_cutoff_hours' => $calendar->cancel_cutoff_hours(),
			'daily_cap'           => $calendar->daily_cap(),
			'require_approval'    => $calendar->requires_approval(),
			'allow_reschedule'    => $calendar->allows_reschedule(),
			'form_fields'         => array_map(
				static function ( CustomField $field ): array {
					return $field->to_array();
				},
				$calendar->form()->fields()
			),
			'daily_agenda'        => $calendar->sends_daily_agenda(),
			'agenda_time'         => $calendar->agenda_time(),
			'report_cadence'      => $calendar->report_cadence(),
			'report_admin'        => $calendar->reports_to_admin(),
			'reminder_minutes'    => $calendar->reminder_minutes(),
			'email_templates'     => $calendar->email_templates(),
			'after_booking'       => $calendar->after_booking(),
			'after_booking_text'  => $calendar->after_booking_text(),
			'after_booking_url'   => $calendar->after_booking_url(),
			'color'               => $calendar->color(),
			'booking_page_id'     => $calendar->booking_page_id(),
		);
	}
}
