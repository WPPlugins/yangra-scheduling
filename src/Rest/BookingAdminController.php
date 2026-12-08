<?php
/**
 * Admin booking endpoints.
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
use Yangra\Scheduling\AnswerText;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\BookingError;
use Yangra\Scheduling\Booking\BookingQuery;
use Yangra\Scheduling\Booking\BookingSearch;
use Yangra\Scheduling\Booking\BookingService;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarService;
use Yangra\Scheduling\Booking\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Thin adapter over BookingService for the Bookings screen. Every route needs CalendarAdminController::CAPABILITY;
 * WordPress checks the `wp_rest` nonce for the logged-in user. Times go out as ISO 8601 UTC (`start`, `end`) and
 * as text in the booking's calendar timezone (`date`, `time`), in the site's date and time formats.
 *
 * - `GET  /yangra/v1/admin/bookings`: one page of bookings, filtered by `calendar` (ID), `status` (one status, or
 *   `active` for every booking that holds a seat), `from` and `to`
 *   (dates, inclusive, in each calendar's timezone) and `search` (name or email), paged by `page` and `per_page`,
 *   by start in `order` `asc` (default) or `desc`. Totals in `X-WP-Total` and `X-WP-TotalPages`.
 * - `POST /yangra/v1/admin/bookings` with `calendar_id`, `start`, `name`, `email`, and as the calendar's form asks,
 *   `phone` and `notes`: books on someone's behalf. `skip_rules` true allows a slot inside the minimum notice or
 *   past the booking window; capacity always applies (`slot_full`, 409). Emails go out as for any booking.
 * - `GET  /yangra/v1/admin/bookings/{id}`: every detail, with the internal note and `fields`: answers to custom
 *   fields as `[ { label, value } ]`, readable text, in the order the form asked them.
 * - `PUT|PATCH /yangra/v1/admin/bookings/{id}` with `internal_note`: sets the note.
 * - `POST /yangra/v1/admin/bookings/{id}/cancel` with an optional `reason`: cancels, whatever the calendar's
 *   cancel rules, and emails both sides, with the reason when there is one. Cancelling a cancelled booking
 *   changes nothing.
 * - `POST /yangra/v1/admin/bookings/cancel` with `ids`, 1 to MAX_BULK booking IDs, and an optional `reason`:
 *   cancels each in turn exactly as the one-booking cancel does (emails, events, reminders, webhooks), but only
 *   bookings still active and not yet started. Answers `{ cancelled, failed, results }`, `results` one
 *   `{ id, cancelled, code, message }` per ID in the order sent; one refused booking doesn't stop or undo the rest.
 * - `POST /yangra/v1/admin/bookings/{id}/resend-confirmation`: emails the visitor their confirmation again, with
 *   a new manage link; the old link stops working. `not_active` (409) once cancelled or rejected.
 * - `POST /yangra/v1/admin/bookings/{id}/approve` and `/reject`: decide a pending booking. Approving confirms it,
 *   keeping its seat; rejecting frees the seat. The visitor is emailed either way. `not_pending` (409) otherwise.
 * - `POST /yangra/v1/admin/bookings/{id}/reschedule` with `start` (ISO 8601), the new slot, and an optional
 *   `skip_rules`: true allows one inside the minimum notice, past the booking window, or on a day at its cap;
 *   seats always apply. Whether visitors may reschedule, and the cutoff, don't apply. The visitor is emailed.
 * - `GET  /yangra/v1/admin/calendars/{id}/slots?date=Y-m-d&skip_rules=`: the slots with a seat left on that date
 *   in the calendar's timezone, for the manual add form.
 *
 * Errors are `yangra_scheduling_` plus the BookingError reason, with a message for the owner.
 */
class BookingAdminController {

	/**
	 * Most bookings one bulk cancel takes.
	 */
	const MAX_BULK = 100;

	/**
	 * Booking service.
	 *
	 * @var BookingService
	 */
	private $service;

	/**
	 * Calendar service, for calendar names and timezones.
	 *
	 * @var CalendarService
	 */
	private $calendars;

	/**
	 * Bookings list.
	 *
	 * @var BookingSearch
	 */
	private $search;

	/**
	 * Constructor.
	 *
	 * @param BookingService  $service   Booking service.
	 * @param CalendarService $calendars Calendar service.
	 * @param BookingSearch   $search    Bookings list.
	 */
	public function __construct( BookingService $service, CalendarService $calendars, BookingSearch $search ) {
		$this->service   = $service;
		$this->calendars = $calendars;
		$this->search    = $search;
	}

