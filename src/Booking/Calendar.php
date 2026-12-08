<?php
/**
 * A bookable calendar.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * A calendar's identity and the settings slots are generated from. Immutable.
 */
final class Calendar {

	/**
	 * Minimum notice a new calendar starts with, in minutes.
	 */
	const DEFAULT_NOTICE_MINUTES = 60;

	/**
	 * Booking window a new calendar starts with, in days.
	 */
	const DEFAULT_WINDOW_DAYS = 60;

	/**
	 * Longest cancellation cutoff, in hours: a year.
	 */
	const MAX_CANCEL_CUTOFF_HOURS = 8760;

	/**
	 * Local time the daily agenda goes out unless the owner chose another, "H:i".
	 */
	const DEFAULT_AGENDA_TIME = '07:00';

	/**
	 * A daily agenda time, "H:i", from 00:00 to 23:59.
	 */
	const AGENDA_TIME_PATTERN = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';

	/**
	 * Report cadences: no report, or one a day, week or month.
	 */
	const REPORT_OFF     = 'off';
	const REPORT_DAILY   = 'daily';
	const REPORT_WEEKLY  = 'weekly';
	const REPORT_MONTHLY = 'monthly';

	/**
	 * Every report cadence.
	 */
	const REPORT_CADENCES = array( self::REPORT_OFF, self::REPORT_DAILY, self::REPORT_WEEKLY, self::REPORT_MONTHLY );

	/**
	 * Most reminders a calendar's own schedule may have.
	 */
	const MAX_REMINDERS = 5;

	/**
	 * Fewest minutes before the appointment a reminder may go out.
	 */
	const MIN_REMINDER_MINUTES = 5;

	/**
	 * Most minutes before the appointment a reminder may go out: 30 days.
	 */
	const MAX_REMINDER_MINUTES = 43200;

	/**
	 * The emails whose subject and body a calendar may replace, named as the email jobs name them.
	 */
	const EMAIL_KINDS = array(
		'admin_new_booking',
		'visitor_confirmation',
		'visitor_pending',
		'visitor_approved',
		'visitor_rejected',
		'visitor_reminder',
		'admin_cancelled',
		'visitor_cancelled',
		'admin_rescheduled',
		'visitor_rescheduled',
	);

	/**
	 * Longest custom email subject.
	 */
	const MAX_SUBJECT_LENGTH = 255;

	/**
	 * Longest custom email body.
	 */
	const MAX_BODY_LENGTH = 10000;

	/**
	 * What the visitor sees after booking: the built-in confirmation, the confirmation with the owner's message
	 * under it, or another page.
	 */
	const AFTER_CONFIRMATION = 'confirmation';
	const AFTER_MESSAGE      = 'message';
	const AFTER_REDIRECT     = 'redirect';

	/**
	 * Every after-booking choice.
	 */
	const AFTER_BOOKING = array( self::AFTER_CONFIRMATION, self::AFTER_MESSAGE, self::AFTER_REDIRECT );

	/**
	 * Longest after-booking message.
	 */
	const MAX_AFTER_BOOKING_TEXT = 1000;

	/**
	 * Longest after-booking address, as the owner writes it, placeholders and all.
	 */
	const MAX_AFTER_BOOKING_URL = 2048;

	/**
	 * The colours offered for a calendar, in the order new calendars get them. Each has at least 4:1 contrast with
	 * every booking status fill, for views that mark bookings with their calendar's colour.
	 */
	const PALETTE = array( '#2271b1', '#008a20', '#d63638', '#7e3bd0', '#b26200', '#007c89', '#c2185b', '#6b4f2a' );

	/**
	 * A calendar colour: "#" and six hex digits, stored lowercase.
	 */
	const COLOR_PATTERN = '/^#[0-9a-f]{6}$/';

	/**
	 * ID.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Public name.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Public description.
	 *
	 * @var string
	 */
	private $description;

	/**
	 * Timezone the weekly hours are in.
	 *
	 * @var DateTimeZone
	 */
	private $timezone;

	/**
	 * Length of every slot, in minutes.
	 *
	 * @var int
	 */
	private $slot_minutes;

	/**
	 * Gap after each slot before the next one starts, in minutes.
	 *
	 * @var int
	 */
	private $buffer_minutes;

