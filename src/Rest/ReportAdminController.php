<?php
/**
 * Admin report endpoint.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Rest;

use DateTimeImmutable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarError;
use Yangra\Scheduling\Booking\CalendarService;
use Yangra\Scheduling\Booking\Clock;
use Yangra\Scheduling\Admin\BookingsPage;
use Yangra\Scheduling\Reports\Period;
use Yangra\Scheduling\Reports\PeriodLabel;
use Yangra\Scheduling\Reports\Report;
use Yangra\Scheduling\Reports\ReportBuilder;
use Yangra\Scheduling\Reports\ReportDetails;

defined( 'ABSPATH' ) || exit;

/**
 * Thin adapter over ReportBuilder for the Reports screen. Needs CalendarAdminController::CAPABILITY.
 *
 * `GET /yangra/v1/admin/reports?calendar=&period=week&start=Y-m-d&end=Y-m-d`: the report on the period of that
 * kind holding `start`, in the calendar's timezone, with weeks starting on the WordPress "Week starts on" day.
 * Without `start`, the last complete one. `period` is one of Period::KINDS. A `custom` period runs from `start`
 * to `end`, at most MAX_CUSTOM_DAYS days; anything else is `invalid_range` (400). `calendar` 0 reports on every
 * calendar in the site's timezone. A calendar that doesn't exist is `calendar_not_found` (404).
 *
 * The response has `calendar` (`id`, `name`, `timezone`, or null for every calendar), `timezone`, `period`
 * (`kind`, `start` and `end` as inclusive local dates, `label`), `previous` and `next` (each `{ start, end }`;
 * `next` null until the period has ended), `current` (the first date of the period of this kind holding today,
 * empty for custom), `new_activity` (`new_bookings`, `cancellations`, `cancel_rate` 0–n or null with no new
 * bookings), `held`, `coming_up` (`period`, `bookings` as the bookings list shows them, `total`, `more`), and
 * `details` (see details()).
 */
class ReportAdminController {

	/**
	 * Most days a custom period may span.
	 */
	const MAX_CUSTOM_DAYS = 366;

	/**
	 * Calendar service.
	 *
	 * @var CalendarService
	 */
	private $calendars;

	/**
	 * Report builder.
	 *
	 * @var ReportBuilder
	 */
	private $builder;

	/**
	 * Clock, for this week.
	 *
	 * @var Clock
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param CalendarService $calendars Calendar service.
	 * @param ReportBuilder   $builder   Report builder.
	 * @param Clock           $clock     Clock.
	 */
	public function __construct( CalendarService $calendars, ReportBuilder $builder, Clock $clock ) {
		$this->calendars = $calendars;
		$this->builder   = $builder;
		$this->clock     = $clock;
	}

