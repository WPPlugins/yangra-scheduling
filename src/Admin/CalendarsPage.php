<?php
/**
 * The Calendars admin screen.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Admin;

use DateTimeZone;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Frontend\Shortcode;
use Yangra\Scheduling\Notifications\BookingEmails;
use Yangra\Scheduling\Rest\CalendarAdminController;
use Yangra\Scheduling\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Yangra Scheduling menu and its Calendars screen: the calendar list, and the tabbed editor at
 * `admin.php?page=yangra-scheduling&calendar=<id>`. Both are a React app talking to the admin REST routes; this
 * class only renders its container and loads it.
 */
class CalendarsPage {

	const SLUG   = 'yangra-scheduling';
	const HANDLE = 'yangra-scheduling-admin';

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Builds the booking emails, for their built-in text; null leaves the email templates out of the config.
	 *
	 * @var callable|null
	 * @phpstan-var (callable(): BookingEmails)|null
	 */
	private $emails;

	/**
	 * Constructor.
	 *
	 * @param callable|null $emails Builds the booking emails.
	 * @phpstan-param (callable(): BookingEmails)|null $emails
	 */
	public function __construct( ?callable $emails = null ) {
		$this->emails = $emails;
	}

	/**
	 * Hooks into the admin. Nothing runs outside it.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the Yangra Scheduling menu with Calendars as its first screen. Runs on `admin_menu`.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		$label = __( 'Calendars', 'yangra-scheduling' );

		/**
		 * Filters the top-level Yangra Scheduling menu label, which is HTML, as WordPress prints menu titles.
		 *
		 * @param string $title Menu title.
		 */
		$menu_title = (string) apply_filters( 'yangra_scheduling_menu_title', __( 'Yangra Scheduling', 'yangra-scheduling' ) );

		$this->hook = (string) add_menu_page(
			$label,
			$menu_title,
			CalendarAdminController::CAPABILITY,
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-calendar-alt',
			26
		);

		add_submenu_page(
			self::SLUG,
			$label,
			$label,
			CalendarAdminController::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * A calendar's editor, optionally open on one of its tabs, such as `notifications`.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $tab         Tab name, or empty for the first.
	 * @return string
	 */
	public static function editor_url( int $calendar_id, string $tab = '' ): string {
		$args = array( 'calendar' => $calendar_id );
		if ( '' !== $tab ) {
			$args['tab'] = $tab;
		}

		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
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

		$asset_file = YANGRA_SCHEDULING_PATH . 'build/admin/index.asset.php';
		$asset      = file_exists( $asset_file )
			? require $asset_file
			: array(
				'dependencies' => array(),
				'version'      => YANGRA_SCHEDULING_VERSION,
			);

		self::register_jsx_runtime();
		wp_enqueue_script( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/admin/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'yangra-scheduling', YANGRA_SCHEDULING_PATH . 'languages' );
		wp_add_inline_script( self::HANDLE, 'window.yangraSchedulingAdmin = ' . wp_json_encode( $this->config() ) . ';', 'before' );
		wp_enqueue_style( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/admin/index.css', array( 'wp-components' ), $asset['version'] );

		/**
		 * Fires after the calendar editor's script is enqueued. Scripts that add editor tabs (through the
		 * `yangraScheduling.calendarEditorTabs` JS filter) enqueue here, depending on the handle passed.
		 *
		 * @param string $handle The editor script's handle.
		 */
		do_action( 'yangra_scheduling_enqueue_calendar_editor', self::HANDLE );
	}

	/**
	 * Renders the app's container.
	 *
	 * @return void
	 */
	public function render(): void {
		printf(
			'<div class="wrap"><div id="yangra-scheduling-admin"><p>%s</p></div><noscript><div class="notice notice-error"><p>%s</p></div></noscript></div>',
			esc_html__( 'Loading…', 'yangra-scheduling' ),
			esc_html__( 'The calendar editor needs JavaScript. Please enable it and reload this page.', 'yangra-scheduling' )
		);
	}

	/**
	 * Registers `react-jsx-runtime` on WordPress 6.5, which doesn't have it (6.6 added it). The build compiles
	 * JSX to calls into it; on 6.5 they go to React.createElement, which takes the same props and key.
	 *
	 * @return void
	 */
	public static function register_jsx_runtime(): void {
		if ( wp_script_is( 'react-jsx-runtime', 'registered' ) ) {
			return;
		}

		wp_register_script( 'react-jsx-runtime', false, array( 'react' ), YANGRA_SCHEDULING_VERSION, true );
		wp_add_inline_script(
			'react-jsx-runtime',
			'( function ( React ) {
				var jsx = function ( type, props, key ) {
					return React.createElement( type, key === undefined ? props : Object.assign( {}, props, { key: key } ) );
				};
				window.ReactJSXRuntime = { Fragment: React.Fragment, jsx: jsx, jsxs: jsx };
			} )( window.React );'
		);
	}

