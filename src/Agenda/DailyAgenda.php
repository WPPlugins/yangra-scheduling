<?php
/**
 * The daily agenda job.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Agenda;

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
 * Emails each calendar's agenda for the day at its send time in the calendar's timezone.
 *
 * Each calendar's send time, or whether it gets none, comes from a callable (see send_time()): the calendar's own
 * switch and time. Changing either changes what it answers, and sync() moves the runs to match.
 *
 * Two Action Scheduler hooks:
 *
 * - The run (RUN_HOOK): one single action per calendar, for one local date, due at the send time that day. Each
 *   run schedules the calendar's next one, for the following local day (or today, when the run is days late), and
 *   sends. A chain of single actions rather than a fixed interval, so a DST change never moves it off its time.
 *   sync() puts each calendar's run right: it adds missing ones, moves those not due at their calendar's send time
 *   (its timezone or time changed), and drops those whose calendar is gone or gets no agenda.
 * - The retry (RETRY_HOOK): a send wp_mail() refused, tried again like the booking emails, after 1, 5 and then
 *   15 minutes.
 *
 * A send goes out only during its own local day, so a late run still sends and one after that day has ended
 * doesn't. An empty agenda isn't sent. It goes to the calendar's notification recipients, once each.
 * Idempotent per (calendar, date): the latest date sent is kept per calendar, and a send for that date or an
 * earlier one does nothing.
 */
final class DailyAgenda {

	/**
	 * Action Scheduler hook a calendar's daily run is on.
	 */
	const RUN_HOOK = 'yangra_scheduling_daily_agenda';

	/**
	 * Action Scheduler hook a refused send is retried on.
	 */
	const RETRY_HOOK = 'yangra_scheduling_send_daily_agenda';

	/**
	 * Option keeping, per calendar ID, the latest date whose agenda was sent.
	 */
	const SENT_OPTION = 'yangra_scheduling_agendas_sent';

	/**
	 * Local time it goes out unless the calendar says otherwise, "H:i".
	 */
	const SEND_TIME = Calendar::DEFAULT_AGENDA_TIME;

	/**
	 * Calendars.
	 *
	 * @var CalendarStore
	 */
	private $calendars;

	/**
	 * Agenda builder.
	 *
	 * @var AgendaBuilder
	 */
	private $builder;

	/**
	 * Writes the email.
	 *
	 * @var AgendaEmail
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
	 * Takes a calendar, returns the local time its agenda goes out, "H:i", or null for none. Read when a job runs.
	 *
	 * @var callable(Calendar): ?string
	 */
	private $send_time;

	/**
	 * Constructor.
	 *
	 * @param CalendarStore $calendars Calendars.
	 * @param AgendaBuilder $builder   Agenda builder.
	 * @param AgendaEmail   $emails    Writes the email.
	 * @param Mailer        $mailer    Sends it.
	 * @param Clock         $clock     Clock.
	 * @param callable      $send_time Takes a calendar, returns the local time its agenda goes out, "H:i", or null
	 *                                 for none.
	 * @phpstan-param callable(Calendar): ?string $send_time
	 */
	public function __construct( CalendarStore $calendars, AgendaBuilder $builder, AgendaEmail $emails, Mailer $mailer, Clock $clock, callable $send_time ) {
		$this->calendars = $calendars;
		$this->builder   = $builder;
		$this->emails    = $emails;
		$this->mailer    = $mailer;
		$this->clock     = $clock;
		$this->send_time = $send_time;
	}

	/**
	 * A calendar's daily run: schedules its next one, then sends the agenda for the run's date. Does nothing, and
	 * schedules nothing, while the calendar gets no agenda or once it is gone.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        The run's date, "Y-m-d", in the calendar's timezone.
	 * @return void
	 * @throws RuntimeException When wp_mail() refuses it, from send().
	 */
	public function run( $calendar_id, $date ): void {
		$calendar_id = (int) $calendar_id;
		$date        = (string) $date;
		$calendar    = $this->calendars->find_calendar( $calendar_id );
		$time        = null === $calendar ? null : ( $this->send_time )( $calendar );
		if ( null === $calendar || null === $time ) {
			return;
		}

		$scheduled = false;
		foreach ( self::pending_runs() as $run ) {
			$scheduled = $scheduled || $run['calendar_id'] === $calendar_id;
		}
		if ( ! $scheduled ) {
			self::schedule( $calendar, self::following( $date, $this->clock->now(), $calendar->timezone() ), $time );
		}

		$this->send( $calendar_id, $date );
	}

