<?php
/**
 * Admin calendar endpoints.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarError;
use Yangra\Scheduling\Booking\CalendarService;
use Yangra\Scheduling\Booking\CustomField;

defined( 'ABSPATH' ) || exit;

/**
 * Thin adapter over CalendarService for the calendar editor. Every route needs CAPABILITY; WordPress checks
 * the `wp_rest` nonce for the logged-in user.
 *
 * - `GET  /yangra/v1/admin/calendars`: every calendar with all its settings.
 * - `POST /yangra/v1/admin/calendars`: creates one.
 * - `GET  /yangra/v1/admin/calendars/{id}`: one calendar.
 * - `PUT|PATCH /yangra/v1/admin/calendars/{id}`: changes the settings sent, keeping the rest.
 * - `GET  /yangra/v1/admin/calendars/{id}/overrides`: every date override, `[ { date, ranges } ]` in date
 *   order. Empty `ranges` means closed.
 * - `PUT  /yangra/v1/admin/calendars/{id}/overrides/{Y-m-d}`: sets that date's `ranges` (empty to close it).
 * - `DELETE /yangra/v1/admin/calendars/{id}/overrides/{Y-m-d}`: removes it; the weekly hours apply again.
 *
 * Both changes answer `{ overrides, off_schedule }`: every override after the change, and the active bookings
 * on that date that no longer start on a slot. Those bookings are left as they are; the editor warns about them.
 *
 * Invalid settings give `yangra_scheduling_validation_failed` (400) with a message per field in `data.fields`,
 * keyed like the settings, `weekly_hours.<weekday>` for a weekday's ranges, and `notification_emails.<index>`
 * for each bad address, naming it.
 *
 * Settings that only some editions offer are added through filters, so otherwise the routes neither read nor
 * show them: `yangra_scheduling_calendar_admin_fields`, `yangra_scheduling_calendar_admin_data` and
 * `yangra_scheduling_calendar_field_message`.
 */
class CalendarAdminController {

	const CAPABILITY = 'manage_options';

	/**
	 * Settings a request may set.
	 */
	const FIELDS = array( 'name', 'description', 'timezone', 'slot_minutes', 'buffer_minutes', 'capacity', 'weekly_hours', 'notice_minutes', 'window_days', 'phone_field', 'notes_field', 'consent', 'form_fields', 'require_login', 'notification_emails', 'reminder_minutes', 'email_templates', 'allow_cancel', 'cancel_cutoff_hours', 'daily_cap', 'require_approval', 'allow_reschedule', 'daily_agenda', 'agenda_time', 'report_cadence', 'report_admin', 'after_booking', 'after_booking_text', 'after_booking_url' );

	/**
	 * Calendar service.
	 *
	 * @var CalendarService
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param CalendarService $service Calendar service.
	 */
	public function __construct( CalendarService $service ) {
		$this->service = $service;
	}

	/**
	 * Registers REST routes. Runs on `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$permission = array( $this, 'can_manage' );

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/calendars',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_calendars' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_calendar' ),
					'permission_callback' => $permission,
				),
			)
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/calendars/(?P<id>\d+)',
			array(
				'args' => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_calendar' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_calendar' ),
					'permission_callback' => $permission,
				),
			)
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/calendars/(?P<id>\d+)/overrides',
			array(
				'args' => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_overrides' ),
					'permission_callback' => $permission,
				),
			)
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/calendars/(?P<id>\d+)/overrides/(?P<date>\d{4}-\d{2}-\d{2})',
			array(
				'args' => array(
					'id'   => array(
						'type'     => 'integer',
						'required' => true,
					),
					'date' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'set_override' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_override' ),
					'permission_callback' => $permission,
				),
			)
		);
	}

	/**
	 * Whether the current user may manage calendars.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage() {
		if ( current_user_can( self::CAPABILITY ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to manage calendars.', 'yangra-scheduling' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Every calendar.
	 *
	 * @return WP_REST_Response
	 */
	public function list_calendars(): WP_REST_Response {
		return new WP_REST_Response( array_map( array( self::class, 'calendar_data' ), $this->service->all() ) );
	}

