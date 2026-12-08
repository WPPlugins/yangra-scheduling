<?php
/**
 * Clock port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * The only way the booking service learns the time.
 */
interface Clock {

	/**
	 * The current time, in UTC.
	 *
	 * @return DateTimeImmutable
	 */
	public function now(): DateTimeImmutable;
}
