<?php
/**
 * The booking service.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- BookingError carries a reason; adapters escape the messages they show.

/**
 * Every booking rule lives here, and every caller (REST, admin, add-ons) goes through it. It depends only on its
 * three ports, so it runs the same in a request and in a unit test.
 */
final class BookingService {

	/**
	 * Longest range availability() answers for, in days.
	 */
	const MAX_RANGE_DAYS = 62;

	/**
	 * How many days first_available() looks at per availability() call.
	 */
	const SEARCH_STEP_DAYS = 31;

	/**
	 * Longest accepted name and email, matching the database columns.
	 */
	const MAX_FIELD_LENGTH = 191;

	/**
	 * Longest accepted phone number, matching the database column.
	 */
	const MAX_PHONE_LENGTH = 50;

	/**
	 * Longest accepted notes, in characters.
	 */
	const MAX_NOTES_LENGTH = 2000;

	/**
	 * Longest accepted internal note, in characters.
	 */
	const MAX_INTERNAL_NOTE_LENGTH = 5000;

	/**
	 * Longest reason the owner can give for cancelling, in characters.
	 */
	const MAX_CANCEL_REASON_LENGTH = 1000;

	/**
	 * What a phone number may be made of: digits, spaces and `+ ( ) - . /`, with at least five digits.
	 */
	const PHONE_PATTERN = '~^(?=(?:\D*\d){5})[\d\s+().\-/]+$~';

	/**
	 * Longest answer to a one-line custom field (text, number, email), in characters.
	 */
	const MAX_ANSWER_LENGTH = 255;

	/**
	 * Longest answer to a textarea custom field, in characters.
	 */
	const MAX_LONG_ANSWER_LENGTH = 5000;

	/**
	 * What a number answer may be: an optional minus, digits, and an optional decimal part.
	 */
	const NUMBER_PATTERN = '/^-?\d+(?:[.,]\d+)?$/';

	/**
	 * Clock.
	 *
	 * @var Clock
	 */
	private $clock;

	/**
	 * Storage.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Event sink.
	 *
	 * @var EventSink
	 */
	private $events;

	/**
	 * Slot generator.
	 *
	 * @var SlotGenerator
	 */
	private $slots;

	/**
	 * Constructor.
	 *
	 * @param Clock     $clock   Clock.
	 * @param Storage   $storage Storage.
	 * @param EventSink $events  Event sink.
	 */
	public function __construct( Clock $clock, Storage $storage, EventSink $events ) {
		$this->clock   = $clock;
		$this->storage = $storage;
		$this->events  = $events;
		$this->slots   = new SlotGenerator();
	}

	/**
	 * Finds a calendar.
	 *
	 * @param int $calendar_id Calendar ID.
	 * @return Calendar
	 * @throws BookingError CALENDAR_NOT_FOUND.
	 */
	public function calendar( int $calendar_id ): Calendar {
		$calendar = $this->storage->find_calendar( $calendar_id );

		if ( null === $calendar ) {
			throw new BookingError( BookingError::CALENDAR_NOT_FOUND );
		}

		return $calendar;
	}

	/**
	 * The custom fields a calendar's form asks for.
	 *
	 * @param Calendar $calendar Calendar.
	 * @return list<CustomField> In order.
	 */
	public function custom_fields( Calendar $calendar ): array {
		return $calendar->form()->fields();
	}

	/**
	 * When a calendar's slots can be booked from now: from the minimum notice ahead until the end of the
	 * booking window. A day in the window is 24 hours.
	 *
	 * @param Calendar $calendar Calendar.
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable} Earliest start, inclusive, and the window's
	 *                                                          end, exclusive. Both UTC.
	 */
	public function bookable_period( Calendar $calendar ): array {
		$now = $this->clock->now();

		return array(
			$now->add( new DateInterval( 'PT' . $calendar->notice_minutes() . 'M' ) ),
			$now->add( new DateInterval( 'P' . $calendar->window_days() . 'D' ) ),
		);
	}

	/**
	 * Lists the slots that can be booked in a range: those that start in the future, inside the bookable
	 * period, and have a seat left, on a day under the calendar's daily cap. A day at its cap has no slots, so it
	 * shows as full. Ranges longer than MAX_RANGE_DAYS are cut short.
	 *
	 * @param int               $calendar_id            Calendar ID.
	 * @param DateTimeImmutable $from                   Range start, inclusive.
	 * @param DateTimeImmutable $to                     Range end, exclusive.
	 * @param bool              $skip_notice_and_window For the owner booking on someone's behalf: ignore the
	 *                                                  bookable period and the daily cap, listing every future
	 *                                                  slot with a seat left.
	 * @return list<Slot> In order, with seats left.
	 * @throws BookingError CALENDAR_NOT_FOUND.
	 */
	public function availability( int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to, bool $skip_notice_and_window = false ): array {
		$calendar = $this->calendar( $calendar_id );
		$now      = $this->clock->now();
		$to       = min( $to, $from->add( new DateInterval( 'P' . self::MAX_RANGE_DAYS . 'D' ) ) );

		if ( ! $skip_notice_and_window ) {
			list( $earliest, $window_end ) = $this->bookable_period( $calendar );

			$from = max( $from, $earliest );
			$to   = min( $to, $window_end );
		}

		if ( $from >= $to ) {
			return array();
		}

		$taken = $this->storage->booked_seats( $calendar_id, $from, $to );
		$full  = $this->caps_apply( $calendar, $skip_notice_and_window ) ? $this->full_days( $calendar, $from, $to ) : array();
		$open  = array();

		foreach ( $this->slots->generate( $calendar, $from, $to, $this->overrides( $calendar, $from, $to ) ) as $slot ) {
			$left = $slot->seats_left() - ( $taken[ $slot->start()->getTimestamp() ] ?? 0 );
			$day  = $slot->start()->setTimezone( $calendar->timezone() )->format( 'Y-m-d' );

			if ( $left > 0 && $slot->start() > $now && ! isset( $full[ $day ] ) ) {
				$open[] = $slot->with_seats_left( $left );
			}
		}

		return $open;
	}