	/**
	 * One calendar.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_calendar( WP_REST_Request $request ) {
		try {
			return new WP_REST_Response( self::calendar_data( $this->service->get( (int) $request['id'] ) ) );
		} catch ( CalendarError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Creates a calendar.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_calendar( WP_REST_Request $request ) {
		try {
			$calendar = $this->service->create( self::settings( $request ) );
			self::saved( $calendar );

			return new WP_REST_Response( self::calendar_data( $calendar ), 201 );
		} catch ( CalendarError $error ) {
			return self::error( $error, self::settings( $request ) );
		}
	}

	/**
	 * Changes a calendar's settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_calendar( WP_REST_Request $request ) {
		try {
			$calendar = $this->service->update( (int) $request['id'], self::settings( $request ) );
			self::saved( $calendar );

			return new WP_REST_Response( self::calendar_data( $calendar ) );
		} catch ( CalendarError $error ) {
			return self::error( $error, self::settings( $request ) );
		}
	}

	/**
	 * Tells listeners a calendar was created or changed.
	 *
	 * @param Calendar $calendar The calendar as saved.
	 * @return void
	 */
	private static function saved( Calendar $calendar ): void {
		/**
		 * Fires after a calendar is created or its settings change.
		 *
		 * @param Calendar $calendar The calendar as saved.
		 */
		do_action( 'yangra_scheduling_calendar_saved', $calendar );
	}

	/**
	 * Every date override of a calendar.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_overrides( WP_REST_Request $request ) {
		try {
			return new WP_REST_Response( self::overrides_data( $this->service->overrides( (int) $request['id'] ) ) );
		} catch ( CalendarError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Sets the hours for one date.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_override( WP_REST_Request $request ) {
		$id = (int) $request['id'];

		try {
			return $this->override_change( $id, $this->service->set_override( $id, $request['date'], $request->get_param( 'ranges' ) ) );
		} catch ( CalendarError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Removes the override for one date.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove_override( WP_REST_Request $request ) {
		$id = (int) $request['id'];

		try {
			return $this->override_change( $id, $this->service->remove_override( $id, $request['date'] ) );
		} catch ( CalendarError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * The answer to an override change: every override now, and the bookings it left off the schedule.
	 *
	 * @param int       $id           Calendar ID.
	 * @param Booking[] $off_schedule Active bookings no longer on a slot.
	 * @phpstan-param list<Booking> $off_schedule
	 * @return WP_REST_Response
	 * @throws CalendarError NOT_FOUND, if the calendar was deleted meanwhile.
	 */
	private function override_change( int $id, array $off_schedule ): WP_REST_Response {
		$timezone = $this->service->get( $id )->timezone();
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$bookings = array();

		foreach ( $off_schedule as $booking ) {
			$bookings[] = array(
				'id'    => $booking->id(),
				'name'  => $booking->visitor()->name(),
				'email' => $booking->visitor()->email(),
				'start' => $booking->start()->format( 'Y-m-d\TH:i:s\Z' ),
				'when'  => wp_date( $format, $booking->start()->getTimestamp(), $timezone ),
			);
		}

		return new WP_REST_Response(
			array(
				'overrides'    => self::overrides_data( $this->service->overrides( $id ) ),
				'off_schedule' => $bookings,
			)
		);
	}

	/**
	 * Date overrides as a list, for the editor.
	 *
	 * @param array<string, list<array{0: string, 1: string}>> $overrides Ranges by date.
	 * @return list<array{date: string, ranges: list<array{0: string, 1: string}>}>
	 */
	private static function overrides_data( array $overrides ): array {
		$data = array();

		foreach ( $overrides as $date => $ranges ) {
			$data[] = array(
				'date'   => (string) $date,
				'ranges' => $ranges,
			);
		}

		return $data;
	}

