<?php
/**
 * Activation and deactivation handlers.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling;

use Yangra\Scheduling\Agenda\DailyAgenda;
use Yangra\Scheduling\Privacy\Retention;
use Yangra\Scheduling\Reports\ScheduledReports;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin lifecycle callbacks.
 */
class Lifecycle {

	/**
	 * Runs on plugin activation: creates or upgrades the tables.
	 *
	 * @return void
	 */
	public static function activate(): void {
		( new Installer() )->install();
	}

	/**
	 * Runs on plugin deactivation. Keeps every table and option, so reactivation restores them. Stops the daily
	 * retention job, the scheduled reports and the daily agenda, queued sends included; the first admin page after
	 * reactivation schedules them again where their settings are on. Booking email jobs stay queued and go out once
	 * the plugin is back.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			Retention::unschedule();
			ScheduledReports::unschedule();
			DailyAgenda::unschedule();
		}
	}
}
