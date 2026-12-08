<?php
/**
 * A booking.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * One booked seat in one slot. Times are UTC. Immutable.
 */
final class Booking {

	const STATUS_CONFIRMED = 'confirmed';
	const STATUS_CANCELLED = 'cancelled';

	/**
	 * Approval: a request awaiting the owner's approval. It holds its seat meanwhile.
	 */
	const STATUS_PENDING = 'pending';

	/**
	 * Approval: a request the owner turned down. Its seat is free.
	 */
	const STATUS_REJECTED = 'rejected';

	/**
	 * Every status.
	 */
	const STATUSES = array( self::STATUS_CONFIRMED, self::STATUS_PENDING, self::STATUS_CANCELLED, self::STATUS_REJECTED );

	/**
	 * Statuses that hold a seat, and count toward capacity and the daily cap.
	 */
	const ACTIVE_STATUSES = array( self::STATUS_CONFIRMED, self::STATUS_PENDING );

	/**
	 * Who cancelled: the visitor, from their manage link.
	 */
	const CANCELLED_BY_VISITOR = 'visitor';

	/**
	 * Who cancelled: the owner, from the admin.
	 */
	const CANCELLED_BY_OWNER = 'owner';

	/**
	 * ID, or 0 before it is stored.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Calendar ID.
	 *
	 * @var int
	 */
	private $calendar_id;

	/**
	 * Slot start, UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private $start;

	/**
	 * Slot end, UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private $end;

	/**
	 * One of the STATUS_ constants.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * Visitor who booked.
	 *
	 * @var Visitor
	 */
	private $visitor;

	/**
	 * When it was made, UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private $created_at;

	/**
	 * When the visitor gave privacy consent, UTC, or null when the form didn't ask.
	 *
	 * @var DateTimeImmutable|null
	 */
	private $consent_at;

	/**
	 * ID of the user who booked while logged in, or null for a guest.
	 *
	 * @var int|null
	 */
	private $user_id;

	/**
	 * The manage token, only on the booking book(), resend_confirmation(), approve() or reschedule() returns: storage keeps just its hash
	 * and never gives it back.
	 *
	 * @var string|null
	 */
	private $manage_token = null;

	/**
	 * The owner's note about the booking. Only staff see it.
	 *
	 * @var string
	 */
	private $internal_note = '';

	/**
	 * Why the owner cancelled it, as they wrote it for the cancellation emails. Empty when they gave none.
	 *
	 * @var string
	 */
	private $cancel_reason = '';

	/**
	 * When its visitor's details were erased, UTC, or null while it still has them.
	 *
	 * @var DateTimeImmutable|null
	 */
	private $anonymized_at = null;

	/**
	 * When it was cancelled, UTC, or null while it isn't.
	 *
	 * @var DateTimeImmutable|null
	 */
	private $cancelled_at = null;

	/**
	 * Who cancelled it: a CANCELLED_BY_ constant, or null when it isn't cancelled or it was cancelled before this
	 * was recorded.
	 *
	 * @var string|null
	 */
	private $cancelled_by = null;

	/**
	 * Approval: when the owner approved or rejected it, UTC, or null when they haven't.
	 *
	 * @var DateTimeImmutable|null
	 */
	private $decided_at = null;

	/**
	 * Reschedule: when it last moved to another slot, UTC, or null when it never has.
	 *
	 * @var DateTimeImmutable|null
	 */
	private $rescheduled_at = null;

	/**
	 * Reschedule: where the booking started before it moved, only on the booking reschedule() returns.
	 *
	 * @var DateTimeImmutable|null
	 */
	private $rescheduled_from = null;

	/**
	 * Constructor.
	 *
	 * @param int                    $id          ID, or 0 before it is stored.
	 * @param int                    $calendar_id Calendar ID.
	 * @param DateTimeImmutable      $start       Slot start, UTC.
	 * @param DateTimeImmutable      $end         Slot end, UTC.
	 * @param string                 $status      One of the STATUS_ constants.
	 * @param Visitor                $visitor     Visitor who booked.
	 * @param DateTimeImmutable      $created_at  When it was made, UTC.
	 * @param DateTimeImmutable|null $consent_at  When the visitor gave privacy consent, UTC, or null.
	 * @param int|null               $user_id     ID of the user who booked while logged in, or null for a guest.
	 */
	public function __construct(
		int $id,
		int $calendar_id,
		DateTimeImmutable $start,
		DateTimeImmutable $end,
		string $status,
		Visitor $visitor,
		DateTimeImmutable $created_at,
		?DateTimeImmutable $consent_at = null,
		?int $user_id = null
	) {
		$this->id          = $id;
		$this->calendar_id = $calendar_id;
		$this->start       = $start;
		$this->end         = $end;
		$this->status      = $status;
		$this->visitor     = $visitor;
		$this->created_at  = $created_at;
		$this->consent_at  = $consent_at;
		$this->user_id     = $user_id;
	}