	/**
	 * The first slot a visitor can book that starts at or after `$from`, within the bookable period. Searches the
	 * period a month at a time through availability(), so it applies every rule the time list does (notice,
	 * window, overrides, seats, the daily cap) and never names a time the list then leaves out.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $from        Earliest start to consider.
	 * @return Slot|null Null when nothing is free before the booking window ends.
	 * @throws BookingError CALENDAR_NOT_FOUND.
	 */
	public function first_available( int $calendar_id, DateTimeImmutable $from ): ?Slot {
		list( $earliest, $window_end ) = $this->bookable_period( $this->calendar( $calendar_id ) );

		$start = max( $from, $earliest );
		while ( $start < $window_end ) {
			$end   = min( $start->add( new DateInterval( 'P' . self::SEARCH_STEP_DAYS . 'D' ) ), $window_end );
			$slots = $this->availability( $calendar_id, $start, $end );

			if ( array() !== $slots ) {
				return $slots[0];
			}
			$start = $end;
		}

		return null;
	}

	/**
	 * Seats a visitor could still book in the slot starting at `$start`, by the same rules as availability():
	 * the slot exists, has not started, lies in the bookable period and has a seat left. Read without a lock,
	 * so book() stays the final word.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $start       Slot start.
	 * @return int Seats left; 0 when the slot can't be booked.
	 * @throws BookingError CALENDAR_NOT_FOUND.
	 */
	public function seats_left( int $calendar_id, DateTimeImmutable $start ): int {
		$slots = $this->availability( $calendar_id, $start, $start->modify( '+1 second' ) );

		return isset( $slots[0] ) && $slots[0]->start()->getTimestamp() === $start->getTimestamp()
			? $slots[0]->seats_left()
			: 0;
	}

	/**
	 * Books a seat in the slot starting at `$start` for a visitor.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $start       Slot start.
	 * @param Visitor           $visitor     Details the visitor submitted.
	 * @param Account|null      $account     The account the visitor is logged in with, or null for a guest. Its ID is
	 *                                       stored on the booking. On a calendar that requires login, its name and
	 *                                       email replace the ones submitted.
	 * @param array<mixed>      $answers     Answers to the form's custom fields, by field key: strings, numbers
	 *                                       or, for a checkbox, a boolean. Keys the form doesn't have are ignored.
	 * @return Booking The stored booking, carrying its new manage token: the only time the raw token is known.
	 *                 Confirmed, or pending when the calendar requires approval. When the calendar's form
	 *                 asks for consent, it records the time it was given.
	 * @throws BookingError CALENDAR_NOT_FOUND, LOGIN_REQUIRED, VALIDATION_FAILED, SLOT_INVALID, TOO_SOON,
	 *                      OUTSIDE_WINDOW, SLOT_FULL, DUPLICATE when the visitor's email already holds an active
	 *                      booking in the slot, or DAILY_CAP_REACHED when the slot's day is at its cap.
	 */
	public function book( int $calendar_id, DateTimeImmutable $start, Visitor $visitor, ?Account $account = null, array $answers = array() ): Booking {
		$calendar = $this->calendar( $calendar_id );

		if ( $calendar->requires_login() ) {
			if ( null === $account ) {
				throw new BookingError( BookingError::LOGIN_REQUIRED );
			}
			$visitor = new Visitor(
				$account->name(),
				$account->email(),
				$visitor->timezone(),
				$visitor->phone(),
				$visitor->notes(),
				$visitor->consented()
			);
		}

		$visitor = $this->validated( $visitor, $calendar->form(), true, $this->custom_fields( $calendar ), $answers );

		$status = $calendar->requires_approval() ? Booking::STATUS_PENDING : Booking::STATUS_CONFIRMED;

		return $this->place( $calendar, $start, $visitor, $calendar->form()->consent(), null === $account ? null : $account->id(), false, $status );
	}

