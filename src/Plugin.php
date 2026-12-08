<?php

/**
 * Main plugin class.
 *
 * @package Yangra\Scheduling
 */
namespace Yangra\Scheduling;

use Yangra\Scheduling\Admin\BookingsPage;
use Yangra\Scheduling\Admin\CalendarsPage;
use Yangra\Scheduling\Admin\DashboardWidget;
use Yangra\Scheduling\Admin\ReportsPage;
use Yangra\Scheduling\Admin\SettingsPage;
use Yangra\Scheduling\Agenda\AgendaBuilder;
use Yangra\Scheduling\Agenda\AgendaEmail;
use Yangra\Scheduling\Agenda\DailyAgenda;
use Yangra\Scheduling\Agenda\TodayList;
use Yangra\Scheduling\Booking\BookingService;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarService;
use Yangra\Scheduling\Booking\HookEventSink;
use Yangra\Scheduling\Booking\SystemClock;
use Yangra\Scheduling\Frontend\Block;
use Yangra\Scheduling\Frontend\BookingWidget;
use Yangra\Scheduling\Frontend\ManagePage;
use Yangra\Scheduling\Frontend\Shortcode;
use Yangra\Scheduling\Notifications\BookingEmails;
use Yangra\Scheduling\Notifications\Mailer;
use Yangra\Scheduling\Notifications\NotificationQueue;
use Yangra\Scheduling\Notifications\QueueingEventSink;
use Yangra\Scheduling\Notifications\ReminderSchedule;
use Yangra\Scheduling\Notifications\TestEmail;
use Yangra\Scheduling\Privacy\PersonalData;
use Yangra\Scheduling\Privacy\PolicyText;
use Yangra\Scheduling\Privacy\Retention;
use Yangra\Scheduling\Protection\FormToken;
use Yangra\Scheduling\Protection\RateLimiter;
use Yangra\Scheduling\Protection\Sealer;
use Yangra\Scheduling\Protection\SpamGuard;
use Yangra\Scheduling\Reports\ReportBuilder;
use Yangra\Scheduling\Reports\ReportEmail;
use Yangra\Scheduling\Reports\ScheduledReports;
use Yangra\Scheduling\Rest\BookingAdminController;
use Yangra\Scheduling\Rest\BookingController;
use Yangra\Scheduling\Rest\CalendarAdminController;
use Yangra\Scheduling\Rest\ManageController;
use Yangra\Scheduling\Rest\ReportAdminController;
use Yangra\Scheduling\Rest\TestEmailController;
use Yangra\Scheduling\Storage\DatabaseStorage;
defined( 'ABSPATH' ) || exit;
/**
 * Wires up all plugin services.
 */
final class Plugin {
    /**
     * Singleton instance.
     *
     * @var Plugin|null
     */
    private static $instance = null;

    /**
     * Whether boot() has already run.
     *
     * @var bool
     */
    private $booted = false;

    /**
     * Storage, once built.
     *
     * @var DatabaseStorage|null
     */
    private $storage = null;

    /**
     * Calendar service, once built.
     *
     * @var CalendarService|null
     */
    private $calendar_service = null;

    /**
     * Booking service, once built.
     *
     * @var BookingService|null
     */
    private $booking_service = null;

    /**
     * Email jobs, built on first use.
     *
     * @var NotificationQueue|null
     */
    private $notification_queue = null;

