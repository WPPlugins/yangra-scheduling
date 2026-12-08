<?php
/**
 * The report emails.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use DateTimeImmutable;
use DateTimeZone;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Notifications\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Writes a report as a plain-text email, with the same figures as the Reports screen: New activity, Appointments
 * held and Coming up (at most ReportBuilder::COMING_UP_LIMIT lines, then "and N more"). The footer links to the
 * full report on the Reports screen and to where these emails are turned off. Dates and times are in the report
 * period's timezone, in the site's date and time formats.
 *
 * From the report's details (Report::details()) it also has the change since the period before on every count,
 * approvals and reschedules, who cancelled and the owner's latest reasons, the busiest weekdays and start hours,
 * and, on every calendar together, a line per calendar. A daily report sent beside the calendar's daily agenda
 * leaves Coming up out, as the agenda lists the same day.
 */
final class ReportEmail {

	/**
	 * The calendar ID the Reports screen's address takes for every calendar together.
	 */
	const ALL_CALENDARS = -1;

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
	 * The Reports screen's address at a period and calendar.
	 *
	 * @var callable(string, int, string, string): string
	 */
	private $report_url;

	/**
	 * Where the owner turns a report off: takes its calendar, or null for every calendar together.
	 *
	 * @var callable(Calendar|null): string
	 */
	private $turn_off_url;

	/**
	 * The Bookings list filtered to a calendar's bookings awaiting approval (0 for every calendar).
	 *
	 * @var callable(int): string|null
	 */
	private $pending_url;

	/**
	 * Constructor.
	 *
	 * @param string        $date_format  PHP date format.
	 * @param string        $time_format  PHP time format.
	 * @param callable      $report_url   Takes the period's first date ("Y-m-d"), the calendar ID
	 *                                    (ALL_CALENDARS for every calendar), the period's kind and its last
	 *                                    date, returns the Reports screen's address there.
	 * @param callable      $turn_off_url Takes a report's calendar, or null for every calendar together, returns
	 *                                    where that report is turned off.
	 * @param callable|null $pending_url  Takes a calendar ID (0 for every calendar), returns the Bookings list of
	 *                                    its bookings awaiting approval; no link when null.
	 * @phpstan-param callable(string, int, string, string): string $report_url
	 * @phpstan-param callable(Calendar|null): string $turn_off_url
	 * @phpstan-param (callable(int): string)|null $pending_url
	 */
	public function __construct( string $date_format, string $time_format, callable $report_url, callable $turn_off_url, ?callable $pending_url = null ) {
		$this->date_format  = $date_format;
		$this->time_format  = $time_format;
		$this->report_url   = $report_url;
		$this->turn_off_url = $turn_off_url;
		$this->pending_url  = $pending_url;
	}

	/**
	 * A report's email.
	 *
	 * @param Report             $report     The report.
	 * @param Calendar|null      $calendar   Its calendar, or null for every calendar together.
	 * @param string[]           $recipients Who gets it.
	 * @param bool               $coming_up  Whether it has Coming up.
	 * @param array<int, string> $names      Calendar names by ID, for the line per calendar on every calendar.
	 * @return Email
	 * @phpstan-param list<string> $recipients
	 */
	public function report( Report $report, ?Calendar $calendar, array $recipients, bool $coming_up = true, array $names = array() ): Email {
		$period  = $report->period();
		$details = $report->details();
		$name    = null === $calendar ? __( 'All calendars', 'yangra-scheduling' ) : $calendar->name();
		$label   = PeriodLabel::of( $period, $this->date_format );

		$lines = array(
			$this->title( $period->kind(), $name ),
			$label,
			/* translators: %s: the period compared with, such as "the previous week". */
			sprintf( __( '▲ / ▼: change since %s.', 'yangra-scheduling' ), self::before( $period->kind() ) ),
			'',
		);

		$lines = array_merge(
			$lines,
			$this->new_activity( $report, $details, $calendar ),
			array( '' )
		);

		if ( $report->cancellations() > 0 ) {
			$lines = array_merge( $lines, $this->cancellations( $details, $period->timezone() ), array( '' ) );
		}

		$lines = array_merge( $lines, $this->held( $report, $details ), array( '' ) );

		if ( array() !== $details->calendars() ) {
			$lines = array_merge( $lines, self::by_calendar( $details, $names ), array( '' ) );
		}

		if ( $coming_up ) {
			$lines = array_merge( $lines, $this->coming_up( $report ), array( '' ) );
		}

		/* translators: %s: link to the Reports screen. */
		$lines[] = sprintf( __( 'View full report: %s', 'yangra-scheduling' ), ( $this->report_url )( $period->first_date(), null === $calendar ? self::ALL_CALENDARS : $calendar->id(), $period->kind(), $period->last_date() ) );
		/* translators: %s: link to where these reports are turned off. */
		$lines[] = sprintf( __( 'Turn off these reports: %s', 'yangra-scheduling' ), ( $this->turn_off_url )( $calendar ) );

		return new Email( $recipients, $this->subject( $period->kind(), $name, $label ), implode( "\n", $lines ) . "\n" );
	}