	/**
	 * Books a seat in the slot starting at `$start` for the owner, on someone's behalf. The calendar's login
	 * requirement doesn't apply and no account is stored. Nobody ticks the consent checkbox, so no consent time
	 * is recorded. The form's phone and notes rules still apply; its custom fields aren't asked. The booking is confirmed straight away, even on
	 * a calendar that requires approval: the owner is the one who approves.
	 *
	 * @param int               $calendar_id            Calendar ID.
	 * @param DateTimeImmutable $start                  Slot start.
	 * @param Visitor           $visitor                The person's details.
	 * @param bool              $skip_notice_and_window Whether to allow a slot inside the minimum notice, past the
	 *                                                  booking window, or on a day at its cap. The slot must still
	 *                                                  exist, not have started, and have a seat left.
	 * @return Booking The stored, confirmed booking, carrying its new manage token.
	 * @throws BookingError CALENDAR_NOT_FOUND, VALIDATION_FAILED, SLOT_INVALID, TOO_SOON, OUTSIDE_WINDOW,
	 *                      DAILY_CAP_REACHED, SLOT_FULL or DUPLICATE (the override skips neither of the last two).
	 */
	public function book_as_admin( int $calendar_id, DateTimeImmutable $start, Visitor $visitor, bool $skip_notice_and_window = false ): Booking {
		$calendar = $this->calendar( $calendar_id );
		$visitor  = $this->validated( $visitor, $calendar->form(), false );

		return $this->place( $calendar, $start, $visitor, false, null, $skip_notice_and_window );
	}

	/**
	 * Claims a seat for validated details and emits booking.created.
	 *
	 * @param Calendar          $calendar               Calendar.
	 * @param DateTimeImmutable $start                  Slot start.
	 * @param Visitor           $visitor                Validated details.
	 * @param bool              $consented              Whether to record now as the consent time.
	 * @param int|null          $user_id                Account ID to store, or null.
	 * @param bool              $skip_notice_and_window Whether the minimum notice, booking window and daily cap
	 *                                                  are skipped.
	 * @param string            $status                 STATUS_CONFIRMED, or STATUS_PENDING for a request.
	 * @return Booking The stored booking, carrying its new manage token.
	 * @throws BookingError SLOT_INVALID, TOO_SOON, OUTSIDE_WINDOW, SLOT_FULL, DUPLICATE or DAILY_CAP_REACHED.
	 */
	private function place( Calendar $calendar, DateTimeImmutable $start, Visitor $visitor, bool $consented, ?int $user_id, bool $skip_notice_and_window, string $status = Booking::STATUS_CONFIRMED ): Booking {
		$now  = $this->clock->now();
		$slot = $this->bookable_slot( $calendar, $start, $skip_notice_and_window );

		$booking = new Booking(
			0,
			$calendar->id(),
			$slot->start(),
			$slot->end(),
			$status,
			$visitor,
			$now,
			$consented ? $now : null,
			$user_id
		);
		$booking = $this->storage->claim_seat(
			$booking->with_manage_token( ManageToken::generate() ),
			$this->caps_apply( $calendar, $skip_notice_and_window ) ? DailyCap::on( $calendar, $slot->start() ) : null
		);

		if ( null === $booking ) {
			throw new BookingError( BookingError::SLOT_FULL );
		}

		$this->events->emit( EventSink::BOOKING_CREATED, $booking );

		return $booking;
	}

	/**
	 * Finds a booking.
	 *
	 * @param int $booking_id Booking ID.
	 * @return Booking
	 * @throws BookingError BOOKING_NOT_FOUND.
	 */
	public function find( int $booking_id ): Booking {
		$booking = $this->storage->find_booking( $booking_id );

		if ( null === $booking ) {
			throw new BookingError( BookingError::BOOKING_NOT_FOUND );
		}

		return $booking;
	}

	/**
	 * Sets the owner's note on a booking, trimmed.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $note       Note, or empty to clear it.
	 * @return Booking The booking with its note.
	 * @throws BookingError BOOKING_NOT_FOUND, or VALIDATION_FAILED (`internal_note` => `too_long`).
	 */
	public function set_internal_note( int $booking_id, string $note ): Booking {
		$note = trim( $note );

		if ( mb_strlen( $note ) > self::MAX_INTERNAL_NOTE_LENGTH ) {
			throw new BookingError( BookingError::VALIDATION_FAILED, array( 'internal_note' => 'too_long' ) );
		}

		if ( ! $this->storage->save_internal_note( $booking_id, $note, $this->clock->now() ) ) {
			throw new BookingError( BookingError::BOOKING_NOT_FOUND );
		}

		return $this->find( $booking_id );
	}

	/**
	 * Sends the visitor their confirmation again, for the owner. Storage keeps only the manage token's hash, so
	 * the booking gets a new token for the email's link, and the old link stops working. Emits
	 * booking.confirmation_resent with the new token.
	 *
	 * @param int $booking_id Booking ID.
	 * @return Booking The booking, carrying its new manage token.
	 * @throws BookingError BOOKING_NOT_FOUND, or NOT_ACTIVE once it is cancelled or rejected.
	 */
	public function resend_confirmation( int $booking_id ): Booking {
		$booking = $this->find( $booking_id );

		if ( ! $booking->is_active() ) {
			throw new BookingError( BookingError::NOT_ACTIVE );
		}

		$token = ManageToken::generate();
		if ( ! $this->storage->replace_manage_token( $booking_id, $token, $this->clock->now() ) ) {
			throw new BookingError( BookingError::BOOKING_NOT_FOUND );
		}

		$booking = $booking->with_manage_token( $token );
		$this->events->emit( EventSink::CONFIRMATION_RESENT, $booking );

		return $booking;
	}

