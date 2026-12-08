<?php
/**
 * The scheduled report job.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarStore;
use Yangra\Scheduling\Booking\Clock;
use Yangra\Scheduling\Notifications\Email;
use Yangra\Scheduling\Notifications\Mailer;
use Yangra\Scheduling\Notifications\NotificationQueue;

defined( 'ABSPATH' ) || exit;

/**
 * Emails each calendar's report, and the site-wide roll-up, on its own cadence: daily, weekly or monthly, at 08:00.
 *
 * Each report has a subject: a calendar ID, in the calendar's timezone, or ROLLUP for every calendar together, in
 * the site's timezone. Its cadence comes from a callable (see cadence()): the calendar's own setting, or the
 * roll-up's. A run goes out at 08:00 local on the day after the period ends:
 *
 * - Daily: every day, on the day before; Coming up is the day of the run.
 * - Weekly: on the first day of the week (WordPress's "Week starts on"), on the week before; Coming up is the
 *   week of the run.
 * - Monthly: on the 1st, on the month before; Coming up is the next 30 days.
 *
 * Two Action Scheduler hooks:
 *
 * - The run (RUN_HOOK): one single action per subject, for one cadence and run date. Each run schedules the
 *   subject's next one and sends. A chain of single actions, so DST never moves it off 08:00. sync() adds missing
 *   runs, moves those whose cadence or timezone changed, and drops those whose subject is gone or has no report.
 * - The retry (RETRY_HOOK): a send wp_mail() refused, tried again after 1, 5 and then 15 minutes.
 *
 * A calendar's report goes to its notification recipients and the site admin, once each; while the roll-up is on,
 * the site admin is left out unless the calendar's "Also send to site admin" box is ticked. The roll-up goes to the
 * site admin. A daily report leaves Coming up out while the calendar's daily agenda is on. An empty report isn't
 * sent, nor one with nobody to get it. Files from the `yangra_scheduling_report_files` filter are attached.
 *
 * Idempotent per (subject, cadence, period): the first date of the latest period sent is kept per subject and
 * cadence, and a send for that period or an earlier one does nothing.
 */
final class ScheduledReports {

	/**
	 * Action Scheduler hook a subject's runs are on.
	 */
	const RUN_HOOK = 'yangra_scheduling_scheduled_report';

	/**
	 * Action Scheduler hook a refused send is retried on.
	 */
	const RETRY_HOOK = 'yangra_scheduling_send_scheduled_report';

	/**
	 * Option keeping, per "subject:cadence", the first date of the latest period whose report was sent.
	 */
	const SENT_OPTION = 'yangra_scheduling_scheduled_reports_sent';

	/**
	 * The subject that is every calendar together.
	 */
	const ROLLUP = 0;

	/**
	 * Local time reports go out, "H:i".
	 */
	const SEND_TIME = '08:00';

	/**
	 * Period kinds by cadence.
	 */
	const KINDS = array(
		Calendar::REPORT_DAILY   => Period::DAY,
		Calendar::REPORT_WEEKLY  => Period::WEEK,
		Calendar::REPORT_MONTHLY => Period::MONTH,
	);

	/**
	 * Calendars.
	 *
	 * @var CalendarStore
	 */
	private $calendars;

	/**
	 * Report builder, shared with the Reports screen.
	 *
	 * @var ReportBuilder
	 */
	private $builder;

	/**
	 * Writes the email.
	 *
	 * @var ReportEmail
	 */
	private $emails;

	/**
	 * Sends it.
	 *
	 * @var Mailer
	 */
	private $mailer;

	/**
	 * Clock.
	 *
	 * @var Clock
	 */
	private $clock;

	/**
	 * Takes a calendar, or null for the roll-up, returns its cadence or null for none. Read when a job runs.
	 *
	 * @var callable(Calendar|null): ?string
	 */
	private $cadence;

	/**
	 * Takes a calendar, returns whether its daily agenda goes out.
	 *
	 * @var callable(Calendar): bool
	 */
	private $agenda;

	/**
	 * The site's timezone, the roll-up's.
	 *
	 * @var DateTimeZone
	 */
	private $site_timezone;

	/**
	 * First weekday, 0 (Sunday) to 6, as WordPress's `start_of_week` option.
	 *
	 * @var int
	 */
	private $start_of_week;

	/**
	 * The site admin's address.
	 *
	 * @var string
	 */
	private $admin_email;

