<?php
/**
 * Event sink that fires WordPress actions.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Turns each domain event into an action: `booking.created` fires `yangra_scheduling_booking_created`.
 */
final class HookEventSink implements EventSink {

	/**
	 * Fires the event's action.
	 *
	 * @param string  $event   One of the event constants.
	 * @param Booking $booking The booking it is about, as stored.
	 * @return void
	 */
	public function emit( string $event, Booking $booking ): void {
		/**
		 * Fires after a booking event, such as `yangra_scheduling_booking_created`.
		 *
		 * @param Booking $booking The booking, as stored.
		 */
		do_action( 'yangra_scheduling_' . str_replace( '.', '_', $event ), $booking );
	}
}
