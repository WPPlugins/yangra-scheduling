<?php
/**
 * A custom booking form field.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * One field the owner added to a calendar's booking form. Its key names it in requests, placeholders and storage,
 * and never changes once the field is saved, so renaming the label breaks nothing. Immutable.
 */
final class CustomField {

	const TEXT     = 'text';
	const TEXTAREA = 'textarea';
	const SELECT   = 'select';
	const CHECKBOX = 'checkbox';
	const RADIO    = 'radio';
	const NUMBER   = 'number';
	const EMAIL    = 'email';
	const DATE     = 'date';

	/**
	 * Every type, in the order the builder offers them.
	 */
	const TYPES = array( self::TEXT, self::TEXTAREA, self::SELECT, self::CHECKBOX, self::RADIO, self::NUMBER, self::EMAIL, self::DATE );

	/**
	 * Types the visitor picks one of the field's options for.
	 */
	const CHOICE_TYPES = array( self::SELECT, self::RADIO );

	/**
	 * Most fields one form may have.
	 */
	const MAX_FIELDS = 20;

	/**
	 * Most options a select or radio field may have.
	 */
	const MAX_OPTIONS = 50;

	/**
	 * Longest label or option, matching the label column.
	 */
	const MAX_LABEL_LENGTH = 191;

	/**
	 * Longest help text.
	 */
	const MAX_HELP_LENGTH = 500;

	/**
	 * Longest key.
	 */
	const MAX_KEY_LENGTH = 40;

	/**
	 * What a key looks like: a lowercase letter, then lowercase letters, digits and underscores.
	 */
	const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';

	/**
	 * Key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * One of TYPES.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * Label.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Help text shown under the field, or empty.
	 *
	 * @var string
	 */
	private $help;

	/**
	 * Whether the visitor must answer. For a checkbox: must tick it.
	 *
	 * @var bool
	 */
	private $required;

	/**
	 * Choices for a select or radio field, in order. Empty for other types.
	 *
	 * @var list<string>
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param string             $key      Key, matching KEY_PATTERN.
	 * @param string             $type     One of TYPES.
	 * @param string             $label    Label.
	 * @param string             $help     Help text, or empty.
	 * @param bool               $required Whether the visitor must answer.
	 * @param array<int, string> $options  Choices for a select or radio field.
	 */
	public function __construct( string $key, string $type, string $label, string $help = '', bool $required = false, array $options = array() ) {
		$this->key      = $key;
		$this->type     = $type;
		$this->label    = $label;
		$this->help     = $help;
		$this->required = $required;
		$this->options  = $options;
	}

	/**
	 * Key, such as `company`.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->key;
	}

	/**
	 * One of TYPES.
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return $this->label;
	}

	/**
	 * Help text shown under the field, or empty.
	 *
	 * @return string
	 */
	public function help(): string {
		return $this->help;
	}

	/**
	 * Whether the visitor must answer. For a checkbox, they must tick it.
	 *
	 * @return bool
	 */
	public function required(): bool {
		return $this->required;
	}

	/**
	 * Choices for a select or radio field, in order. Empty for other types.
	 *
	 * @return list<string>
	 */
	public function options(): array {
		return $this->options;
	}

	/**
	 * The field as settings and the public config show it.
	 *
	 * @return array{key: string, type: string, label: string, help: string, required: bool, options: list<string>}
	 */
	public function to_array(): array {
		return array(
			'key'      => $this->key,
			'type'     => $this->type,
			'label'    => $this->label,
			'help'     => $this->help,
			'required' => $this->required,
			'options'  => $this->options,
		);
	}

	/**
	 * A key made from a label: lowercase ASCII letters and digits, other characters as underscores, starting with a
	 * letter. `field` when the label has no ASCII letters or digits at all.
	 *
	 * @param string $label Label.
	 * @return string
	 */
	public static function key_from_label( string $label ): string {
		$key = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( $label ) ), '_' );

		if ( '' === $key ) {
			return 'field';
		}
		if ( 1 !== preg_match( '/^[a-z]/', $key ) ) {
			$key = 'field_' . $key;
		}

		// Room for a "_20" suffix when the key is taken.
		return rtrim( substr( $key, 0, self::MAX_KEY_LENGTH - 3 ), '_' );
	}
}
