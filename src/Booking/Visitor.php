<?php
/**
 * The person booking.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Details the visitor submits with a booking, as submitted: BookingService validates them. Immutable.
 */
final class Visitor {

	/**
	 * Name.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Email address.
	 *
	 * @var string
	 */
	private $email;

	/**
	 * Timezone the visitor saw times in, such as `Asia/Kathmandu`, or empty when unknown.
	 *
	 * @var string
	 */
	private $timezone;

	/**
	 * Phone number, or empty.
	 *
	 * @var string
	 */
	private $phone;

	/**
	 * Notes for the owner, or empty.
	 *
	 * @var string
	 */
	private $notes;

	/**
	 * Whether the visitor ticked the privacy consent checkbox.
	 *
	 * @var bool
	 */
	private $consented;

	/**
	 * Answers to the form's custom fields, in the form's order.
	 *
	 * @var list<Answer>
	 */
	private $answers = array();

	/**
	 * Constructor.
	 *
	 * @param string $name      Name.
	 * @param string $email     Email address.
	 * @param string $timezone  Timezone the visitor saw times in, or empty when unknown.
	 * @param string $phone     Phone number, or empty.
	 * @param string $notes     Notes for the owner, or empty.
	 * @param bool   $consented Whether the visitor ticked the privacy consent checkbox.
	 */
	public function __construct( string $name, string $email, string $timezone = '', string $phone = '', string $notes = '', bool $consented = false ) {
		$this->name      = $name;
		$this->email     = $email;
		$this->timezone  = $timezone;
		$this->phone     = $phone;
		$this->notes     = $notes;
		$this->consented = $consented;
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Email address.
	 *
	 * @return string
	 */
	public function email(): string {
		return $this->email;
	}

	/**
	 * Timezone the visitor saw times in, such as `Asia/Kathmandu`, or empty when unknown.
	 *
	 * @return string
	 */
	public function timezone(): string {
		return $this->timezone;
	}

	/**
	 * Phone number, or empty.
	 *
	 * @return string
	 */
	public function phone(): string {
		return $this->phone;
	}

	/**
	 * Notes for the owner, or empty.
	 *
	 * @return string
	 */
	public function notes(): string {
		return $this->notes;
	}

	/**
	 * Whether the visitor ticked the privacy consent checkbox.
	 *
	 * @return bool
	 */
	public function consented(): bool {
		return $this->consented;
	}

	/**
	 * Answers to the form's custom fields, in the form's order. Only answered fields are listed; an unticked
	 * checkbox counts as answered.
	 *
	 * @return list<Answer>
	 */
	public function answers(): array {
		return $this->answers;
	}

	/**
	 * Returns a copy with these answers.
	 *
	 * @param array<int, Answer> $answers Answers, in order.
	 * @return Visitor
	 */
	public function with_answers( array $answers ): Visitor {
		$visitor          = clone $this;
		$visitor->answers = $answers;
		return $visitor;
	}
}
