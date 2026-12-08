<?php
/**
 * What a calendar's booking form asks for.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * The booking form's settings for one calendar. Name and email are always asked for and required; phone and
 * notes are each off, optional or required; the consent checkbox is on or off. The owner's custom fields
 * follow. Immutable.
 */
final class BookingForm {

	const OFF      = 'off';
	const OPTIONAL = 'optional';
	const REQUIRED = 'required';

	/**
	 * Every mode a field can have.
	 */
	const MODES = array( self::OFF, self::OPTIONAL, self::REQUIRED );

	/**
	 * Phone field mode, one of MODES.
	 *
	 * @var string
	 */
	private $phone;

	/**
	 * Notes field mode, one of MODES.
	 *
	 * @var string
	 */
	private $notes;

	/**
	 * Whether the visitor must tick a privacy consent checkbox.
	 *
	 * @var bool
	 */
	private $consent;

	/**
	 * Custom fields, in the order the form shows them.
	 *
	 * @var list<CustomField>
	 */
	private $fields;

	/**
	 * Constructor.
	 *
	 * @param string                  $phone   Phone field mode, one of MODES.
	 * @param string                  $notes   Notes field mode, one of MODES.
	 * @param bool                    $consent Whether the consent checkbox is shown, and must be ticked.
	 * @param array<int, CustomField> $fields  Custom fields, in order, with unique keys.
	 */
	public function __construct( string $phone = self::OPTIONAL, string $notes = self::OPTIONAL, bool $consent = false, array $fields = array() ) {
		$this->phone   = $phone;
		$this->notes   = $notes;
		$this->consent = $consent;
		$this->fields  = $fields;
	}

	/**
	 * Phone field mode, one of MODES.
	 *
	 * @return string
	 */
	public function phone(): string {
		return $this->phone;
	}

	/**
	 * Notes field mode, one of MODES.
	 *
	 * @return string
	 */
	public function notes(): string {
		return $this->notes;
	}

	/**
	 * Whether the consent checkbox is shown, and must be ticked.
	 *
	 * @return bool
	 */
	public function consent(): bool {
		return $this->consent;
	}

	/**
	 * Custom fields, in the order the form shows them.
	 *
	 * @return list<CustomField>
	 */
	public function fields(): array {
		return $this->fields;
	}
}