	/**
	 * Every setting of a calendar, for the editor. `weekly_hours` always has all seven weekdays.
	 *
	 * @param Calendar $calendar Calendar.
	 * @return array<string, mixed>
	 */
	public static function calendar_data( Calendar $calendar ): array {
		$hours = array();
		foreach ( range( 1, 7 ) as $weekday ) {
			$hours[ (string) $weekday ] = $calendar->hours_on( $weekday );
		}

		$data = array(
			'id'                  => $calendar->id(),
			'name'                => $calendar->name(),
			'description'         => $calendar->description(),
			'timezone'            => $calendar->timezone()->getName(),
			'slot_minutes'        => $calendar->slot_minutes(),
			'buffer_minutes'      => $calendar->buffer_minutes(),
			'capacity'            => $calendar->capacity(),
			'weekly_hours'        => (object) $hours,
			'notice_minutes'      => $calendar->notice_minutes(),
			'window_days'         => $calendar->window_days(),
			'phone_field'         => $calendar->form()->phone(),
			'notes_field'         => $calendar->form()->notes(),
			'consent'             => $calendar->form()->consent(),
			'form_fields'         => array_map(
				static function ( CustomField $field ): array {
					return $field->to_array();
				},
				$calendar->form()->fields()
			),
			'require_login'       => $calendar->requires_login(),
			'notification_emails' => $calendar->notification_emails(),
			// Minutes before the appointment, longest first; empty to follow the global reminder.
			'reminder_minutes'    => $calendar->reminder_minutes(),
			// An object by email, empty for every email built in, so an empty one is `{}` in JSON rather than `[]`.
			'email_templates'     => (object) $calendar->email_templates(),
			'allow_cancel'        => $calendar->allows_cancel(),
			'cancel_cutoff_hours' => $calendar->cancel_cutoff_hours(),
			'daily_cap'           => $calendar->daily_cap(),
			'require_approval'    => $calendar->requires_approval(),
			'allow_reschedule'    => $calendar->allows_reschedule(),
			'daily_agenda'        => $calendar->sends_daily_agenda(),
			'agenda_time'         => $calendar->agenda_time(),
			'report_cadence'      => $calendar->report_cadence(),
			'report_admin'        => $calendar->reports_to_admin(),
			'after_booking'       => $calendar->after_booking(),
			'after_booking_text'  => $calendar->after_booking_text(),
			'after_booking_url'   => $calendar->after_booking_url(),
		);

		/**
		 * Filters a calendar's settings as the calendar endpoints show them.
		 *
		 * @param array<string, mixed> $data     Settings by name.
		 * @param Calendar             $calendar Calendar.
		 */
		return (array) apply_filters( 'yangra_scheduling_calendar_admin_data', $data, $calendar );
	}

	/**
	 * The settings a request sends. Name and description lose any HTML: both are shown as plain text.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return array<string, mixed>
	 */
	private static function settings( WP_REST_Request $request ): array {
		$settings = array();

		/**
		 * Filters the settings the calendar endpoints accept. Each must be one CalendarService understands.
		 *
		 * @param string[] $fields Setting names.
		 */
		$fields = (array) apply_filters( 'yangra_scheduling_calendar_admin_fields', self::FIELDS );

		foreach ( $fields as $field ) {
			if ( $request->has_param( $field ) ) {
				$settings[ $field ] = $request->get_param( $field );
			}
		}

		if ( isset( $settings['name'] ) && is_string( $settings['name'] ) ) {
			$settings['name'] = sanitize_text_field( $settings['name'] );
		}
		if ( isset( $settings['description'] ) && is_string( $settings['description'] ) ) {
			$settings['description'] = sanitize_textarea_field( $settings['description'] );
		}
		// Plain text, shown escaped. Tags are stripped as in the description; line breaks stay.
		if ( isset( $settings['after_booking_text'] ) && is_string( $settings['after_booking_text'] ) ) {
			$settings['after_booking_text'] = sanitize_textarea_field( $settings['after_booking_text'] );
		}

		return $settings;
	}

	/**
	 * Maps a calendar error to a REST error with a message for the owner.
	 *
	 * @param CalendarError        $error    Calendar error.
	 * @param array<string, mixed> $settings Settings sent, so a message can name a bad address.
	 * @return WP_Error
	 */
	public static function error( CalendarError $error, array $settings = array() ): WP_Error {
		switch ( $error->reason() ) {
			case CalendarError::NOT_FOUND:
				$message = __( 'This calendar does not exist. It may have been deleted.', 'yangra-scheduling' );
				$data    = array( 'status' => 404 );
				break;
			default:
				$message = __( 'Some settings need fixing. Check the highlighted fields.', 'yangra-scheduling' );
				$data    = array(
					'status' => 400,
					'fields' => array(),
				);
				foreach ( $error->fields() as $field => $problem ) {
					$data['fields'][ $field ] = self::field_message( $field, $problem, $settings );
				}
		}

		return new WP_Error( 'yangra_scheduling_' . $error->reason(), $message, $data );
	}