	/**
	 * Approves a pending booking for the owner: it becomes confirmed, keeping its seat. Gets a new manage
	 * token, so the visitor's approval email can carry a link and their reminder can be scheduled with it; the link
	 * from their request email stops working. Emits booking.approved with the new token.
	 *
	 * @param int $booking_id Booking ID.
	 * @return Booking The booking, confirmed, carrying its new manage token.
	 * @throws BookingError BOOKING_NOT_FOUND, or NOT_PENDING when it isn't awaiting approval, including when another
	 *                      request approved, rejected or cancelled it first.
	 */
	public function approve( int $booking_id ): Booking {
		$booking = $this->decide( $booking_id, Booking::STATUS_CONFIRMED );
		$token   = ManageToken::generate();

		$this->storage->replace_manage_token( $booking_id, $token, $this->clock->now() );

		$booking = $booking->with_manage_token( $token );
		$this->events->emit( EventSink::BOOKING_APPROVED, $booking );

		return $booking;
	}

	/**
	 * Rejects a pending booking for the owner, freeing its seat. Emits booking.rejected.
	 *
	 * @param int $booking_id Booking ID.
	 * @return Booking The booking, rejected.
	 * @throws BookingError BOOKING_NOT_FOUND, or NOT_PENDING when it isn't awaiting approval, including when another
	 *                      request approved, rejected or cancelled it first.
	 */
	public function reject( int $booking_id ): Booking {
		$booking = $this->decide( $booking_id, Booking::STATUS_REJECTED );

		$this->events->emit( EventSink::BOOKING_REJECTED, $booking );

		return $booking;
	}

	/**
	 * Moves a pending booking to the owner's decision.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $status     STATUS_CONFIRMED or STATUS_REJECTED.
	 * @return Booking The booking with its new status.
	 * @throws BookingError BOOKING_NOT_FOUND or NOT_PENDING.
	 */
	private function decide( int $booking_id, string $status ): Booking {
		$booking = $this->find( $booking_id );
		$now     = $this->clock->now();

		if ( ! $booking->is_pending()
			|| ! $this->storage->change_status( $booking_id, Booking::STATUS_PENDING, $status, $now ) ) {
			throw new BookingError( BookingError::NOT_PENDING );
		}

		return $booking->with_status( $status )->with_decided_at( $now );
	}

	/**
	 * Finds the booking a manage link opens.
	 *
	 * @param string $token Token from the link.
	 * @return Booking
	 * @throws BookingError BOOKING_NOT_FOUND, also for anything that isn't a token.
	 */
	public function find_by_token( string $token ): Booking {
		$booking = ManageToken::is_well_formed( $token )
			? $this->storage->find_booking_by_token_hash( ManageToken::hash( $token ) )
			: null;

		if ( null === $booking ) {
			throw new BookingError( BookingError::BOOKING_NOT_FOUND );
		}

		return $booking;
	}

	/**
	 * Finds the confirmed booking a manage link opens, for its calendar file. A booking awaiting approval has no
	 * time of its own yet, and a cancelled or declined one none at all.
	 *
	 * @param string $token Token from the link.
	 * @return Booking
	 * @throws BookingError BOOKING_NOT_FOUND, or NOT_CONFIRMED when it isn't confirmed.
	 */
	public function find_confirmed_by_token( string $token ): Booking {
		$booking = $this->find_by_token( $token );

		if ( Booking::STATUS_CONFIRMED !== $booking->status() ) {
			throw new BookingError( BookingError::NOT_CONFIRMED );
		}

		return $booking;
	}

	/**
	 * Why the visitor can't cancel an active booking themselves right now, if they can't. They can only while
	 * the calendar allows it and before the cutoff: strictly earlier than the cutoff's hours before the start, or
	 * than the start itself when the cutoff is 0.
	 *
	 * @param Booking  $booking  Active booking.
	 * @param Calendar $calendar Its calendar.
	 * @return string|null CANCEL_NOT_ALLOWED, CUTOFF_PASSED, or null when they can.
	 */
	public function visitor_cancel_refusal( Booking $booking, Calendar $calendar ): ?string {
		if ( ! $calendar->allows_cancel() ) {
			return BookingError::CANCEL_NOT_ALLOWED;
		}

		return $this->before_cutoff( $booking, $calendar ) ? null : BookingError::CUTOFF_PASSED;
	}

	/**
	 * Cancels a booking for the visitor holding its manage token, under the calendar's rules. A booking already
	 * cancelled is returned as it is.
	 *
	 * @param string $token Token from the manage link.
	 * @return Booking The booking, cancelled.
	 * @throws BookingError BOOKING_NOT_FOUND, CALENDAR_NOT_FOUND, CANCEL_NOT_ALLOWED or CUTOFF_PASSED.
	 */
	public function cancel_by_token( string $token ): Booking {
		return $this->cancel_for_visitor( $this->find_by_token( $token ) );
	}

