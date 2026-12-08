<?php
/**
 * Public booking endpoints.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Rest;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use Yangra\Scheduling\Booking\Account;
use Yangra\Scheduling\Booking\AfterBooking;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\BookingError;
use Yangra\Scheduling\Booking\BookingService;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CustomField;
use Yangra\Scheduling\Booking\Slot;
use Yangra\Scheduling\Booking\Visitor;
use Yangra\Scheduling\Frontend\ManagePage;
use Yangra\Scheduling\Protection\SpamGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Thin adapter over BookingService for the booking widget. Every time it sends or accepts is ISO 8601 in UTC.
 *
 * - `GET  /yangra/v1/calendars/{id}`: public config, including `bookable_from` and `bookable_until`: the
 *   earliest start the minimum notice allows, and the end of the booking window (exclusive); and `form`: the
 *   `phone` and `notes` modes (`off`, `optional`, `required`), whether to show the `consent` checkbox, and
 *   `privacy_url`, the site's privacy policy page, empty when it has none, and `fields`, the custom fields
 *   (empty for none), each `{ key, type, label, help, required, options }`; `require_login`; and `form_token`,
 *   which the booking must send back. Never cached.
 * - `GET  /yangra/v1/calendars/{id}/availability?from=&to=`: open slots.
 * - `GET  /yangra/v1/calendars/{id}/availability/next?from=`: `slot`, the first open slot starting at or after
 *   `from` within the booking window, by the same rules, or null when there is none. Also in the config:
 *   `window_days`, so the widget can say how far it looked.
 * - `GET  /yangra/v1/calendars/{id}/slots/{start}/availability`: whether one slot can still be booked, as
 *   `available` and `seats_left`. The widget polls it while the visitor fills the form.
 * - `POST /yangra/v1/calendars/{id}/bookings` with `start`, `name`, `email`, and optionally `timezone`, the
 *   timezone the visitor saw times in, and `phone`, `notes` and `consent` as the calendar's form asks, and
 *   `fields`, answers to its custom fields by key (a checkbox's as a boolean): books. A bad answer's message is
 *   under `fields.<key>` in `data.fields`.
 *   A logged-in visitor's user ID is stored on the booking; on a calendar that requires login, a guest gets
 *   `yangra_scheduling_login_required` (401), and a logged-in visitor's account name and email are used.
 *   Spam checks run first (see SpamGuard): `website` must be empty, `form_token` from the config at least 3
 *   seconds old, `captcha_token` good when the owner turned a CAPTCHA on, and the IP and email under their
 *   hourly limits. The response has the booking's `manage_url`, the only time the link is given out besides
 *   the confirmation email, and the calendar's after-booking `redirect_url` and `message` (see AfterBooking).
 *   The honeypot and fill time fail as `yangra_scheduling_booking_failed`, saying nothing more. Needs a `wp_rest` nonce in
 *   `X-WP-Nonce`, for guests too: WordPress checks it only for logged-in users, so this endpoint checks it itself.
 */
class BookingController {

	const ROUTE_NAMESPACE = 'yangra/v1';

	/**
	 * Booking service.
	 *
	 * @var BookingService
	 */
	private $service;

	/**
	 * Spam checks.
	 *
	 * @var SpamGuard
	 */
	private $guard;

	/**
	 * Constructor.
	 *
	 * @param BookingService $service Booking service.
	 * @param SpamGuard      $guard   Spam checks for bookings from the widget.
	 */
	public function __construct( BookingService $service, SpamGuard $guard ) {
		$this->service = $service;
		$this->guard   = $guard;
	}