	/**
	 * Registers REST routes. Runs on `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$permission = array( $this, 'can_manage' );
		$date       = array(
			'type'    => 'string',
			'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
			'default' => '',
		);
		$id         = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/bookings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_bookings' ),
					'permission_callback' => $permission,
					'args'                => array(
						'calendar' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
						'status'   => array(
							'type'    => 'string',
							'enum'    => array_merge( array( '', BookingQuery::STATUS_ACTIVE ), Booking::STATUSES ),
							'default' => '',
						),
						'from'     => $date,
						'to'       => $date,
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => BookingQuery::MAX_PER_PAGE,
							'default' => 20,
						),
						'order'    => array(
							'type'    => 'string',
							'enum'    => array( BookingQuery::ORDER_ASC, BookingQuery::ORDER_DESC ),
							'default' => BookingQuery::ORDER_ASC,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_booking' ),
					'permission_callback' => $permission,
					'args'                => array(
						'calendar_id' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'start'       => array(
							'type'     => 'string',
							'required' => true,
						),
						'skip_rules'  => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/bookings/cancel',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'cancel_bookings' ),
					'permission_callback' => $permission,
					'args'                => array(
						'ids'    => array(
							'type'        => 'array',
							'items'       => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'minItems'    => 1,
							'maxItems'    => self::MAX_BULK,
							'uniqueItems' => true,
							'required'    => true,
						),
						'reason' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/bookings/(?P<id>\d+)',
			array(
				'args' => $id,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_booking' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_booking' ),
					'permission_callback' => $permission,
				),
			)
		);

		foreach ( $this->actions() as $action => $callback ) {
			register_rest_route(
				BookingController::ROUTE_NAMESPACE,
				'/admin/bookings/(?P<id>\d+)/' . $action,
				array(
					'args' => $id,
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => $callback,
						'permission_callback' => $permission,
					),
				)
			);
		}

		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/calendars/(?P<id>\d+)/slots',
			array(
				'args' => $id,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_slots' ),
					'permission_callback' => $permission,
					'args'                => array(
						'date'       => array(
							'type'     => 'string',
							'pattern'  => '^\d{4}-\d{2}-\d{2}$',
							'required' => true,
						),
						'skip_rules' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * The `POST /admin/bookings/{id}/<action>` routes, and what each calls.
	 *
	 * @return array<string, callable> Callbacks by action name.
	 */
	private function actions(): array {
		return array(
			'cancel'              => array( $this, 'cancel_booking' ),
			'resend-confirmation' => array( $this, 'resend_confirmation' ),
			'approve'             => array( $this, 'approve_booking' ),
			'reject'              => array( $this, 'reject_booking' ),
			'reschedule'          => array( $this, 'reschedule_booking' ),
		);
	}