	/**
	 * Cancels a booking for its visitor, under the calendar's rules: whether visitors may cancel, and the cutoff. The
	 * caller has found the booking and decided it is the visitor's, such as by its manage token.
	 *
	 * @param Booking $booking The visitor's booking.
	 * @return Booking The booking, cancelled, or as it was when not active.
	 * @throws BookingError CALENDAR_NOT_FOUND, CANCEL_NOT_ALLOWED or CUTOFF_PASSED.
	 */
	public function cancel_for_visitor( Booking $booking ): Booking {
		if ( ! $booking->is_active() ) {
			return $booking;
		}

		$refusal = $this->visitor_cancel_refusal( $booking, $this->calendar( $booking->calendar_id() ) );
		if ( null !== $refusal ) {
			throw new BookingError( $refusal );
		}

		return $this->cancel_booking( $booking, Booking::CANCELLED_BY_VISITOR );
	}

	/**
	 * Cancels a booking for the owner: whether visitors may cancel, and the cutoff, don't apply. A reason, when
	 * given, is kept with the booking and goes in both cancellation emails. A booking already cancelled is returned
	 * as it is, its reason unchanged.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $reason     Why, for the emails, or empty for none. Trimmed.
	 * @return Booking The booking, cancelled.
	 * @throws BookingError BOOKING_NOT_FOUND, or VALIDATION_FAILED (`cancel_reason` => `too_long`).
	 */
	public function cancel( int $booking_id, string $reason = '' ): Booking {
		$reason = trim( $reason );

		if ( mb_strlen( $reason ) > self::MAX_CANCEL_REASON_LENGTH ) {
			throw new BookingError( BookingError::VALIDATION_FAILED, array( 'cancel_reason' => 'too_long' ) );
		}

		$booking = $this->find( $booking_id );

		return $booking->is_active() ? $this->cancel_booking( $booking, Booking::CANCELLED_BY_OWNER, $reason ) : $booking;
	}

	/**
	 * Cancels one of several bookings the owner chose at once: as cancel() does, but only a booking that is still
	 * active and hasn't started, so a stale selection can't cancel one that is under way or already over.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $reason     Why, for the emails, or empty for none.
	 * @return Booking The booking, cancelled.
	 * @throws BookingError BOOKING_NOT_FOUND, NOT_ACTIVE (cancelled or rejected already), STARTED, or
	 *                      VALIDATION_FAILED (`cancel_reason` => `too_long`).
	 */
	public function cancel_upcoming( int $booking_id, string $reason = '' ): Booking {
		$booking = $this->find( $booking_id );

		if ( ! $booking->is_active() ) {
			throw new BookingError( BookingError::NOT_ACTIVE );
		}
		if ( $booking->start() <= $this->clock->now() ) {
			throw new BookingError( BookingError::STARTED );
		}

		return $this->cancel( $booking_id, $reason );
	}

	/**
	 * Cancels an active booking and emits booking.cancelled. When another request cancelled it first, emits
	 * nothing: that request did.
	 *
	 * @param Booking $booking Active booking.
	 * @param string  $by      Booking::CANCELLED_BY_VISITOR or CANCELLED_BY_OWNER.
	 * @param string  $reason  The owner's reason, or empty for none.
	 * @return Booking The booking, cancelled.
	 */
	private function cancel_booking( Booking $booking, string $by, string $reason = '' ): Booking {
		$now       = $this->clock->now();
		$cancelled = $booking->with_status( Booking::STATUS_CANCELLED )
			->with_cancel_reason( $reason )
			->with_cancellation( $now, $by );

		if ( $this->storage->cancel_booking( $booking->id(), $now, $by, $reason ) ) {
			$this->events->emit( EventSink::BOOKING_CANCELLED, $cancelled );
		}

		return $cancelled;
	}

	/**
	 * Why the visitor can't move an active booking themselves right now, if they can't. They can while the
	 * calendar allows it, before the same cutoff as cancelling.
	 *
	 * @param Booking  $booking  Active booking.
	 * @param Calendar $calendar Its calendar.
	 * @return string|null RESCHEDULE_NOT_ALLOWED, CUTOFF_PASSED, or null when they can.
	 */
	public function visitor_reschedule_refusal( Booking $booking, Calendar $calendar ): ?string {
		if ( ! $calendar->allows_reschedule() ) {
			return BookingError::RESCHEDULE_NOT_ALLOWED;
		}

		return $this->before_cutoff( $booking, $calendar ) ? null : BookingError::CUTOFF_PASSED;
	}

	/**
	 * Moves a booking to another slot on its calendar for the visitor holding its manage token, under the
	 * calendar's rules. The new slot must pass every check a new booking does: it is one of the calendar's slots, it
	 * lies in the bookable period, it has a seat left, and its day is under the daily cap. See reschedule().
	 *
	 * @param string            $token Token from the manage link.
	 * @param DateTimeImmutable $start New slot start.
	 * @return Booking The moved booking, carrying its new manage token: the visitor's link changes with the move.
	 * @throws BookingError BOOKING_NOT_FOUND, CALENDAR_NOT_FOUND, NOT_ACTIVE, RESCHEDULE_NOT_ALLOWED, CUTOFF_PASSED,
	 *                      SAME_SLOT, SLOT_INVALID, TOO_SOON, OUTSIDE_WINDOW, SLOT_FULL, DUPLICATE or
	 *                      DAILY_CAP_REACHED.
	 */
	public function reschedule_by_token( string $token, DateTimeImmutable $start ): Booking {
		return $this->move_for_visitor( $this->find_by_token( $token ), $start );
	}

