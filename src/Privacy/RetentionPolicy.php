<?php
/**
 * How long bookings keep their visitors' details.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Privacy;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * The retention setting: off, or anonymize or delete bookings that ended more than N days ago. Off by default.
 * Counted from the end of the appointment, so a booking made long ago for a date still ahead is never touched.
 */
final class RetentionPolicy {

	const OFF       = 'off';
	const ANONYMIZE = 'anonymize';
	const DELETE    = 'delete';

	const MODES = array( self::OFF, self::ANONYMIZE, self::DELETE );

	/**
	 * Days, unless the owner chose otherwise.
	 */
	const DEFAULT_DAYS = 365;

	/**
	 * Fewest days the owner can choose.
	 */
	const MIN_DAYS = 1;

	/**
	 * Most days the owner can choose: about ten years.
	 */
	const MAX_DAYS = 3650;

	/**
	 * One of the mode constants.
	 *
	 * @var string
	 */
	private $mode;

	/**
	 * Days after the appointment ends.
	 *
	 * @var int
	 */
	private $days;

	/**
	 * Constructor.
	 *
	 * @param string $mode One of the mode constants; anything else is off.
	 * @param int    $days Days after the appointment ends; kept within MIN_DAYS and MAX_DAYS.
	 */
	public function __construct( string $mode, int $days ) {
		$this->mode = in_array( $mode, self::MODES, true ) ? $mode : self::OFF;
		$this->days = max( self::MIN_DAYS, min( self::MAX_DAYS, $days ) );
	}

	/**
	 * One of the mode constants.
	 *
	 * @return string
	 */
	public function mode(): string {
		return $this->mode;
	}

	/**
	 * Days after the appointment ends.
	 *
	 * @return int
	 */
	public function days(): int {
		return $this->days;
	}

	/**
	 * Whether old bookings are anonymized or deleted at all.
	 *
	 * @return bool
	 */
	public function is_on(): bool {
		return self::OFF !== $this->mode;
	}

	/**
	 * Bookings that ended before this are due.
	 *
	 * @param DateTimeImmutable $now Now.
	 * @return DateTimeImmutable
	 */
	public function cutoff( DateTimeImmutable $now ): DateTimeImmutable {
		return $now->modify( '-' . $this->days . ' days' );
	}
}
