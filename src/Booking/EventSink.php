<?php
/**
 * Event sink port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Receives domain events after the change they describe is stored.
 */
interface EventSink {

	const BOOKING_CREATED   = 'booking.created';
	const BOOKING_CANCELLED = 'booking.cancelled';

	/**
	 * The owner asked for the visitor's confirmation again. The booking carries its new manage token.
	 */
	const CONFIRMATION_RESENT = 'booking.confirmation_resent';

	/**
	 * Approval: the owner approved a pending booking, now confirmed. The booking carries its new manage token.
	 */
	const BOOKING_APPROVED = 'booking.approved';

	/**
	 * Approval: the owner rejected a pending booking, freeing its seat.
	 */
	const BOOKING_REJECTED = 'booking.rejected';

	/**
	 * Reschedule: the booking moved to another slot on its calendar, keeping its status. It carries its new
	 * manage token, and rescheduled_from() tells where it started before.
	 */
	const BOOKING_RESCHEDULED = 'booking.rescheduled';

	/**
	 * Handles one event.
	 *
	 * @param string  $event   One of the event constants.
	 * @param Booking $booking The booking it is about, as stored.
	 * @return void
	 */
	public function emit( string $event, Booking $booking ): void;
}