	/**
	 * Seats per slot.
	 *
	 * @var int
	 */
	private $capacity;

	/**
	 * Opening hours by ISO weekday (1 = Monday … 7 = Sunday): `[ "09:00", "17:00" ]` ranges, in order.
	 *
	 * @var array<int, list<array{0: string, 1: string}>>
	 */
	private $weekly_hours;

	/**
	 * How long before a slot starts it can still be booked, in minutes.
	 *
	 * @var int
	 */
	private $notice_minutes;

	/**
	 * How far ahead slots can be booked, in days.
	 *
	 * @var int
	 */
	private $window_days;

	/**
	 * What the booking form asks for.
	 *
	 * @var BookingForm
	 */
	private $form;

	/**
	 * Whether only logged-in visitors may book.
	 *
	 * @var bool
	 */
	private $require_login;

	/**
	 * Addresses that get an email about each new booking.
	 *
	 * @var list<string>
	 */
	private $notification_emails;

	/**
	 * Whether visitors may cancel through their manage link.
	 *
	 * @var bool
	 */
	private $allow_cancel;

	/**
	 * How many hours before a slot visitors stop being able to cancel it.
	 *
	 * @var int
	 */
	private $cancel_cutoff_hours;

	/**
	 * Most active bookings a day may hold, or 0 for no cap.
	 *
	 * @var int
	 */
	private $daily_cap;

	/**
	 * Whether visitors' bookings wait for the owner's approval.
	 *
	 * @var bool
	 */
	private $require_approval;

	/**
	 * Whether visitors may move their booking to another slot through their manage link.
	 *
	 * @var bool
	 */
	private $allow_reschedule;

	/**
	 * Whether this calendar's daily agenda goes out.
	 *
	 * @var bool
	 */
	private $daily_agenda;

	/**
	 * Local time this calendar's daily agenda goes out, "H:i".
	 *
	 * @var string
	 */
	private $agenda_time;

	/**
	 * How often this calendar's report goes out: one of REPORT_CADENCES.
	 *
	 * @var string
	 */
	private $report_cadence;

	/**
	 * Whether this calendar's report still goes to the site admin while the site-wide roll-up is on.
	 *
	 * @var bool
	 */
	private $report_admin;

	/**
	 * Minutes before the appointment of each of this calendar's own reminders, longest first; empty to follow
	 * the global setting.
	 *
	 * @var list<int>
	 */
	private $reminder_minutes;

	/**
	 * This calendar's own email subjects and bodies, by kind; an email without one uses the built-in.
	 *
	 * @var array<string, array{subject: string, body: string}>
	 */
	private $email_templates;

	/**
	 * What the visitor sees after booking: one of AFTER_BOOKING.
	 *
	 * @var string
	 */
	private $after_booking;

	/**
	 * The owner's message under the confirmation, plain text with `{placeholder}` tokens. Kept whichever choice is
	 * made, so switching back doesn't lose it.
	 *
	 * @var string
	 */
	private $after_booking_text;

	/**
	 * The page visitors go to after booking, an http(s) address with `{placeholder}` tokens. Kept whichever
	 * choice is made.
	 *
	 * @var string
	 */
	private $after_booking_url;

	/**
	 * Colour marking this calendar's bookings in views that show several calendars, "#rrggbb".
	 *
	 * @var string
	 */
	private $color;

	/**
	 * The page this calendar's booking widget is on; 0 for none.
	 *
	 * @var int
	 */
	private $booking_page_id;