	/**
	 * Registers REST routes. Runs on `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			BookingController::ROUTE_NAMESPACE,
			'/admin/reports',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_report' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'calendar' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
						'period'   => array(
							'type'    => 'string',
							'enum'    => Period::KINDS,
							'default' => Period::WEEK,
						),
						'start'    => array(
							'type'    => 'string',
							'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
							'default' => '',
						),
						'end'      => array(
							'type'    => 'string',
							'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
							'default' => '',
						),
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may see reports.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage() {
		if ( current_user_can( CalendarAdminController::CAPABILITY ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to see reports.', 'yangra-scheduling' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * One report.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_report( WP_REST_Request $request ) {
		$calendar = null;
		if ( (int) $request['calendar'] > 0 ) {
			try {
				$calendar = $this->calendars->get( (int) $request['calendar'] );
			} catch ( CalendarError $error ) {
				return new WP_Error(
					'yangra_scheduling_' . CalendarError::NOT_FOUND,
					__( 'That calendar no longer exists.', 'yangra-scheduling' ),
					array( 'status' => 404 )
				);
			}
		}

		$timezone      = null === $calendar ? wp_timezone() : $calendar->timezone();
		$start_of_week = (int) get_option( 'start_of_week', 1 );
		$now           = $this->clock->now();
		$kind          = (string) $request['period'];
		$current       = Period::CUSTOM === $kind ? null : Period::containing( $kind, $now, $timezone, $start_of_week );

		if ( null === $current ) {
			$period = Period::custom( (string) $request['start'], (string) $request['end'], $timezone );
			if ( null === $period || $period->days() > self::MAX_CUSTOM_DAYS ) {
				return new WP_Error(
					'yangra_scheduling_invalid_range',
					/* translators: %d: most days a custom range may span. */
					sprintf( __( 'Choose a start date on or before the end date, at most %d days apart.', 'yangra-scheduling' ), self::MAX_CUSTOM_DAYS ),
					array( 'status' => 400 )
				);
			}
		} else {
			$period = Period::of( $kind, (string) $request['start'], $timezone, $start_of_week ) ?? $current->previous();
		}

		$report = $this->builder->build( null === $calendar ? null : $calendar->id(), $period );
		$names  = $this->calendars_by_id();
		$next   = $period->next();

		return new WP_REST_Response(
			array(
				'calendar'     => null === $calendar ? null : array(
					'id'       => $calendar->id(),
					'name'     => $calendar->name(),
					'timezone' => $timezone->getName(),
				),
				'timezone'     => $timezone->getName(),
				'period'       => self::period( $period ),
				'previous'     => self::bounds( $period->previous() ),
				'next'         => $period->end() <= $now ? self::bounds( $next ) : null,
				'current'      => null === $current ? '' : $current->first_date(),
				'new_activity' => array(
					'new_bookings'  => $report->new_bookings(),
					'cancellations' => $report->cancellations(),
					'cancel_rate'   => $report->cancel_rate(),
				),
				'held'         => $report->held(),
				'coming_up'    => array(
					'period'   => self::period( $report->coming_up_period() ),
					'bookings' => array_map(
						static function ( Booking $booking ) use ( $names ): array {
							return BookingAdminController::summary( $booking, $names[ $booking->calendar_id() ] ?? null );
						},
						$report->coming_up()
					),
					'total'    => $report->coming_up_total(),
					'more'     => $report->coming_up_more(),
				),
				'details'      => $this->details( $report, $names ),
			)
		);
	}

	/**
	 * The report's details as the screen shows them: `counts`, `previous` and `change` (each by
	 * ReportDetails::COUNTS key), `pending` and `pending_url`, `cancelled_by`, `reasons` (`booking`, `date`,
	 * `reason`, latest first), `weekdays` and `hours` (`label`, `count`, busiest first) and `calendars` (a row per
	 * calendar on every calendar: `id`, `name`, `new_bookings`, `cancellations`, `held`, `coming_up`).
	 *
	 * @param Report               $report Report.
	 * @param array<int, Calendar> $names  Every calendar, by ID.
	 * @return array<string, mixed>
	 */
	private function details( Report $report, array $names ): array {
		$details     = $report->details();
		$zone        = $report->period()->timezone();
		$date_format = (string) get_option( 'date_format' );
		$time_format = (string) get_option( 'time_format' );
		$counts      = array();
		$previous    = array();
		$change      = array();
		foreach ( ReportDetails::COUNTS as $key ) {
			$counts[ $key ]   = $details->count( $key );
			$previous[ $key ] = $details->previous( $key );
			$change[ $key ]   = $details->change( $key );
		}

		return array(
			'counts'       => $counts,
			'previous'     => $previous,
			'change'       => $change,
			'pending'      => $details->pending(),
			'pending_url'  => BookingsPage::pending_url( (int) $report->calendar_id() ),
			'cancelled_by' => $details->cancelled_by(),
			'reasons'      => array_map(
				static function ( Booking $booking ) use ( $zone, $date_format ): array {
					$when = $booking->cancelled_at();
					return array(
						'booking' => $booking->id(),
						'date'    => null === $when ? '' : (string) wp_date( $date_format, $when->getTimestamp(), $zone ),
						'reason'  => ReportDetails::excerpt( $booking->cancel_reason() ),
					);
				},
				$details->reasons()
			),
			'weekdays'     => array_map(
				static function ( array $weekday ) use ( $zone ): array {
					// 2026-11-01 is a Sunday, weekday 0.
					return array(
						'label' => PeriodLabel::date( Period::shift( '2026-11-01', $weekday[0] ), 'l', $zone ),
						'count' => $weekday[1],
					);
				},
				$details->weekdays()
			),
			'hours'        => array_map(
				static function ( array $hour ) use ( $zone, $time_format ): array {
					$time = ( new DateTimeImmutable( '2026-11-01 00:00:00', $zone ) )->setTime( $hour[0], 0 );
					return array(
						'label' => (string) wp_date( $time_format, $time->getTimestamp(), $zone ),
						'count' => $hour[1],
					);
				},
				$details->hours()
			),
			'calendars'    => array_map(
				static function ( array $row ) use ( $names ): array {
					$calendar = $names[ $row['calendar_id'] ] ?? null;
					return array(
						'id'            => $row['calendar_id'],
						/* translators: %d: ID of a calendar since deleted. */
						'name'          => null === $calendar ? sprintf( __( 'Calendar %d', 'yangra-scheduling' ), $row['calendar_id'] ) : $calendar->name(),
						'new_bookings'  => $row['new_bookings'],
						'cancellations' => $row['cancellations'],
						'held'          => $row['held'],
						'coming_up'     => $row['coming_up'],
					);
				},
				$details->calendars()
			),
		);
	}

	/**
	 * A period's first and last date.
	 *
	 * @param Period $period Period.
	 * @return array{start: string, end: string}
	 */
	private static function bounds( Period $period ): array {
		return array(
			'start' => $period->first_date(),
			'end'   => $period->last_date(),
		);
	}

	/**
	 * A period as the screen shows it.
	 *
	 * @param Period $period Period.
	 * @return array<string, string>
	 */
	private static function period( Period $period ): array {
		return array(
			'kind'  => $period->kind(),
			'start' => $period->first_date(),
			'end'   => $period->last_date(),
			'label' => PeriodLabel::of( $period, (string) get_option( 'date_format' ) ),
		);
	}

	/**
	 * Every calendar, read now.
	 *
	 * @return array<int, Calendar> By ID.
	 */
	private function calendars_by_id(): array {
		$calendars = array();
		foreach ( $this->calendars->all() as $calendar ) {
			$calendars[ $calendar->id() ] = $calendar;
		}

		return $calendars;
	}
}
