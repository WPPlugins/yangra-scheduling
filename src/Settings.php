<?php
/**
 * Global settings.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling;

use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Notifications\ReminderSchedule;
use Yangra\Scheduling\Privacy\RetentionPolicy;
use Yangra\Scheduling\Protection\Captcha;

defined( 'ABSPATH' ) || exit;

/**
 * Settings that apply to every calendar, kept in one option. Reads fall back to defaults, so a setting left
 * empty or never saved still works.
 */
final class Settings {

	/**
	 * Option holding every global setting.
	 */
	const OPTION = 'yangra_scheduling_settings';

	/**
	 * Name booking emails come from: the setting, or the site name.
	 *
	 * @return string
	 */
	public static function sender_name(): string {
		$name = trim( (string) ( self::all()['sender_name'] ?? '' ) );

		return '' === $name ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : $name;
	}

	/**
	 * Address booking emails come from: the setting, or the site admin's.
	 *
	 * @return string
	 */
	public static function sender_email(): string {
		$email = trim( (string) ( self::all()['sender_email'] ?? '' ) );

		return '' === $email ? (string) get_option( 'admin_email' ) : $email;
	}

	/**
	 * The optional CAPTCHA, as configured. Off unless a provider and both keys are saved.
	 *
	 * @return Captcha
	 */
	public static function captcha(): Captcha {
		$settings = self::all();
		$provider = (string) ( $settings['captcha_provider'] ?? Captcha::NONE );

		return new Captcha(
			in_array( $provider, Captcha::PROVIDERS, true ) ? $provider : Captcha::NONE,
			(string) ( $settings['captcha_site_key'] ?? '' ),
			(string) ( $settings['captcha_secret_key'] ?? '' )
		);
	}

	/**
	 * The visitor reminder, as configured. On, 24 hours before, unless the owner changed it.
	 *
	 * @return ReminderSchedule
	 */
	public static function reminders(): ReminderSchedule {
		$settings = self::all();

		return new ReminderSchedule(
			(bool) ( $settings['reminders_enabled'] ?? true ),
			(int) ( $settings['reminder_hours'] ?? ReminderSchedule::DEFAULT_HOURS )
		);
	}

	/**
	 * How often the site-wide roll-up report goes out, one of Calendar::REPORT_CADENCES. Off unless the owner
	 * chose one.
	 *
	 * @return string
	 */
	public static function report_rollup(): string {
		$cadence = self::all()['report_rollup'] ?? Calendar::REPORT_OFF;

		return in_array( $cadence, Calendar::REPORT_CADENCES, true ) ? (string) $cadence : Calendar::REPORT_OFF;
	}

	/**
	 * The retention setting. Off unless the owner turned it on.
	 *
	 * @return RetentionPolicy
	 */
	public static function retention(): RetentionPolicy {
		$settings = self::all();

		return new RetentionPolicy(
			(string) ( $settings['retention_mode'] ?? RetentionPolicy::OFF ),
			(int) ( $settings['retention_days'] ?? RetentionPolicy::DEFAULT_DAYS )
		);
	}

	/**
	 * Whether uninstalling the plugin deletes its tables and options. Off unless the owner ticked it.
	 *
	 * @return bool
	 */
	public static function delete_on_uninstall(): bool {
		return (bool) ( self::all()['delete_on_uninstall'] ?? false );
	}

