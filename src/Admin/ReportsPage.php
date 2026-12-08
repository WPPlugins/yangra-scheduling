<?php
/**
 * The Reports admin screen.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Admin;

use Yangra\Scheduling\Reports\Period;
use Yangra\Scheduling\Reports\ReportEmail;
use Yangra\Scheduling\Rest\CalendarAdminController;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Yangra Scheduling → Reports: one period's report at a time, the period in the URL as
 * `&period=week&start=Y-m-d` (and `&end=` for a custom range) so a report can be linked to; `&calendar=all` is
 * every calendar together. A React app over `GET /yangra/v1/admin/reports`; this class only renders its container
 * and loads it. Scripts that extend it load on `yangra_scheduling_enqueue_reports_screen`.
 */
class ReportsPage {

	const SLUG   = 'yangra-scheduling-reports';
	const HANDLE = 'yangra-scheduling-reports';

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Hooks into the admin. Nothing runs outside it.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Bookings, before Settings.
		add_action( 'admin_menu', array( $this, 'add_page' ), 17 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * The screen's URL, at a period and calendar when given.
	 *
	 * @param string $start       Any date in the period, "Y-m-d" (a custom range's first), or empty for the default.
	 * @param int    $calendar_id Calendar ID, 0 for the first calendar, or ReportEmail::ALL_CALENDARS.
	 * @param string $kind        Period kind, one of Period::KINDS.
	 * @param string $end         A custom range's last date, "Y-m-d".
	 * @return string
	 */
	public static function url( string $start = '', int $calendar_id = 0, string $kind = Period::WEEK, string $end = '' ): string {
		$args = array();
		if ( '' !== $start ) {
			$args['period'] = $kind;
			$args['start']  = $start;
			if ( Period::CUSTOM === $kind ) {
				$args['end'] = $end;
			}
		}
		if ( $calendar_id > 0 ) {
			$args['calendar'] = $calendar_id;
		} elseif ( ReportEmail::ALL_CALENDARS === $calendar_id ) {
			$args['calendar'] = 'all';
		}

		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/**
	 * Adds the Reports screen under the plugin's menu. Runs on `admin_menu`.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$this->hook = (string) add_submenu_page(
			CalendarsPage::SLUG,
			__( 'Reports', 'yangra-scheduling' ),
			__( 'Reports', 'yangra-scheduling' ),
			CalendarAdminController::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Loads the app on this screen only. Runs on `admin_enqueue_scripts`.
	 *
	 * @param string $hook_suffix Current screen's hook suffix.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook ) {
			return;
		}

		$asset_file = YANGRA_SCHEDULING_PATH . 'build/reports/index.asset.php';
		$asset      = file_exists( $asset_file )
			? require $asset_file
			: array(
				'dependencies' => array(),
				'version'      => YANGRA_SCHEDULING_VERSION,
			);

		CalendarsPage::register_jsx_runtime();
		wp_enqueue_script( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/reports/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'yangra-scheduling', YANGRA_SCHEDULING_PATH . 'languages' );
		wp_add_inline_script( self::HANDLE, 'window.yangraSchedulingReports = ' . wp_json_encode( self::config() ) . ';', 'before' );
		wp_enqueue_style( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/reports/index.css', array( 'wp-components' ), $asset['version'] );

		/**
		 * Fires once the Reports screen's script is enqueued, for scripts that extend it.
		 */
		do_action( 'yangra_scheduling_enqueue_reports_screen' );
	}

	/**
	 * Renders the app's container.
	 *
	 * @return void
	 */
	public function render(): void {
		printf(
			'<div class="wrap"><div id="yangra-scheduling-reports"><p>%s</p></div><noscript><div class="notice notice-error"><p>%s</p></div></noscript></div>',
			esc_html__( 'Loading…', 'yangra-scheduling' ),
			esc_html__( 'The reports screen needs JavaScript. Please enable it and reload this page.', 'yangra-scheduling' )
		);
	}

	/**
	 * What the app needs to know that the REST routes don't tell it.
	 *
	 * @return array<string, mixed>
	 */
	private static function config(): array {
		return array(
			'pageUrl'     => self::url(),
			'periods'     => Period::KINDS,
			'bookingsUrl' => admin_url( 'admin.php?page=' . BookingsPage::SLUG ),
			'calendarUrl' => admin_url( 'admin.php?page=' . CalendarsPage::SLUG ),
		);
	}
}