	/**
	 * Constructor.
	 *
	 * @param int                                                 $id             ID.
	 * @param string                                              $name           Public name.
	 * @param string                                              $description    Public description.
	 * @param DateTimeZone                                        $timezone       Timezone the weekly hours are in.
	 * @param int                                                 $slot_minutes   Slot length in minutes.
	 * @param int                                                 $buffer_minutes Gap between slots in minutes.
	 * @param int                                                 $capacity       Seats per slot.
	 * @param array<int, list<array{0: string, 1: string}>>       $weekly_hours   Ranges by ISO weekday.
	 * @param int                                                 $notice_minutes Minimum notice in minutes.
	 * @param int                                                 $window_days    Booking window in days.
	 * @param BookingForm|null                                    $form           What the booking form asks for; the
	 *                                                                            defaults when null.
	 * @param bool                                                $require_login  Whether only logged-in visitors may
	 *                                                                            book.
	 * @param array<int, string>                                  $notification_emails Addresses told about each new
	 *                                                                            booking.
	 * @param bool                                                $allow_cancel   Whether visitors may cancel through
	 *                                                                            their manage link.
	 * @param int                                                 $cancel_cutoff_hours Hours before a slot visitors
	 *                                                                            stop being able to cancel it.
	 * @param int                                                 $daily_cap      Most active bookings a day (in the
	 *                                                                            calendar's timezone) may hold, or 0
	 *                                                                            for no cap.
	 * @param bool                                                $require_approval Whether visitors' bookings wait for
	 *                                                                            the owner's approval.
	 * @param bool                                                $allow_reschedule Whether visitors may move their
	 *                                                                            booking through their manage link.
	 * @param bool                                                $daily_agenda   Whether this calendar's daily agenda
	 *                                                                            goes out.
	 * @param string                                              $agenda_time    Local time it goes out, "H:i".
	 * @param string                                              $report_cadence How often its report goes out, one of
	 *                                                                            REPORT_CADENCES.
	 * @param bool                                                $report_admin   Whether its report still goes to the
	 *                                                                            site admin while the roll-up is on.
	 * @param array<int, int>                                     $reminder_minutes Minutes before the appointment of
	 *                                                                            each of its own reminders; empty to
	 *                                                                            follow the global setting.
	 * @param array<string, array{subject: string, body: string}> $email_templates Its own email subjects and
	 *                                                                      bodies, by kind.
	 * @param string                                              $after_booking  What the visitor sees after
	 *                                                                            booking, one of AFTER_BOOKING.
	 * @param string                                              $after_booking_text The owner's message.
	 * @param string                                              $after_booking_url  The page to go to.
	 * @param string                                              $color          Colour marking its bookings,
	 *                                                                            "#rrggbb".
	 * @param int                                                 $booking_page_id The page its widget is on; 0
	 *                                                                            for none.
	 */
	public function __construct(
		int $id,
		string $name,
		string $description,
		DateTimeZone $timezone,
		int $slot_minutes,
		int $buffer_minutes,
		int $capacity,
		array $weekly_hours,
		int $notice_minutes = self::DEFAULT_NOTICE_MINUTES,
		int $window_days = self::DEFAULT_WINDOW_DAYS,
		?BookingForm $form = null,
		bool $require_login = false,
		array $notification_emails = array(),
		bool $allow_cancel = true,
		int $cancel_cutoff_hours = 0,
		int $daily_cap = 0,
		bool $require_approval = false,
		bool $allow_reschedule = false,
		bool $daily_agenda = true,
		string $agenda_time = self::DEFAULT_AGENDA_TIME,
		string $report_cadence = self::REPORT_WEEKLY,
		bool $report_admin = false,
		array $reminder_minutes = array(),
		array $email_templates = array(),
		string $after_booking = self::AFTER_CONFIRMATION,
		string $after_booking_text = '',
		string $after_booking_url = '',
		string $color = self::PALETTE[0],
		int $booking_page_id = 0
	) {
		$this->id                  = $id;
		$this->name                = $name;
		$this->description         = $description;
		$this->timezone            = $timezone;
		$this->slot_minutes        = $slot_minutes;
		$this->buffer_minutes      = $buffer_minutes;
		$this->capacity            = $capacity;
		$this->weekly_hours        = $weekly_hours;
		$this->notice_minutes      = $notice_minutes;
		$this->window_days         = $window_days;
		$this->form                = $form ?? new BookingForm();
		$this->require_login       = $require_login;
		$this->notification_emails = $notification_emails;
		$this->allow_cancel        = $allow_cancel;
		$this->cancel_cutoff_hours = $cancel_cutoff_hours;
		$this->daily_cap           = $daily_cap;
		$this->require_approval    = $require_approval;
		$this->allow_reschedule    = $allow_reschedule;
		$this->daily_agenda        = $daily_agenda;
		$this->agenda_time         = $agenda_time;
		$this->report_cadence      = $report_cadence;
		$this->report_admin        = $report_admin;
		$this->reminder_minutes    = array_values( array_map( 'intval', $reminder_minutes ) );
		$this->email_templates     = $email_templates;
		$this->after_booking       = $after_booking;
		$this->after_booking_text  = $after_booking_text;
		$this->after_booking_url   = $after_booking_url;
		$this->color               = $color;
		$this->booking_page_id     = $booking_page_id;
		rsort( $this->reminder_minutes );
	}

