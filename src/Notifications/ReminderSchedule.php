<?php
/**
 * When a booking's reminders go out.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

use DateTimeImmutable;
use Yangra\Scheduling\Booking\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * Which reminders a booking gets and when. The global setting is on or off with one reminder some hours before the
 * appointment. A calendar can have its own list of reminders instead (see for_calendar()).
 */
final class ReminderSchedule {

	/**
	 * Hours before the appointment, unless the owner chose otherwise.
	 */
	const DEFAULT_HOURS = 24;

	/**
	 * Fewest hours the owner can choose.
	 */
	const MIN_HOURS = 1;

	/**
	 * Most hours the owner can choose: 30 days.
	 */
	const MAX_HOURS = 720;

	/**
	 * Whether reminders go out.
	 *
	 * @var bool
	 */
	private $enabled;

	/**
	 * Hours before the appointment of the global reminder.
	 *
	 * @var int
	 */
	private $hours;

	/**
	 * Minutes before the appointment of each reminder, longest first.
	 *
	 * @var list<int>
	 */
	private $minutes;

	/**
	 * The global setting: one reminder.
	 *
	 * @param bool $enabled Whether reminders go out.
	 * @param int  $hours   Hours before the appointment; kept within MIN_HOURS and MAX_HOURS.
	 */
	public function __construct( bool $enabled, int $hours ) {
		$this->enabled = $enabled;
		$this->hours   = max( self::MIN_HOURS, min( self::MAX_HOURS, $hours ) );
		$this->minutes = array( $this->hours * 60 );
	}

	/**
	 * Reminders at these offsets, on.
	 *
	 * @param array<int, int> $minutes Minutes before the appointment of each reminder. Repeats are dropped; values
	 *                                 below 1 are ignored.
	 * @return ReminderSchedule
	 */
	public static function at_minutes( array $minutes ): ReminderSchedule {
		$minutes = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $minutes ),
					static function ( int $value ): bool {
						return $value > 0;
					}
				)
			)
		);
		rsort( $minutes );

		$schedule          = new self( array() !== $minutes, self::DEFAULT_HOURS );
		$schedule->minutes = $minutes;

		return $schedule;
	}

	/**
	 * The reminders a calendar's bookings get: the calendar's own list when it has one, whatever the global switch
	 * says; otherwise the global setting.
	 *
	 * @param Calendar         $calendar Calendar.
	 * @param ReminderSchedule $site     The global setting.
	 * @return ReminderSchedule
	 */
	public static function for_calendar( Calendar $calendar, ReminderSchedule $site ): ReminderSchedule {
		if ( array() !== $calendar->reminder_minutes() ) {
			return self::at_minutes( $calendar->reminder_minutes() );
		}

		return $site;
	}

	/**
	 * Whether reminders go out.
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->enabled;
	}

	/**
	 * Hours before the appointment of the global reminder.
	 *
	 * @return int
	 */
	public function hours(): int {
		return $this->hours;
	}

	/**
	 * Minutes before the appointment of each reminder, longest first.
	 *
	 * @return list<int>
	 */
	public function minutes(): array {
		return $this->minutes;
	}

	/**
	 * When a booking's reminders go out: each offset before it starts, soonest first. A reminder whose offset the
	 * booking was made inside of is left out, and so is one at exactly its edge, where it would arrive with the
	 * confirmation.
	 *
	 * @param DateTimeImmutable $start When the booking starts.
	 * @param int               $now   Unix time the booking is made.
	 * @return list<int> Unix times to send them; empty for none.
	 */
	public function send_times( DateTimeImmutable $start, int $now ): array {
		if ( ! $this->enabled ) {
			return array();
		}

		$times = array();
		foreach ( $this->minutes as $minutes ) {
			$at = $start->getTimestamp() - $minutes * 60;
			if ( $at > $now ) {
				$times[] = $at;
			}
		}

		return $times;
	}
}