	/**
	 * Returns a copy with the ID storage gave it.
	 *
	 * @param int $id ID.
	 * @return Booking
	 */
	public function with_id( int $id ): Booking {
		$booking     = clone $this;
		$booking->id = $id;
		return $booking;
	}

	/**
	 * Returns a copy whose visitor has these answers to the form's custom fields.
	 *
	 * @param array<int, Answer> $answers Answers, in order.
	 * @return Booking
	 */
	public function with_answers( array $answers ): Booking {
		$booking          = clone $this;
		$booking->visitor = $this->visitor->with_answers( $answers );
		return $booking;
	}

	/**
	 * Returns a copy carrying its raw manage token.
	 *
	 * @param string $token Token from ManageToken::generate().
	 * @return Booking
	 */
	public function with_manage_token( string $token ): Booking {
		$booking               = clone $this;
		$booking->manage_token = $token;
		return $booking;
	}

	/**
	 * Returns a copy with the owner's note.
	 *
	 * @param string $note Note, or empty for none.
	 * @return Booking
	 */
	public function with_internal_note( string $note ): Booking {
		$booking                = clone $this;
		$booking->internal_note = $note;
		return $booking;
	}

	/**
	 * Returns a copy with the owner's reason for cancelling.
	 *
	 * @param string $reason Reason, or empty for none.
	 * @return Booking
	 */
	public function with_cancel_reason( string $reason ): Booking {
		$booking                = clone $this;
		$booking->cancel_reason = $reason;
		return $booking;
	}

	/**
	 * Returns a copy marked as anonymized: its visitor's details were erased.
	 *
	 * @param DateTimeImmutable $when When, UTC.
	 * @return Booking
	 */
	public function with_anonymized_at( DateTimeImmutable $when ): Booking {
		$booking                = clone $this;
		$booking->anonymized_at = $when;
		return $booking;
	}

	/**
	 * Returns a copy recording when it was cancelled and by whom. Leaves its status as it is.
	 *
	 * @param DateTimeImmutable $when When, UTC.
	 * @param string|null       $by   A CANCELLED_BY_ constant, or null when unknown.
	 * @return Booking
	 */
	public function with_cancellation( DateTimeImmutable $when, ?string $by ): Booking {
		$booking               = clone $this;
		$booking->cancelled_at = $when;
		$booking->cancelled_by = $by;
		return $booking;
	}

	/**
	 * Returns a copy recording when the owner approved or rejected it. Leaves its status as it is.
	 *
	 * @param DateTimeImmutable $when When, UTC.
	 * @return Booking
	 */
	public function with_decided_at( DateTimeImmutable $when ): Booking {
		$booking             = clone $this;
		$booking->decided_at = $when;
		return $booking;
	}

	/**
	 * Returns a copy recording when it last moved to another slot. Leaves its times as they are.
	 *
	 * @param DateTimeImmutable $when When, UTC.
	 * @return Booking
	 */
	public function with_rescheduled_at( DateTimeImmutable $when ): Booking {
		$booking                 = clone $this;
		$booking->rescheduled_at = $when;
		return $booking;
	}

	/**
	 * Returns a copy moved to another slot at `$when`, remembering where it started before.
	 *
	 * @param DateTimeImmutable $start New slot start, UTC.
	 * @param DateTimeImmutable $end   New slot end, UTC.
	 * @param DateTimeImmutable $when  When it moved, UTC.
	 * @return Booking
	 */
	public function moved_to( DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $when ): Booking {
		$booking                   = $this->with_rescheduled_at( $when );
		$booking->rescheduled_from = $this->start;
		$booking->start            = $start;
		$booking->end              = $end;
		return $booking;
	}

