<?php
/**
 * Report period labels.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Reports;

use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * A period as the Reports screen and the report emails name it: a day by its date, a month by its name and year,
 * anything else as first date – last date. Dates are in the site's date format.
 */
final class PeriodLabel {

	/**
	 * A period's label.
	 *
	 * @param Period $period      Period.
	 * @param string $date_format PHP date format, from Settings → General.
	 * @return string
	 */
	public static function of( Period $period, string $date_format ): string {
		$zone = $period->timezone();

		if ( Period::DAY === $period->kind() ) {
			return self::date( $period->first_date(), $date_format, $zone );
		}

		if ( Period::MONTH === $period->kind() ) {
			/* translators: PHP date format for a report month, such as "November 2026". */
			return self::date( $period->first_date(), _x( 'F Y', 'report month', 'yangra-scheduling' ), $zone );
		}

		return sprintf(
			/* translators: 1: first date, 2: last date. */
			__( '%1$s – %2$s', 'yangra-scheduling' ),
			self::date( $period->first_date(), $date_format, $zone ),
			self::date( $period->last_date(), $date_format, $zone )
		);
	}

	/**
	 * A local date in a format.
	 *
	 * @param string       $date     Date, "Y-m-d".
	 * @param string       $format   PHP date format.
	 * @param DateTimeZone $timezone Timezone the date is in.
	 * @return string
	 */
	public static function date( string $date, string $format, DateTimeZone $timezone ): string {
		// Noon, so no DST change can tip it onto another date.
		return (string) wp_date( $format, ( new DateTimeImmutable( $date . ' 12:00:00', $timezone ) )->getTimestamp(), $timezone );
	}
}