	/**
	 * Whether the current user may manage bookings.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage() {
		if ( current_user_can( CalendarAdminController::CAPABILITY ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to manage bookings.', 'yangra-scheduling' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * One page of bookings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function list_bookings( WP_REST_Request $request ): WP_REST_Response {
		$query = new BookingQuery(
			(int) $request['calendar'],
			(string) $request['status'],
			(string) $request['from'],
			(string) $request['to'],
			(string) $request['search'],
			(int) $request['page'],
			(int) $request['per_page'],
			(string) $request['order']
		);

		list( $bookings, $total ) = $this->search->search_bookings( $query );

		$calendars = $this->calendars();
		$response  = new WP_REST_Response(
			array_map(
				static function ( Booking $booking ) use ( $calendars ): array {
					return self::summary( $booking, $calendars[ $booking->calendar_id() ] ?? null );
				},
				$bookings
			)
		);
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / $query->per_page() ) );

		return $response;
	}

	/**
	 * One booking, in full.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_booking( WP_REST_Request $request ) {
		try {
			return new WP_REST_Response( $this->details( $this->service->find( (int) $request['id'] ) ) );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Sets the internal note.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_booking( WP_REST_Request $request ) {
		try {
			$booking = $this->service->find( (int) $request['id'] );

			if ( $request->has_param( 'internal_note' ) ) {
				$note    = $request->get_param( 'internal_note' );
				$booking = $this->service->set_internal_note( $booking->id(), is_string( $note ) ? sanitize_textarea_field( $note ) : '' );
			}

			return new WP_REST_Response( $this->details( $booking ) );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Cancels for the owner.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel_booking( WP_REST_Request $request ) {
		try {
			$reason = $request->get_param( 'reason' );
			$this->service->cancel( (int) $request['id'], is_string( $reason ) ? sanitize_textarea_field( $reason ) : '' );

			return new WP_REST_Response( $this->details( $this->service->find( (int) $request['id'] ) ) );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Cancels several bookings for the owner, one at a time through the same service call as a single cancel.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel_bookings( WP_REST_Request $request ) {
		$reason = sanitize_textarea_field( (string) $request->get_param( 'reason' ) );
		if ( mb_strlen( trim( $reason ) ) > BookingService::MAX_CANCEL_REASON_LENGTH ) {
			return self::error( new BookingError( BookingError::VALIDATION_FAILED, array( 'cancel_reason' => 'too_long' ) ) );
		}

		$results   = array();
		$cancelled = 0;

		foreach ( array_map( 'intval', (array) $request->get_param( 'ids' ) ) as $id ) {
			try {
				$this->service->cancel_upcoming( $id, $reason );
				++$cancelled;
				$results[] = array(
					'id'        => $id,
					'cancelled' => true,
					'code'      => '',
					'message'   => '',
				);
			} catch ( BookingError $error ) {
				$results[] = array(
					'id'        => $id,
					'cancelled' => false,
					'code'      => $error->reason(),
					'message'   => self::bulk_message( $error->reason() ),
				);
			}
		}

		return new WP_REST_Response(
			array(
				'cancelled' => $cancelled,
				'failed'    => count( $results ) - $cancelled,
				'results'   => $results,
			)
		);
	}

	/**
	 * Why one booking of a bulk cancel was left alone, short enough to list.
	 *
	 * @param string $reason BookingError reason.
	 * @return string
	 */
	private static function bulk_message( string $reason ): string {
		switch ( $reason ) {
			case BookingError::NOT_ACTIVE:
				return __( 'already cancelled or rejected', 'yangra-scheduling' );
			case BookingError::STARTED:
				return __( 'already started', 'yangra-scheduling' );
			case BookingError::BOOKING_NOT_FOUND:
				return __( 'not found', 'yangra-scheduling' );
			default:
				return __( 'could not be cancelled', 'yangra-scheduling' );
		}
	}

	/**
	 * Emails the visitor their confirmation again.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function resend_confirmation( WP_REST_Request $request ) {
		try {
			return new WP_REST_Response( $this->details( $this->service->resend_confirmation( (int) $request['id'] ) ) );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Approves a pending booking.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function approve_booking( WP_REST_Request $request ) {
		try {
			return new WP_REST_Response( $this->details( $this->service->approve( (int) $request['id'] ) ) );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Rejects a pending booking.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function reject_booking( WP_REST_Request $request ) {
		try {
			return new WP_REST_Response( $this->details( $this->service->reject( (int) $request['id'] ) ) );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Moves a booking to another slot.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function reschedule_booking( WP_REST_Request $request ) {
		$start = self::time( $request['start'] );

		if ( null === $start ) {
			return self::error( new BookingError( BookingError::SLOT_INVALID ) );
		}

		$skip = filter_var( $request['skip_rules'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );

		try {
			$this->service->reschedule( (int) $request['id'], $start, true === $skip );

			return new WP_REST_Response( $this->details( $this->service->find( (int) $request['id'] ) ) );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * Books on someone's behalf.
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

		try {
			$booking = $this->service->book_as_admin(
				(int) $request['calendar_id'],
				$start,
				new Visitor(
					sanitize_text_field( (string) $request['name'] ),
					sanitize_text_field( (string) $request['email'] ),
					'',
					sanitize_text_field( (string) $request['phone'] ),
					sanitize_textarea_field( (string) $request['notes'] )
				),
				true === $request['skip_rules']
			);

			return new WP_REST_Response( $this->details( $this->service->find( $booking->id() ) ), 201 );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * The slots with a seat left on one date, for the manual add form.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_slots( WP_REST_Request $request ) {
		try {
			$calendar = $this->service->calendar( (int) $request['id'] );
			$day      = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $request['date'], $calendar->timezone() );

			if ( false === $day || $day->format( 'Y-m-d' ) !== $request['date'] ) {
				return new WP_Error( 'yangra_scheduling_invalid_date', __( 'Choose a valid date.', 'yangra-scheduling' ), array( 'status' => 400 ) );
			}

			$slots = $this->service->availability( $calendar->id(), $day, $day->modify( '+1 day' ), true === $request['skip_rules'] );
			$data  = array();

			foreach ( $slots as $slot ) {
				$data[] = array(
					'start'      => self::iso( $slot->start() ),
					'time'       => self::time_range( $slot->start(), $slot->end(), $calendar->timezone() ),
					'seats_left' => $slot->seats_left(),
				);
			}

			return new WP_REST_Response( $data );
		} catch ( BookingError $error ) {
			return self::error( $error );
		}
	}

	/**
	 * A booking as the list shows it.
	 *
	 * @param Booking       $booking  Booking.
	 * @param Calendar|null $calendar Its calendar, or null when it no longer exists: times are then in the site's
	 *                                timezone.
	 * @return array<string, mixed>
	 */
	public static function summary( Booking $booking, ?Calendar $calendar ): array {
		$timezone = null === $calendar ? wp_timezone() : $calendar->timezone();

		return array(
			'id'          => $booking->id(),
			'calendar_id' => $booking->calendar_id(),
			'calendar'    => null === $calendar ? '' : $calendar->name(),
			'status'      => $booking->status(),
			'name'        => $booking->visitor()->name(),
			'email'       => $booking->visitor()->email(),
			'phone'       => $booking->visitor()->phone(),
			'start'       => self::iso( $booking->start() ),
			'end'         => self::iso( $booking->end() ),
			'date'        => wp_date( (string) get_option( 'date_format' ), $booking->start()->getTimestamp(), $timezone ),
			'time'        => self::time_range( $booking->start(), $booking->end(), $timezone ),
			'timezone'    => $timezone->getName(),
		);
	}

