<?php
/**
 * Privacy port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Privacy;

use DateTimeImmutable;
use Yangra\Scheduling\Booking\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Finds and erases visitors' personal data in bookings, for WordPress's privacy tools and the retention setting.
 *
 * Anonymizing a booking erases what identifies its visitor: name and email become placeholders, and phone, notes,
 * answers to custom fields, the owner's note, the linked account and the manage link are cleared. The booking itself stays, with its time,
 * calendar and status, so the owner's records and seat counts still add up. Emails match without regard to case.
 */
interface PrivacyStore {

	/**
	 * One page of the bookings made with an email, oldest first.
	 *
	 * @param string $email  Email.
	 * @param int    $limit  Most to return.
	 * @param int    $offset How many to skip.
	 * @return list<Booking>
	 */
	public function bookings_by_email( string $email, int $limit, int $offset ): array;

	/**
	 * Anonymizes up to `$limit` bookings made with an email. They no longer match it afterwards, so calling again
	 * reaches the next ones.
	 *
	 * @param string            $email Email.
	 * @param int               $limit Most to anonymize.
	 * @param DateTimeImmutable $now   When.
	 * @return int How many were anonymized.
	 */
	public function anonymize_bookings_by_email( string $email, int $limit, DateTimeImmutable $now ): int;

	/**
	 * Anonymizes every booking that ended before a time and isn't anonymized yet.
	 *
	 * @param DateTimeImmutable $cutoff Bookings ending before this.
	 * @param DateTimeImmutable $now    When.
	 * @return int How many were anonymized.
	 */
	public function anonymize_bookings_ended_before( DateTimeImmutable $cutoff, DateTimeImmutable $now ): int;

	/**
	 * Deletes every booking that ended before a time.
	 *
	 * @param DateTimeImmutable $cutoff Bookings ending before this.
	 * @return int How many were deleted.
	 */
	public function delete_bookings_ended_before( DateTimeImmutable $cutoff ): int;
}