	/**
	 * A message for one invalid setting.
	 *
	 * @param string               $field    Setting, `weekly_hours.<weekday>` or `notification_emails.<index>`.
	 * @param string               $problem  Problem the service reported.
	 * @param array<string, mixed> $settings Settings sent.
	 * @return string
	 */
	private static function field_message( string $field, string $problem, array $settings ): string {
		if ( 0 === strpos( $field, 'notification_emails.' ) ) {
			$emails = is_array( $settings['notification_emails'] ?? null ) ? array_values( $settings['notification_emails'] ) : array();
			$email  = $emails[ (int) substr( $field, strlen( 'notification_emails.' ) ) ] ?? '';

			return is_string( $email ) && '' !== trim( $email )
				/* translators: %s: what was typed in place of an email address. */
				? sprintf( __( '“%s” is not a valid email address.', 'yangra-scheduling' ), trim( $email ) )
				: __( 'Enter valid email addresses, one per line.', 'yangra-scheduling' );
		}

		if ( 0 === strpos( $field, 'weekly_hours.' ) ) {
			$weekday = self::weekday_name( (int) substr( $field, strlen( 'weekly_hours.' ) ) );

			switch ( $problem ) {
				case 'inverted':
					/* translators: %s: weekday name, such as Monday. */
					return sprintf( __( 'On %s, each time range must end after it starts.', 'yangra-scheduling' ), $weekday );
				case 'overlap':
					/* translators: %s: weekday name, such as Monday. */
					return sprintf( __( 'Time ranges on %s overlap. Shorten or remove one.', 'yangra-scheduling' ), $weekday );
				default:
					/* translators: %s: weekday name, such as Monday. */
					return sprintf( __( 'Times on %s must be between 00:00 and 24:00.', 'yangra-scheduling' ), $weekday );
			}
		}

		if ( 1 === preg_match( '/^form_fields\.\d+(?:\.(\w+))?$/', $field, $parts ) ) {
			return self::custom_field_message( $parts[1] ?? '', $problem );
		}

		if ( 1 === preg_match( '/^reminder_minutes\.\d+$/', $field ) ) {
			return 'out_of_range' === $problem
				? __( 'Send each reminder between 5 minutes and 30 days before the appointment.', 'yangra-scheduling' )
				: __( 'Enter each reminder as a whole number of minutes, hours or days.', 'yangra-scheduling' );
		}

		if ( 1 === preg_match( '/^email_templates(?:\.\w+(?:\.(subject|body))?)?$/', $field, $parts ) ) {
			return self::template_message( $parts[1] ?? '', $problem );
		}

		switch ( $field ) {
			case 'name':
				return 'too_long' === $problem
					/* translators: %d: maximum number of characters. */
					? sprintf( __( 'The name must be %d characters or fewer.', 'yangra-scheduling' ), CalendarService::MAX_NAME_LENGTH )
					: __( 'Enter a name for this calendar.', 'yangra-scheduling' );
			case 'timezone':
				return __( 'Choose a timezone from the list.', 'yangra-scheduling' );
			case 'slot_minutes':
				/* translators: %d: maximum number of minutes. */
				return sprintf( __( 'Slot length must be a whole number of minutes, from 1 to %d.', 'yangra-scheduling' ), CalendarService::MAX_MINUTES );
			case 'buffer_minutes':
				/* translators: %d: maximum number of minutes. */
				return sprintf( __( 'Buffer must be a whole number of minutes, from 0 to %d.', 'yangra-scheduling' ), CalendarService::MAX_MINUTES );
			case 'capacity':
				/* translators: %d: maximum number of seats. */
				return sprintf( __( 'Seats per slot must be a whole number, from 1 to %d.', 'yangra-scheduling' ), CalendarService::MAX_CAPACITY );
			case 'notice_minutes':
				return 'beyond_window' === $problem
					? __( 'Minimum notice must be shorter than the booking window.', 'yangra-scheduling' )
					/* translators: %d: maximum number of days. */
					: sprintf( __( 'Minimum notice must be a whole number of minutes, up to %d days.', 'yangra-scheduling' ), CalendarService::MAX_NOTICE / 1440 );
			case 'window_days':
				/* translators: %d: maximum number of days. */
				return sprintf( __( 'Booking window must be a whole number of days, from 1 to %d.', 'yangra-scheduling' ), CalendarService::MAX_WINDOW_DAYS );
			case 'cancel_cutoff_hours':
				/* translators: %d: maximum number of hours. */
				return sprintf( __( 'Cancellation cutoff must be a whole number of hours, from 0 to %d.', 'yangra-scheduling' ), Calendar::MAX_CANCEL_CUTOFF_HOURS );
			case 'daily_cap':
				/* translators: %d: largest cap allowed. */
				return sprintf( __( 'Max bookings per day must be a whole number, from 0 (no limit) to %d.', 'yangra-scheduling' ), CalendarService::MAX_DAILY_CAP );
			case 'require_approval':
				return __( 'Require approval must be on or off.', 'yangra-scheduling' );
			case 'reminder_minutes':
				return 'too_many' === $problem
					/* translators: %d: most reminders allowed. */
					? sprintf( __( 'A calendar can have at most %d reminders.', 'yangra-scheduling' ), Calendar::MAX_REMINDERS )
					: __( 'The reminders could not be read. Reload the page and try again.', 'yangra-scheduling' );
			case 'allow_reschedule':
				return __( 'Allow visitor reschedule must be on or off.', 'yangra-scheduling' );
			case 'daily_agenda':
				return __( 'Send daily agenda must be on or off.', 'yangra-scheduling' );
			case 'agenda_time':
				return __( 'Enter the send time as hours and minutes, such as 07:00.', 'yangra-scheduling' );
			case 'report_cadence':
				return __( 'Choose daily, weekly, monthly or off.', 'yangra-scheduling' );
			case 'report_admin':
				return __( 'Also send to site admin must be on or off.', 'yangra-scheduling' );
			case 'notification_emails':
				return 'too_many' === $problem
					/* translators: %d: most addresses allowed. */
					? sprintf( __( 'Enter at most %d addresses.', 'yangra-scheduling' ), CalendarService::MAX_RECIPIENTS )
					: __( 'Enter valid email addresses, one per line.', 'yangra-scheduling' );
			case 'form_fields':
				return 'too_many' === $problem
					/* translators: %d: most fields allowed. */
					? sprintf( __( 'A form can have at most %d custom fields.', 'yangra-scheduling' ), CustomField::MAX_FIELDS )
					: __( 'The custom fields could not be read. Reload the page and try again.', 'yangra-scheduling' );
			case 'phone_field':
			case 'notes_field':
				return __( 'Choose off, optional or required.', 'yangra-scheduling' );
			case 'consent':
			case 'require_login':
			case 'allow_cancel':
				return __( 'This setting could not be read. Reload the page and try again.', 'yangra-scheduling' );
			case 'after_booking':
				return __( 'Choose what visitors see after booking.', 'yangra-scheduling' );
			case 'after_booking_text':
				if ( 'too_long' === $problem ) {
					/* translators: %d: maximum number of characters. */
					return sprintf( __( 'The message must be %d characters or fewer.', 'yangra-scheduling' ), Calendar::MAX_AFTER_BOOKING_TEXT );
				}
				return 'required' === $problem
					? __( 'Enter the message to show, or choose another option.', 'yangra-scheduling' )
					: __( 'This setting could not be read. Reload the page and try again.', 'yangra-scheduling' );
			case 'after_booking_url':
				return 'required' === $problem
					? __( 'Enter the address of the page to go to, or choose another option.', 'yangra-scheduling' )
					: __( 'Enter a full web address starting with https:// or http://, such as https://example.com/thank-you.', 'yangra-scheduling' );
			case 'weekly_hours':
				return __( 'The weekly hours could not be read. Reload the page and try again.', 'yangra-scheduling' );
			case 'date':
				return __( 'Choose a valid date.', 'yangra-scheduling' );
			case 'ranges':
				switch ( $problem ) {
					case 'inverted':
						return __( 'Each time range must end after it starts.', 'yangra-scheduling' );
					case 'overlap':
						return __( 'These time ranges overlap. Shorten or remove one.', 'yangra-scheduling' );
					default:
						return __( 'Times must be between 00:00 and 24:00.', 'yangra-scheduling' );
				}
			default:
				/**
				 * Filters the message for an invalid setting the endpoints have no message of their own for.
				 *
				 * @param string $message Message.
				 * @param string $field   Setting.
				 * @param string $problem Problem CalendarService reported, such as `out_of_range`.
				 */
				return (string) apply_filters( 'yangra_scheduling_calendar_field_message', __( 'Please enter a valid value.', 'yangra-scheduling' ), $field, $problem );
		}
	}