	/**
	 * What the app needs to know that the REST routes don't tell it.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		return array(
			'pageUrl'      => admin_url( 'admin.php?page=' . self::SLUG ),
			'timezones'    => DateTimeZone::listIdentifiers(),
			'weekStart'    => (int) get_option( 'start_of_week', 1 ),
			'shortcode'    => Shortcode::TAG,
			// The consent checkbox links to this page; the Form tab warns when there is none.
			'privacyUrl'   => (string) get_privacy_policy_url(),
			'privacyAdmin' => current_user_can( 'manage_privacy_options' ) ? admin_url( 'options-privacy.php' ) : '',
			'settingsUrl'  => admin_url( 'admin.php?page=' . SettingsPage::SLUG ),
			// Where "Send test email" sends to unless the owner types another address.
			'userEmail'    => (string) wp_get_current_user()->user_email,
			'emails'       => $this->email_templates(),
			'reminders'    => self::reminders(),
		);
	}

	/**
	 * What the Notifications tab needs to edit a calendar's own reminders: the global reminder the calendar follows
	 * without them, and the limits.
	 *
	 * @return array<string, mixed>
	 */
	public static function reminders(): array {
		$global = Settings::reminders();

		return array(
			'global' => array(
				'enabled' => $global->enabled(),
				'hours'   => $global->hours(),
			),
			'limits' => array(
				'reminders'  => Calendar::MAX_REMINDERS,
				'minMinutes' => Calendar::MIN_REMINDER_MINUTES,
				'maxMinutes' => Calendar::MAX_REMINDER_MINUTES,
			),
		);
	}

	/**
	 * What the Notifications tab needs to edit a calendar's email templates: each email with its built-in text to
	 * start from, the placeholders, and the length limits.
	 *
	 * @return array<string, mixed>
	 */
	public function email_templates(): array {
		if ( null === $this->emails ) {
			return array();
		}

		$emails = ( $this->emails )();
		$kinds  = array();

		foreach ( self::email_labels() as $kind => list( $label, $to_visitor ) ) {
			$kinds[] = array(
				'kind'      => $kind,
				'label'     => $label,
				'toVisitor' => $to_visitor,
				'default'   => $emails->default_template( $kind ),
			);
		}

		return array(
			'kinds'        => $kinds,
			'placeholders' => BookingEmails::placeholders(),
			'limits'       => array(
				'subject' => Calendar::MAX_SUBJECT_LENGTH,
				'body'    => Calendar::MAX_BODY_LENGTH,
			),
		);
	}

	/**
	 * Each email's name in the editor, and whether it goes to the visitor (else to the calendar's recipients), in
	 * the order they are listed.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	private static function email_labels(): array {
		return array(
			'admin_new_booking'    => array( __( 'New booking', 'yangra-scheduling' ), false ),
			'admin_cancelled'      => array( __( 'Booking cancelled', 'yangra-scheduling' ), false ),
			'admin_rescheduled'    => array( __( 'Booking rescheduled', 'yangra-scheduling' ), false ),
			'visitor_confirmation' => array( __( 'Booking confirmed', 'yangra-scheduling' ), true ),
			'visitor_reminder'     => array( __( 'Reminder', 'yangra-scheduling' ), true ),
			'visitor_cancelled'    => array( __( 'Booking cancelled', 'yangra-scheduling' ), true ),
			'visitor_rescheduled'  => array( __( 'Booking rescheduled', 'yangra-scheduling' ), true ),
			'visitor_pending'      => array( __( 'Request received (approval)', 'yangra-scheduling' ), true ),
			'visitor_approved'     => array( __( 'Request approved', 'yangra-scheduling' ), true ),
			'visitor_rejected'     => array( __( 'Request declined', 'yangra-scheduling' ), true ),
		);
	}
}
