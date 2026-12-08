<?php
/**
 * Suggested privacy policy text.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Text the owner can copy into their privacy policy, offered on Settings → Privacy → Policy Guide. It describes
 * what the plugin actually does; the owner adds how long they keep bookings and any CAPTCHA provider they use.
 */
class PolicyText {

	/**
	 * Registers the text. WordPress accepts it on `admin_init` or later.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'Yangra Scheduling', 'yangra-scheduling' ), self::text() );
		}
	}

	/**
	 * The suggested text, as HTML.
	 *
	 * @return string
	 */
	public static function text(): string {
		$paragraphs = array(
			'<strong class="privacy-policy-tutorial">' . __( 'Suggested text:', 'yangra-scheduling' ) . '</strong> '
				. __( 'When you book an appointment on this site, we collect the name and email address you enter, and your phone number and notes if you give them. We also store the time you booked, your timezone so we can show times in it, and, if you are logged in, which account made the booking. If the booking form asks for your consent, we store when you gave it.', 'yangra-scheduling' ),
			__( 'We use these details to manage your appointment: to confirm it, remind you of it, tell you if it is cancelled, and let you view or cancel it from the link in your confirmation email. The site’s staff can see your booking and may add an internal note to it.', 'yangra-scheduling' ),
			__( 'To prevent spam, the number of bookings from your IP address and email address is counted for one hour. Both are stored for this only as one-way hashes.', 'yangra-scheduling' ),
			__( 'If this site uses a CAPTCHA on its booking form, the CAPTCHA provider receives your IP address and information about your browser when you book.', 'yangra-scheduling' ),
			__( 'You can ask for a copy of the booking details we hold about you, or ask us to erase them. Erasing removes your name, email address, phone number and notes from your bookings; the appointment times themselves are kept without them.', 'yangra-scheduling' ),
			'<span class="privacy-policy-tutorial">' . __( 'If you turned on data retention in Yangra Scheduling → Settings, say here how many days after an appointment its details are anonymized or deleted. If you use a CAPTCHA, name the provider and link to its privacy policy.', 'yangra-scheduling' ) . '</span>',
		);

		return '<p>' . implode( '</p><p>', $paragraphs ) . '</p>';
	}
}