	/**
	 * The same calendar with another ID, such as the one storage gave it.
	 *
	 * @param int $id ID.
	 * @return Calendar
	 */
	public function with_id( int $id ): Calendar {
		$copy     = clone $this;
		$copy->id = $id;
		return $copy;
	}

	/**
	 * The same calendar under another name.
	 *
	 * @param string $name Public name.
	 * @return Calendar
	 */
	public function with_name( string $name ): Calendar {
		$copy       = clone $this;
		$copy->name = $name;
		return $copy;
	}

	/**
	 * The same calendar with another booking page, or none (0).
	 *
	 * @param int $page_id Page ID.
	 * @return Calendar
	 */
	public function with_booking_page_id( int $page_id ): Calendar {
		$copy                  = clone $this;
		$copy->booking_page_id = $page_id;
		return $copy;
	}

	/**
	 * The colour a new calendar gets: the palette's least used one among the colours calendars already have, the
	 * earliest in the palette on a tie. So calendars take the palette in turn, and a deleted calendar's colour is
	 * given out again first.
	 *
	 * @param string[] $used Colours calendars already have.
	 * @return string
	 */
	public static function next_color( array $used ): string {
		$counts = array_fill_keys( self::PALETTE, 0 );
		foreach ( $used as $color ) {
			$color = strtolower( (string) $color );
			if ( isset( $counts[ $color ] ) ) {
				++$counts[ $color ];
			}
		}

		return (string) array_search( min( $counts ), $counts, true );
	}

	/**
	 * Default opening hours for a new calendar: Monday to Friday, 9:00 to 17:00.
	 *
	 * @return array<int, list<array{0: string, 1: string}>>
	 */
	public static function default_weekly_hours(): array {
		return array_fill( 1, 5, array( array( '09:00', '17:00' ) ) );
	}

	/**
	 * ID.
	 *
	 * @return int
	 */
	public function id(): int {
		return $this->id;
	}

	/**
	 * Public name.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Public description.
	 *
	 * @return string
	 */
	public function description(): string {
		return $this->description;
	}

	/**
	 * Timezone the weekly hours are in.
	 *
	 * @return DateTimeZone
	 */
	public function timezone(): DateTimeZone {
		return $this->timezone;
	}

	/**
	 * Slot length in minutes.
	 *
	 * @return int
	 */
	public function slot_minutes(): int {
		return $this->slot_minutes;
	}

	/**
	 * Gap between slots in minutes.
	 *
	 * @return int
	 */
	public function buffer_minutes(): int {
		return $this->buffer_minutes;
	}

	/**
	 * Seats per slot.
	 *
	 * @return int
	 */
	public function capacity(): int {
		return $this->capacity;
	}

	/**
	 * Opening hours for every ISO weekday that has any.
	 *
	 * @return array<int, list<array{0: string, 1: string}>>
	 */
	public function weekly_hours(): array {
		return $this->weekly_hours;
	}

	/**
	 * Opening hours for one ISO weekday.
	 *
	 * @param int $weekday 1 = Monday … 7 = Sunday.
	 * @return list<array{0: string, 1: string}>
	 */
	public function hours_on( int $weekday ): array {
		return $this->weekly_hours[ $weekday ] ?? array();
	}

	/**
	 * Minimum notice: a slot can be booked only if it starts at least this many minutes from now.
	 *
	 * @return int
	 */
	public function notice_minutes(): int {
		return $this->notice_minutes;
	}

	/**
	 * Booking window: a slot can be booked only if it starts less than this many days (of 24 hours) from now.
	 *
	 * @return int
	 */
	public function window_days(): int {
		return $this->window_days;
	}

	/**
	 * What the booking form asks for.
	 *
	 * @return BookingForm
	 */
	public function form(): BookingForm {
		return $this->form;
	}

