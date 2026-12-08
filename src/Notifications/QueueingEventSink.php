<?php
/**
 * Event sink that queues notifications.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\EventSink;

defined( 'ABSPATH' ) || exit;

/**
 * Passes every event on to another sink, then queues the emails it calls for. Queuing only writes jobs to the
 * database, so the request that made the booking never waits on mail.
 */
final class QueueingEventSink implements EventSink {

	/**
	 * Sink every event goes to first.
	 *
	 * @var EventSink
	 */
	private $inner;

	/**
	 * Email jobs.
	 *
	 * @var NotificationQueue
	 */
	private $queue;

	/**
	 * Constructor.
	 *
	 * @param EventSink         $inner Sink every event goes to first, such as the WordPress actions.
	 * @param NotificationQueue $queue Email jobs.
	 */
	public function __construct( EventSink $inner, NotificationQueue $queue ) {
		$this->inner = $inner;
		$this->queue = $queue;
	}

	/**
	 * Passes the event on, then queues its emails.
	 *
	 * @param string  $event   One of the EventSink constants.
	 * @param Booking $booking The booking it is about.
	 * @return void
	 */
	public function emit( string $event, Booking $booking ): void {
		$this->inner->emit( $event, $booking );

		if ( self::BOOKING_CREATED === $event ) {
			$this->queue->booking_created( $booking );
		} elseif ( self::BOOKING_CANCELLED === $event ) {
			$this->queue->booking_cancelled( $booking );
		} elseif ( self::CONFIRMATION_RESENT === $event ) {
			$this->queue->confirmation_resent( $booking );
		} elseif ( self::BOOKING_APPROVED === $event ) {
			$this->queue->booking_approved( $booking );
		} elseif ( self::BOOKING_REJECTED === $event ) {
			$this->queue->booking_rejected( $booking );
		} elseif ( self::BOOKING_RESCHEDULED === $event ) {
			$this->queue->booking_rescheduled( $booking );
		}
	}
}