	/**
	 * Registers REST routes. Runs on `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$id = array(
			'type'     => 'integer',
			'required' => true,
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/calendars/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_calendar' ),
				'permission_callback' => '__return_true',
				'args'                => array( 'id' => $id ),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/calendars/(?P<id>\d+)/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'   => $id,
					'from' => array(
						'type'     => 'string',
						'format'   => 'date-time',
						'required' => true,
					),
					'to'   => array(
						'type'     => 'string',
						'format'   => 'date-time',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/calendars/(?P<id>\d+)/slots/(?P<start>[^/]+)/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_slot_availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'    => $id,
					'start' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/calendars/(?P<id>\d+)/availability/next',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_next_available' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'   => $id,
					'from' => array(
						'type'     => 'string',
						'format'   => 'date-time',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/calendars/(?P<id>\d+)/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_booking' ),
				'permission_callback' => array( $this, 'has_valid_nonce' ),
				'args'                => array(
					'id'            => $id,
					'start'         => array(
						'type'     => 'string',
						'format'   => 'date-time',
						'required' => true,
					),
					'name'          => array(
						'type'    => 'string',
						'default' => '',
					),
					'email'         => array(
						'type'    => 'string',
						'default' => '',
					),
					'timezone'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'phone'         => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'notes'         => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'consent'       => array(
						'type'    => 'boolean',
						'default' => false,
					),
					// Answers to custom fields, by field key. The service checks each against its field.
					'fields'        => array(
						'type'                 => 'object',
						'default'              => array(),
						'additionalProperties' => array(
							'type' => array( 'string', 'number', 'boolean' ),
						),
					),
					// The honeypot: hidden from people, so only a bot fills it in.
					'website'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'form_token'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'captcha_token' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Public config for the widget.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_calendar( WP_REST_Request $request ) {
		try {
			$calendar = $this->service->calendar( (int) $request['id'] );
			$data     = self::calendar_data( $calendar, $this->service->bookable_period( $calendar ), $this->service->custom_fields( $calendar ) );

			$data['form_token'] = $this->guard->form_token( time() );

			$response = new WP_REST_Response( $data );
			// The token holds when it was made, so a cached copy would let bots skip the fill time.
			$response->header( 'Cache-Control', 'no-store' );

			return $response;
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Open slots in a range.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_availability( WP_REST_Request $request ) {
		$from = self::time( $request['from'] );
		$to   = self::time( $request['to'] );

		if ( null === $from || null === $to ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid date range.', 'yangra-scheduling' ), array( 'status' => 400 ) );
		}

		try {
			$slots = $this->service->availability( (int) $request['id'], $from, $to );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}

		return new WP_REST_Response( array( 'slots' => array_map( array( self::class, 'slot_data' ), $slots ) ) );
	}

	/**
	 * The first open slot at or after `from`, within the booking window.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_next_available( WP_REST_Request $request ) {
		$from = self::time( $request['from'] );

		if ( null === $from ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid date.', 'yangra-scheduling' ), array( 'status' => 400 ) );
		}

		try {
			$slot = $this->service->first_available( (int) $request['id'], $from );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}

		return new WP_REST_Response( array( 'slot' => null === $slot ? null : self::slot_data( $slot ) ) );
	}

	/**
	 * A slot for the widget.
	 *
	 * @param Slot $slot Slot.
	 * @return array{start: string, end: string, seats_left: int}
	 */
	private static function slot_data( Slot $slot ): array {
		return array(
			'start'      => self::iso( $slot->start() ),
			'end'        => self::iso( $slot->end() ),
			'seats_left' => $slot->seats_left(),
		);
	}

