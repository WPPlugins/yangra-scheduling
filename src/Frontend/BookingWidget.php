<?php
/**
 * The booking widget's markup and assets, shared by the shortcode and the block.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Frontend;

use Yangra\Scheduling\Rest\BookingController;
use Yangra\Scheduling\Settings;
use Yangra\Scheduling\Storage\DatabaseStorage;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the widget's container, which the script builds the rest of. The script and styles are registered
 * on every request but enqueued only when a widget renders, so other pages load nothing.
 */
class BookingWidget {

	const HANDLE = 'yangra-scheduling-booking';

	/**
	 * Weekday names the `first_day` option accepts besides 0–6, 0 being Sunday.
	 */
	const WEEKDAYS = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );

	/**
	 * Calendar lookup.
	 *
	 * @var DatabaseStorage
	 */
	private $storage;

	/**
	 * Constructor.
	 *
	 * @param DatabaseStorage $storage Calendar lookup.
	 */
	public function __construct( DatabaseStorage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Registers the widget's script and styles. Runs on `init`, before the block that names the style.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		$asset = self::asset( 'booking' );

		wp_register_script(
			self::HANDLE,
			YANGRA_SCHEDULING_URL . 'build/booking/index.js',
			$asset['dependencies'],
			$asset['version'],
			array( 'strategy' => 'defer' )
		);
		wp_set_script_translations( self::HANDLE, 'yangra-scheduling', YANGRA_SCHEDULING_PATH . 'languages' );
		wp_register_style( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/booking/index.css', array(), $asset['version'] );
	}

	/**
	 * A build entry's dependencies and version, from the file @wordpress/scripts writes beside it.
	 *
	 * @param string $entry Entry folder under build/, such as `booking`.
	 * @return array{dependencies: list<string>, version: string}
	 */
	public static function asset( string $entry ): array {
		$file = YANGRA_SCHEDULING_PATH . 'build/' . $entry . '/index.asset.php';

		return file_exists( $file )
			? require $file
			: array(
				'dependencies' => array(),
				'version'      => YANGRA_SCHEDULING_VERSION,
			);
	}

	/**
	 * Renders the widget and enqueues its assets. Empty when the calendar doesn't exist.
	 *
	 * @param int      $calendar_id Calendar, or 0 for the first one.
	 * @param int|null $first_day   First day of the week, 0 = Sunday, or null for the site's setting.
	 * @param string   $accent      Accent color as a hex code, or empty for the default.
	 * @return string
	 */
	public function render( int $calendar_id, ?int $first_day = null, string $accent = '' ): string {
		if ( $calendar_id <= 0 ) {
			$calendar_id = (int) $this->storage->first_calendar_id();
		}

		if ( 0 === $calendar_id || null === $this->storage->find_calendar( $calendar_id ) ) {
			return '';
		}

		wp_enqueue_script( self::HANDLE );
		wp_enqueue_style( self::HANDLE );

		// The only request to another site, and only when the owner chose a CAPTCHA in Settings.
		$captcha = Settings::captcha()->widget_config();
		if ( null !== $captcha ) {
			wp_enqueue_script( self::HANDLE . '-captcha', $captcha['script'], array(), null, array( 'strategy' => 'async' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The provider serves its own current version.
		}

		$config = array(
			'calendarId' => $calendar_id,
			'restUrl'    => esc_url_raw( rest_url( BookingController::ROUTE_NAMESPACE . '/' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'firstDay'   => $first_day ?? self::site_first_day(),
			// The widget adds `redirect_to` with the page's own address, so login brings the visitor back.
			'loginUrl'   => esc_url_raw( wp_login_url() ),
			'account'    => self::account(),
			'captcha'    => null === $captcha ? null : array(
				'provider' => $captcha['provider'],
				'siteKey'  => $captcha['siteKey'],
			),
		);
		$style  = self::accent_style( $accent );

		return sprintf(
			'<div class="yangra-booking" data-yangra-booking="%1$s"%2$s><p class="yangra-booking__status">%3$s</p></div>',
			esc_attr( (string) wp_json_encode( $config ) ),
			'' === $style ? '' : ' style="' . esc_attr( $style ) . '"',
			esc_html__( 'Loading available times…', 'yangra-scheduling' )
		);
	}

	/**
	 * The logged-in visitor's name and email, which the widget shows locked on a calendar that requires login.
	 * The server uses the account's own details whatever the widget sends.
	 *
	 * @return array{name: string, email: string}|null Null for a guest.
	 */
	private static function account(): ?array {
		$account = BookingController::current_account();

		return null === $account ? null : array(
			'name'  => $account->name(),
			'email' => $account->email(),
		);
	}

	/**
	 * The site's first day of the week, from **Settings → General**.
	 *
	 * @return int 0 = Sunday.
	 */
	public static function site_first_day(): int {
		return self::first_day( get_option( 'start_of_week', 1 ) ) ?? 1;
	}

	/**
	 * Parses a first day of the week: 0–6 with 0 = Sunday, or an English weekday name in any case.
	 *
	 * @param mixed $value Value given.
	 * @return int|null Null when it isn't one.
	 */
	public static function first_day( $value ): ?int {
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			$day = (int) $value;
			return $day >= 0 && $day <= 6 ? $day : null;
		}

		if ( is_string( $value ) ) {
			$day = array_search( strtolower( trim( $value ) ), self::WEEKDAYS, true );
			return false === $day ? null : (int) $day;
		}

		return null;
	}

	/**
	 * Inline custom properties for an accent color, with a text color that stays readable on it.
	 *
	 * @param string $accent Hex color such as `#0a7d4f`, or anything else for none.
	 * @return string Declarations, or empty.
	 */
	public static function accent_style( string $accent ): string {
		$accent = (string) sanitize_hex_color( trim( $accent ) );

		if ( '' === $accent ) {
			return '';
		}

		return sprintf(
			'--yangra-booking-accent:%1$s;--yangra-booking-accent-text:%2$s',
			$accent,
			self::is_dark( $accent ) ? '#ffffff' : '#1e1e1e'
		);
	}

	/**
	 * Whether white text reads better than near-black on a color: its relative luminance (WCAG) is below the
	 * point where the two contrast ratios are equal.
	 *
	 * @param string $hex Hex color, `#abc` or `#aabbcc`.
	 * @return bool
	 */
	private static function is_dark( string $hex ): bool {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$luminance = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$channel    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$linear     = $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
			$luminance += $weight * $linear;
		}

		// #1e1e1e has a luminance of about 0.013, so white and it contrast equally on a color of about 0.207:
		// ( 1 + 0.05 ) / ( L + 0.05 ) = ( L + 0.05 ) / ( 0.013 + 0.05 ).
		return $luminance < 0.207;
	}
}
