<?php
/**
 * The logged-in user booking.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * The site account a visitor is logged in with. Adapters build it from the current user; BookingService uses
 * it in place of the name and email the visitor typed when a calendar requires login. Immutable.
 */
final class Account {

	/**
	 * User ID.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Name shown for the account.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * The account's email address.
	 *
	 * @var string
	 */
	private $email;

	/**
	 * Constructor.
	 *
	 * @param int    $id    User ID.
	 * @param string $name  Name shown for the account.
	 * @param string $email The account's email address.
	 */
	public function __construct( int $id, string $name, string $email ) {
		$this->id    = $id;
		$this->name  = $name;
		$this->email = $email;
	}

	/**
	 * User ID.
	 *
	 * @return int
	 */
	public function id(): int {
		return $this->id;
	}

	/**
	 * Name shown for the account.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * The account's email address.
	 *
	 * @return string
	 */
	public function email(): string {
		return $this->email;
	}
}
