<?php
/**
 * Admin test email endpoint.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Rest;

use DateTimeImmutable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarError;
use Yangra\Scheduling\Booking\CalendarService;
use Yangra\Scheduling\Notifications\TestEmail;
use Yangra\Scheduling\Protection\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /yangra/v1/admin/test-email`: sends the visitor confirmation for a sample booking to `to`, now, and says
 * whether wp_mail() took it. Needs CalendarAdminController::CAPABILITY; WordPress checks the `wp_rest` nonce.
 *
 * - `to`: one address. Required.
 * - `calendar`: the calendar whose confirmation (and template) to use. Without it, the first calendar.
 *
 * Answers `{ sent: true, to, message }`, or an error with a message for the owner:
 * `yangra_scheduling_invalid_email` (400), `yangra_scheduling_not_found` (404) for no such calendar,
 * `yangra_scheduling_rate_limited` (429) past LIMIT sends a minute by one user, and
 * `yangra_scheduling_email_failed` (500) with the mailer's own reason when it gave one.
 */
class TestEmailController {

	/**
	 * Most test emails one user may send in a window.
	 */
	const LIMIT = 5;

	/**
	 * Window length in seconds.
	 */
	const WINDOW = 60;

	/**
	 * Calendar service.
	 *
	 * @var CalendarService
	 */
	private $calendars;

	/**
	 * Sends the email.
	 *
	 * @var TestEmail
	 */
	private $test_email;

	/**
	 * Constructor.
	 *
	 * @param CalendarService $calendars  Calendar service.
	 * @param TestEmail       $test_email Sends the email.
	 */
	public function __construct( CalendarService $calendars, TestEmail $test_email ) {
		$this->calendars  = $calendars;
		$this->test_email = $test_email;
	}

	/**
	 * Registers the route. Runs on `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/test-email',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send' ),
				'permission_callback' => array( new CalendarAdminController( $this->calendars ), 'can_manage' ),
				'args'                => array(
					'to'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'calendar' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Sends the test email.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function send( WP_REST_Request $request ) {
		// Checked as typed: sanitize_email() would join "a@x.org, b@x.org" into one address that looks valid.
		$to = trim( (string) $request['to'] );
		if ( ! is_email( $to ) || sanitize_email( $to ) !== $to ) {
			return new WP_Error(
				'yangra_scheduling_invalid_email',
				__( 'Enter one valid email address to send the test to.', 'yangra-scheduling' ),
				array( 'status' => 400 )
			);
		}

		$calendar = $this->calendar( (int) $request['calendar'] );
		if ( null === $calendar ) {
			return new WP_Error(
				'yangra_scheduling_not_found',
				__( 'This calendar does not exist. It may have been deleted.', 'yangra-scheduling' ),
				array( 'status' => 404 )
			);
		}

		$now = time();
		$key = RateLimiter::PREFIX . 'test_email_' . get_current_user_id();
		if ( ! self::allows( $key, $now ) ) {
			return new WP_Error(
				'yangra_scheduling_rate_limited',
				/* translators: %d: most test emails allowed a minute. */
				sprintf( __( 'You can send up to %d test emails a minute. Wait a moment and try again.', 'yangra-scheduling' ), self::LIMIT ),
				array( 'status' => 429 )
			);
		}
		self::record( $key, $now );

		$failure = $this->test_email->send( $calendar, $to, new DateTimeImmutable( '@' . $now ) );

		if ( null !== $failure ) {
			return new WP_Error(
				'yangra_scheduling_email_failed',
				'' === $failure
					? __( 'WordPress could not send the email. Check your site’s mail setup, such as your SMTP plugin’s settings.', 'yangra-scheduling' )
					/* translators: %s: the error the mailer gave. */
					: sprintf( __( 'WordPress could not send the email: %s', 'yangra-scheduling' ), $failure ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response(
			array(
				'sent'    => true,
				'to'      => $to,
				/* translators: %s: email address. */
				'message' => sprintf( __( 'Sent to %s. Check your inbox and spam folder.', 'yangra-scheduling' ), $to ),
			)
		);
	}

	/**
	 * The calendar asked for, or the first one for 0.
	 *
	 * @param int $id Calendar ID, or 0.
	 * @return Calendar|null Null when there is no such calendar, or none at all.
	 */
	private function calendar( int $id ): ?Calendar {
		if ( 0 === $id ) {
			return $this->calendars->all()[0] ?? null;
		}

		try {
			return $this->calendars->get( $id );
		} catch ( CalendarError $error ) {
			return null;
		}
	}

	/**
	 * Whether the user may send another test email now. The window starts with the first send counted.
	 *
	 * @param string $key Transient name.
	 * @param int    $now Unix time.
	 * @return bool
	 */
	private static function allows( string $key, int $now ): bool {
		return self::count( $key, $now ) < self::LIMIT;
	}

	/**
	 * Counts a send.
	 *
	 * @param string $key Transient name.
	 * @param int    $now Unix time.
	 * @return void
	 */
	private static function record( string $key, int $now ): void {
		$count  = self::count( $key, $now );
		$window = get_transient( $key );
		$until  = $count > 0 && is_array( $window ) ? (int) $window['until'] : $now + self::WINDOW;

		set_transient(
			$key,
			array(
				'count' => $count + 1,
				'until' => $until,
			),
			max( 1, $until - $now )
		);
	}

	/**
	 * Sends counted in the current window.
	 *
	 * @param string $key Transient name.
	 * @param int    $now Unix time.
	 * @return int
	 */
	private static function count( string $key, int $now ): int {
		$window = get_transient( $key );

		if ( ! is_array( $window ) || ! isset( $window['count'], $window['until'] ) || (int) $window['until'] <= $now ) {
			return 0;
		}

		return (int) $window['count'];
	}
}
