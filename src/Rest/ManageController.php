<?php
/**
 * Manage-link endpoints.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Rest;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\BookingError;
use Yangra\Scheduling\Booking\BookingService;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Notifications\BookingEmails;

defined( 'ABSPATH' ) || exit;

/**
 * Thin adapter over BookingService for the manage page. The token alone authorizes, with no login or nonce, so
 * it travels in the request body, never the URL, and responses are never cached.
 *
 * - `POST /yangra/v1/manage` with `token`: the booking: `status`, `start` and `end` (ISO 8601 UTC), `calendar`
 *   (`id`, `name`, `timezone`), the visitor's `name` and `timezone`, `can_cancel`, and `cancel_note`: why the
 *   visitor can't cancel online, empty when they can or it is already cancelled. `can_reschedule` and
 *   `reschedule_note` say the same about moving it; the note is empty unless the calendar lets visitors
 *   reschedule and the cutoff has passed.
 * - `POST /yangra/v1/manage/cancel` with `token`: cancels under the calendar's rules and returns the booking as
 *   above. Cancelling a cancelled booking returns it unchanged.
 * - `POST /yangra/v1/manage/ics` with `token`: a confirmed booking as an iCalendar file to download, the same as
 *   its confirmation email attaches (same UID, so importing both doesn't duplicate it), sent as it is, not as
 *   JSON. One that isn't confirmed gets `yangra_scheduling_not_confirmed` (409).
 * - `POST /yangra/v1/manage/reschedule` with `token` and `start` (ISO 8601): moves the booking under the
 *   calendar's rules and returns it as above, with `token`: its new manage token, as the old
 *   one stops working.
 *
 * A token that opens nothing gets `yangra_scheduling_booking_not_found` (404); a refused cancel or reschedule
 * `yangra_scheduling_cancel_not_allowed`, `yangra_scheduling_reschedule_not_allowed` or
 * `yangra_scheduling_cutoff_passed` (403). A refused new time gets the same errors as a new booking.
 */
class ManageController {

	/**
	 * The calendar file's route, after the namespace.
	 */
	const ICS_ROUTE = '/manage/ics';

	/**
	 * Booking service.
	 *
	 * @var BookingService
	 */
	private $service;

	/**
	 * The booking emails, which write the calendar file; null where only the booking's data is wanted.
	 *
	 * @var BookingEmails|null
	 */
	private $emails;

	/**
	 * Constructor.
	 *
	 * @param BookingService     $service Booking service.
	 * @param BookingEmails|null $emails  The booking emails, for the calendar file route; without them it isn't registered.
	 */
	public function __construct( BookingService $service, ?BookingEmails $emails = null ) {
		$this->service = $service;
		$this->emails  = $emails;
	}

	/**
	 * Registers REST routes. Runs on `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$args = array(
			'token' => array(
				'type'     => 'string',
				'required' => true,
			),
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/manage',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'view' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/manage/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'cancel' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/manage/reschedule',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reschedule' ),
				'permission_callback' => '__return_true',
				'args'                => $args + array(
					'start' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		if ( null === $this->emails ) {
			return;
		}

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			self::ICS_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'ics' ),
				'permission_callback' => '__return_true',
				'args'                => $args,
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'serve' ), 10, 4 );
	}

	/**
	 * The confirmed booking a token opens, as an iCalendar file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function ics( WP_REST_Request $request ) {
		try {
			$booking = $this->service->find_confirmed_by_token( (string) $request['token'] );
		} catch ( BookingError $error ) {
			return BookingController::error( $error );
		}

		try {
			$calendar = $this->service->calendar( $booking->calendar_id() );
		} catch ( BookingError $error ) {
			// A booking whose calendar was deleted can't be managed any more.
			$calendar = null;
		}

		if ( null === $calendar || null === $this->emails ) {
			return BookingController::error( new BookingError( BookingError::BOOKING_NOT_FOUND ) );
		}

		return new WP_REST_Response(
			// Stamped like the latest email about it: when it last moved, or when it was made.
			$this->emails->calendar_file( $booking, $calendar, $booking->rescheduled_at() ),
			200,
			array(
				'Content-Type'        => 'text/calendar; charset=utf-8',
				'Content-Disposition' => 'attachment; filename="booking-' . $booking->id() . '.ics"',
				'Cache-Control'       => 'no-store',
				'X-Robots-Tag'        => 'noindex, nofollow',
			)
		);
	}

	/**
	 * Sends the calendar file as it is rather than as JSON. WordPress has already sent the response's headers.
	 * Errors stay JSON.
	 *
	 * @param bool            $served  Whether the request was already served.
	 * @param mixed           $result  Response.
	 * @param WP_REST_Request $request Request.
	 * @param WP_REST_Server  $server  Server.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return bool
	 */
	public function serve( $served, $result, $request, $server ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The filter's signature.
		if ( $served || ! $result instanceof WP_HTTP_Response || 200 !== $result->get_status() || ! is_string( $result->get_data() )
			|| '/' . BookingController::ROUTE_NAMESPACE . self::ICS_ROUTE !== $request->get_route() ) {
			return (bool) $served;
		}

		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An iCalendar file, escaped by Ics.

		return true;
	}

