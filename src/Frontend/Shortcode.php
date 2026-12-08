<?php
/**
 * The [yangra_booking] shortcode.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * `[yangra_booking calendar="3" first_day="sunday" accent="#0a7d4f"]` renders the booking widget, with the same
 * options as the block:
 *
 * - `calendar`: calendar ID. Without it, the first calendar.
 * - `first_day`: first day of the week, `0`–`6` with `0` = Sunday, or a weekday name. Without it, the site's
 *   setting.
 * - `accent`: accent color as a hex code. Without it, the default (or the theme's custom property).
 */
class Shortcode {

	const TAG = 'yangra_booking';

	/**
	 * The widget.
	 *
	 * @var BookingWidget
	 */
	private $widget;

	/**
	 * Constructor.
	 *
	 * @param BookingWidget $widget The widget.
	 */
	public function __construct( BookingWidget $widget ) {
		$this->widget = $widget;
	}

	/**
	 * Registers the shortcode. Runs on `init`.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Renders the widget. Empty when the calendar doesn't exist.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'calendar'  => '0',
				'first_day' => '',
				'accent'    => '',
			),
			(array) $atts,
			self::TAG
		);

		return $this->widget->render(
			absint( $atts['calendar'] ),
			BookingWidget::first_day( $atts['first_day'] ),
			(string) $atts['accent']
		);
	}
}