	/**
	 * Moves a booking for its visitor, under the calendar's rules: whether visitors may reschedule, the cutoff, and
	 * every check a new booking gets. The caller has found the booking and decided it is the visitor's, such as by
	 * its manage token.
	 *
	 * @param Booking           $booking The visitor's booking.
	 * @param DateTimeImmutable $start   New slot start.
	 * @return Booking The moved booking, carrying its new manage token.
	 * @throws BookingError As reschedule_by_token(), but BOOKING_NOT_FOUND.
	 */
	public function move_for_visitor( Booking $booking, DateTimeImmutable $start ): Booking {
		if ( ! $booking->is_active() ) {
			throw new BookingError( BookingError::NOT_ACTIVE );
		}

		$calendar = $this->calendar( $booking->calendar_id() );
		$refusal  = $this->visitor_reschedule_refusal( $booking, $calendar );
		if ( null !== $refusal ) {
			throw new BookingError( $refusal );
		}

		return $this->move( $booking, $calendar, $start, false );
	}

	/**
	 * Moves a booking to another slot on its calendar for the owner: whether visitors may reschedule, and
	 * the cutoff, don't apply.
	 *
	 * The old seat is released and the new one claimed in one atomic step: when the new slot fills first, the
	 * booking stays where it was. It keeps its status, so a pending request stays pending at its new time. It gets
	 * a new manage token, so the rescheduled email carries a working link; links from earlier emails stop
	 * working. Emits booking.rescheduled.
	 *
	 * @param int               $booking_id             Booking ID.
	 * @param DateTimeImmutable $start                  New slot start.
	 * @param bool              $skip_notice_and_window Whether to allow a slot inside the minimum notice, past the
	 *                                                  booking window, or on a day at its cap, as book_as_admin()
	 *                                                  does.
	 * @return Booking The moved booking, carrying its new manage token.
	 * @throws BookingError BOOKING_NOT_FOUND, CALENDAR_NOT_FOUND, NOT_ACTIVE, SAME_SLOT, SLOT_INVALID, TOO_SOON,
	 *                      OUTSIDE_WINDOW, SLOT_FULL, DUPLICATE or DAILY_CAP_REACHED.
	 */
	public function reschedule( int $booking_id, DateTimeImmutable $start, bool $skip_notice_and_window = false ): Booking {
		$booking = $this->find( $booking_id );

		if ( ! $booking->is_active() ) {
			throw new BookingError( BookingError::NOT_ACTIVE );
		}

		return $this->move( $booking, $this->calendar( $booking->calendar_id() ), $start, $skip_notice_and_window );
	}

	/**
	 * Checks the new slot as place() does, then moves the booking there and emits booking.rescheduled.
	 *
	 * @param Booking           $booking                Active booking.
	 * @param Calendar          $calendar               Its calendar.
	 * @param DateTimeImmutable $start                  New slot start.
	 * @param bool              $skip_notice_and_window Whether the minimum notice, booking window and daily cap
	 *                                                  are skipped.
	 * @return Booking The moved booking, carrying its new manage token.
	 * @throws BookingError NOT_ACTIVE, SAME_SLOT, SLOT_INVALID, TOO_SOON, OUTSIDE_WINDOW, SLOT_FULL, DUPLICATE or
	 *                      DAILY_CAP_REACHED.
	 */
	private function move( Booking $booking, Calendar $calendar, DateTimeImmutable $start, bool $skip_notice_and_window ): Booking {
		if ( $booking->start()->getTimestamp() === $start->getTimestamp() ) {
			throw new BookingError( BookingError::SAME_SLOT );
		}

		$slot   = $this->bookable_slot( $calendar, $start, $skip_notice_and_window );
		$token  = ManageToken::generate();
		$now    = $this->clock->now();
		$stored = $this->storage->move_booking(
			$booking->id(),
			$slot->start(),
			$slot->end(),
			$token,
			$this->caps_apply( $calendar, $skip_notice_and_window ) ? DailyCap::on( $calendar, $slot->start() ) : null,
			$now
		);

		if ( null === $stored ) {
			throw new BookingError( BookingError::SLOT_FULL );
		}

		$moved = $stored->moved_to( $slot->start(), $slot->end(), $now )->with_manage_token( $token );
		$this->events->emit( EventSink::BOOKING_RESCHEDULED, $moved );

		return $moved;
	}

