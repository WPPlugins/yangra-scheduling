<?php
/**
 * The "Yangra Booking Calendar" block.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Frontend;

use WP_Block_Type;
use Yangra\Scheduling\Rest\BookingController;
use Yangra\Scheduling\Storage\DatabaseStorage;

defined( 'ABSPATH' ) || exit;

/**
 * A dynamic block registered from build/block/block.json. It renders on the server through BookingWidget, so
 * the block and the shortcode give the same widget. Attributes:
 *
 * - `calendar`: calendar ID, or 0 for the first one.
 * - `firstDay`: first day of the week, 0 = Sunday, or -1 for the site's setting.
 * - `accentColor`: hex color, or empty for the default.
 */
class Block {

	const NAME = 'yangra-scheduling/booking-calendar';

	/**
	 * The widget.
	 *
	 * @var BookingWidget
	 */
	private $widget;

	/**
	 * Calendar list for the editor.
	 *
	 * @var DatabaseStorage
	 */
	private $storage;

	/**
	 * Constructor.
	 *
	 * @param BookingWidget   $widget  The widget.
	 * @param DatabaseStorage $storage Calendar list for the editor.
	 */
	public function __construct( BookingWidget $widget, DatabaseStorage $storage ) {
		$this->widget  = $widget;
		$this->storage = $storage;
	}

	/**
	 * Registers the block. Runs on `init`, after the widget's assets: block.json names its style as the
	 * editor style.
	 *
	 * @return void
	 */
	public function register(): void {
		// Without a build, WordPress reads the path as a block name and raises a "must not contain uppercase" notice.
		if ( ! file_exists( YANGRA_SCHEDULING_PATH . 'build/block/block.json' ) ) {
			return;
		}

		$type = register_block_type(
			YANGRA_SCHEDULING_PATH . 'build/block',
			array( 'render_callback' => array( $this, 'render' ) )
		);

		if ( $type instanceof WP_Block_Type ) {
			add_action(
				'enqueue_block_editor_assets',
				function () use ( $type ) {
					$this->editor_config( $type );
				}
			);
		}
	}

	/**
	 * Renders the block. Empty when the calendar doesn't exist.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render( array $attributes ): string {
		$first_day = (int) ( $attributes['firstDay'] ?? -1 );
		$widget    = $this->widget->render(
			(int) ( $attributes['calendar'] ?? 0 ),
			BookingWidget::first_day( $first_day ),
			(string) ( $attributes['accentColor'] ?? '' )
		);

		if ( '' === $widget ) {
			return '';
		}

		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $widget );
	}

	/**
	 * Gives the editor script the calendars to choose from and what its preview needs. Calendar names are
	 * public: the widget shows them. Runs on `enqueue_block_editor_assets`.
	 *
	 * @param WP_Block_Type $type The registered block.
	 * @return void
	 */
	private function editor_config( WP_Block_Type $type ): void {
		$handle = $type->editor_script_handles[0] ?? '';
		if ( '' === $handle ) {
			return;
		}

		$calendars = array();
		foreach ( $this->storage->all_calendars() as $calendar ) {
			$calendars[] = array(
				'id'   => $calendar->id(),
				'name' => $calendar->name(),
			);
		}

		$config = array(
			'calendars'    => $calendars,
			'restUrl'      => esc_url_raw( rest_url( BookingController::ROUTE_NAMESPACE . '/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'siteFirstDay' => BookingWidget::site_first_day(),
		);

		wp_add_inline_script( $handle, 'window.yangraSchedulingBlock = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