	/**
	 * A booking with every detail, for the detail view.
	 *
	 * @param Booking $booking Booking.
	 * @return array<string, mixed>
	 */
	private function details( Booking $booking ): array {
		$data     = self::summary( $booking, $this->calendars()[ $booking->calendar_id() ] ?? null );
		$timezone = new DateTimeZone( $data['timezone'] );
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$visitor  = $booking->visitor()->timezone();
		$user     = null === $booking->user_id() ? false : get_userdata( $booking->user_id() );

		// The time as the visitor saw it, when their clock differs from the calendar's.
		$data['visitor_time'] = '';
		if ( '' !== $visitor && $visitor !== $timezone->getName() ) {
			try {
				$visitor_zone = new DateTimeZone( $visitor );
				if ( $visitor_zone->getOffset( $booking->start() ) !== $timezone->getOffset( $booking->start() ) ) {
					$data['visitor_time'] = wp_date( $format, $booking->start()->getTimestamp(), $visitor_zone );
				}
			} catch ( Exception $e ) {
				$data['visitor_time'] = '';
			}
		}

		return $data + array(
			'notes'            => $booking->visitor()->notes(),
			'fields'           => array_map(
				static function ( array $pair ): array {
					return array(
						'label' => $pair[0],
						'value' => $pair[1],
					);
				},
				AnswerText::pairs( $booking->visitor()->answers() )
			),
			'internal_note'    => $booking->internal_note(),
			'cancel_reason'    => $booking->cancel_reason(),
			'visitor_timezone' => $visitor,
			'user'             => false === $user ? null : array(
				'id'       => (int) $user->ID,
				'name'     => (string) $user->display_name,
				'edit_url' => (string) get_edit_user_link( (int) $user->ID ),
			),
			'consent_at'       => null === $booking->consent_at() ? '' : wp_date( $format, $booking->consent_at()->getTimestamp(), $timezone ),
			'created'          => wp_date( $format, $booking->created_at()->getTimestamp(), $timezone ),
			'active'           => $booking->is_active(),
		);
	}

	/**
	 * Every calendar, read now: the controller lives as long as the REST server, which may outlast a request.
	 *
	 * @return array<int, Calendar> By ID.
	 */
	private function calendars(): array {
		$calendars = array();
		foreach ( $this->calendars->all() as $calendar ) {
			$calendars[ $calendar->id() ] = $calendar;
		}

		return $calendars;
	}

	/**
	 * A time range in a timezone, such as "9:00 am – 9:30 am".
	 *
	 * @param DateTimeImmutable $start    Start.
	 * @param DateTimeImmutable $end      End.
	 * @param DateTimeZone      $timezone Timezone.
	 * @return string
	 */
	private static function time_range( DateTimeImmutable $start, DateTimeImmutable $end, DateTimeZone $timezone ): string {
		$format = (string) get_option( 'time_format' );

		/* translators: 1: start time, 2: end time. */
		return sprintf( __( '%1$s – %2$s', 'yangra-scheduling' ), wp_date( $format, $start->getTimestamp(), $timezone ), wp_date( $format, $end->getTimestamp(), $timezone ) );
	}

