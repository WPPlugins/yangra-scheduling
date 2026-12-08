<?php
/**
 * The page a manage link opens.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Frontend;

use Yangra\Scheduling\Rest\BookingController;

defined( 'ABSPATH' ) || exit;

/**
 * Where a visitor views, cancels and reschedules their booking without logging in: `/?yangra-scheduling=manage#<token>`.
 * No page needs setting up. The page is a bare document with the theme's head and footer, so it uses the
 * site's fonts, and the script builds a widget-styled view in it.
 *
 * The token is in the fragment, which browsers never send to a server: it stays out of access logs, analytics
 * and Referer headers. The script reads it and sends it in the body of a POST.
 */
class ManagePage {

	/**
	 * Query variable that opens the page, and the value it must have.
	 */
	const QUERY_VAR = 'yangra-scheduling';
	const VIEW      = 'manage';

	const HANDLE = 'yangra-scheduling-manage';

	/**
	 * The link a manage token opens.
	 *
	 * @param string $token Manage token.
	 * @return string
	 */
	public static function url( string $token ): string {
		return add_query_arg( self::QUERY_VAR, self::VIEW, home_url( '/' ) ) . '#' . rawurlencode( $token );
	}

	/**
	 * Registers the page. Runs on `init`.
	 *
	 * @return void
	 */
	public function register(): void {
		$asset = BookingWidget::asset( 'manage' );

		wp_register_script(
			self::HANDLE,
			YANGRA_SCHEDULING_URL . 'build/manage/index.js',
			$asset['dependencies'],
			$asset['version'],
			array( 'strategy' => 'defer' )
		);
		wp_set_script_translations( self::HANDLE, 'yangra-scheduling', YANGRA_SCHEDULING_PATH . 'languages' );
		wp_register_style( self::HANDLE, YANGRA_SCHEDULING_URL . 'build/manage/index.css', array( BookingWidget::HANDLE ), $asset['version'] );

		add_action( 'template_redirect', array( $this, 'maybe_render' ), 0 );
	}

	/**
	 * Whether this request is for the manage page.
	 *
	 * @return bool
	 */
	public static function is_requested(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the page; the token authorizes.
		return isset( $_GET[ self::QUERY_VAR ] ) && self::VIEW === sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
	}

	/**
	 * Renders the page and stops, when it was asked for.
	 *
	 * @return void
	 */
	public function maybe_render(): void {
		if ( ! self::is_requested() ) {
			return;
		}

		$this->render();
		exit;
	}

	/**
	 * Sends the page: never cached or indexed, and no Referer to other sites.
	 *
	 * @return void
	 */
	public function render(): void {
		status_header( 200 );
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );

		$title = __( 'Your booking', 'yangra-scheduling' );
		add_filter(
			'pre_get_document_title',
			static function () use ( $title ): string {
				return $title . ' – ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
			}
		);

		wp_enqueue_script( self::HANDLE );
		wp_enqueue_style( self::HANDLE );

		$config = array(
			'restUrl'  => esc_url_raw( rest_url( BookingController::ROUTE_NAMESPACE . '/' ) ),
			'homeUrl'  => esc_url_raw( home_url( '/' ) ),
			'siteName' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			// For the time picker a reschedule opens.
			'firstDay' => BookingWidget::site_first_day(),
		);

		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
<title><?php echo esc_html( wp_get_document_title() ); ?></title>
		<?php endif; ?>
		<?php wp_head(); ?>
</head>
<body <?php body_class( 'yangra-manage-page' ); ?>>
		<?php wp_body_open(); ?>
<main class="yangra-manage-page__main">
	<div class="yangra-booking yangra-manage" data-yangra-manage="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
		<p class="yangra-booking__status"><?php esc_html_e( 'Loading your booking…', 'yangra-scheduling' ); ?></p>
		<noscript><p><?php esc_html_e( 'Please turn on JavaScript to view your booking.', 'yangra-scheduling' ); ?></p></noscript>
	</div>
</main>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
	}
}
