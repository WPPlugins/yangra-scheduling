<?php
/**
 * The global settings screen.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Admin;

use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Frontend\BookingWidget;
use Yangra\Scheduling\Notifications\ReminderSchedule;
use Yangra\Scheduling\Privacy\RetentionPolicy;
use Yangra\Scheduling\Protection\Captcha;
use Yangra\Scheduling\Rest\CalendarAdminController;
use Yangra\Scheduling\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Yangra Scheduling → Settings: settings for every calendar, on the WordPress Settings API: the sender of booking
 * emails, the visitor reminder, the report emails' description and the site-wide roll-up's cadence, the description
 * of the daily agenda emails, the optional CAPTCHA, data retention and what happens to the data on uninstall.
 */
class SettingsPage {

	const SLUG = 'yangra-scheduling-settings';

	/**
	 * Settings group the form saves.
	 */
	const GROUP = 'yangra_scheduling_settings';

	/**
	 * Script and style handle.
	 */
	const HANDLE = 'yangra-scheduling-settings';

	/**
	 * The screen's hook suffix, once the page is added.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		// After the Calendars menu exists.
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the Settings screen under the plugin's menu.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$this->hook = (string) add_submenu_page(
			CalendarsPage::SLUG,
			__( 'Settings', 'yangra-scheduling' ),
			__( 'Settings', 'yangra-scheduling' ),
			CalendarAdminController::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Registers the option, its section and fields.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'email',
			__( 'Emails', 'yangra-scheduling' ),
			static function () {
				echo '<p>' . esc_html__( 'Booking emails are sent from this name and address. Each calendar chooses who gets told about new bookings on its Notifications tab.', 'yangra-scheduling' ) . '</p>';
			},
			self::SLUG
		);

		add_settings_field(
			'sender_name',
			__( 'Sender name', 'yangra-scheduling' ),
			array( $this, 'render_sender_name' ),
			self::SLUG,
			'email',
			array( 'label_for' => 'yangra-sender-name' )
		);

		add_settings_field(
			'sender_email',
			__( 'Sender email', 'yangra-scheduling' ),
			array( $this, 'render_sender_email' ),
			self::SLUG,
			'email',
			array( 'label_for' => 'yangra-sender-email' )
		);

		add_settings_field(
			'test_email',
			__( 'Test email', 'yangra-scheduling' ),
			array( $this, 'render_test_email' ),
			self::SLUG,
			'email'
		);

		add_settings_section(
			'reminders',
			__( 'Reminders', 'yangra-scheduling' ),
			static function () {
				echo '<p>' . esc_html__( 'Visitors get one reminder email before their appointment, with their link to view or cancel it. This applies to every calendar without reminders of its own, set on its Notifications tab. A booking made less than this long before it starts gets no reminder, and a cancelled booking never does.', 'yangra-scheduling' ) . '</p>';
			},
			self::SLUG
		);

		add_settings_field(
			'reminders_enabled',
			__( 'Reminder email', 'yangra-scheduling' ),
			array( $this, 'render_reminders_enabled' ),
			self::SLUG,
			'reminders',
			array( 'label_for' => 'yangra-reminders-enabled' )
		);

		add_settings_field(
			'reminder_hours',
			__( 'Send it', 'yangra-scheduling' ),
			array( $this, 'render_reminder_hours' ),
			self::SLUG,
			'reminders',
			array( 'label_for' => 'yangra-reminder-hours' )
		);

		add_settings_section(
			'reports',
			__( 'Owner emails', 'yangra-scheduling' ),
			static function () {
				echo '<p>' . esc_html__( 'Each calendar’s report is emailed daily, weekly or monthly, as set on its Notifications tab (weekly unless changed), at 08:00 in its timezone, to its notification recipients and the site admin. While the roll-up below is on, the site admin gets the roll-up instead, unless a calendar’s “Also send to site admin” box is ticked. Reports with nothing to report are skipped.', 'yangra-scheduling' ) . '</p>';
				echo '<p>' . esc_html__( 'Every day, each calendar’s bookings awaiting approval and the day’s appointments are emailed to its notification recipients, at the time set on the calendar’s Notifications tab (07:00 unless changed), in its timezone. Days with neither are skipped.', 'yangra-scheduling' ) . '</p>';
			},
			self::SLUG
		);

		add_settings_field(
			'report_rollup',
			__( 'Site-wide roll-up', 'yangra-scheduling' ),
			array( $this, 'render_rollup' ),
			self::SLUG,
			'reports',
			array( 'label_for' => 'yangra-report-rollup' )
		);

		add_settings_section(
			'spam',
			__( 'Spam protection', 'yangra-scheduling' ),
			static function () {
				echo '<p>' . esc_html__( 'Every booking form already has a hidden trap for bots, rejects forms sent faster than a person could fill them in, allows at most 5 bookings an hour from one address or email, and refuses a second booking of the same time by the same email. These are always on and visitors never see them.', 'yangra-scheduling' ) . '</p>';
				echo '<p>' . esc_html__( 'You can also add a CAPTCHA. It is off unless you choose a provider here and enter the keys from your own account with it. While it is on, the booking form loads the provider’s script.', 'yangra-scheduling' ) . '</p>';
			},
			self::SLUG
		);

		add_settings_field(
			'captcha_provider',
			__( 'CAPTCHA', 'yangra-scheduling' ),
			array( $this, 'render_captcha_provider' ),
			self::SLUG,
			'spam',
			array( 'label_for' => 'yangra-captcha-provider' )
		);

		add_settings_field(
			'captcha_site_key',
			__( 'Site key', 'yangra-scheduling' ),
			array( $this, 'render_captcha_site_key' ),
			self::SLUG,
			'spam',
			array( 'label_for' => 'yangra-captcha-site-key' )
		);

		add_settings_field(
			'captcha_secret_key',
			__( 'Secret key', 'yangra-scheduling' ),
			array( $this, 'render_captcha_secret_key' ),
			self::SLUG,
			'spam',
			array( 'label_for' => 'yangra-captcha-secret-key' )
		);

		add_settings_section(
			'privacy',
			__( 'Privacy and data', 'yangra-scheduling' ),
			static function () {
				echo '<p>' . esc_html__( 'Bookings appear in WordPress’s personal data tools under Tools → Export Personal Data and Erase Personal Data, found by the visitor’s email. Erasing anonymizes them: name, email, phone, notes and your internal note are removed, and the appointment time stays.', 'yangra-scheduling' ) . '</p>';
			},
			self::SLUG
		);

		add_settings_field(
			'retention_mode',
			__( 'Data retention', 'yangra-scheduling' ),
			array( $this, 'render_retention_mode' ),
			self::SLUG,
			'privacy',
			array( 'label_for' => 'yangra-retention-mode' )
		);

		add_settings_field(
			'retention_days',
			__( 'After', 'yangra-scheduling' ),
			array( $this, 'render_retention_days' ),
			self::SLUG,
			'privacy',
			array( 'label_for' => 'yangra-retention-days' )
		);

		add_settings_field(
			'delete_on_uninstall',
			__( 'Uninstall', 'yangra-scheduling' ),
			array( $this, 'render_delete_on_uninstall' ),
			self::SLUG,
			'privacy',
			array( 'label_for' => 'yangra-delete-on-uninstall' )
		);
	}

	/**
	 * What happens to old bookings. Keeping them is the default.
	 *
	 * @return void
	 */
	public function render_retention_mode(): void {
		$current = Settings::retention()->mode();
		$labels  = array(
			RetentionPolicy::OFF       => __( 'Keep bookings (default)', 'yangra-scheduling' ),
			RetentionPolicy::ANONYMIZE => __( 'Anonymize old bookings', 'yangra-scheduling' ),
			RetentionPolicy::DELETE    => __( 'Delete old bookings', 'yangra-scheduling' ),
		);

		printf( '<select id="yangra-retention-mode" name="%s[retention_mode]" aria-describedby="yangra-retention-mode-help">', esc_attr( Settings::OPTION ) );
		foreach ( $labels as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		echo '<p class="description" id="yangra-retention-mode-help">' . esc_html__( 'Checked once a day. Anonymizing keeps the appointment but removes who booked it. Deleting removes the booking entirely and cannot be undone.', 'yangra-scheduling' ) . '</p>';
	}

	/**
	 * How many days after an appointment ends it is due.
	 *
	 * @return void
	 */
	public function render_retention_days(): void {
		printf(
			'<input type="number" id="yangra-retention-days" class="small-text" name="%1$s[retention_days]" value="%2$d" min="%3$d" max="%4$d" step="1" /> %5$s',
			esc_attr( Settings::OPTION ),
			(int) Settings::retention()->days(),
			(int) RetentionPolicy::MIN_DAYS,
			(int) RetentionPolicy::MAX_DAYS,
			esc_html__( 'days after the appointment', 'yangra-scheduling' )
		);
	}

	/**
	 * The delete-on-uninstall switch. Off by default. The hidden 0 makes an unticked box save as off.
	 *
	 * @return void
	 */
	public function render_delete_on_uninstall(): void {
		printf( '<input type="hidden" name="%s[delete_on_uninstall]" value="0" />', esc_attr( Settings::OPTION ) );
		printf(
			'<label><input type="checkbox" id="yangra-delete-on-uninstall" name="%1$s[delete_on_uninstall]" value="1" aria-describedby="yangra-delete-on-uninstall-help"%2$s /> %3$s</label>',
			esc_attr( Settings::OPTION ),
			checked( Settings::delete_on_uninstall(), true, false ),
			esc_html__( 'Delete all data on uninstall', 'yangra-scheduling' )
		);
		echo '<p class="description" id="yangra-delete-on-uninstall-help">' . esc_html__( 'When you delete the plugin, also delete every calendar, booking and setting. Leave this off to keep them for when you install it again. Deactivating never deletes anything.', 'yangra-scheduling' ) . '</p>';
	}

	/**
	 * The reminder on/off switch. On by default. The hidden 0 makes an unticked box save as off.
	 *
	 * @return void
	 */
	public function render_reminders_enabled(): void {
		printf( '<input type="hidden" name="%s[reminders_enabled]" value="0" />', esc_attr( Settings::OPTION ) );
		printf(
			'<label><input type="checkbox" id="yangra-reminders-enabled" name="%1$s[reminders_enabled]" value="1"%2$s /> %3$s</label>',
			esc_attr( Settings::OPTION ),
			checked( Settings::reminders()->enabled(), true, false ),
			esc_html__( 'Send visitors a reminder before their appointment', 'yangra-scheduling' )
		);
	}

	/**
	 * The site-wide roll-up's cadence select.
	 *
	 * @return void
	 */
	public function render_rollup(): void {
		$current = Settings::report_rollup();
		$options = array(
			Calendar::REPORT_OFF     => __( 'Off', 'yangra-scheduling' ),
			Calendar::REPORT_DAILY   => __( 'Daily', 'yangra-scheduling' ),
			Calendar::REPORT_WEEKLY  => __( 'Weekly', 'yangra-scheduling' ),
			Calendar::REPORT_MONTHLY => __( 'Monthly', 'yangra-scheduling' ),
		);

		printf( '<select id="yangra-report-rollup" name="%s[report_rollup]">', esc_attr( Settings::OPTION ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'One report across every calendar, with a line per calendar, emailed to the site admin at 08:00 site time.', 'yangra-scheduling' )
		);
	}

	/**
	 * The Settings screen's address, where the roll-up report's "Turn off" link goes.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * How many hours before the appointment the reminder goes out.
	 *
	 * @return void
	 */
	public function render_reminder_hours(): void {
		printf(
			'<input type="number" id="yangra-reminder-hours" class="small-text" name="%1$s[reminder_hours]" value="%2$d" min="%3$d" max="%4$d" step="1" aria-describedby="yangra-reminder-hours-help" /> %5$s',
			esc_attr( Settings::OPTION ),
			(int) Settings::reminders()->hours(),
			(int) ReminderSchedule::MIN_HOURS,
			(int) ReminderSchedule::MAX_HOURS,
			esc_html__( 'hours before the appointment', 'yangra-scheduling' )
		);
		echo '<p class="description" id="yangra-reminder-hours-help">' . esc_html__( 'Changes apply to bookings made from now on.', 'yangra-scheduling' ) . '</p>';
	}

	/**
	 * The CAPTCHA provider choice. None is the default.
	 *
	 * @return void
	 */
	public function render_captcha_provider(): void {
		$current = (string) ( Settings::all()['captcha_provider'] ?? Captcha::NONE );
		$labels  = array(
			Captcha::NONE      => __( 'None (default)', 'yangra-scheduling' ),
			Captcha::TURNSTILE => __( 'Cloudflare Turnstile', 'yangra-scheduling' ),
			Captcha::HCAPTCHA  => __( 'hCaptcha', 'yangra-scheduling' ),
		);

		printf( '<select id="yangra-captcha-provider" name="%s[captcha_provider]" aria-describedby="yangra-captcha-provider-help">', esc_attr( Settings::OPTION ) );
		foreach ( $labels as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		echo '<p class="description" id="yangra-captcha-provider-help">' . esc_html__( 'Turning one on needs both keys from your account with that provider.', 'yangra-scheduling' ) . '</p>';
	}

	/**
	 * The CAPTCHA site key field.
	 *
	 * @return void
	 */
	public function render_captcha_site_key(): void {
		printf(
			'<input type="text" id="yangra-captcha-site-key" class="regular-text code" name="%1$s[captcha_site_key]" value="%2$s" autocomplete="off" spellcheck="false" />',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) ( Settings::all()['captcha_site_key'] ?? '' ) )
		);
	}