	/**
	 * Maps a booking error to a REST error with a message for the owner.
	 *
	 * @param BookingError $error Booking error.
	 * @return WP_Error
	 */
	private static function error( BookingError $error ): WP_Error {
		$reason = $error->reason();
		$data   = array( 'status' => 422 );

		switch ( $reason ) {
			case BookingError::BOOKING_NOT_FOUND:
				$message        = __( 'This booking does not exist. It may have been deleted.', 'yangra-scheduling' );
				$data['status'] = 404;
				break;
			case BookingError::CALENDAR_NOT_FOUND:
				$message        = __( 'This calendar does not exist. It may have been deleted.', 'yangra-scheduling' );
				$data['status'] = 404;
				break;
			case BookingError::NOT_ACTIVE:
				$message        = __( 'This booking is cancelled or rejected, so this can’t be done. Reload the page to see its status.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::SAME_SLOT:
				$message        = __( 'The booking is already at this time. Choose a different time.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::NOT_PENDING:
				$message        = __( 'This booking is no longer awaiting approval. Reload the page to see its status.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::SLOT_FULL:
				$message        = __( 'This time has no seats left. Choose another time.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::DAILY_CAP_REACHED:
				$message        = __( 'This day already has as many bookings as the calendar allows per day. Choose another day, or tick “Ignore minimum notice and booking window”.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::DUPLICATE:
				$message        = __( 'This email address already has a booking at this time.', 'yangra-scheduling' );
				$data['status'] = 409;
				break;
			case BookingError::SLOT_INVALID:
				$message = __( 'This time can’t be booked: it has passed or is not one of the calendar’s slots. Choose another time.', 'yangra-scheduling' );
				break;
			case BookingError::TOO_SOON:
				$message = __( 'This time is inside the calendar’s minimum notice. Choose a later time, or tick “Ignore minimum notice and booking window”.', 'yangra-scheduling' );
				break;
			case BookingError::OUTSIDE_WINDOW:
				$message = __( 'This time is past the calendar’s booking window. Choose an earlier time, or tick “Ignore minimum notice and booking window”.', 'yangra-scheduling' );
				break;
			case BookingError::VALIDATION_FAILED:
				$message        = __( 'Check the highlighted fields.', 'yangra-scheduling' );
				$data['status'] = 400;
				$data['fields'] = array();
				foreach ( $error->fields() as $field => $problem ) {
					$data['fields'][ $field ] = self::field_message( $field, $problem );
				}
				break;
			default:
				$message = __( 'This could not be done. Reload the page and try again.', 'yangra-scheduling' );
		}

		return new WP_Error( 'yangra_scheduling_' . $reason, $message, $data );
	}

	/**
	 * A message for one invalid field.
	 *
	 * @param string $field   `name`, `email`, `phone`, `notes`, `internal_note` or `cancel_reason`.
	 * @param string $problem `required`, `invalid` or `too_long`.
	 * @return string
	 */
	private static function field_message( string $field, string $problem ): string {
		if ( 'required' === $problem ) {
			return __( 'This field is required.', 'yangra-scheduling' );
		}

		if ( 'too_long' === $problem ) {
			switch ( $field ) {
				case 'internal_note':
					/* translators: %d: maximum number of characters. */
					return sprintf( __( 'Keep the note under %d characters.', 'yangra-scheduling' ), BookingService::MAX_INTERNAL_NOTE_LENGTH );
				case 'cancel_reason':
					/* translators: %d: maximum number of characters. */
					return sprintf( __( 'Keep the reason under %d characters.', 'yangra-scheduling' ), BookingService::MAX_CANCEL_REASON_LENGTH );
				case 'notes':
					/* translators: %d: maximum number of characters. */
					return sprintf( __( 'Keep the notes under %d characters.', 'yangra-scheduling' ), BookingService::MAX_NOTES_LENGTH );
				default:
					return __( 'This is too long.', 'yangra-scheduling' );
			}
		}

		switch ( $field ) {
			case 'email':
				return __( 'Enter a valid email address.', 'yangra-scheduling' );
			case 'phone':
				return __( 'Enter a valid phone number.', 'yangra-scheduling' );
			default:
				return __( 'Enter a valid value.', 'yangra-scheduling' );
		}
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