	/**
	 * A message for a problem with one custom field, `form_fields.<index>` or `form_fields.<index>.<part>`.
	 *
	 * @param string $part    Part of the field, such as `label`; empty for the field as a whole.
	 * @param string $problem Problem the service reported.
	 * @return string
	 */
	private static function custom_field_message( string $part, string $problem ): string {
		switch ( $part ) {
			case 'label':
				return 'too_long' === $problem
					/* translators: %d: maximum number of characters. */
					? sprintf( __( 'The label must be %d characters or fewer.', 'yangra-scheduling' ), CustomField::MAX_LABEL_LENGTH )
					: __( 'Enter a label for this field.', 'yangra-scheduling' );
			case 'help':
				/* translators: %d: maximum number of characters. */
				return sprintf( __( 'Help text must be %d characters or fewer.', 'yangra-scheduling' ), CustomField::MAX_HELP_LENGTH );
			case 'type':
				return __( 'Choose a field type from the list.', 'yangra-scheduling' );
			case 'options':
				switch ( $problem ) {
					case 'too_many':
						/* translators: %d: most options allowed. */
						return sprintf( __( 'Enter at most %d options.', 'yangra-scheduling' ), CustomField::MAX_OPTIONS );
					case 'too_long':
						/* translators: %d: maximum number of characters. */
						return sprintf( __( 'Each option must be %d characters or fewer.', 'yangra-scheduling' ), CustomField::MAX_LABEL_LENGTH );
					default:
						return __( 'Enter at least one option, one per line.', 'yangra-scheduling' );
				}
			default:
				return __( 'This field could not be read. Reload the page and try again.', 'yangra-scheduling' );
		}
	}