	/**
	 * The CAPTCHA secret key field. Stays on the server; the booking form never sees it.
	 *
	 * @return void
	 */
	public function render_captcha_secret_key(): void {
		printf(
			'<input type="password" id="yangra-captcha-secret-key" class="regular-text code" name="%1$s[captcha_secret_key]" value="%2$s" autocomplete="new-password" spellcheck="false" aria-describedby="yangra-captcha-secret-key-help" />',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) ( Settings::all()['captcha_secret_key'] ?? '' ) )
		);
		echo '<p class="description" id="yangra-captcha-secret-key-help">' . esc_html__( 'Kept on your server, used only to check each booking’s challenge with the provider.', 'yangra-scheduling' ) . '</p>';
	}

	/**
	 * Loads "Send test email" on this screen only. Runs on `admin_enqueue_scripts`.
	 *
	 * @param string $hook_suffix Current screen's hook suffix.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook ) {
			return;
		}

		$asset = BookingWidget::asset( 'settings' );

		CalendarsPage::register_jsx_runtime();
		wp_enqueue_script( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/settings/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'yangra-scheduling', YANGRA_SCHEDULING_PATH . 'languages' );
		wp_add_inline_script( self::HANDLE, 'window.yangraSchedulingSettings = ' . wp_json_encode( array( 'userEmail' => (string) wp_get_current_user()->user_email ) ) . ';', 'before' );
		wp_enqueue_style( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/settings/index.css', array( 'wp-components' ), $asset['version'] );
	}

	/**
	 * Where "Send test email" goes. Its field has no name, so saving the settings never sends it.
	 *
	 * @return void
	 */
	public function render_test_email(): void {
		echo '<div id="yangra-scheduling-test-email"></div>';
		echo '<noscript><p class="description">' . esc_html__( 'Sending a test email needs JavaScript.', 'yangra-scheduling' ) . '</p></noscript>';
	}

	/**
	 * The sender name field. Empty means the site name.
	 *
	 * @return void
	 */
	public function render_sender_name(): void {
		printf(
			'<input type="text" id="yangra-sender-name" class="regular-text" name="%1$s[sender_name]" value="%2$s" placeholder="%3$s" aria-describedby="yangra-sender-name-help" />',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) ( Settings::all()['sender_name'] ?? '' ) ),
			esc_attr( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) )
		);
		echo '<p class="description" id="yangra-sender-name-help">' . esc_html__( 'Leave empty to use the site title.', 'yangra-scheduling' ) . '</p>';
	}

	/**
	 * The sender address field. Empty means the site admin's address.
	 *
	 * @return void
	 */
	public function render_sender_email(): void {
		printf(
			'<input type="email" id="yangra-sender-email" class="regular-text" name="%1$s[sender_email]" value="%2$s" placeholder="%3$s" aria-describedby="yangra-sender-email-help" />',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) ( Settings::all()['sender_email'] ?? '' ) ),
			esc_attr( (string) get_option( 'admin_email' ) )
		);
		echo '<p class="description" id="yangra-sender-email-help">' . esc_html__( 'Leave empty to use the site admin email. Use an address on your own domain, or many mail services will mark booking emails as spam.', 'yangra-scheduling' ) . '</p>';
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( CalendarAdminController::CAPABILITY ) ) {
			return;
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Settings', 'yangra-scheduling' ) . '</h1>';
		// Our own screen isn't under Settings, so WordPress doesn't show saved notices and errors for us.
		settings_errors();
		echo '<form action="options.php" method="post">';
		settings_fields( self::GROUP );
		do_settings_sections( self::SLUG );
		submit_button();
		echo '</form></div>';
	}
}