	/**
	 * The first line.
	 *
	 * @param string $kind Period kind.
	 * @param string $name Calendar name, or "All calendars".
	 * @return string
	 */
	private function title( string $kind, string $name ): string {
		switch ( $kind ) {
			case Period::DAY:
				/* translators: %s: calendar name, or "All calendars". */
				return sprintf( __( 'Daily report for %s', 'yangra-scheduling' ), $name );
			case Period::MONTH:
				/* translators: %s: calendar name, or "All calendars". */
				return sprintf( __( 'Monthly report for %s', 'yangra-scheduling' ), $name );
			default:
				/* translators: %s: calendar name. */
				return sprintf( __( 'Weekly report for %s', 'yangra-scheduling' ), $name );
		}
	}

	/**
	 * The subject.
	 *
	 * @param string $kind  Period kind.
	 * @param string $name  Calendar name, or "All calendars".
	 * @param string $label The period's label.
	 * @return string
	 */
	private function subject( string $kind, string $name, string $label ): string {
		switch ( $kind ) {
			case Period::DAY:
				/* translators: 1: calendar name, or "All calendars", 2: the day, such as "November 8, 2026". */
				return sprintf( __( 'Daily report: %1$s, %2$s', 'yangra-scheduling' ), $name, $label );
			case Period::MONTH:
				/* translators: 1: calendar name, or "All calendars", 2: the month, such as "October 2026". */
				return sprintf( __( 'Monthly report: %1$s, %2$s', 'yangra-scheduling' ), $name, $label );
			default:
				/* translators: 1: calendar name, 2: the week, such as "November 2, 2026 – November 8, 2026". */
				return sprintf( __( 'Weekly report: %1$s, %2$s', 'yangra-scheduling' ), $name, $label );
		}
	}

	/**
	 * New activity: new bookings, cancellations and the rate, approvals, reschedules and what's awaiting approval.
	 *
	 * @param Report        $report   Report.
	 * @param ReportDetails $details  Its details.
	 * @param Calendar|null $calendar Calendar, or null for every calendar.
	 * @return list<string>
	 */
	private function new_activity( Report $report, ReportDetails $details, ?Calendar $calendar ): array {
		$rate  = $report->cancel_rate();
		$lines = array(
			__( 'NEW ACTIVITY', 'yangra-scheduling' ),
			/* translators: %s: how many bookings were made, with the change since the period before when shown. */
			sprintf( __( 'New bookings: %s', 'yangra-scheduling' ), self::figure( $report->new_bookings(), $details, 'new_bookings' ) ),
			/* translators: %s: how many bookings were cancelled, with the change since the period before when shown. */
			sprintf( __( 'Cancellations: %s', 'yangra-scheduling' ), self::figure( $report->cancellations(), $details, 'cancellations' ) ),
			/* translators: %s: cancellations as a percentage of new bookings, such as 20%, or a dash when there were no new bookings. */
			sprintf( __( 'Cancel rate: %s', 'yangra-scheduling' ), null === $rate ? '—' : (int) round( $rate * 100 ) . '%' ),
		);

		$approvals = $details->approved() + $details->rejected() + $details->pending() + $details->previous( 'approved' ) + $details->previous( 'rejected' );
		if ( $approvals > 0 ) {
			/* translators: %s: how many bookings were approved, with the change. */
			$lines[] = sprintf( __( 'Approved: %s', 'yangra-scheduling' ), self::figure( $details->approved(), $details, 'approved' ) );
			/* translators: %s: how many bookings were rejected, with the change. */
			$lines[] = sprintf( __( 'Rejected: %s', 'yangra-scheduling' ), self::figure( $details->rejected(), $details, 'rejected' ) );
		}

		/* translators: %s: how many bookings were moved to another time, with the change. */
		$lines[] = sprintf( __( 'Rescheduled: %s', 'yangra-scheduling' ), self::figure( $details->rescheduled(), $details, 'rescheduled' ) );

		if ( $details->pending() > 0 ) {
			/* translators: %d: how many bookings are awaiting approval now. */
			$pending = sprintf( __( 'Awaiting approval now: %d', 'yangra-scheduling' ), $details->pending() );
			if ( null !== $this->pending_url ) {
				/* translators: 1: "Awaiting approval now: N", 2: link to the Bookings list of them. */
				$pending = sprintf( __( '%1$s — review: %2$s', 'yangra-scheduling' ), $pending, ( $this->pending_url )( null === $calendar ? 0 : $calendar->id() ) );
			}
			$lines[] = $pending;
		}

		return $lines;
	}

