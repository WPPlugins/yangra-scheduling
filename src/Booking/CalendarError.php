<?php
/**
 * Why the calendar service refused a request.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * A typed refusal from the calendar service. Adapters turn the reason, and for VALIDATION_FAILED each field's
 * problem, into messages for the owner.
 */
final class CalendarError extends RuntimeException {

	const NOT_FOUND         = 'calendar_not_found';
	const VALIDATION_FAILED = 'validation_failed';

	/**
	 * Reason, one of the constants.
	 *
	 * @var string
	 */
	private $reason;

	/**
	 * For VALIDATION_FAILED, the problem with each field: `required`, `invalid`, `too_long`, `out_of_range`,
	 * for `weekly_hours.<weekday>` and an override's `ranges`, `inverted` or `overlap`, and for
	 * `notice_minutes`, `beyond_window` when the notice is as long as the booking window or longer.
	 *
	 * @var array<string, string>
	 */
	private $fields;

	/**
	 * Constructor.
	 *
	 * @param string                $reason Reason, one of the constants.
	 * @param array<string, string> $fields Problems by field, for VALIDATION_FAILED.
	 */
	public function __construct( string $reason, array $fields = array() ) {
		parent::__construct( 'Calendar change refused: ' . $reason );
		$this->reason = $reason;
		$this->fields = $fields;
	}

	/**
	 * Reason, one of the constants.
	 *
	 * @return string
	 */
	public function reason(): string {
		return $this->reason;
	}

	/**
	 * Problems by field.
	 *
	 * @return array<string, string>
	 */
	public function fields(): array {
		return $this->fields;
	}
}