	/**
	 * A message for a problem with the email templates: `email_templates`, `email_templates.<kind>`, or
	 * `email_templates.<kind>.subject` / `.body`.
	 *
	 * @param string $part    `subject`, `body`, or empty for the templates or one email as a whole.
	 * @param string $problem Problem the service reported.
	 * @return string
	 */
	private static function template_message( string $part, string $problem ): string {
		if ( 'subject' === $part ) {
			switch ( $problem ) {
				case 'too_long':
					/* translators: %d: maximum number of characters. */
					return sprintf( __( 'The subject must be %d characters or fewer.', 'yangra-scheduling' ), Calendar::MAX_SUBJECT_LENGTH );
				case 'invalid':
					return __( 'The subject must be a single line.', 'yangra-scheduling' );
				default:
					return __( 'Enter a subject, or reset this email to the default.', 'yangra-scheduling' );
			}
		}

		if ( 'body' === $part ) {
			return 'too_long' === $problem
				/* translators: %d: maximum number of characters. */
				? sprintf( __( 'The email text must be %d characters or fewer.', 'yangra-scheduling' ), Calendar::MAX_BODY_LENGTH )
				: __( 'Enter the email text, or reset this email to the default.', 'yangra-scheduling' );
		}

		return __( 'The email templates could not be read. Reload the page and try again.', 'yangra-scheduling' );
	}

	/**
	 * A weekday's name in the site's language.
	 *
	 * @param int $weekday ISO weekday, 1 = Monday … 7 = Sunday.
	 * @return string
	 */
	private static function weekday_name( int $weekday ): string {
		global $wp_locale;

		return $wp_locale->get_weekday( $weekday % 7 );
	}
}