	/**
	 * Whether one slot can still be booked. A start that isn't a time, or isn't a bookable slot, is simply
	 * unavailable: the widget only needs to know whether to keep the form open.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_slot_availability( WP_REST_Request $request ) {
		// With pretty permalinks the path reaches the route still percent-encoded.
		$start = self::time( rawurldecode( (string) $request['start'] ) );

		try {
			$seats = null === $start ? 0 : $this->service->seats_left( (int) $request['id'], $start );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}

		$response = new WP_REST_Response(
			array(
				'available'  => $seats > 0,
				'seats_left' => $seats,
			)
		);
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Books a seat.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_booking( WP_REST_Request $request ) {
		$start = self::time( $request['start'] );

		if ( null === $start ) {
			return self::error( new BookingError( BookingError::SLOT_INVALID ) );
		}

		$ip      = self::client_ip();
		$refused = $this->guard->check(
			array(
				'website'       => $request['website'],
				'form_token'    => $request['form_token'],
				'captcha_token' => $request['captcha_token'],
				'email'         => $request['email'],
			),
			$ip,
			time()
		);
		if ( null !== $refused ) {
			return self::spam_error( $refused );
		}

		try {
			$booking = $this->service->book(
				(int) $request['id'],
				$start,
				new Visitor(
					(string) $request['name'],
					(string) $request['email'],
					(string) $request['timezone'],
					(string) $request['phone'],
					(string) $request['notes'],
					true === $request['consent']
				),
				self::current_account(),
				self::answers( $request['fields'] )
			);
		} catch ( BookingError $error ) {
			return self::error( $error );
		}

		$this->guard->record( $ip, $booking->visitor()->email(), time() );

		return new WP_REST_Response( self::booking_data( $booking, $this->service->calendar( $booking->calendar_id() ) ), 201 );
	}

	/**
	 * Answers to custom fields as sent, with text stripped of tags as the other fields are. Booleans and numbers
	 * pass through for the service to read.
	 *
	 * @param mixed $fields The `fields` parameter.
	 * @return array<string, bool|int|float|string>
	 */
	private static function answers( $fields ): array {
		$answers = array();

		foreach ( is_array( $fields ) ? $fields : array() as $key => $value ) {
			if ( is_string( $value ) ) {
				$answers[ (string) $key ] = sanitize_textarea_field( $value );
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$answers[ (string) $key ] = $value;
			}
		}

		return $answers;
	}

	/**
	 * The visitor's IP address: `REMOTE_ADDR`, which a visitor can't fake. Sites behind a proxy or CDN that sets
	 * a trusted forwarded header can use the `yangra_scheduling_client_ip` filter.
	 *
	 * @return string Empty when unknown.
	 */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the IP address the booking rate limit counts by.
		 *
		 * @param string $ip `REMOTE_ADDR`, or empty when unknown.
		 */
		$ip = (string) apply_filters( 'yangra_scheduling_client_ip', $ip );