    /**
     * Returns the singleton instance.
     *
     * @return Plugin
     */
    public static function instance() : Plugin {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Registers hooks for every service. Runs on `plugins_loaded`.
     *
     * @return void
     */
    public function boot() : void {
        if ( $this->booted ) {
            return;
        }
        $this->booted = true;
        // On init, not now: installing may translate the default calendar's name, which WordPress allows from init.
        add_action( 'init', array(new Installer(), 'maybe_upgrade'), 1 );
        add_action( 'rest_api_init', function () {
            ( new BookingController($this->booking_service(), $this->spam_guard()) )->register_routes();
            ( new CalendarAdminController($this->calendar_service()) )->register_routes();
            ( new ManageController($this->booking_service(), $this->booking_emails()) )->register_routes();
            ( new BookingAdminController($this->booking_service(), $this->calendar_service(), $this->storage()) )->register_routes();
            ( new ReportAdminController($this->calendar_service(), new ReportBuilder($this->storage()), new SystemClock()) )->register_routes();
            ( new TestEmailController($this->calendar_service(), $this->test_email()) )->register_routes();
        } );
        ( new CalendarsPage(array($this, 'booking_emails')) )->register();
        ( new BookingsPage() )->register();
        ( new ReportsPage() )->register();
        ( new SettingsPage() )->register();
        // Built when the dashboard asks, not on every load.
        add_action( 'wp_dashboard_setup', function () {
            $this->dashboard_widget()->add();
        } );
        // Jobs run in their own request (WP-Cron or Action Scheduler's runner), so listen on every load.
        add_action(
            NotificationQueue::HOOK,
            function (
                $booking_id,
                $kind,
                $attempt = 0,
                $link = '',
                $from = 0
            ) {
                $this->notification_queue()->send(
                    $booking_id,
                    $kind,
                    $attempt,
                    $link,
                    $from
                );
            },
            10,
            5
        );
        add_filter( 'wp_privacy_personal_data_exporters', function ( $exporters ) {
            return $this->personal_data()->register_exporter( $exporters );
        } );
        add_filter( 'wp_privacy_personal_data_erasers', function ( $erasers ) {
            return $this->personal_data()->register_eraser( $erasers );
        } );
        add_action( 'admin_init', array(PolicyText::class, 'register') );
        add_action( 'admin_init', static function () {
            Retention::sync( Settings::retention() );
        } );
        add_action( Retention::HOOK, function () {
            ( new Retention($this->storage(), new SystemClock(), array(Settings::class, 'retention')) )->run();
        } );
        $sync_reports = function () {
            ScheduledReports::sync( ScheduledReports::schedules( array($this, 'report_cadence'), $this->storage()->all_calendars(), wp_timezone() ), new \DateTimeImmutable(), (int) get_option( 'start_of_week', 1 ) );
        };
        // A calendar's new cadence or timezone, the roll-up's cadence, the site's timezone and the week's first day
        // move the runs.
        add_action( 'admin_init', $sync_reports, 20 );
        // After an upgrade, before any admin page: on a site nobody logs in to, reports the upgrade moved onto these
        // runs still go out.
        add_action( 'yangra_scheduling_upgraded', static function () use($sync_reports) {
            if ( did_action( 'action_scheduler_init' ) ) {
                $sync_reports();
            } else {
                add_action( 'action_scheduler_init', $sync_reports );
            }
        } );
        add_action( 'yangra_scheduling_calendar_saved', $sync_reports );
        foreach ( array(
            'update_option_' . Settings::OPTION,
            'update_option_timezone_string',
            'update_option_gmt_offset',
            'update_option_start_of_week'
        ) as $hook ) {
            add_action( $hook, $sync_reports );
        }
        add_action(
            ScheduledReports::RUN_HOOK,
            function ( $subject, $cadence, $date ) {
                $this->scheduled_reports()->run( $subject, $cadence, $date );
            },
            10,
            3
        );
        add_action(
            ScheduledReports::RETRY_HOOK,
            function (
                $subject,
                $cadence,
                $date,
                $attempt = 0
            ) {
                $this->scheduled_reports()->send(
                    $subject,
                    $cadence,
                    $date,
                    $attempt
                );
            },
            10,
            4
        );
        $sync_agenda = function () {
            DailyAgenda::sync( array($this, 'agenda_send_time'), $this->storage()->all_calendars(), new \DateTimeImmutable() );
        };
        add_action( 'admin_init', $sync_agenda );
        // A new calendar, or a calendar's new timezone, switch or send time, needs its run now rather than on the next
        // admin page.
        add_action( 'yangra_scheduling_calendar_saved', $sync_agenda );
        add_action(
            DailyAgenda::RUN_HOOK,
            function ( $calendar_id, $date ) {
                $this->daily_agenda()->run( $calendar_id, $date );
            },
            10,
            2
        );
        add_action(
            DailyAgenda::RETRY_HOOK,
            function ( $calendar_id, $date, $attempt = 0 ) {
                $this->daily_agenda()->send( $calendar_id, $date, $attempt );
            },
            10,
            3
        );
        add_action( 'init', function () {
            $widget = new BookingWidget($this->storage());
            $widget->register_assets();
            ( new Shortcode($widget) )->register();
            ( new Block($widget, $this->storage()) )->register();
            ( new ManagePage() )->register();
        } );
        /**
         * Fires after Yangra Scheduling has registered its services.
         *
         * Extension point for third-party add-ons.
         *
         * @param Plugin $plugin Plugin instance.
         */
        do_action( 'yangra_scheduling_loaded', $this );
    }

    /**
     * The booking service on the site's database, built on first use.
     *
     * @return BookingService
     */
    public function booking_service() : BookingService {
        if ( null === $this->booking_service ) {
            $this->booking_service = new BookingService(new SystemClock(), $this->storage(), new QueueingEventSink(new HookEventSink(), $this->notification_queue()));
        }
        return $this->booking_service;
    }

    /**
     * The calendar service on the site's database, built on first use.
     *
     * @return CalendarService
     */
    public function calendar_service() : CalendarService {
        if ( null === $this->calendar_service ) {
            $this->calendar_service = new CalendarService(
                $this->storage(),
                wp_timezone(),
                (string) get_option( 'admin_email' ),
                static function ( int $id ) : bool {
                    return 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id );
                }
            );
        }
        return $this->calendar_service;
    }

    /**
     * Spam checks for bookings from the widget. The CAPTCHA is off unless the owner turned it on in Settings.
     *
     * @return SpamGuard
     */
    public function spam_guard() : SpamGuard {
        return new SpamGuard(new FormToken(wp_salt( 'nonce' )), new RateLimiter(), Settings::captcha());
    }

