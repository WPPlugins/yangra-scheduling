<?php
/**
 * Database tables.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling;

use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Reports\ScheduledReports;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin's tables with dbDelta. Every table is InnoDB: the seat claim needs its
 * transactions and row locks. Every table is named `{$wpdb->prefix}yangra_scheduling_<name>`.
 */
class Schema {

	/**
	 * What follows the site's table prefix in every table name.
	 */
	const TABLE_PREFIX = 'yangra_scheduling_';

	/**
	 * Every table, by the name after TABLE_PREFIX.
	 */
	const TABLES = array( 'calendars', 'bookings', 'date_overrides', 'booking_meta', 'webhooks', 'webhook_deliveries' );

	/**
	 * Action Scheduler hooks of the weekly report job, retired at schema version 28: its weekly tick and its sends.
	 */
	const RETIRED_REPORT_HOOKS = array( 'yangra_scheduling_weekly_report', 'yangra_scheduling_send_weekly_report' );

	/**
	 * Option in which the retired weekly report job kept, per calendar ID, the first date of the latest week sent.
	 */
	const RETIRED_REPORTS_SENT = 'yangra_scheduling_weekly_reports_sent';

	/**
	 * Database.
	 *
	 * @var wpdb
	 */
	private $db;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db Database.
	 */
	public function __construct( wpdb $db ) {
		$this->db = $db;
	}

	/**
	 * A table's full name.
	 *
	 * @param wpdb   $db   Database.
	 * @param string $name Name after TABLE_PREFIX, such as `calendars`.
	 * @return string
	 */
	public static function table( wpdb $db, string $name ): string {
		return $db->prefix . self::TABLE_PREFIX . $name;
	}

	/**
	 * Calendars table name.
	 *
	 * @param wpdb $db Database.
	 * @return string
	 */
	public static function calendars( wpdb $db ): string {
		return self::table( $db, 'calendars' );
	}

	/**
	 * Bookings table name.
	 *
	 * @param wpdb $db Database.
	 * @return string
	 */
	public static function bookings( wpdb $db ): string {
		return self::table( $db, 'bookings' );
	}

	/**
	 * Date overrides table name.
	 *
	 * @param wpdb $db Database.
	 * @return string
	 */
	public static function date_overrides( wpdb $db ): string {
		return self::table( $db, 'date_overrides' );
	}

	/**
	 * Booking meta table name: answers to custom form fields.
	 *
	 * @param wpdb $db Database.
	 * @return string
	 */
	public static function booking_meta( wpdb $db ): string {
		return self::table( $db, 'booking_meta' );
	}

	/**
	 * Webhook endpoints table name, for add-ons that send webhooks.
	 *
	 * @param wpdb $db Database.
	 * @return string
	 */
	public static function webhooks( wpdb $db ): string {
		return self::table( $db, 'webhooks' );
	}

	/**
	 * Webhook delivery log table name: one row per attempt, for add-ons that send webhooks.
	 *
	 * @param wpdb $db Database.
	 * @return string
	 */
	public static function webhook_deliveries( wpdb $db ): string {
		return self::table( $db, 'webhook_deliveries' );
	}