	/**
	 * Whether only logged-in visitors may book. Anyone may still see the times.
	 *
	 * @return bool
	 */
	public function requires_login(): bool {
		return $this->require_login;
	}

	/**
	 * Addresses that get an email about each new booking. Empty when the owner wants none.
	 *
	 * @return list<string>
	 */
	public function notification_emails(): array {
		return $this->notification_emails;
	}

	/**
	 * Whether visitors may cancel through their manage link. The owner can always cancel from the admin.
	 *
	 * @return bool
	 */
	public function allows_cancel(): bool {
		return $this->allow_cancel;
	}

	/**
	 * Cancellation cutoff: visitors can cancel only until this many hours before the slot starts. 0 means until
	 * it starts.
	 *
	 * @return int
	 */
	public function cancel_cutoff_hours(): int {
		return $this->cancel_cutoff_hours;
	}

	/**
	 * Daily cap: the most active bookings one day may hold, counting every slot that starts on that date in the
	 * calendar's timezone. 0 means no cap.
	 *
	 * @return int
	 */
	public function daily_cap(): int {
		return $this->daily_cap;
	}

	/**
	 * Whether a visitor's booking starts as a pending request, holding its seat until the owner approves or
	 * rejects it.
	 *
	 * @return bool
	 */
	public function requires_approval(): bool {
		return $this->require_approval;
	}

	/**
	 * Whether visitors may move their booking to another slot through their manage link, until the cancel cutoff.
	 *
	 * @return bool
	 */
	public function allows_reschedule(): bool {
		return $this->allow_reschedule;
	}

	/**
	 * Whether this calendar's daily agenda goes out.
	 *
	 * @return bool
	 */
	public function sends_daily_agenda(): bool {
		return $this->daily_agenda;
	}

	/**
	 * Local time this calendar's daily agenda goes out, "H:i", in its timezone.
	 *
	 * @return string
	 */
	public function agenda_time(): string {
		return $this->agenda_time;
	}

	/**
	 * How often this calendar's report goes out, one of REPORT_CADENCES.
	 *
	 * @return string
	 */
	public function report_cadence(): string {
		return $this->report_cadence;
	}

	/**
	 * Whether this calendar's report still goes to the site admin while the site-wide roll-up is on.
	 *
	 * @return bool
	 */
	public function reports_to_admin(): bool {
		return $this->report_admin;
	}

	/**
	 * Minutes before the appointment of each of this calendar's own reminders, longest first; empty to follow the
	 * global setting.
	 *
	 * @return list<int>
	 */
	public function reminder_minutes(): array {
		return $this->reminder_minutes;
	}

	/**
	 * This calendar's own email subjects and bodies, by kind (one of EMAIL_KINDS).
	 *
	 * @return array<string, array{subject: string, body: string}>
	 */
	public function email_templates(): array {
		return $this->email_templates;
	}

	/**
	 * This calendar's own subject and body for one email.
	 *
	 * @param string $kind One of EMAIL_KINDS.
	 * @return array{subject: string, body: string}|null Null when it uses the built-in.
	 */
	public function email_template( string $kind ): ?array {
		return $this->email_templates[ $kind ] ?? null;
	}

	/**
	 * What the visitor sees after booking, one of AFTER_BOOKING.
	 *
	 * @return string
	 */
	public function after_booking(): string {
		return $this->after_booking;
	}

	/**
	 * The owner's after-booking message, as written. Shown only while after_booking() is AFTER_MESSAGE.
	 *
	 * @return string
	 */
	public function after_booking_text(): string {
		return $this->after_booking_text;
	}

	/**
	 * The after-booking address, as written. Used only while after_booking() is AFTER_REDIRECT.
	 *
	 * @return string
	 */
	public function after_booking_url(): string {
		return $this->after_booking_url;
	}

	/**
	 * Colour marking this calendar's bookings in views that show several calendars, "#rrggbb". Kept for add-ons
	 * that show it.
	 *
	 * @return string
	 */
	public function color(): string {
		return $this->color;
	}

	/**
	 * The page this calendar's booking widget is on; 0 for none. Kept for add-ons that link to it. The page may
	 * have been unpublished or deleted since it was chosen.
	 *
	 * @return int
	 */
	public function booking_page_id(): int {
		return $this->booking_page_id;
	}
}