		return false === filter_var( $ip, FILTER_VALIDATE_IP ) ? '' : $ip;
	}

	/**
	 * Maps a spam check's refusal to a REST error. The honeypot and fill time say nothing about which check
	 * failed.
	 *
	 * @param string $reason One of SpamGuard's reason constants.
	 * @return WP_Error
	 */
	private static function spam_error( string $reason ): WP_Error {
		switch ( $reason ) {
			case SpamGuard::RATE_LIMITED:
				$message = __( 'You’ve made several bookings in a short time. Please try again in an hour.', 'yangra-scheduling' );
				$status  = 429;
				break;
			case SpamGuard::CAPTCHA_FAILED:
				$message = __( 'Please complete the challenge and try again.', 'yangra-scheduling' );
				$status  = 400;
				break;
			case SpamGuard::CAPTCHA_UNREACHABLE:
				$message = __( 'The challenge could not be checked right now. Please try again in a moment.', 'yangra-scheduling' );
				$status  = 503;
				break;
			case SpamGuard::SESSION_EXPIRED:
				$message = __( 'Your session has expired. Please reload the page and try again.', 'yangra-scheduling' );
				$status  = 403;
				break;
			default:
				$reason  = SpamGuard::BOOKING_FAILED;
				$message = __( 'This booking could not be made. Please try again.', 'yangra-scheduling' );
				$status  = 400;
		}

		return new WP_Error( 'yangra_scheduling_' . $reason, $message, array( 'status' => $status ) );
	}

	/**
	 * The account the visitor is logged in with. The name is the display name, or the username when that is
	 * empty.
	 *
	 * @return Account|null Null for a guest.
	 */
	public static function current_account(): ?Account {
		$user = wp_get_current_user();

		if ( ! $user->exists() ) {
			return null;
		}

		$name = trim( (string) $user->display_name );

		return new Account( (int) $user->ID, '' === $name ? (string) $user->user_login : $name, (string) $user->user_email );
	}

	/**
	 * Whether the request carries a valid `wp_rest` nonce. Stops other sites posting bookings through a
	 * visitor's browser.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public function has_valid_nonce( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );

		if ( '' !== $nonce && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}

		return new WP_Error(
			'yangra_scheduling_invalid_nonce',
			__( 'Your session has expired. Please reload the page and try again.', 'yangra-scheduling' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Maps a booking error to a REST error with a message for the visitor. The code is
	 * `yangra_scheduling_` plus the reason, such as `yangra_scheduling_slot_full`.
	 *
	 * @param BookingError $error Booking error.
	 * @return WP_Error
	 */
	public static function error( BookingError $error ): WP_Error {
		$reason = $error->reason();
		$data   = array( 'status' => 422 );

		switch ( $reason ) {
			case BookingError::CALENDAR_NOT_FOUND:
				$message        = __( 'This calendar is not available.', 'yangra-scheduling' );
				$data['status'] = 404;
				break;
			case BookingError::LOGIN_REQUIRED:
				$message        = __( 'Please log in to book this calendar.', 'yangra-scheduling' );
				$data['status'] = 401;
				break;
			case BookingError::DUPLICATE:
				$message        = __( 'You’ve already booked this time.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::SLOT_FULL:
				$message        = __( 'Sorry, this time was just booked. Please pick another time.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::DAILY_CAP_REACHED:
				$message        = __( 'Sorry, this day is now fully booked. Please pick another day.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::SLOT_INVALID:
				$message = __( 'This time can no longer be booked. Please pick another time.', 'yangra-scheduling' );
				break;
			case BookingError::TOO_SOON:
				$message = __( 'This time is too soon to book. Please pick a later time.', 'yangra-scheduling' );
				break;
			case BookingError::OUTSIDE_WINDOW:
				$message = __( 'This time is too far ahead to book. Please pick an earlier time.', 'yangra-scheduling' );
				break;
			case BookingError::BOOKING_NOT_FOUND:
				$message        = __( 'This link doesn’t match a booking. Check that you opened the whole link from your email.', 'yangra-scheduling' );
				$data['status'] = 404;
				break;
			case BookingError::CANCEL_NOT_ALLOWED:
				$message        = __( 'This booking can’t be cancelled online. To cancel, please contact us.', 'yangra-scheduling' );
				$data['status'] = 403;
				break;
			case BookingError::CUTOFF_PASSED:
				$message        = __( 'It’s too late to change this booking online. Please contact us.', 'yangra-scheduling' );
				$data['status'] = 403;
				break;
			case BookingError::RESCHEDULE_NOT_ALLOWED:
				$message        = __( 'This booking can’t be moved online. To change it, please contact us.', 'yangra-scheduling' );
				$data['status'] = 403;
				break;
			case BookingError::NOT_ACTIVE:
				$message        = __( 'This booking is no longer active, so it can’t be changed.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::NOT_CONFIRMED:
				$message        = __( 'This booking isn’t confirmed, so it can’t be added to a calendar.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::SAME_SLOT:
				$message        = __( 'Your booking is already at this time. Please pick a different time.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::VALIDATION_FAILED:
				$message        = __( 'Please check the highlighted fields.', 'yangra-scheduling' );
				$data['fields'] = array();
				foreach ( $error->fields() as $field => $problem ) {
					$data['fields'][ $field ] = self::field_message( $field, $problem );
				}
				break;
			default:
				$message = __( 'This booking could not be made.', 'yangra-scheduling' );
		}

		return new WP_Error( 'yangra_scheduling_' . $reason, $message, $data );
	}

	/**
	 * A message for one invalid field.
	 *
	 * @param string $field   Field: `name`, `email`, `phone`, `notes`, `consent`, or `fields.<key>` for a custom
	 *                        field.
	 * @param string $problem `required`, `invalid` or `too_long`; for a custom field also `invalid_email`,
	 *                        `invalid_number`, `invalid_date` or `invalid_choice`.
	 * @return string
	 */
	private static function field_message( string $field, string $problem ): string {
		if ( 'consent' === $field ) {
			return __( 'Please agree to the privacy policy to book.', 'yangra-scheduling' );
		}

		switch ( $problem ) {
			case 'required':
				return __( 'This field is required.', 'yangra-scheduling' );
			case 'too_long':
				if ( 'notes' === $field ) {
					/* translators: %d: maximum number of characters. */
					return sprintf( __( 'Please keep this under %d characters.', 'yangra-scheduling' ), BookingService::MAX_NOTES_LENGTH );
				}
				return __( 'This is too long.', 'yangra-scheduling' );
			case 'invalid_email':
				return __( 'Please enter a valid email address.', 'yangra-scheduling' );
			case 'invalid_number':
				return __( 'Please enter a number.', 'yangra-scheduling' );
			case 'invalid_date':
				return __( 'Please enter a valid date.', 'yangra-scheduling' );
			case 'invalid_choice':
				return __( 'Please choose one of the options.', 'yangra-scheduling' );
		}

		switch ( $field ) {
			case 'email':
				return __( 'Please enter a valid email address.', 'yangra-scheduling' );
			case 'phone':
				return __( 'Please enter a valid phone number.', 'yangra-scheduling' );
			default:
				return __( 'Please enter a valid value.', 'yangra-scheduling' );
		}
	}

	/**
	 * Public calendar fields.
	 *
	 * @param Calendar                                          $calendar Calendar.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $period   Bookable period, from bookable_period().
	 * @param array<int, CustomField>                           $fields   Custom fields the form asks, from
	 *                                                              custom_fields().
	 * @return array<string, mixed>
	 */
	private static function calendar_data( Calendar $calendar, array $period, array $fields ): array {
		return array(
			'id'             => $calendar->id(),
			'name'           => $calendar->name(),
			'description'    => $calendar->description(),
			'timezone'       => $calendar->timezone()->getName(),
			'slot_minutes'   => $calendar->slot_minutes(),
			'capacity'       => $calendar->capacity(),
			'bookable_from'  => self::iso( $period[0] ),
			'bookable_until' => self::iso( $period[1] ),
			'window_days'    => $calendar->window_days(),
			'require_login'  => $calendar->requires_login(),
			'form'           => array(
				'phone'       => $calendar->form()->phone(),
				'notes'       => $calendar->form()->notes(),
				'consent'     => $calendar->form()->consent(),
				'privacy_url' => (string) get_privacy_policy_url(),
				'fields'      => array_map(
					static function ( CustomField $field ): array {
						return $field->to_array();
					},
					$fields
				),
			),
		);
	}

	/**
	 * Booking fields the visitor may see, with their manage link and what the calendar shows after booking:
	 * `redirect_url`, the page to go to with its placeholders filled in, and `message`, the owner's message with
	 * its placeholders left for the widget to fill in the visitor's timezone. Each is empty unless chosen. Leaves
	 * out the visitor's personal details: they just sent them.
	 *
	 * @param Booking  $booking  Booking, as book() returned it.
	 * @param Calendar $calendar Its calendar.
	 * @return array<string, mixed>
	 */
	private static function booking_data( Booking $booking, Calendar $calendar ): array {
		$token = $booking->manage_token();

		return array(
			'id'           => $booking->id(),
			'start'        => self::iso( $booking->start() ),
			'end'          => self::iso( $booking->end() ),
			'status'       => $booking->status(),
			'manage_url'   => null === $token ? '' : ManagePage::url( $token ),
			'redirect_url' => AfterBooking::redirect_url( $calendar, $booking ),
			'message'      => AfterBooking::message( $calendar ),
		);
	}

	/**
	 * Parses an ISO 8601 time.
	 *
	 * @param mixed $value Value from the request.
	 * @return DateTimeImmutable|null Null when it isn't a time.
	 */
	private static function time( $value ): ?DateTimeImmutable {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		try {
			return ( new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Formats a time as ISO 8601 UTC, such as `2026-11-02T03:15:00Z`.
	 *
	 * @param DateTimeImmutable $time Time.
	 * @return string
	 */
	private static function iso( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}
}