	/**
	 * Creates missing tables and columns. Safe to run on every upgrade.
	 *
	 * @return void
	 */
	public function create(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$calendars = self::calendars( $this->db );
		$bookings  = self::bookings( $this->db );
		$overrides = self::date_overrides( $this->db );
		$meta      = self::booking_meta( $this->db );
		$webhooks  = self::webhooks( $this->db );
		$attempts  = self::webhook_deliveries( $this->db );
		$options   = 'ENGINE=InnoDB ' . $this->db->get_charset_collate();

		// dbDelta's format: one column per line, two spaces after PRIMARY KEY, KEY rather than INDEX.
		dbDelta(
			array(
				"CREATE TABLE {$calendars} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  description text NULL,
  timezone varchar(64) NOT NULL,
  slot_minutes smallint(5) unsigned NOT NULL,
  buffer_minutes smallint(5) unsigned NOT NULL DEFAULT 0,
  capacity smallint(5) unsigned NOT NULL DEFAULT 1,
  weekly_hours longtext NOT NULL,
  notice_minutes mediumint(8) unsigned NOT NULL DEFAULT 60,
  window_days smallint(5) unsigned NOT NULL DEFAULT 60,
  phone_field varchar(10) NOT NULL DEFAULT 'optional',
  notes_field varchar(10) NOT NULL DEFAULT 'optional',
  consent tinyint(1) unsigned NOT NULL DEFAULT 0,
  require_login tinyint(1) unsigned NOT NULL DEFAULT 0,
  notification_emails text NULL,
  allow_cancel tinyint(1) unsigned NOT NULL DEFAULT 1,
  cancel_cutoff_hours smallint(5) unsigned NOT NULL DEFAULT 0,
  daily_cap smallint(5) unsigned NOT NULL DEFAULT 0,
  require_approval tinyint(1) unsigned NOT NULL DEFAULT 0,
  allow_reschedule tinyint(1) unsigned NOT NULL DEFAULT 0,
  form_fields longtext NULL,
  daily_agenda tinyint(1) unsigned NOT NULL DEFAULT 1,
  agenda_time char(5) NOT NULL DEFAULT '07:00',
  report_cadence varchar(10) NOT NULL DEFAULT 'weekly',
  report_admin tinyint(1) unsigned NOT NULL DEFAULT 0,
  reminder_minutes text NULL,
  email_templates longtext NULL,
  feed_token_hash char(64) NULL,
  after_booking varchar(12) NOT NULL DEFAULT 'confirmation',
  after_booking_text text NULL,
  after_booking_url text NULL,
  color char(7) NOT NULL DEFAULT '',
  booking_page_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id)
) {$options};",
				"CREATE TABLE {$bookings} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  calendar_id bigint(20) unsigned NOT NULL,
  start_utc datetime NOT NULL,
  end_utc datetime NOT NULL,
  status varchar(20) NOT NULL,
  name varchar(191) NOT NULL,
  email varchar(191) NOT NULL,
  phone varchar(50) NOT NULL DEFAULT '',
  notes text NULL,
  user_id bigint(20) unsigned NULL,
  visitor_timezone varchar(64) NOT NULL DEFAULT '',
  manage_token_hash char(64) NULL,
  consent_at datetime NULL,
  internal_note text NULL,
  cancel_reason text NULL,
  cancelled_at datetime NULL,
  cancelled_by varchar(10) NULL,
  decided_at datetime NULL,
  rescheduled_at datetime NULL,
  anonymized_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY calendar_slot (calendar_id,start_utc,status),
  KEY email (email),
  KEY end_utc (end_utc),
  KEY manage_token_hash (manage_token_hash),
  KEY calendar_created (calendar_id,created_at),
  KEY calendar_cancelled (calendar_id,cancelled_at),
  KEY calendar_decided (calendar_id,decided_at),
  KEY calendar_rescheduled (calendar_id,rescheduled_at),
  KEY user_start (user_id,start_utc),
  KEY status_start (status,start_utc)
) {$options};",
				"CREATE TABLE {$overrides} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  calendar_id bigint(20) unsigned NOT NULL,
  override_date date NOT NULL,
  ranges longtext NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY calendar_date (calendar_id,override_date)
) {$options};",
				"CREATE TABLE {$meta} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  booking_id bigint(20) unsigned NOT NULL,
  field_key varchar(64) NOT NULL,
  label varchar(191) NOT NULL,
  type varchar(20) NOT NULL,
  value text NOT NULL,
  PRIMARY KEY  (id),
  KEY booking_id (booking_id)
) {$options};",
				"CREATE TABLE {$webhooks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  calendar_id bigint(20) unsigned NOT NULL,
  url text NOT NULL,
  events text NOT NULL,
  secret varchar(64) NOT NULL,
  enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY calendar_id (calendar_id)
) {$options};",
				"CREATE TABLE {$attempts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  delivery_key char(36) NOT NULL,
  webhook_id bigint(20) unsigned NOT NULL,
  calendar_id bigint(20) unsigned NOT NULL,
  booking_id bigint(20) unsigned NULL,
  event varchar(40) NOT NULL,
  source varchar(10) NOT NULL,
  attempt tinyint(3) unsigned NOT NULL,
  status varchar(10) NOT NULL,
  payload longtext NOT NULL,
  response_code smallint(5) unsigned NULL,
  response_excerpt text NULL,
  error text NULL,
  duration_ms int(10) unsigned NULL,
  scheduled_at datetime NOT NULL,
  attempted_at datetime NULL,
  PRIMARY KEY  (id),
  KEY calendar_scheduled (calendar_id,scheduled_at),
  KEY webhook_scheduled (webhook_id,scheduled_at),
  KEY delivery_key (delivery_key),
  KEY booking_id (booking_id),
  KEY scheduled_at (scheduled_at)
) {$options};",
			)
		);
	}

	/**
	 * Adds the default calendar when there is none: Monday to Friday 9:00–17:00, 30-minute slots, one seat,
	 * an hour's notice and a 60-day window, in the site's timezone, sending booking emails to the site admin.
	 *
	 * @return void
	 */
	public function seed_default_calendar(): void {
		$calendars = self::calendars( $this->db );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; no user input.
		if ( (int) $this->db->get_var( "SELECT COUNT(*) FROM {$calendars}" ) > 0 ) {
			return;
		}

		$now = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		$this->db->insert(
			$calendars,
			array(
				'name'                => __( 'Appointments', 'yangra-scheduling' ),
				'description'         => '',
				'timezone'            => wp_timezone_string(),
				'slot_minutes'        => 30,
				'buffer_minutes'      => 0,
				'capacity'            => 1,
				'weekly_hours'        => wp_json_encode( Calendar::default_weekly_hours() ),
				'notice_minutes'      => Calendar::DEFAULT_NOTICE_MINUTES,
				'window_days'         => Calendar::DEFAULT_WINDOW_DAYS,
				'notification_emails' => self::admin_recipients(),
				'color'               => Calendar::PALETTE[0],
				'created_at'          => $now,
				'updated_at'          => $now,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Sends booking emails to the site admin on calendars made before schema version 8, which had no recipients.
	 *
	 * @return void
	 */
	public function fill_notification_emails(): void {
		$calendars = self::calendars( $this->db );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the value is prepared.
		$this->db->query( $this->db->prepare( "UPDATE {$calendars} SET notification_emails = %s WHERE notification_emails IS NULL", self::admin_recipients() ) );
	}

	/**
	 * Gives each calendar made before schema version 25 a colour, in ID order, each the palette colour fewest
	 * calendars have so far (Calendar::next_color()), so they take the palette in turn. Calendars that already
	 * have one keep it.
	 *
	 * @return void
	 */
	public function assign_colors(): void {
		$calendars = self::calendars( $this->db );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the values are prepared.
		$rows = (array) $this->db->get_results( "SELECT id, color FROM {$calendars} ORDER BY id", ARRAY_A );
		$used = array();
		foreach ( $rows as $row ) {
			if ( preg_match( Calendar::COLOR_PATTERN, (string) $row['color'] ) ) {
				$used[] = (string) $row['color'];
			}
		}

		foreach ( $rows as $row ) {
			if ( preg_match( Calendar::COLOR_PATTERN, (string) $row['color'] ) ) {
				continue;
			}

			$color  = Calendar::next_color( $used );
			$used[] = $color;
			$this->db->query( $this->db->prepare( "UPDATE {$calendars} SET color = %s WHERE id = %d", $color, (int) $row['id'] ) );
		}
		// phpcs:enable
	}

	/**
	 * Gives bookings changed before schema version 15 the status times reports count them by, from their last
	 * update: when a cancelled one was cancelled, and when a rejected one was rejected. Who cancelled stays unknown.
	 * An approved booking can't be told from one that never needed approval, so it gets no decided time. Only fills
	 * times that are missing.
	 *
	 * @return void
	 */
	public function backfill_status_times(): void {
		$bookings = self::bookings( $this->db );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the values are prepared.
		$this->db->query( $this->db->prepare( "UPDATE {$bookings} SET cancelled_at = updated_at WHERE status = %s AND cancelled_at IS NULL", Booking::STATUS_CANCELLED ) );
		$this->db->query( $this->db->prepare( "UPDATE {$bookings} SET decided_at = updated_at WHERE status = %s AND decided_at IS NULL", Booking::STATUS_REJECTED ) );
		// phpcs:enable
	}

	/**
	 * Whether the site holds settings that, before schema version 27, only an add-on's screens could change: a
	 * calendar setting changed from its default, a webhook, or a saved roll-up cadence. Such a site sent its agenda
	 * and reports by the calendars' own settings rather than the one switch.
	 *
	 * A site whose owner never changed any of them can't be told from one without the add-on. Read it before the
	 * upgrade maps anything, as the mappings write some of these columns.
	 *
	 * @return bool
	 */
	public function had_add_on_settings(): bool {
		$calendars = self::calendars( $this->db );
		$webhooks  = self::webhooks( $this->db );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own tables; the values are prepared.
		$changed = (int) $this->db->get_var(
			$this->db->prepare(
				"SELECT COUNT(*) FROM {$calendars} WHERE daily_cap > 0 OR require_approval = 1 OR allow_reschedule = 1
					OR daily_agenda = 0 OR agenda_time <> %s OR report_cadence <> %s OR report_admin = 1
					OR booking_page_id > 0 OR feed_token_hash IS NOT NULL
					OR COALESCE(form_fields, '') NOT IN ('', '[]')
					OR COALESCE(reminder_minutes, '') NOT IN ('', '[]')
					OR COALESCE(email_templates, '') NOT IN ('', '[]', '{}')",
				Calendar::DEFAULT_AGENDA_TIME,
				Calendar::REPORT_WEEKLY
			)
		);
		$hooks   = (int) $this->db->get_var( "SELECT COUNT(*) FROM {$webhooks}" );
		// phpcs:enable

		return $changed > 0 || $hooks > 0 || array_key_exists( 'report_rollup', Settings::all() );
	}

	/**
	 * Replaces the retired "Send daily agenda" setting, one switch for every calendar, with each calendar's own,
	 * so no site starts or stops getting an agenda it got before schema version 27:
	 *
	 * - Switched off, on a site without add-on settings: every calendar's agenda is turned off. Its calendars hold
	 *   the column defaults (on, 07:00), which were what the switch sent while on.
	 * - Switched on, or never saved: the calendars keep their values.
	 * - On a site with add-on settings (had_add_on_settings()): the calendars keep their values, which its agendas
	 *   were sent by.
	 *
	 * The setting is then dropped. Runs need no change: while the switch was off, there were none, and a run for
	 * a calendar whose agenda is off sends nothing and schedules no next one.
	 *
	 * @param bool $add_on_settings Whether the site held add-on settings (had_add_on_settings(), read before any
	 *                              mapping).
	 * @return void
	 */
	public function map_daily_agenda( bool $add_on_settings ): void {
		$settings = Settings::all();
		if ( ! array_key_exists( 'daily_agenda_enabled', $settings ) ) {
			return;
		}

		$on = (bool) $settings['daily_agenda_enabled'];
		unset( $settings['daily_agenda_enabled'] );
		update_option( Settings::OPTION, $settings );

		if ( $on || $add_on_settings ) {
			return;
		}

		$calendars = self::calendars( $this->db );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; no user input.
		$this->db->query( "UPDATE {$calendars} SET daily_agenda = 0" );
	}

	/**
	 * Replaces the retired weekly report job and its "Send weekly report" setting, one switch for every calendar, with
	 * the scheduled reports, so no site starts or stops getting a report it got before schema version 28:
	 *
	 * - Switched off, on a site without add-on settings: every calendar's report is turned off. Its calendars hold
	 *   the column default (weekly), which is what the switch sent while on, and the roll-up is off.
	 * - Switched on, or never saved: the calendars keep their values.
	 * - On a site with add-on settings (had_add_on_settings()): the calendars and the roll-up keep their values,
	 *   which its reports were sent by.
	 *
	 * The setting is then dropped, and the weekly job's queued actions deleted. The weeks it sent are recorded as
	 * sent at weekly cadence, so a calendar whose timezone put its first weekly run after the old job's never gets
	 * the same week twice.
	 *
	 * @param bool $add_on_settings Whether the site held add-on settings (had_add_on_settings(), read before any
	 *                              mapping).
	 * @return void
	 */
	public function map_reports( bool $add_on_settings ): void {
		$settings = Settings::all();
		if ( array_key_exists( 'weekly_report_enabled', $settings ) ) {
			$on = (bool) $settings['weekly_report_enabled'];
			unset( $settings['weekly_report_enabled'] );
			update_option( Settings::OPTION, $settings );

			if ( ! $on && ! $add_on_settings ) {
				$calendars = self::calendars( $this->db );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the value is prepared.
				$this->db->query( $this->db->prepare( "UPDATE {$calendars} SET report_cadence = %s", Calendar::REPORT_OFF ) );
			}
		}

		$weeks = get_option( self::RETIRED_REPORTS_SENT, array() );
		if ( is_array( $weeks ) && array() !== $weeks ) {
			$sent = get_option( ScheduledReports::SENT_OPTION, array() );
			$sent = is_array( $sent ) ? $sent : array();
			foreach ( $weeks as $calendar_id => $week ) {
				$key          = (int) $calendar_id . ':' . Calendar::REPORT_WEEKLY;
				$sent[ $key ] = max( (string) $week, (string) ( $sent[ $key ] ?? '' ) );
			}
			update_option( ScheduledReports::SENT_OPTION, $sent, false );
		}
		delete_option( self::RETIRED_REPORTS_SENT );

		$this->delete_retired_actions();
	}

	/**
	 * Deletes the retired weekly report job's actions and their logs, through the tables: an upgrade can run before
	 * Action Scheduler is ready, and nothing handles these hooks any more.
	 *
	 * @return void
	 */
	private function delete_retired_actions(): void {
		$actions = $this->db->prefix . 'actionscheduler_actions';
		$logs    = $this->db->prefix . 'actionscheduler_logs';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Action Scheduler's tables; the values are prepared.
		if ( $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $actions ) ) ) !== $actions ) {
			return;
		}

		$hooks = implode(
			',',
			array_map(
				function ( string $hook ): string {
					return (string) $this->db->prepare( '%s', $hook );
				},
				self::RETIRED_REPORT_HOOKS
			)
		);

		if ( $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $logs ) ) ) === $logs ) {
			$this->db->query( "DELETE FROM {$logs} WHERE action_id IN (SELECT action_id FROM {$actions} WHERE hook IN ({$hooks}))" );
		}
		$this->db->query( "DELETE FROM {$actions} WHERE hook IN ({$hooks})" );
		// phpcs:enable
	}

	/**
	 * The site admin's address as a stored recipient list.
	 *
	 * @return string JSON list.
	 */
	private static function admin_recipients(): string {
		$email = (string) get_option( 'admin_email' );

		return (string) wp_json_encode( '' === $email ? array() : array( $email ) );
	}
}