	/**
	 * The calendar's slot starting at `$start`, when it can be booked: it exists, hasn't started, and unless
	 * skipped, lies in the bookable period. Seats and the daily cap are left to storage, which checks them
	 * atomically.
	 *
	 * @param Calendar          $calendar               Calendar.
	 * @param DateTimeImmutable $start                  Slot start.
	 * @param bool              $skip_notice_and_window Whether the minimum notice and booking window are skipped.
	 * @return Slot
	 * @throws BookingError SLOT_INVALID, TOO_SOON or OUTSIDE_WINDOW.
	 */
	private function bookable_slot( Calendar $calendar, DateTimeImmutable $start, bool $skip_notice_and_window ): Slot {
		$slot = $this->slot_at( $calendar, $start );

		if ( null === $slot || $slot->start() <= $this->clock->now() ) {
			throw new BookingError( BookingError::SLOT_INVALID );
		}

		if ( ! $skip_notice_and_window ) {
			list( $earliest, $window_end ) = $this->bookable_period( $calendar );

			if ( $slot->start() < $earliest ) {
				throw new BookingError( BookingError::TOO_SOON );
			}
			if ( $slot->start() >= $window_end ) {
				throw new BookingError( BookingError::OUTSIDE_WINDOW );
			}
		}

		return $slot;
	}

	/**
	 * Whether it is still before the calendar's cutoff for a booking: strictly earlier than the cutoff's hours
	 * before the start, or than the start itself when the cutoff is 0.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return bool
	 */
	private function before_cutoff( Booking $booking, Calendar $calendar ): bool {
		$deadline = $booking->start()->sub( new DateInterval( 'PT' . $calendar->cancel_cutoff_hours() . 'H' ) );

		return $this->clock->now() < $deadline;
	}

	/**
	 * Whether a calendar's daily cap applies: on a calendar that has one, unless the owner skips the booking rules.
	 *
	 * @param Calendar $calendar Calendar.
	 * @param bool     $skipped  Whether the owner skips the booking rules.
	 * @return bool
	 */
	private function caps_apply( Calendar $calendar, bool $skipped ): bool {
		return ! $skipped && $calendar->daily_cap() > 0;
	}

	/**
	 * The days a range touches that already hold as many active bookings as the calendar's daily cap. Counts
	 * each whole day, including bookings before `$from` on the first one.
	 *
	 * @param Calendar          $calendar Calendar with a daily cap.
	 * @param DateTimeImmutable $from     Range start, inclusive.
	 * @param DateTimeImmutable $to       Range end, exclusive.
	 * @return array<string, true> Full days, keyed by local date ("Y-m-d").
	 */
	private function full_days( Calendar $calendar, DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$timezone = $calendar->timezone();
		$first    = DailyCap::day_of( $timezone, $from )[0];
		$last     = DailyCap::day_of( $timezone, $to->modify( '-1 second' ) )[1];
		$per_day  = array();

		foreach ( $this->storage->booked_seats( $calendar->id(), $first, $last ) as $start => $taken ) {
			$day             = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( $timezone )->format( 'Y-m-d' );
			$per_day[ $day ] = ( $per_day[ $day ] ?? 0 ) + $taken;
		}

		$full = array();
		foreach ( $per_day as $day => $bookings ) {
			if ( $bookings >= $calendar->daily_cap() ) {
				$full[ (string) $day ] = true;
			}
		}

		return $full;
	}

	/**
	 * The generated slot that starts exactly at `$start`.
	 *
	 * @param Calendar          $calendar Calendar.
	 * @param DateTimeImmutable $start    Requested start.
	 * @return Slot|null Null when no slot starts then.
	 */
	private function slot_at( Calendar $calendar, DateTimeImmutable $start ): ?Slot {
		$end   = $start->modify( '+1 second' );
		$slots = $this->slots->generate( $calendar, $start, $end, $this->overrides( $calendar, $start, $end ) );
		return $slots[0] ?? null;
	}

	/**
	 * The calendar's date overrides on every local date a range touches.
	 *
	 * @param Calendar          $calendar Calendar.
	 * @param DateTimeImmutable $from     Range start, inclusive.
	 * @param DateTimeImmutable $to       Range end, exclusive.
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by local date.
	 */
	private function overrides( Calendar $calendar, DateTimeImmutable $from, DateTimeImmutable $to ): array {
		return $this->storage->overrides_between(
			$calendar->id(),
			$from->setTimezone( $calendar->timezone() )->format( 'Y-m-d' ),
			$to->setTimezone( $calendar->timezone() )->format( 'Y-m-d' )
		);
	}