	/**
	 * Cancellations by who made them, and the owner's latest reasons.
	 *
	 * @param ReportDetails $details  Its details.
	 * @param DateTimeZone  $timezone Timezone to show dates in.
	 * @return list<string>
	 */
	private function cancellations( ReportDetails $details, DateTimeZone $timezone ): array {
		$by    = $details->cancelled_by();
		$lines = array(
			__( 'CANCELLATIONS', 'yangra-scheduling' ),
			/* translators: %d: how many bookings visitors cancelled. */
			sprintf( __( 'By visitors: %d', 'yangra-scheduling' ), $by['visitor'] ),
			/* translators: %d: how many bookings the site owner or staff cancelled. */
			sprintf( __( 'By you: %d', 'yangra-scheduling' ), $by['owner'] ),
		);
		if ( $by['unknown'] > 0 ) {
			/* translators: %d: how many cancellations were made before the plugin recorded who made them. */
			$lines[] = sprintf( __( 'Not recorded: %d', 'yangra-scheduling' ), $by['unknown'] );
		}

		if ( array() !== $details->reasons() ) {
			$lines[] = __( 'Your latest reasons:', 'yangra-scheduling' );
			foreach ( $details->reasons() as $booking ) {
				$when    = $booking->cancelled_at();
				$lines[] = sprintf(
					/* translators: 1: date it was cancelled, 2: the reason given. */
					__( '- %1$s: %2$s', 'yangra-scheduling' ),
					null === $when ? '' : wp_date( $this->date_format, $when->getTimestamp(), $timezone ),
					ReportDetails::excerpt( $booking->cancel_reason() )
				);
			}
		}

		return $lines;
	}

	/**
	 * Appointments held, and the busiest weekdays and start hours.
	 *
	 * @param Report        $report  Report.
	 * @param ReportDetails $details Its details.
	 * @return list<string>
	 */
	private function held( Report $report, ReportDetails $details ): array {
		$lines = array(
			__( 'APPOINTMENTS HELD', 'yangra-scheduling' ),
			/* translators: %s: how many appointments took place, with the change since the period before when shown. */
			sprintf( __( 'Appointments: %s', 'yangra-scheduling' ), self::figure( $report->held(), $details, 'held' ) ),
		);

		if ( array() === $details->weekdays() ) {
			return $lines;
		}

		$zone  = $report->period()->timezone();
		$days  = array();
		$hours = array();
		foreach ( $details->weekdays() as list( $weekday, $count ) ) {
			// 2026-11-01 is a Sunday, weekday 0.
			/* translators: 1: weekday name, 2: appointments on it. */
			$days[] = sprintf( __( '%1$s (%2$d)', 'yangra-scheduling' ), PeriodLabel::date( Period::shift( '2026-11-01', $weekday ), 'l', $zone ), $count );
		}
		foreach ( $details->hours() as list( $hour, $count ) ) {
			$time = ( new DateTimeImmutable( '2026-11-01 00:00:00', $zone ) )->setTime( $hour, 0 );
			/* translators: 1: a start time, such as 9:00 AM, 2: appointments starting in that hour. */
			$hours[] = sprintf( __( '%1$s (%2$d)', 'yangra-scheduling' ), wp_date( $this->time_format, $time->getTimestamp(), $zone ), $count );
		}

		/* translators: %s: up to three weekdays with their appointments, such as "Monday (4), Friday (2)". */
		$lines[] = sprintf( __( 'Busiest days: %s', 'yangra-scheduling' ), implode( ', ', $days ) );
		/* translators: %s: up to three start times with their appointments, such as "9:00 AM (3), 2:00 PM (2)". */
		$lines[] = sprintf( __( 'Busiest start times: %s', 'yangra-scheduling' ), implode( ', ', $hours ) );

		return $lines;
	}

