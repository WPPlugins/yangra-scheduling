<?php
/**
 * The daily retention job.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Privacy;

use Yangra\Scheduling\Booking\Clock;
use Yangra\Scheduling\Notifications\NotificationQueue;

defined( 'ABSPATH' ) || exit;

/**
 * Anonymizes or deletes old bookings once a day, as the retention setting says. The job is a recurring Action
 * Scheduler action that exists only while the setting is on: sync() adds or removes it on admin page loads, which
 * include the one right after the setting is saved. A run that finds the setting off does nothing.
 */
class Retention {

	/**
	 * Action Scheduler hook the job runs on.
	 */
	const HOOK = 'yangra_scheduling_retention';

	/**
	 * Storage.
	 *
	 * @var PrivacyStore
	 */
	private $store;

	/**
	 * Clock.
	 *
	 * @var Clock
	 */
	private $clock;

	/**
	 * The retention setting, read when the job runs.
	 *
	 * @var callable(): RetentionPolicy
	 */
	private $policy;

	/**
	 * Constructor.
	 *
	 * @param PrivacyStore $store  Storage.
	 * @param Clock        $clock  Clock.
	 * @param callable     $policy Returns the retention setting.
	 * @phpstan-param callable(): RetentionPolicy $policy
	 */
	public function __construct( PrivacyStore $store, Clock $clock, callable $policy ) {
		$this->store  = $store;
		$this->clock  = $clock;
		$this->policy = $policy;
	}

	/**
	 * Anonymizes or deletes the bookings that ended more than the chosen number of days ago.
	 *
	 * @return int How many bookings were changed.
	 */
	public function run(): int {
		$policy = ( $this->policy )();
		$now    = $this->clock->now();

		switch ( $policy->mode() ) {
			case RetentionPolicy::ANONYMIZE:
				return $this->store->anonymize_bookings_ended_before( $policy->cutoff( $now ), $now );
			case RetentionPolicy::DELETE:
				return $this->store->delete_bookings_ended_before( $policy->cutoff( $now ) );
			default:
				return 0;
		}
	}

	/**
	 * Schedules the daily job while the setting is on, and removes it while it is off. Only reads when nothing
	 * needs changing.
	 *
	 * @param RetentionPolicy $policy The retention setting.
	 * @return void
	 */
	public static function sync( RetentionPolicy $policy ): void {
		$scheduled = as_has_scheduled_action( self::HOOK, array(), NotificationQueue::GROUP );

		if ( $policy->is_on() && ! $scheduled ) {
			as_schedule_recurring_action( time(), DAY_IN_SECONDS, self::HOOK, array(), NotificationQueue::GROUP );
		} elseif ( ! $policy->is_on() && $scheduled ) {
			self::unschedule();
		}
	}

	/**
	 * Removes the daily job.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		as_unschedule_all_actions( self::HOOK, array(), NotificationQueue::GROUP );
	}
}