	/**
	 * Sends one calendar's agenda for one date. Does nothing when the calendar gets no agenda or is gone, the date
	 * isn't the calendar's today, the date was already sent, the agenda is empty or nobody is to get it.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        The date, "Y-m-d", in the calendar's timezone.
	 * @param int    $attempt     Retries so far.
	 * @return void
	 * @throws RuntimeException When wp_mail() refuses it, so Action Scheduler logs the failure. A retry is queued
	 *                          first, unless this was the last.
	 */
	public function send( $calendar_id, $date, $attempt = 0 ): void {
		$calendar_id = (int) $calendar_id;
		$date        = (string) $date;
		$now         = $this->clock->now();
		$calendar    = $this->calendars->find_calendar( $calendar_id );
		if ( null === $calendar || null === ( $this->send_time )( $calendar ) ) {
			return;
		}

		// Comparing with today also turns away anything that isn't a date.
		if ( $now->setTimezone( $calendar->timezone() )->format( 'Y-m-d' ) !== $date || self::was_sent( $calendar_id, $date ) ) {
			return;
		}

		$agenda     = $this->builder->build( $calendar, $date, $now );
		$recipients = Email::unique_addresses( $calendar->notification_emails() );
		if ( $agenda->is_empty() || array() === $recipients ) {
			return;
		}

		if ( $this->mailer->send( $this->emails->daily( $agenda, $recipients ) ) ) {
			self::mark_sent( $calendar_id, $date );
			return;
		}

		$attempt = (int) $attempt;
		$retries = count( NotificationQueue::RETRY_DELAYS );
		if ( $attempt < $retries ) {
			as_schedule_single_action( $now->getTimestamp() + NotificationQueue::RETRY_DELAYS[ $attempt ], self::RETRY_HOOK, self::retry_args( $calendar_id, $date, $attempt + 1 ), NotificationQueue::GROUP );

			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by Action Scheduler, never shown raw.
			throw new RuntimeException( sprintf( 'The daily agenda for calendar %d was not sent. Retry %d of %d is queued.', $calendar_id, $attempt + 1, $retries ) );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by Action Scheduler, never shown raw.
		throw new RuntimeException( sprintf( 'The daily agenda for calendar %d was not sent after %d retries. Giving up.', $calendar_id, $retries ) );
	}

	/**
	 * A calendar's send time: its own time while its daily agenda switch is on.
	 *
	 * @param Calendar $calendar Calendar.
	 * @return string|null Local time, "H:i", or null for none.
	 */
	public static function send_time( Calendar $calendar ): ?string {
		return $calendar->sends_daily_agenda() ? $calendar->agenda_time() : null;
	}

	/**
	 * The date of the first run after now: today, while the send time is still ahead locally, else tomorrow.
	 *
	 * @param DateTimeImmutable $now      Now.
	 * @param DateTimeZone      $timezone The calendar's timezone.
	 * @param string            $time     Local send time, "H:i".
	 * @return string "Y-m-d".
	 */
	public static function next_date( DateTimeImmutable $now, DateTimeZone $timezone, string $time = self::SEND_TIME ): string {
		$today = $now->setTimezone( $timezone )->format( 'Y-m-d' );

		return self::at( $today, $timezone, $time ) > $now ? $today : self::add_day( $today );
	}

	/**
	 * When a run for a date is due: the send time that day, or the time it becomes on a day DST skips it.
	 *
	 * @param string       $date     Date, "Y-m-d".
	 * @param DateTimeZone $timezone The calendar's timezone.
	 * @param string       $time     Local send time, "H:i".
	 * @return DateTimeImmutable
	 */
	public static function at( string $date, DateTimeZone $timezone, string $time = self::SEND_TIME ): DateTimeImmutable {
		return new DateTimeImmutable( $date . ' ' . $time . ':00', $timezone );
	}

	/**
	 * Puts each calendar's run right, reading only when nothing needs changing: adds the missing ones, moves those
	 * not due at their calendar's send time in its timezone (either changed), and drops any second one and those
	 * whose calendar is gone or gets no agenda. When no calendar gets one, removes every agenda job, retries too.
	 *
	 * @param callable          $send_time Takes a calendar, returns the local time its agenda goes out, "H:i", or
	 *                                     null for none.
	 * @param Calendar[]        $calendars Every calendar.
	 * @param DateTimeImmutable $now       Now.
	 * @return void
	 * @phpstan-param callable(Calendar): ?string $send_time
	 */
	public static function sync( callable $send_time, array $calendars, DateTimeImmutable $now ): void {
		$runs = self::pending_runs();

		$times = array();
		$by_id = array();
		foreach ( $calendars as $calendar ) {
			$time = $send_time( $calendar );
			if ( null !== $time ) {
				$by_id[ $calendar->id() ] = $calendar;
				$times[ $calendar->id() ] = $time;
			}
		}

		if ( array() === $by_id ) {
			if ( array() !== $runs ) {
				self::unschedule();
			}
			return;
		}

		$kept = array();
		foreach ( $runs as $run ) {
			$id      = $run['calendar_id'];
			$on_time = isset( $by_id[ $id ] ) && null !== $run['time']
				&& self::at( $run['date'], $by_id[ $id ]->timezone(), $times[ $id ] )->getTimestamp() === $run['time'];

			if ( $on_time && ! isset( $kept[ $id ] ) ) {
				$kept[ $id ] = true;
				continue;
			}
			as_unschedule_action( self::RUN_HOOK, $run['args'], NotificationQueue::GROUP );
		}

		foreach ( $by_id as $id => $calendar ) {
			if ( ! isset( $kept[ $id ] ) ) {
				self::schedule( $calendar, self::next_date( $now, $calendar->timezone(), $times[ $id ] ), $times[ $id ] );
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
	 * The date of the run after one: the next day, or today when that has already gone by, so a run that is days
	 * late doesn't walk through every day it missed.
	 *
	 * @param string            $date     The run's date, "Y-m-d".
	 * @param DateTimeImmutable $now      Now.
	 * @param DateTimeZone      $timezone The calendar's timezone.
	 * @return string "Y-m-d".
	 */
	private static function following( string $date, DateTimeImmutable $now, DateTimeZone $timezone ): string {
		$next  = self::add_day( $date );
		$today = $now->setTimezone( $timezone )->format( 'Y-m-d' );

		return $next < $today ? $today : $next;
	}

	/**
	 * The day after a date.
	 *
	 * @param string $date Date, "Y-m-d".
	 * @return string
	 */
	private static function add_day( string $date ): string {
		// Date arithmetic on a UTC date never meets a DST change.
		return ( new DateTimeImmutable( $date, new DateTimeZone( 'UTC' ) ) )->modify( '+1 day' )->format( 'Y-m-d' );
	}

	/**
	 * Schedules a calendar's run for a date.
	 *
	 * @param Calendar $calendar Calendar.
	 * @param string   $date     Date, "Y-m-d", in the calendar's timezone.
	 * @param string   $time     Local send time, "H:i".
	 * @return void
	 */
	private static function schedule( Calendar $calendar, string $date, string $time ): void {
		as_schedule_single_action(
			self::at( $date, $calendar->timezone(), $time )->getTimestamp(),
			self::RUN_HOOK,
			array(
				'calendar_id' => $calendar->id(),
				'date'        => $date,
			),
			NotificationQueue::GROUP
		);
	}

	/**
	 * The runs waiting to run. The running one doesn't count, so it can schedule the next.
	 *
	 * @return list<array{args: array<mixed>, calendar_id: int, date: string, time: int|null}>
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
				'args'        => $args,
				'calendar_id' => (int) ( $args['calendar_id'] ?? 0 ),
				'date'        => (string) ( $args['date'] ?? '' ),
				'time'        => null === $due ? null : $due->getTimestamp(),
			);
		}

		return $runs;
	}

	/**
	 * Whether a calendar's agenda for a date, or a later one, was sent.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Date, "Y-m-d".
	 * @return bool
	 */
	private static function was_sent( int $calendar_id, string $date ): bool {
		$sent = get_option( self::SENT_OPTION, array() );

		return is_array( $sent ) && isset( $sent[ $calendar_id ] ) && (string) $sent[ $calendar_id ] >= $date;
	}

	/**
	 * Records that a calendar's agenda for a date was sent.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Date, "Y-m-d".
	 * @return void
	 */
	private static function mark_sent( int $calendar_id, string $date ): void {
		$sent = get_option( self::SENT_OPTION, array() );
		$sent = is_array( $sent ) ? $sent : array();

		$sent[ $calendar_id ] = $date;
		update_option( self::SENT_OPTION, $sent, false );
	}

	/**
	 * A retry's arguments, in the order send() takes them.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Date.
	 * @param int    $attempt     Retries so far.
	 * @return array{calendar_id: int, date: string, attempt: int}
	 */
	private static function retry_args( int $calendar_id, string $date, int $attempt ): array {
		return array(
			'calendar_id' => $calendar_id,
			'date'        => $date,
			'attempt'     => $attempt,
		);
	}
}
