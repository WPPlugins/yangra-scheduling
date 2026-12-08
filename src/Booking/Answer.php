<?php
/**
 * A visitor's answer to a custom field.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * One answer stored with a booking. It keeps the field's label and type as they were when the visitor booked,
 * so it still reads right after the owner renames or deletes the field. Immutable.
 */
final class Answer {

	/**
	 * What a ticked checkbox stores.
	 */
	const CHECKED = '1';

	/**
	 * What an unticked checkbox stores.
	 */
	const UNCHECKED = '0';

	/**
	 * The field's key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * The field's label when the visitor booked.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * The field's type when the visitor booked, one of CustomField::TYPES.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * The answer: text as entered, a date "Y-m-d", the chosen option, or CHECKED / UNCHECKED.
	 *
	 * @var string
	 */
	private $value;

	/**
	 * Constructor.
	 *
	 * @param string $key   The field's key.
	 * @param string $label The field's label.
	 * @param string $type  The field's type.
	 * @param string $value The answer.
	 */
	public function __construct( string $key, string $label, string $type, string $value ) {
		$this->key   = $key;
		$this->label = $label;
		$this->type  = $type;
		$this->value = $value;
	}

	/**
	 * The field's key.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->key;
	}

	/**
	 * The field's label when the visitor booked.
	 *
	 * @return string
	 */
	public function label(): string {
		return $this->label;
	}

	/**
	 * The field's type when the visitor booked.
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * The answer as stored: text as entered, a date "Y-m-d", the chosen option, or CHECKED / UNCHECKED for a
	 * checkbox.
	 *
	 * @return string
	 */
	public function value(): string {
		return $this->value;
	}
}