	/**
	 * Trims the visitor's details and checks them against the calendar's form. A field the form leaves off is
	 * dropped, whatever was sent. A timezone that isn't a timezone name is dropped rather than refused: the
	 * browser sends it, so the visitor could not fix it.
	 *
	 * @param Visitor                 $visitor     Details as submitted.
	 * @param BookingForm             $form        What the calendar's form asks for.
	 * @param bool                    $ask_consent Whether the form's consent checkbox applies: not when the owner books.
	 * @param array<int, CustomField> $fields      Custom fields to ask, in order.
	 * @param array<mixed>            $answers     Submitted answers by field key.
	 * @return Visitor Trimmed, with only the fields the form asks for, and its answers.
	 * @throws BookingError VALIDATION_FAILED, listing every problem. A custom field's is under `fields.<key>`.
	 */
	private function validated( Visitor $visitor, BookingForm $form, bool $ask_consent, array $fields = array(), array $answers = array() ): Visitor {
		$ask_consent = $ask_consent && $form->consent();
		$name        = trim( $visitor->name() );
		$email       = trim( $visitor->email() );
		$phone       = BookingForm::OFF === $form->phone() ? '' : trim( $visitor->phone() );
		$notes       = BookingForm::OFF === $form->notes() ? '' : trim( $visitor->notes() );
		$errors      = array();

		if ( '' === $name ) {
			$errors['name'] = 'required';
		} elseif ( mb_strlen( $name ) > self::MAX_FIELD_LENGTH ) {
			$errors['name'] = 'too_long';
		}

		if ( '' === $email ) {
			$errors['email'] = 'required';
		} elseif ( strlen( $email ) > self::MAX_FIELD_LENGTH || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$errors['email'] = 'invalid';
		}

		if ( '' === $phone ) {
			if ( BookingForm::REQUIRED === $form->phone() ) {
				$errors['phone'] = 'required';
			}
		} elseif ( mb_strlen( $phone ) > self::MAX_PHONE_LENGTH ) {
			$errors['phone'] = 'too_long';
		} elseif ( 1 !== preg_match( self::PHONE_PATTERN, $phone ) ) {
			$errors['phone'] = 'invalid';
		}

		if ( '' === $notes ) {
			if ( BookingForm::REQUIRED === $form->notes() ) {
				$errors['notes'] = 'required';
			}
		} elseif ( mb_strlen( $notes ) > self::MAX_NOTES_LENGTH ) {
			$errors['notes'] = 'too_long';
		}

		if ( $ask_consent && ! $visitor->consented() ) {
			$errors['consent'] = 'required';
		}

		$checked = array();
		foreach ( $fields as $field ) {
			$answer = self::answer( $field, $answers[ $field->key() ] ?? null );

			if ( is_string( $answer ) ) {
				$errors[ 'fields.' . $field->key() ] = $answer;
			} elseif ( null !== $answer ) {
				$checked[] = $answer;
			}
		}

		if ( $errors ) {
			throw new BookingError( BookingError::VALIDATION_FAILED, $errors );
		}

		return ( new Visitor(
			$name,
			$email,
			self::timezone_name( trim( $visitor->timezone() ) ),
			$phone,
			$notes,
			$ask_consent
		) )->with_answers( $checked );
	}

	/**
	 * Checks one answer against its field.
	 *
	 * @param CustomField $field Field.
	 * @param mixed       $value Submitted value: a string, a number, a boolean, or null when not sent.
	 * @return Answer|string|null The answer; null when an optional field is left empty; or the problem:
	 *                            `required`, `too_long`, `invalid`, `invalid_email`, `invalid_number`,
	 *                            `invalid_date` or `invalid_choice`.
	 */
	private static function answer( CustomField $field, $value ) {
		if ( null !== $value && ! is_scalar( $value ) ) {
			return 'invalid';
		}

		if ( CustomField::CHECKBOX === $field->type() ) {
			$ticked = in_array( is_string( $value ) ? strtolower( trim( $value ) ) : $value, array( true, 1, '1', 'true', 'on', 'yes' ), true );

			if ( ! $ticked && $field->required() ) {
				return 'required';
			}

			return new Answer( $field->key(), $field->label(), $field->type(), $ticked ? Answer::CHECKED : Answer::UNCHECKED );
		}

		$text = is_bool( $value ) || null === $value ? '' : trim( (string) $value );

		if ( '' === $text ) {
			return $field->required() ? 'required' : null;
		}

		$limit = CustomField::TEXTAREA === $field->type() ? self::MAX_LONG_ANSWER_LENGTH : self::MAX_ANSWER_LENGTH;
		if ( mb_strlen( $text ) > $limit ) {
			return 'too_long';
		}

		switch ( $field->type() ) {
			case CustomField::EMAIL:
				if ( mb_strlen( $text ) > self::MAX_FIELD_LENGTH || false === filter_var( $text, FILTER_VALIDATE_EMAIL ) ) {
					return 'invalid_email';
				}
				break;
			case CustomField::NUMBER:
				if ( 1 !== preg_match( self::NUMBER_PATTERN, $text ) ) {
					return 'invalid_number';
				}
				break;
			case CustomField::DATE:
				$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $text, new DateTimeZone( 'UTC' ) );
				if ( false === $date || $date->format( 'Y-m-d' ) !== $text ) {
					return 'invalid_date';
				}
				break;
			case CustomField::SELECT:
			case CustomField::RADIO:
				if ( ! in_array( $text, $field->options(), true ) ) {
					return 'invalid_choice';
				}
				break;
		}

		return new Answer( $field->key(), $field->label(), $field->type(), $text );
	}

	/**
	 * A timezone name as given, when PHP knows it: a current identifier such as `Asia/Kathmandu`, or an older
	 * alias a browser may still report, such as `Asia/Calcutta`.
	 *
	 * @param string $name Name to check.
	 * @return string The name, or empty when it isn't one.
	 */
	private static function timezone_name( string $name ): string {
		$known = DateTimeZone::listIdentifiers( DateTimeZone::ALL_WITH_BC );

		return in_array( $name, $known, true ) ? $name : '';
	}
}
