<?php
/**
 * An email ready to send.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * One plain-text email, with at most one iCalendar attachment and any other files. Immutable.
 */
final class Email {

	/**
	 * Recipients.
	 *
	 * @var list<string>
	 */
	private $to;

	/**
	 * Subject.
	 *
	 * @var string
	 */
	private $subject;

	/**
	 * Plain-text body.
	 *
	 * @var string
	 */
	private $body;

	/**
	 * Address replies go to, or empty for the sender.
	 *
	 * @var string
	 */
	private $reply_to;

	/**
	 * The iCalendar file to attach, or empty for none.
	 *
	 * @var string
	 */
	private $ics;

	/**
	 * Other files to attach: contents by file name.
	 *
	 * @var array<string, string>
	 */
	private $files = array();

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $to       Recipients.
	 * @param string             $subject  Subject.
	 * @param string             $body     Plain-text body.
	 * @param string             $reply_to Address replies go to, or empty for the sender.
	 * @param string             $ics      The iCalendar file to attach, or empty for none.
	 */
	public function __construct( array $to, string $subject, string $body, string $reply_to = '', string $ics = '' ) {
		$this->to       = $to;
		$this->subject  = $subject;
		$this->body     = $body;
		$this->reply_to = $reply_to;
		$this->ics      = $ics;
	}

	/**
	 * Addresses with duplicates removed, ignoring case; the first spelling of each is kept. Empty ones dropped.
	 *
	 * @param array<int, string> $addresses Addresses.
	 * @return list<string>
	 */
	public static function unique_addresses( array $addresses ): array {
		$unique = array();
		foreach ( $addresses as $address ) {
			$address = trim( (string) $address );
			$key     = strtolower( $address );
			if ( '' !== $address && ! isset( $unique[ $key ] ) ) {
				$unique[ $key ] = $address;
			}
		}

		return array_values( $unique );
	}

	/**
	 * Recipients.
	 *
	 * @return list<string>
	 */
	public function to(): array {
		return $this->to;
	}

	/**
	 * Subject.
	 *
	 * @return string
	 */
	public function subject(): string {
		return $this->subject;
	}

	/**
	 * Plain-text body.
	 *
	 * @return string
	 */
	public function body(): string {
		return $this->body;
	}

	/**
	 * Address replies go to, or empty for the sender.
	 *
	 * @return string
	 */
	public function reply_to(): string {
		return $this->reply_to;
	}

	/**
	 * The iCalendar file to attach, or empty for none.
	 *
	 * @return string
	 */
	public function ics(): string {
		return $this->ics;
	}

	/**
	 * A copy with another file attached.
	 *
	 * @param string $name     File name the recipient sees, such as "bookings.csv". One with the same name is
	 *                         replaced.
	 * @param string $contents File contents.
	 * @return Email
	 */
	public function with_file( string $name, string $contents ): Email {
		$copy                 = clone $this;
		$copy->files[ $name ] = $contents;

		return $copy;
	}

	/**
	 * Files attached besides the iCalendar one: contents by file name.
	 *
	 * @return array<string, string>
	 */
	public function files(): array {
		return $this->files;
	}
}