	/**
	 * The booking a token opens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function view( WP_REST_Request $request ) {
		try {
			return $this->response( $this->service->find_by_token( (string) $request['token'] ) );
		} catch ( BookingError $error ) {
			return BookingController::error( $error );
		}
	}

	/**
	 * Cancels the booking a token opens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel( WP_REST_Request $request ) {
		try {
			return $this->response( $this->service->cancel_by_token( (string) $request['token'] ) );
		} catch ( BookingError $error ) {
			return BookingController::error( $error );
		}
	}

	/**
	 * Moves the booking a token opens to another slot.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function reschedule( WP_REST_Request $request ) {
		$start = self::time( $request['start'] );

		if ( null === $start ) {
			return BookingController::error( new BookingError( BookingError::SLOT_INVALID ) );
		}

		try {
			$booking  = $this->service->reschedule_by_token( (string) $request['token'], $start );
			$response = $this->response( $booking );
		} catch ( BookingError $error ) {
			return BookingController::error( $error );
		}

		if ( $response instanceof WP_REST_Response ) {
			$response->set_data( $response->get_data() + array( 'token' => (string) $booking->manage_token() ) );
		}

		return $response;
	}

	/**
	 * A booking as the manage page shows it.
	 *
	 * @param Booking $booking Booking.
	 * @return WP_REST_Response|WP_Error
	 */
	private function response( Booking $booking ) {
		try {
			$calendar = $this->service->calendar( $booking->calendar_id() );
		} catch ( BookingError $error ) {
			// A booking whose calendar was deleted can't be managed any more.
			return BookingController::error( new BookingError( BookingError::BOOKING_NOT_FOUND ) );
		}

		$response = new WP_REST_Response( $this->data( $booking, $calendar ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * A booking as the visitor sees it, with what they may do with it. The manage page's shape, public so other
	 * screens can show a booking the same way.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return array<string, mixed>
	 */
	public function data( Booking $booking, Calendar $calendar ): array {
		$refusal    = $booking->is_active() ? $this->service->visitor_cancel_refusal( $booking, $calendar ) : null;
		$reschedule = $booking->is_active() ? $this->service->visitor_reschedule_refusal( $booking, $calendar ) : BookingError::NOT_ACTIVE;

		return array(
			'status'          => $booking->status(),
			'start'           => self::iso( $booking->start() ),
			'end'             => self::iso( $booking->end() ),
			'calendar'        => array(
				'id'       => $calendar->id(),
				'name'     => $calendar->name(),
				'timezone' => $calendar->timezone()->getName(),
			),
			'name'            => $booking->visitor()->name(),
			'timezone'        => $booking->visitor()->timezone(),
			'can_cancel'      => $booking->is_active() && null === $refusal,
			'cancel_note'     => null === $refusal ? '' : self::refusal_note( $refusal, $calendar ),
			'can_reschedule'  => null === $reschedule,
			'reschedule_note' => BookingError::CUTOFF_PASSED === $reschedule
				? __( 'It’s too late to move this booking online. To change it, please contact us.', 'yangra-scheduling' )
				: '',
		);
	}

	/**
	 * Why the visitor can't cancel online, for the manage page.
	 *
	 * @param string   $refusal  CANCEL_NOT_ALLOWED or CUTOFF_PASSED.
	 * @param Calendar $calendar The booking's calendar.
	 * @return string
	 */
	private static function refusal_note( string $refusal, Calendar $calendar ): string {
		if ( BookingError::CANCEL_NOT_ALLOWED === $refusal ) {
			return __( 'This booking can’t be cancelled online. To cancel, please contact us.', 'yangra-scheduling' );
		}

		$hours = $calendar->cancel_cutoff_hours();

		return 0 === $hours
			? __( 'This booking has already started, so it can’t be cancelled online.', 'yangra-scheduling' )
			: sprintf(
				/* translators: %s: number of hours, such as 24. */
				_n(
					'Bookings can be cancelled online until %s hour before they start, so this one can’t be any more. To cancel, please contact us.',
					'Bookings can be cancelled online until %s hours before they start, so this one can’t be any more. To cancel, please contact us.',
					$hours,
					'yangra-scheduling'
				),
				number_format_i18n( $hours )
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
	 * Formats a time as ISO 8601 UTC.
	 *
	 * @param DateTimeImmutable $time Time.
	 * @return string
	 */
	private static function iso( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}
}
