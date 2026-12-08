<?php
/**
 * Storage port.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Where calendars and bookings live.
 */
interface Storage {

	/**
	 * Finds a calendar.
	 *
	 * @param int $id Calendar ID.
	 * @return Calendar|null Null when there is no such calendar.
	 */
	public function find_calendar( int $id ): ?Calendar;

	/**
	 * A calendar's date overrides on the dates from `$first` to `$last`, inclusive.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $first       First local date, "Y-m-d".
	 * @param string $last        Last local date, "Y-m-d".
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by date; an empty list closes the date.
	 */
	public function overrides_between( int $calendar_id, string $first, string $last ): array;

	/**
	 * Finds a booking.
	 *
	 * @param int $id Booking ID.
	 * @return Booking|null Null when there is no such booking.
	 */
	public function find_booking( int $id ): ?Booking;

	/**
	 * Counts seats held by active bookings for each slot starting in a range.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $from        Range start, inclusive.
	 * @param DateTimeImmutable $to          Range end, exclusive.
	 * @return array<int, int> Seats taken, keyed by slot start as a Unix timestamp. Slots with none are left out.
	 */
	public function booked_seats( int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array;

	/**
	 * Stores a booking only if its slot still has a seat and the visitor's email holds no active booking in it,
	 * atomically: no two claims for the last seat, or by the same email for one slot, both succeed, however close
	 * together they arrive. Capacity is read from the calendar at claim time. Emails match without regard to case.
	 * When the booking carries a manage token, only its hash is stored.
	 *
	 * With a daily cap, the booking is stored only if its day holds fewer active bookings than the cap, checked in
	 * the same atomic step, so racing claims can't take the day past it either.
	 *
	 * @param Booking       $booking   Unsaved booking (ID 0).
	 * @param DailyCap|null $daily_cap The cap on the booking's day, or null for none.
	 * @return Booking|null The stored booking with its ID, or null when the slot is full.
	 * @throws BookingError DUPLICATE when that email already holds an active booking in the slot, or
	 *                      DAILY_CAP_REACHED when the day is at its cap.
	 */
	public function claim_seat( Booking $booking, ?DailyCap $daily_cap = null ): ?Booking;

	/**
	 * Moves an active booking to another slot on its calendar, in one atomic step with every claim on that
	 * calendar: it is moved only if the new slot still has a seat and the visitor's email holds no other active
	 * booking in it, and with a daily cap, only if the new slot's day holds fewer active bookings than the cap. The
	 * booking itself counts toward none of these, so it can move within a full day. Its old seat is free the moment
	 * it moves; when the move is refused, nothing changes. Its manage token is replaced, keeping only the new one's
	 * hash, and `$now` recorded as its rescheduled time, in the same step. Its status stays as it is.
	 *
	 * @param int               $id        Booking ID.
	 * @param DateTimeImmutable $start     New slot start.
	 * @param DateTimeImmutable $end       New slot end.
	 * @param string            $token     New raw manage token.
	 * @param DailyCap|null     $daily_cap The cap on the new slot's day, or null for none.
	 * @param DateTimeImmutable $now       When, for its rescheduled and updated times.
	 * @return Booking|null The booking as stored before the move, or null when the new slot is full.
	 * @throws BookingError BOOKING_NOT_FOUND, NOT_ACTIVE once it is cancelled or rejected, SAME_SLOT when it
	 *                      already starts at `$start`, DUPLICATE or DAILY_CAP_REACHED.
	 */
	public function move_booking( int $id, DateTimeImmutable $start, DateTimeImmutable $end, string $token, ?DailyCap $daily_cap, DateTimeImmutable $now ): ?Booking;

	/**
	 * Finds the booking a manage token opens.
	 *
	 * @param string $token_hash ManageToken::hash() of the token.
	 * @return Booking|null Null when no booking has that hash.
	 */
	public function find_booking_by_token_hash( string $token_hash ): ?Booking;

	/**
	 * Marks an active booking cancelled, which frees its seat, recording when and by whom, and keeping the owner's
	 * reason. Atomic: of two cancels racing, one succeeds.
	 *
	 * @param int               $id     Booking ID.
	 * @param DateTimeImmutable $now    When, for its cancelled and updated times.
	 * @param string            $by     Booking::CANCELLED_BY_VISITOR or CANCELLED_BY_OWNER.
	 * @param string            $reason The owner's reason, or empty for none.
	 * @return bool False when there is no such booking, or it was no longer active.
	 */
	public function cancel_booking( int $id, DateTimeImmutable $now, string $by, string $reason = '' ): bool;

	/**
	 * Moves a booking from one status to another, only if it is still in the first. Atomic: of two changes racing
	 * from the same status, one succeeds. Leaving pending is the owner's decision, so `$now` is recorded as its
	 * decided time in the same step.
	 *
	 * @param int               $id   Booking ID.
	 * @param string            $from Status it must be in.
	 * @param string            $to   Status to give it.
	 * @param DateTimeImmutable $now  When, for its updated time, and its decided time when it leaves pending.
	 * @return bool False when there is no such booking, or it was no longer in `$from`.
	 */
	public function change_status( int $id, string $from, string $to, DateTimeImmutable $now ): bool;

	/**
	 * Replaces a booking's manage token, so only the new one opens it. Only its hash is stored.
	 *
	 * @param int               $id    Booking ID.
	 * @param string            $token New raw token.
	 * @param DateTimeImmutable $now   When, for its updated time.
	 * @return bool False when there is no such booking.
	 */
	public function replace_manage_token( int $id, string $token, DateTimeImmutable $now ): bool;

	/**
	 * Sets the owner's note on a booking.
	 *
	 * @param int               $id   Booking ID.
	 * @param string            $note Note, or empty for none.
	 * @param DateTimeImmutable $now  When, for its updated time.
	 * @return bool False when there is no such booking.
	 */
	public function save_internal_note( int $id, string $note, DateTimeImmutable $now ): bool;
}
