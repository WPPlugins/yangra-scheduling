<?php
/**
 * Versioned database schema installer.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin's tables, and records which schema version is installed.
 */
class Installer {

	/**
	 * Schema version the code expects. Raise it whenever a table changes.
	 */
	const SCHEMA_VERSION = 28;

	/**
	 * Option holding the installed schema version.
	 */
	const VERSION_OPTION = 'yangra_scheduling_db_version';

	/**
	 * Tables. Built on first use, so loading the plugin doesn't touch the database.
	 *
	 * @var Schema|null
	 */
	private $schema;

	/**
	 * Constructor.
	 *
	 * @param Schema|null $schema Tables; the site's database when null.
	 */
	public function __construct( ?Schema $schema = null ) {
		$this->schema = $schema;
	}

	/**
	 * First schema version with the calendars table.
	 */
	const CALENDARS_SINCE = 2;

	/**
	 * First schema version whose calendars have notification recipients.
	 */
	const RECIPIENTS_SINCE = 8;

	/**
	 * First schema version whose bookings record when their status changed.
	 */
	const STATUS_TIMES_SINCE = 15;

	/**
	 * First schema version whose calendars have a colour.
	 */
	const COLORS_SINCE = 25;

	/**
	 * First schema version whose daily agenda is set only per calendar.
	 */
	const AGENDA_PER_CALENDAR_SINCE = 27;

	/**
	 * First schema version whose reports are set only per calendar and roll-up, with no weekly report job.
	 */
	const REPORTS_PER_CALENDAR_SINCE = 28;

	/**
	 * Creates or upgrades the schema and stores its version. The install that creates the calendars table
	 * also adds the default calendar; later ones never do, so a calendar the owner deletes stays deleted.
	 *
	 * @return void
	 */
	public function install(): void {
		$installed = (int) get_option( self::VERSION_OPTION, 0 );

		$this->schema()->create();

		// Before any mapping below, as they write the columns it reads.
		$add_on_settings = $installed < self::REPORTS_PER_CALENDAR_SINCE && $this->schema()->had_add_on_settings();

		if ( $installed < self::CALENDARS_SINCE ) {
			$this->schema()->seed_default_calendar();
		}

		if ( $installed < self::RECIPIENTS_SINCE ) {
			$this->schema()->fill_notification_emails();
		}

		if ( $installed < self::STATUS_TIMES_SINCE ) {
			$this->schema()->backfill_status_times();
		}

		if ( $installed < self::COLORS_SINCE ) {
			$this->schema()->assign_colors();
		}

		if ( $installed < self::AGENDA_PER_CALENDAR_SINCE ) {
			$this->schema()->map_daily_agenda( $add_on_settings );
		}

		if ( $installed < self::REPORTS_PER_CALENDAR_SINCE ) {
			$this->schema()->map_reports( $add_on_settings );
		}

		update_option( self::VERSION_OPTION, self::SCHEMA_VERSION );

		/**
		 * Fires after the schema was created or upgraded, so jobs whose settings it changed are put right without
		 * waiting for an admin page.
		 *
		 * @param int $installed The schema version installed before, 0 for none.
		 */
		do_action( 'yangra_scheduling_upgraded', $installed );
	}

	/**
	 * Installs when the stored schema is older than the code's, such as after an update that
	 * replaced the files without reactivating the plugin. Runs on every load, so it only reads.
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < self::SCHEMA_VERSION ) {
			$this->install();
		}
	}

	/**
	 * Tables.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		if ( null === $this->schema ) {
			global $wpdb;
			$this->schema = new Schema( $wpdb );
		}

		return $this->schema;
	}
}