	/**
	 * Every stored setting.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$settings = get_option( self::OPTION, array() );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Cleans settings before they are saved: the name loses markup and line breaks, and an address that isn't
	 * one keeps the saved value and reports an error. A CAPTCHA provider is only turned on with both its keys;
	 * without them it stays off and an error says why. A reminder time outside the allowed hours keeps the saved
	 * one and reports an error, and so does a retention period outside the allowed days.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$saved = self::all();
		$input = is_array( $input ) ? $input : array();
		$clean = $saved;

		$clean['sender_name'] = sanitize_text_field( (string) ( $input['sender_name'] ?? '' ) );

		$email = trim( (string) ( $input['sender_email'] ?? '' ) );
		if ( '' === $email || is_email( $email ) ) {
			$clean['sender_email'] = '' === $email ? '' : sanitize_email( $email );
		} else {
			add_settings_error(
				self::OPTION,
				'sender_email',
				/* translators: %s: what was typed in place of an email address. */
				sprintf( __( '“%s” is not a valid email address. The sender address was not changed.', 'yangra-scheduling' ), $email )
			);
		}

		$provider = (string) ( $input['captcha_provider'] ?? Captcha::NONE );
		$site_key = sanitize_text_field( (string) ( $input['captcha_site_key'] ?? '' ) );
		$secret   = sanitize_text_field( (string) ( $input['captcha_secret_key'] ?? '' ) );

		$clean['captcha_provider']   = in_array( $provider, Captcha::PROVIDERS, true ) ? $provider : Captcha::NONE;
		$clean['captcha_site_key']   = $site_key;
		$clean['captcha_secret_key'] = $secret;

		if ( Captcha::NONE !== $clean['captcha_provider'] && ( '' === $site_key || '' === $secret ) ) {
			$clean['captcha_provider'] = Captcha::NONE;
			add_settings_error(
				self::OPTION,
				'captcha_keys',
				__( 'The CAPTCHA needs both a site key and a secret key, so it was left off.', 'yangra-scheduling' )
			);
		}

		// The form always sends reminders_enabled (a hidden 0 before the checkbox), so a missing key keeps the saved value.
		if ( array_key_exists( 'reminders_enabled', $input ) ) {
			$clean['reminders_enabled'] = '1' === (string) $input['reminders_enabled'];
		}

		if ( array_key_exists( 'report_rollup', $input ) ) {
			$cadence                = (string) $input['report_rollup'];
			$clean['report_rollup'] = in_array( $cadence, Calendar::REPORT_CADENCES, true ) ? $cadence : Calendar::REPORT_OFF;
		}

		if ( array_key_exists( 'reminder_hours', $input ) ) {
			$hours = trim( (string) $input['reminder_hours'] );

			if ( 1 === preg_match( '/^\d+$/', $hours ) && (int) $hours >= ReminderSchedule::MIN_HOURS && (int) $hours <= ReminderSchedule::MAX_HOURS ) {
				$clean['reminder_hours'] = (int) $hours;
			} else {
				add_settings_error(
					self::OPTION,
					'reminder_hours',
					sprintf(
						/* translators: 1: fewest hours allowed, 2: most hours allowed. */
						__( 'Send the reminder between %1$d and %2$d hours before the appointment. The reminder time was not changed.', 'yangra-scheduling' ),
						ReminderSchedule::MIN_HOURS,
						ReminderSchedule::MAX_HOURS
					)
				);
			}
		}

		if ( array_key_exists( 'retention_mode', $input ) ) {
			$mode                    = (string) $input['retention_mode'];
			$clean['retention_mode'] = in_array( $mode, RetentionPolicy::MODES, true ) ? $mode : RetentionPolicy::OFF;
		}

		if ( array_key_exists( 'retention_days', $input ) ) {
			$days = trim( (string) $input['retention_days'] );

			if ( 1 === preg_match( '/^\d+$/', $days ) && (int) $days >= RetentionPolicy::MIN_DAYS && (int) $days <= RetentionPolicy::MAX_DAYS ) {
				$clean['retention_days'] = (int) $days;
			} else {
				add_settings_error(
					self::OPTION,
					'retention_days',
					sprintf(
						/* translators: 1: fewest days allowed, 2: most days allowed. */
						__( 'Choose between %1$d and %2$d days for data retention. The number of days was not changed.', 'yangra-scheduling' ),
						RetentionPolicy::MIN_DAYS,
						RetentionPolicy::MAX_DAYS
					)
				);
			}
		}

		// Sent as a hidden 0 before the checkbox, like reminders_enabled.
		if ( array_key_exists( 'delete_on_uninstall', $input ) ) {
			$clean['delete_on_uninstall'] = '1' === (string) $input['delete_on_uninstall'];
		}

		return $clean;
	}
}
