<?php
/**
 * The Bookings admin screen.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Admin;

use Yangra\Scheduling\Rest\CalendarAdminController;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Yangra Scheduling → Bookings: the bookings list, one booking at `&booking=<id>`, and the manual add form at
 * `&add=1`. A React app talking to the admin booking routes; this class only renders its container and loads it.
 */
class BookingsPage {

	const SLUG   = 'yangra-scheduling-bookings';
	const HANDLE = 'yangra-scheduling-bookings';

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * A booking's details on this screen.
	 *
	 * @param int $booking_id Booking ID.
	 * @return string
	 */
	public static function booking_url( int $booking_id ): string {
		return add_query_arg( 'booking', $booking_id, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/**
	 * The day view, on today.
	 *
	 * @return string
	 */
	public static function day_url(): string {
		return add_query_arg( 'view', 'day', admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/**
	 * A booking's details on this screen, ready for the owner to approve or reject it: the approval actions open
	 * on that decision, which the owner still confirms.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $decision   "approve" or "reject".
	 * @return string
	 */
	public static function decision_url( int $booking_id, string $decision ): string {
		return add_query_arg( 'decide', $decision, self::booking_url( $booking_id ) );
	}

	/**
	 * The list filtered to a calendar's bookings awaiting approval, from today on.
	 *
	 * @param int $calendar_id Calendar ID.
	 * @return string
	 */
	public static function pending_url( int $calendar_id ): string {
		return add_query_arg(
			array(
				'calendar' => $calendar_id,
				'status'   => 'pending',
			),
			admin_url( 'admin.php?page=' . self::SLUG )
		);
	}

	/**
	 * Hooks into the admin. Nothing runs outside it.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Calendars, before Settings.
		add_action( 'admin_menu', array( $this, 'add_page' ), 15 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the Bookings screen under the plugin's menu. Runs on `admin_menu`.
	 *
	 * @return void
	 */
	public function add_page(): void {
		/**
		 * Filters the Bookings menu item's label, which is HTML, as WordPress prints menu titles.
		 *
		 * @param string $title Menu title.
		 */
		$menu_title = (string) apply_filters( 'yangra_scheduling_bookings_menu_title', __( 'Bookings', 'yangra-scheduling' ) );

		$this->hook = (string) add_submenu_page(
			CalendarsPage::SLUG,
			__( 'Bookings', 'yangra-scheduling' ),
			$menu_title,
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

		$asset_file = YANGRA_SCHEDULING_PATH . 'build/bookings/index.asset.php';
		$asset      = file_exists( $asset_file )
			? require $asset_file
			: array(
				'dependencies' => array(),
				'version'      => YANGRA_SCHEDULING_VERSION,
			);

		CalendarsPage::register_jsx_runtime();
		wp_enqueue_script( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/bookings/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'yangra-scheduling', YANGRA_SCHEDULING_PATH . 'languages' );
		wp_add_inline_script( self::HANDLE, 'window.yangraSchedulingBookings = ' . wp_json_encode( self::config() ) . ';', 'before' );
		wp_enqueue_style( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/bookings/index.css', array( 'wp-components' ), $asset['version'] );

		/**
		 * Fires after the Bookings screen's script is enqueued, before it first renders, so scripts that extend it
		 * can be enqueued after it.
		 *
		 * @param string $handle The screen script's handle.
		 */
		do_action( 'yangra_scheduling_enqueue_bookings_screen', self::HANDLE );
	}

	/**
	 * Renders the app's container.
	 *
	 * @return void
	 */
	public function render(): void {
		printf(
			'<div class="wrap"><div id="yangra-scheduling-bookings"><p>%s</p></div><noscript><div class="notice notice-error"><p>%s</p></div></noscript></div>',
			esc_html__( 'Loading…', 'yangra-scheduling' ),
			esc_html__( 'The bookings screen needs JavaScript. Please enable it and reload this page.', 'yangra-scheduling' )
		);
	}

	/**
	 * What the app needs to know that the REST routes don't tell it.
	 *
	 * @return array<string, mixed>
	 */
	private static function config(): array {
		return array(
			'pageUrl'     => admin_url( 'admin.php?page=' . self::SLUG ),
			'calendarUrl' => admin_url( 'admin.php?page=' . CalendarsPage::SLUG ),
			// "Upcoming" starts here. Each calendar's own date may differ by a day; close enough for a default.
			'today'       => wp_date( 'Y-m-d' ),
			// The first day of a week: 0 (Sunday) to 6, as Settings → General has it.
			'startOfWeek' => (int) get_option( 'start_of_week', 1 ),
		);
	}
}