	/**
	 * Constructor.
	 *
	 * @param CalendarStore $calendars     Calendars.
	 * @param ReportBuilder $builder       Report builder.
	 * @param ReportEmail   $emails        Writes the email.
	 * @param Mailer        $mailer        Sends it.
	 * @param Clock         $clock         Clock.
	 * @param callable      $cadence       Takes a calendar, or null for the roll-up, returns its cadence or null for
	 *                                     none.
	 * @param callable      $agenda        Takes a calendar, returns whether its daily agenda goes out.
	 * @param DateTimeZone  $site_timezone The site's timezone.
	 * @param int           $start_of_week First weekday, 0 (Sunday) to 6.
	 * @param string        $admin_email   The site admin's address.
	 * @phpstan-param callable(Calendar|null): ?string $cadence
	 * @phpstan-param callable(Calendar): bool $agenda
	 */
	public function __construct( CalendarStore $calendars, ReportBuilder $builder, ReportEmail $emails, Mailer $mailer, Clock $clock, callable $cadence, callable $agenda, DateTimeZone $site_timezone, int $start_of_week, string $admin_email ) {
		$this->calendars     = $calendars;
		$this->builder       = $builder;
		$this->emails        = $emails;
		$this->mailer        = $mailer;
		$this->clock         = $clock;
		$this->cadence       = $cadence;
		$this->agenda        = $agenda;
		$this->site_timezone = $site_timezone;
		$this->start_of_week = $start_of_week;
		$this->admin_email   = $admin_email;
	}

	/**
	 * A report's cadence: the calendar's own, or the roll-up's for none.
	 *
	 * @param Calendar|null $calendar Calendar, or null for the roll-up.
	 * @param string        $rollup   The roll-up's cadence setting.
	 * @return string|null A cadence other than off, or null for none.
	 */
	public static function cadence( ?Calendar $calendar, string $rollup ): ?string {
		$cadence = null === $calendar ? $rollup : $calendar->report_cadence();

		return isset( self::KINDS[ $cadence ] ) ? $cadence : null;
	}

	/**
	 * A subject's run: schedules its next one, then sends the report on the period that ended before the run's
	 * date. Does nothing, and schedules nothing, once the subject is gone or its cadence is no longer this one;
	 * sync() puts the right run in place.
	 *
	 * @param int    $subject Calendar ID, or ROLLUP.
	 * @param string $cadence Cadence.
	 * @param string $date    The run's date, "Y-m-d", local.
	 * @return void
	 * @throws RuntimeException When wp_mail() refuses it, from send().
	 */
	public function run( $subject, $cadence, $date ): void {
		$subject  = (int) $subject;
		$cadence  = (string) $cadence;
		$calendar = self::ROLLUP === $subject ? null : $this->calendars->find_calendar( $subject );
		if ( ( self::ROLLUP !== $subject && null === $calendar ) || ( $this->cadence )( $calendar ) !== $cadence ) {
			return;
		}

		$scheduled = false;
		foreach ( self::pending_runs() as $run ) {
			$scheduled = $scheduled || $run['subject'] === $subject;
		}
		if ( ! $scheduled ) {
			$timezone = $this->timezone( $calendar );
			self::schedule( $subject, $cadence, self::next_date( $cadence, $this->clock->now(), $timezone, $this->start_of_week ), $timezone );
		}

		$this->send( $subject, $cadence, (string) $date );
	}

