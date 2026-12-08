<?php
/**
 * Typed booking failure.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Why BookingService refused a request. Callers map reason() to a message for people; the exception
 * message is for logs only.
 */
final class BookingError extends RuntimeException {

	const CALENDAR_NOT_FOUND = 'calendar_not_found';
	const SLOT_INVALID       = 'slot_invalid';
	const SLOT_FULL          = 'slot_full';
	const TOO_SOON           = 'too_soon';
	const OUTSIDE_WINDOW     = 'outside_window';
	const VALIDATION_FAILED  = 'validation_failed';
	const LOGIN_REQUIRED     = 'login_required';
	const DUPLICATE          = 'duplicate';
	const BOOKING_NOT_FOUND  = 'booking_not_found';
	const CANCEL_NOT_ALLOWED = 'cancel_not_allowed';
	const CUTOFF_PASSED      = 'cutoff_passed';
	const NOT_ACTIVE         = 'not_active';
	const DAILY_CAP_REACHED  = 'daily_cap_reached';
	const NOT_PENDING        = 'not_pending';

	/**
	 * Reschedule: the calendar doesn't let visitors move their booking online.
	 */
	const RESCHEDULE_NOT_ALLOWED = 'reschedule_not_allowed';

	/**
	 * Reschedule: the booking already is in the slot asked for.
	 */
	const SAME_SLOT = 'same_slot';

	/**
	 * The booking isn't confirmed (it awaits approval, or was cancelled or declined), so it has no calendar file.
	 */
	const NOT_CONFIRMED = 'not_confirmed';

	/**
	 * Cancelling several at once: the booking has already started, so it is left alone.
	 */
	const STARTED = 'started';

	/**
	 * One of the reason constants.
	 *
	 * @var string
	 */
	private $reason;

	/**
	 * For VALIDATION_FAILED: what is wrong with each field, such as `[ 'email' => 'invalid' ]`.
	 *
	 * @var array<string, string>
	 */
	private $fields;

	/**
	 * Constructor.
	 *
	 * @param string                $reason One of the reason constants.
	 * @param array<string, string> $fields For VALIDATION_FAILED: problem by field name.
	 */
	public function __construct( string $reason, array $fields = array() ) {
		parent::__construct( 'Booking refused: ' . $reason );
		$this->reason = $reason;
		$this->fields = $fields;
	}

	/**
	 * One of the reason constants.
	 *
	 * @return string
	 */
	public function reason(): string {
		return $this->reason;
	}

	/**
	 * For VALIDATION_FAILED: problem by field name (`required`, `invalid` or `too_long`).
	 *
	 * @return array<string, string>
	 */
	public function fields(): array {
		return $this->fields;
	}
}