	/**
	 * A line per calendar, on every calendar together.
	 *
	 * @param ReportDetails      $details Its details.
	 * @param array<int, string> $names   Calendar names by ID.
	 * @return list<string>
	 */
	private static function by_calendar( ReportDetails $details, array $names ): array {
		$lines = array( __( 'BY CALENDAR', 'yangra-scheduling' ) );
		foreach ( $details->calendars() as $row ) {
			$lines[] = sprintf(
				/* translators: 1: calendar name, 2: new bookings, 3: cancellations, 4: appointments held, 5: appointments coming up. */
				__( '%1$s: %2$d new, %3$d cancelled, %4$d held, %5$d coming up', 'yangra-scheduling' ),
				/* translators: %d: ID of a calendar since deleted. */
				$names[ $row['calendar_id'] ] ?? sprintf( __( 'Calendar %d', 'yangra-scheduling' ), $row['calendar_id'] ),
				$row['new_bookings'],
				$row['cancellations'],
				$row['held'],
				$row['coming_up']
			);
		}

		return $lines;
	}

	/**
	 * Coming up: what the report looks ahead to.
	 *
	 * @param Report $report Report.
	 * @return list<string>
	 */
	private function coming_up( Report $report ): array {
		$zone  = $report->period()->timezone();
		$lines = array(
			/* translators: %s: what's ahead, such as "November 9, 2026 – November 15, 2026". */
			sprintf( __( 'COMING UP: %s', 'yangra-scheduling' ), PeriodLabel::of( $report->coming_up_period(), $this->date_format ) ),
		);

		foreach ( $report->coming_up() as $booking ) {
			$lines[] = $this->line( $booking, $zone );
		}
		if ( $report->coming_up_more() > 0 ) {
			/* translators: %d: how many more appointments there are. */
			$lines[] = sprintf( _n( 'and %d more', 'and %d more', $report->coming_up_more(), 'yangra-scheduling' ), $report->coming_up_more() );
		}
		if ( 0 === $report->coming_up_total() ) {
			$lines[] = __( 'No appointments yet.', 'yangra-scheduling' );
		}

		return $lines;
	}

	/**
	 * A count, with its change since the period before.
	 *
	 * @param int           $count   The count.
	 * @param ReportDetails $details The report's details.
	 * @param string        $key     Which count, one of ReportDetails::COUNTS.
	 * @return string
	 */
	private static function figure( int $count, ReportDetails $details, string $key ): string {
		$change = $details->change( $key );
		if ( 0 === $change ) {
			/* translators: %d: a count that is the same as in the period before. */
			return sprintf( __( '%d (no change)', 'yangra-scheduling' ), $count );
		}

		return sprintf(
			/* translators: 1: a count, 2: ▲ for more than the period before or ▼ for fewer, 3: by how many. */
			__( '%1$d (%2$s %3$d)', 'yangra-scheduling' ),
			$count,
			$change > 0 ? '▲' : '▼',
			abs( $change )
		);
	}

	/**
	 * The period a report is compared with, in words.
	 *
	 * @param string $kind Period kind.
	 * @return string
	 */
	private static function before( string $kind ): string {
		switch ( $kind ) {
			case Period::DAY:
				return __( 'the day before', 'yangra-scheduling' );
			case Period::WEEK:
				return __( 'the week before', 'yangra-scheduling' );
			case Period::MONTH:
				return __( 'the month before', 'yangra-scheduling' );
			default:
				return __( 'the same number of days before', 'yangra-scheduling' );
		}
	}

	/**
	 * One appointment in Coming up: date, time, name and status.
	 *
	 * @param Booking      $booking  Booking.
	 * @param DateTimeZone $timezone Timezone to show it in.
	 * @return string
	 */
	private function line( Booking $booking, DateTimeZone $timezone ): string {
		$start = $booking->start()->getTimestamp();
		$name  = $booking->visitor()->name();

		return sprintf(
			/* translators: 1: date, 2: start time, 3: end time, 4: visitor's name, 5: status, such as Confirmed. */
			__( '%1$s, %2$s–%3$s: %4$s (%5$s)', 'yangra-scheduling' ),
			wp_date( $this->date_format, $start, $timezone ),
			wp_date( $this->time_format, $start, $timezone ),
			wp_date( $this->time_format, $booking->end()->getTimestamp(), $timezone ),
			'' === $name ? __( '(no name)', 'yangra-scheduling' ) : $name,
			self::status( $booking->status() )
		);
	}

	/**
	 * A status in words, as the Bookings and Reports screens show it.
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
			default:
				return $status;
		}
	}
}