	/**
	 * Returns a copy with another status.
	 *
	 * @param string $status One of the STATUS_ constants.
	 * @return Booking
	 */
	public function with_status( string $status ): Booking {
		$booking         = clone $this;
		$booking->status = $status;
		return $booking;
	}

	/**
	 * ID, or 0 before it is stored.
	 *
	 * @return int
	 */
	public function id(): int {
		return $this->id;
	}

	/**
	 * Calendar ID.
	 *
	 * @return int
	 */
	public function calendar_id(): int {
		return $this->calendar_id;
	}

	/**
	 * Slot start, UTC.
	 *
	 * @return DateTimeImmutable
	 */
	public function start(): DateTimeImmutable {
		return $this->start;
	}

	/**
	 * Slot end, UTC.
	 *
	 * @return DateTimeImmutable
	 */
	public function end(): DateTimeImmutable {
		return $this->end;
	}

	/**
	 * One of the STATUS_ constants.
	 *
	 * @return string
	 */
	public function status(): string {
		return $this->status;
	}

	/**
	 * Visitor who booked.
	 *
	 * @return Visitor
	 */
	public function visitor(): Visitor {
		return $this->visitor;
	}

	/**
	 * When it was made, UTC.
	 *
	 * @return DateTimeImmutable
	 */
	public function created_at(): DateTimeImmutable {
		return $this->created_at;
	}

	/**
	 * When the visitor gave privacy consent, UTC, or null when the form didn't ask for it.
	 *
	 * @return DateTimeImmutable|null
	 */
	public function consent_at(): ?DateTimeImmutable {
		return $this->consent_at;
	}

	/**
	 * ID of the user who booked while logged in, or null for a guest.
	 *
	 * @return int|null
	 */
	public function user_id(): ?int {
		return $this->user_id;
	}

	/**
	 * The raw manage token, only on a booking just made or just given a new link. Null on any booking read back
	 * from storage.
	 *
	 * @return string|null
	 */
	public function manage_token(): ?string {
		return $this->manage_token;
	}

	/**
	 * Where the booking started before it was rescheduled, only on the booking reschedule() returns. Null on any
	 * booking read back from storage.
	 *
	 * @return DateTimeImmutable|null
	 */
	public function rescheduled_from(): ?DateTimeImmutable {
		return $this->rescheduled_from;
	}

	/**
	 * Whether the booking holds a seat.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return in_array( $this->status, self::ACTIVE_STATUSES, true );
	}

	/**
	 * Whether it is a request awaiting the owner's approval.
	 *
	 * @return bool
	 */
	public function is_pending(): bool {
		return self::STATUS_PENDING === $this->status;
	}

	/**
	 * The owner's note about the booking. Only staff see it.
	 *
	 * @return string Empty for none.
	 */
	public function internal_note(): string {
		return $this->internal_note;
	}

	/**
	 * Why the owner cancelled it, as they wrote it for the cancellation emails.
	 *
	 * @return string Empty for none.
	 */
	public function cancel_reason(): string {
		return $this->cancel_reason;
	}

	/**
	 * When its visitor's details were erased, by WordPress's erase tool or the retention setting, UTC.
	 *
	 * @return DateTimeImmutable|null Null while it still has them.
	 */
	public function anonymized_at(): ?DateTimeImmutable {
		return $this->anonymized_at;
	}

	/**
	 * When it was cancelled, UTC.
	 *
	 * @return DateTimeImmutable|null Null while it isn't.
	 */
	public function cancelled_at(): ?DateTimeImmutable {
		return $this->cancelled_at;
	}

	/**
	 * Who cancelled it.
	 *
	 * @return string|null A CANCELLED_BY_ constant, or null when it isn't cancelled or it was cancelled before
	 *                     this was recorded.
	 */
	public function cancelled_by(): ?string {
		return $this->cancelled_by;
	}

	/**
	 * When the owner approved or rejected it, UTC.
	 *
	 * @return DateTimeImmutable|null Null when they haven't, or it never needed approval.
	 */
	public function decided_at(): ?DateTimeImmutable {
		return $this->decided_at;
	}

	/**
	 * When it last moved to another slot, UTC.
	 *
	 * @return DateTimeImmutable|null Null when it never has.
	 */
	public function rescheduled_at(): ?DateTimeImmutable {
		return $this->rescheduled_at;
	}
}
