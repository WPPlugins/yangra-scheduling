<?php
/**
 * Removes the plugin's data on uninstall, when the owner asked for it.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling;

use Yangra\Scheduling\Agenda\DailyAgenda;
use Yangra\Scheduling\Notifications\NotificationQueue;
use Yangra\Scheduling\Privacy\Retention;
use Yangra\Scheduling\Protection\RateLimiter;
use Yangra\Scheduling\Reports\ScheduledReports;
use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Removing our own tables and rows; nothing to cache.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from Schema and the prefix, never input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping our own tables is the point.

/**
 * Runs when the plugin is deleted. Freemius owns the plugin's uninstall hook, so this runs on its
 * `after_uninstall` action, and not at all while another copy of the plugin is still active.
 *
 * Everything is kept unless the owner ticked "Delete all data on uninstall". With it ticked, each site loses the
 * plugin's tables, its options, its rate-limit counters and its Action Scheduler jobs. Everything goes through the
 * given database, read straight from the tables: on uninstall the plugin isn't running, so neither the options
 * API's view of it nor Action Scheduler's can be relied on.
 */
class Uninstaller {

	/**
	 * Every option the plugin stores, and one an upgrade removes, for a site deleted before it upgraded.
	 */
	const OPTIONS = array( Settings::OPTION, Installer::VERSION_OPTION, Schema::RETIRED_REPORTS_SENT, ScheduledReports::SENT_OPTION, DailyAgenda::SENT_OPTION );

	/**
	 * Hook of the webhook delivery jobs add-ons schedule, so uninstalling removes them too.
	 */
	const WEBHOOK_HOOK = 'yangra_scheduling_send_webhook';

	/**
	 * Transient add-ons cache the menu's count of bookings awaiting approval in, removed for the same reason.
	 */
	const PENDING_COUNT_TRANSIENT = 'yangra_scheduling_pending_count';

	/**
	 * Action Scheduler hooks the plugin's jobs run on, and the retired ones an upgrade removes.
	 */
	const HOOKS = array( NotificationQueue::HOOK, Retention::HOOK, Schema::RETIRED_REPORT_HOOKS[0], Schema::RETIRED_REPORT_HOOKS[1], ScheduledReports::RUN_HOOK, ScheduledReports::RETRY_HOOK, DailyAgenda::RUN_HOOK, DailyAgenda::RETRY_HOOK, self::WEBHOOK_HOOK );

	/**
	 * Database.
	 *
	 * @var wpdb
	 */
	private $db;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db Database, with the site's table prefix.
	 */
	public function __construct( wpdb $db ) {
		$this->db = $db;
	}

	/**
	 * Freemius's `after_uninstall` callback: runs for every site of a network, or the one site.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		global $wpdb;

		if ( ! is_multisite() ) {
			( new self( $wpdb ) )->run();
			return;
		}

		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			( new self( $wpdb ) )->run();
			restore_current_blog();
		}
	}

	/**
	 * Removes this site's data if the owner asked for it.
	 *
	 * @return bool Whether anything was removed.
	 */
	public function run(): bool {
		if ( ! $this->deletes_data() ) {
			return false;
		}

		foreach ( Schema::TABLES as $name ) {
			$this->db->query( 'DROP TABLE IF EXISTS ' . Schema::table( $this->db, $name ) );
		}

		$this->delete_jobs();

		$transients = array( '_transient_' . self::PENDING_COUNT_TRANSIENT, '_transient_timeout_' . self::PENDING_COUNT_TRANSIENT );
		$names      = implode( ',', array_map( array( $this, 'quote' ), array_merge( self::OPTIONS, $transients ) ) );
		$this->db->query(
			$this->db->prepare(
				"DELETE FROM {$this->db->options} WHERE option_name IN ({$names}) OR option_name LIKE %s OR option_name LIKE %s",
				$this->db->esc_like( '_transient_' . RateLimiter::PREFIX ) . '%',
				$this->db->esc_like( '_transient_timeout_' . RateLimiter::PREFIX ) . '%'
			)
		);

		foreach ( self::OPTIONS as $option ) {
			wp_cache_delete( $option, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return true;
	}

	/**
	 * Whether the owner ticked "Delete all data on uninstall" on this site.
	 *
	 * @return bool
	 */
	private function deletes_data(): bool {
		$value    = $this->db->get_var( $this->db->prepare( "SELECT option_value FROM {$this->db->options} WHERE option_name = %s", Settings::OPTION ) );
		$settings = null === $value ? array() : maybe_unserialize( $value );

		return is_array( $settings ) && ! empty( $settings['delete_on_uninstall'] );
	}

	/**
	 * Deletes the plugin's Action Scheduler jobs, done or not, and their logs. Leaves the tables: other plugins
	 * use Action Scheduler too.
	 *
	 * @return void
	 */
	private function delete_jobs(): void {
		$actions = $this->db->prefix . 'actionscheduler_actions';
		$logs    = $this->db->prefix . 'actionscheduler_logs';

		if ( $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $actions ) ) ) !== $actions ) {
			return;
		}

		$hooks = implode( ',', array_map( array( $this, 'quote' ), self::HOOKS ) );

		if ( $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $logs ) ) ) === $logs ) {
			$this->db->query( "DELETE FROM {$logs} WHERE action_id IN (SELECT action_id FROM {$actions} WHERE hook IN ({$hooks}))" );
		}

		$this->db->query( "DELETE FROM {$actions} WHERE hook IN ({$hooks})" );
	}

	/**
	 * A constant string as a quoted SQL value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function quote( string $value ): string {
		return $this->db->prepare( '%s', $value );
	}
}