	/**
	 * Sends one subject's report for a run date. Does nothing when the subject is gone or no longer on this
	 * cadence, the period hasn't ended, it was already sent, the report is empty or nobody is to get it.
	 *
	 * @param int    $subject Calendar ID, or ROLLUP.
	 * @param string $cadence Cadence.
	 * @param string $date    The run's date, "Y-m-d", local.
	 * @param int    $attempt Retries so far.
	 * @return void
	 * @throws RuntimeException When wp_mail() refuses it, so Action Scheduler logs the failure. A retry is queued
	 *                          first, unless this was the last.
	 */
	public function send( $subject, $cadence, $date, $attempt = 0 ): void {
		$subject  = (int) $subject;
		$cadence  = (string) $cadence;
		$date     = (string) $date;
		$now      = $this->clock->now();
		$calendar = self::ROLLUP === $subject ? null : $this->calendars->find_calendar( $subject );
		if ( ( self::ROLLUP !== $subject && null === $calendar ) || ( $this->cadence )( $calendar ) !== $cadence ) {
			return;
		}

		$period = self::period( $cadence, $date, $this->timezone( $calendar ), $this->start_of_week );
		if ( null === $period || $period->end() > $now || self::was_sent( $subject, $cadence, $period->first_date() ) ) {
			return;
		}

		$report     = $this->builder->build( null === $calendar ? null : $calendar->id(), $period );
		$coming_up  = ! ( Calendar::REPORT_DAILY === $cadence && null !== $calendar && ( $this->agenda )( $calendar ) );
		$recipients = $this->recipients( $calendar );
		if ( $report->is_empty( $coming_up ) || array() === $recipients ) {
			return;
		}

		$email = $this->emails->report( $report, $calendar, $recipients, $coming_up, $this->names() );
		/**
		 * Filters the files attached to a scheduled report email.
		 *
		 * @param array<string, string> $files    Contents by file name.
		 * @param Report                $report   The report.
		 * @param Calendar|null         $calendar Its calendar, or null for every calendar together.
		 */
		$files = (array) apply_filters( 'yangra_scheduling_report_files', array(), $report, $calendar );
		foreach ( $files as $name => $contents ) {
			$email = $email->with_file( (string) $name, (string) $contents );
		}

		if ( $this->mailer->send( $email ) ) {
			self::mark_sent( $subject, $cadence, $period->first_date() );
			return;
		}

		$attempt = (int) $attempt;
		$retries = count( NotificationQueue::RETRY_DELAYS );
		if ( $attempt < $retries ) {
			as_schedule_single_action( $now->getTimestamp() + NotificationQueue::RETRY_DELAYS[ $attempt ], self::RETRY_HOOK, self::retry_args( $subject, $cadence, $date, $attempt + 1 ), NotificationQueue::GROUP );

			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by Action Scheduler, never shown raw.
			throw new RuntimeException( sprintf( 'The %s report for subject %d was not sent. Retry %d of %d is queued.', $cadence, $subject, $attempt + 1, $retries ) );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by Action Scheduler, never shown raw.
		throw new RuntimeException( sprintf( 'The %s report for subject %d was not sent after %d retries. Giving up.', $cadence, $subject, $retries ) );
	}

	/**
	 * Who gets a report: a calendar's notification recipients and the site admin, once each, the admin left out
	 * while the roll-up is on unless the calendar's box is ticked; the site admin for the roll-up.
	 *
	 * @param Calendar|null $calendar Calendar, or null for the roll-up.
	 * @return list<string>
	 */
	public function recipients( ?Calendar $calendar ): array {
		if ( null === $calendar ) {
			return Email::unique_addresses( array( $this->admin_email ) );
		}

		$addresses = Email::unique_addresses( array_merge( $calendar->notification_emails(), array( $this->admin_email ) ) );
		if ( null === ( $this->cadence )( null ) || $calendar->reports_to_admin() ) {
			return $addresses;
		}

		$admin = strtolower( trim( $this->admin_email ) );

		return array_values(
			array_filter(
				$addresses,
				static function ( string $address ) use ( $admin ): bool {
					return strtolower( $address ) !== $admin;
				}
			)
		);
	}

	/**
	 * The period a run reports on: the day, week or month holding the day before the run's date.
	 *
	 * @param string       $cadence       Cadence.
	 * @param string       $date          The run's date, "Y-m-d".
	 * @param DateTimeZone $timezone      Timezone.
	 * @param int          $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return Period|null Null for a cadence or date that isn't one.
	 */
	public static function period( string $cadence, string $date, DateTimeZone $timezone, int $start_of_week ): ?Period {
		if ( ! isset( self::KINDS[ $cadence ] ) || null === Period::day_of( $date, $timezone ) ) {
			return null;
		}

		return Period::of( self::KINDS[ $cadence ], Period::shift( $date, -1 ), $timezone, $start_of_week );
	}

	/**
	 * The date of the first run after now: the first day a cadence runs on whose 08:00 is still ahead.
	 *
	 * @param string            $cadence       Cadence.
	 * @param DateTimeImmutable $now           Now.
	 * @param DateTimeZone      $timezone      Timezone.
	 * @param int               $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return string "Y-m-d".
	 */
	public static function next_date( string $cadence, DateTimeImmutable $now, DateTimeZone $timezone, int $start_of_week ): string {
		$date = $now->setTimezone( $timezone )->format( 'Y-m-d' );
		if ( ! self::runs_on( $cadence, $date, $start_of_week ) || self::at( $date, $timezone ) <= $now ) {
			$date = self::following( $cadence, $date, $start_of_week );
		}

		return $date;
	}

	/**
	 * When a run for a date is due: 08:00 that day, or the time it becomes on a day DST skips it.
	 *
	 * @param string       $date     Date, "Y-m-d".
	 * @param DateTimeZone $timezone Timezone.
	 * @return DateTimeImmutable
	 */
	public static function at( string $date, DateTimeZone $timezone ): DateTimeImmutable {
		return new DateTimeImmutable( $date . ' ' . self::SEND_TIME . ':00', $timezone );
	}

	/**
	 * Every report that has a cadence: each calendar's, in its timezone, and the roll-up's, in the site's.
	 *
	 * @param callable     $cadence       Takes a calendar, or null for the roll-up, returns its cadence or null.
	 * @param Calendar[]   $calendars     Every calendar.
	 * @param DateTimeZone $site_timezone The site's timezone.
	 * @return list<array{subject: int, cadence: string, timezone: DateTimeZone}>
	 * @phpstan-param callable(Calendar|null): ?string $cadence
	 */
	public static function schedules( callable $cadence, array $calendars, DateTimeZone $site_timezone ): array {
		$schedules = array();
		foreach ( $calendars as $calendar ) {
			$chosen = $cadence( $calendar );
			if ( null !== $chosen ) {
				$schedules[] = array(
					'subject'  => $calendar->id(),
					'cadence'  => $chosen,
					'timezone' => $calendar->timezone(),
				);
			}
		}

		$rollup = $cadence( null );
		if ( null !== $rollup ) {
			$schedules[] = array(
				'subject'  => self::ROLLUP,
				'cadence'  => $rollup,
				'timezone' => $site_timezone,
			);
		}

		return $schedules;
	}

	/**
	 * Puts each report's run right, reading only when nothing needs changing: adds the missing ones, moves those on
	 * another cadence or not due at 08:00 on a day their cadence runs, in their timezone, and drops any second one
	 * and those of reports no longer sent. With no report to send, removes every job, retries too.
	 *
	 * @param array[]           $schedules     From schedules().
	 * @param DateTimeImmutable $now           Now.
	 * @param int               $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return void
	 * @phpstan-param list<array{subject: int, cadence: string, timezone: DateTimeZone}> $schedules
	 */
	public static function sync( array $schedules, DateTimeImmutable $now, int $start_of_week ): void {
		$runs = self::pending_runs();

		if ( array() === $schedules ) {
			if ( array() !== $runs ) {
				self::unschedule();
			}
			return;
		}

		$by_subject = array();
		foreach ( $schedules as $schedule ) {
			$by_subject[ $schedule['subject'] ] = $schedule;
		}

		$kept = array();
		foreach ( $runs as $run ) {
			$schedule = $by_subject[ $run['subject'] ] ?? null;
			$on_time  = null !== $schedule && null !== $run['time']
				&& $run['cadence'] === $schedule['cadence']
				&& self::runs_on( $schedule['cadence'], $run['date'], $start_of_week )
				&& self::at( $run['date'], $schedule['timezone'] )->getTimestamp() === $run['time'];

			if ( $on_time && ! isset( $kept[ $run['subject'] ] ) ) {
				$kept[ $run['subject'] ] = true;
				continue;
			}
			as_unschedule_action( self::RUN_HOOK, $run['args'], NotificationQueue::GROUP );
		}

		foreach ( $by_subject as $subject => $schedule ) {
			if ( ! isset( $kept[ $subject ] ) ) {
				self::schedule( (int) $subject, $schedule['cadence'], self::next_date( $schedule['cadence'], $now, $schedule['timezone'], $start_of_week ), $schedule['timezone'] );
			}
		}
	}

	/**
	 * Removes every run and queued retry.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		// By hook alone: each job has its own arguments.
		as_unschedule_all_actions( self::RUN_HOOK );
		as_unschedule_all_actions( self::RETRY_HOOK );
	}

	/**
	 * Whether a cadence runs on a date: daily every day, weekly on the week's first day, monthly on the 1st.
	 *
	 * @param string $cadence       Cadence.
	 * @param string $date          Date, "Y-m-d".
	 * @param int    $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return bool
	 */
	private static function runs_on( string $cadence, string $date, int $start_of_week ): bool {
		$day = Period::day_of( $date, new DateTimeZone( 'UTC' ) );
		if ( null === $day ) {
			return false;
		}

		switch ( $cadence ) {
			case Calendar::REPORT_DAILY:
				return true;
			case Calendar::REPORT_WEEKLY:
				return Period::week_of( $date, new DateTimeZone( 'UTC' ), $start_of_week )->first_date() === $date;
			case Calendar::REPORT_MONTHLY:
				return '01' === substr( $date, 8, 2 );
			default:
				return false;
		}
	}

	/**
	 * The next date after one that a cadence runs on.
	 *
	 * @param string $cadence       Cadence.
	 * @param string $date          Date, "Y-m-d".
	 * @param int    $start_of_week First weekday, 0 (Sunday) to 6.
	 * @return string "Y-m-d".
	 */
	private static function following( string $cadence, string $date, int $start_of_week ): string {
		$kind = self::KINDS[ $cadence ] ?? Period::DAY;
		$held = Period::of( $kind, $date, new DateTimeZone( 'UTC' ), $start_of_week );

		return null === $held ? Period::shift( $date, 1 ) : $held->next()->first_date();
	}

	/**
	 * A report's timezone: its calendar's, or the site's for the roll-up.
	 *
	 * @param Calendar|null $calendar Calendar, or null for the roll-up.
	 * @return DateTimeZone
	 */
	private function timezone( ?Calendar $calendar ): DateTimeZone {
		return null === $calendar ? $this->site_timezone : $calendar->timezone();
	}

	/**
	 * Every calendar's name, by ID, for the roll-up's line per calendar.
	 *
	 * @return array<int, string>
	 */
	private function names(): array {
		$names = array();
		foreach ( $this->calendars->all_calendars() as $calendar ) {
			$names[ $calendar->id() ] = $calendar->name();
		}

		return $names;
	}

	/**
	 * Schedules a subject's run for a date.
	 *
	 * @param int          $subject  Calendar ID, or ROLLUP.
	 * @param string       $cadence  Cadence.
	 * @param string       $date     Date, "Y-m-d", local.
	 * @param DateTimeZone $timezone Timezone.
	 * @return void
	 */
	private static function schedule( int $subject, string $cadence, string $date, DateTimeZone $timezone ): void {
		as_schedule_single_action(
			self::at( $date, $timezone )->getTimestamp(),
			self::RUN_HOOK,
			array(
				'subject' => $subject,
				'cadence' => $cadence,
				'date'    => $date,
			),
			NotificationQueue::GROUP
		);
	}

	/**
	 * The runs waiting to run. The running one doesn't count, so it can schedule the next.
	 *
	 * @return list<array{args: array<mixed>, subject: int, cadence: string, date: string, time: int|null}>
	 */
	private static function pending_runs(): array {
		$actions = as_get_scheduled_actions(
			array(
				'hook'     => self::RUN_HOOK,
				'group'    => NotificationQueue::GROUP,
				'status'   => 'pending', // ActionScheduler_Store::STATUS_PENDING.
				'per_page' => -1,
			)
		);

		$runs = array();
		foreach ( $actions as $action ) {
			$args     = (array) $action->get_args();
			$schedule = $action->get_schedule();
			// Every schedule Action Scheduler stores has get_date(); the interface only has next(), deprecated.
			$due = method_exists( $schedule, 'get_date' ) ? $schedule->get_date() : null;

			$runs[] = array(
				'args'    => $args,
				'subject' => (int) ( $args['subject'] ?? -1 ),
				'cadence' => (string) ( $args['cadence'] ?? '' ),
				'date'    => (string) ( $args['date'] ?? '' ),
				'time'    => null === $due ? null : $due->getTimestamp(),
			);
		}

		return $runs;
	}

	/**
	 * Whether a subject's report on a period, or a later one, was sent on a cadence.
	 *
	 * @param int    $subject Calendar ID, or ROLLUP.
	 * @param string $cadence Cadence.
	 * @param string $first   The period's first date, "Y-m-d".
	 * @return bool
	 */
	private static function was_sent( int $subject, string $cadence, string $first ): bool {
		$sent = get_option( self::SENT_OPTION, array() );
		$key  = $subject . ':' . $cadence;

		return is_array( $sent ) && isset( $sent[ $key ] ) && (string) $sent[ $key ] >= $first;
	}

	/**
	 * Records that a subject's report on a period was sent.
	 *
	 * @param int    $subject Calendar ID, or ROLLUP.
	 * @param string $cadence Cadence.
	 * @param string $first   The period's first date, "Y-m-d".
	 * @return void
	 */
	private static function mark_sent( int $subject, string $cadence, string $first ): void {
		$sent = get_option( self::SENT_OPTION, array() );
		$sent = is_array( $sent ) ? $sent : array();

		$sent[ $subject . ':' . $cadence ] = $first;
		update_option( self::SENT_OPTION, $sent, false );
	}

	/**
	 * A retry's arguments, in the order send() takes them.
	 *
	 * @param int    $subject Calendar ID, or ROLLUP.
	 * @param string $cadence Cadence.
	 * @param string $date    The run's date.
	 * @param int    $attempt Retries so far.
	 * @return array{subject: int, cadence: string, date: string, attempt: int}
	 */
	private static function retry_args( int $subject, string $cadence, string $date, int $attempt ): array {
		return array(
			'subject' => $subject,
			'cadence' => $cadence,
			'date'    => $date,
			'attempt' => $attempt,
		);
	}
}