    /**
     * Email jobs on the site's database, built on first use. A calendar's own templates and reminder schedule
     * replace the built-in emails and the global reminder.
     *
     * @return NotificationQueue
     */
    public function notification_queue() : NotificationQueue {
        if ( null === $this->notification_queue ) {
            $this->notification_queue = new NotificationQueue(
                $this->storage(),
                $this->booking_emails(),
                new Mailer(),
                new Sealer(wp_salt( 'auth' )),
                array(ManagePage::class, 'url'),
                array($this, 'reminders')
            );
        }
        return $this->notification_queue;
    }

    /**
     * The booking emails, with calendars' own templates.
     *
     * @return BookingEmails
     */
    public function booking_emails() : BookingEmails {
        return new BookingEmails(
            wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
            (string) wp_parse_url( home_url(), PHP_URL_HOST ),
            (string) get_option( 'date_format' ),
            (string) get_option( 'time_format' ),
            admin_url( 'admin.php?page=' . BookingsPage::SLUG )
        );
    }

    /**
     * The owner's "Send test email": a calendar's confirmation for a sample booking, with its own template.
     *
     * @return TestEmail
     */
    public function test_email() : TestEmail {
        return new TestEmail($this->booking_emails(), new Mailer(), array(ManagePage::class, 'url'));
    }

    /**
     * The reminders a calendar's bookings get: its own schedule when it has one, otherwise the global setting.
     *
     * @param Calendar $calendar Calendar.
     * @return ReminderSchedule
     */
    public function reminders( Calendar $calendar ) : ReminderSchedule {
        return ReminderSchedule::for_calendar( $calendar, Settings::reminders() );
    }

    /**
     * The scheduled report job on the site's database: each calendar's report and the roll-up on their own
     * cadences.
     *
     * @return ScheduledReports
     */
    public function scheduled_reports() : ScheduledReports {
        return new ScheduledReports(
            $this->storage(),
            new ReportBuilder($this->storage()),
            new ReportEmail(
                (string) get_option( 'date_format' ),
                (string) get_option( 'time_format' ),
                array(ReportsPage::class, 'url'),
                static function ( ?Calendar $calendar ) : string {
                    return ( null === $calendar ? SettingsPage::url() : CalendarsPage::editor_url( $calendar->id(), 'notifications' ) );
                },
                array(BookingsPage::class, 'pending_url')
            ),
            new Mailer(),
            new SystemClock(),
            array($this, 'report_cadence'),
            function ( Calendar $calendar ) : bool {
                return null !== $this->agenda_send_time( $calendar );
            },
            wp_timezone(),
            (int) get_option( 'start_of_week', 1 ),
            (string) get_option( 'admin_email' )
        );
    }

    /**
     * How often a report goes out: a calendar's own cadence, or the roll-up's for null.
     *
     * @param Calendar|null $calendar Calendar, or null for the roll-up.
     * @return string|null A cadence, or null for none.
     */
    public function report_cadence( ?Calendar $calendar ) : ?string {
        return ScheduledReports::cadence( $calendar, Settings::report_rollup() );
    }

    /**
     * The daily agenda job on the site's database: each calendar at its own send time. Its agenda lists the
     * bookings awaiting approval first.
     *
     * @return DailyAgenda
     */
    public function daily_agenda() : DailyAgenda {
        return new DailyAgenda(
            $this->storage(),
            new AgendaBuilder($this->storage()),
            new AgendaEmail(
                (string) get_option( 'date_format' ),
                (string) get_option( 'time_format' ),
                array(BookingsPage::class, 'booking_url'),
                static function ( Calendar $calendar ) : string {
                    return CalendarsPage::editor_url( $calendar->id(), 'notifications' );
                },
                array(BookingsPage::class, 'decision_url'),
                static function ( Calendar $calendar ) : string {
                    return BookingsPage::pending_url( $calendar->id() );
                }
            ),
            new Mailer(),
            new SystemClock(),
            array($this, 'agenda_send_time')
        );
    }

    /**
     * The local time a calendar's daily agenda goes out, "H:i", or null for none: the calendar's own switch and
     * time.
     *
     * @param Calendar $calendar Calendar.
     * @return string|null
     */
    public function agenda_send_time( Calendar $calendar ) : ?string {
        return DailyAgenda::send_time( $calendar );
    }

    /**
     * The "Today's bookings" dashboard widget.
     *
     * @return DashboardWidget
     */
    public function dashboard_widget() : DashboardWidget {
        return new DashboardWidget($this->calendar_service(), new TodayList($this->storage()), new SystemClock());
    }

    /**
     * Bookings in WordPress's personal data export and erase tools.
     *
     * @return PersonalData
     */
    public function personal_data() : PersonalData {
        return new PersonalData($this->storage(), $this->storage(), new SystemClock());
    }

    /**
     * Storage on the site's database, built on first use.
     *
     * @return DatabaseStorage
     */
    private function storage() : DatabaseStorage {
        if ( null === $this->storage ) {
            global $wpdb;
            $this->storage = new DatabaseStorage($wpdb);
        }
        return $this->storage;
    }

}
