<?php
/**
 * WordPress's personal data exporter and eraser.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Privacy;

use DateTimeZone;
use Yangra\Scheduling\AnswerText;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Clock;
use Yangra\Scheduling\Booking\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Bookings in WordPress's personal data tools (Tools → Export / Erase Personal Data), found by the email they
 * were made with. The export lists each booking with what the visitor gave. The owner's note is left out: it is
 * staff's own record, not something the visitor gave. Erasing anonymizes the bookings (see PrivacyStore).
 */
class PersonalData {

	/**
	 * Key the exporter and eraser are registered under.
	 */
	const ID = 'yangra-scheduling';

	/**
	 * Bookings per page of the export or erasure.
	 */
	const PAGE_SIZE = 50;

	/**
	 * Privacy storage.
	 *
	 * @var PrivacyStore
	 */
	private $privacy;

	/**
	 * Storage, for calendar names and timezones.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Clock.
	 *
	 * @var Clock
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param PrivacyStore $privacy Privacy storage.
	 * @param Storage      $storage Storage, for calendar names and timezones.
	 * @param Clock        $clock   Clock.
	 */
	public function __construct( PrivacyStore $privacy, Storage $storage, Clock $clock ) {
		$this->privacy = $privacy;
		$this->storage = $storage;
		$this->clock   = $clock;
	}

	/**
	 * Adds the exporter to WordPress's list.
	 *
	 * @param mixed $exporters Exporters by key.
	 * @return array<string, mixed>
	 */
	public function register_exporter( $exporters ): array {
		$exporters             = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Yangra Scheduling bookings', 'yangra-scheduling' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser to WordPress's list.
	 *
	 * @param mixed $erasers Erasers by key.
	 * @return array<string, mixed>
	 */
	public function register_eraser( $erasers ): array {
		$erasers             = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Yangra Scheduling bookings', 'yangra-scheduling' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * One page of the export.
	 *
	 * @param string $email Email the request is for.
	 * @param int    $page  Page, from 1.
	 * @return array{data: list<array{group_id: string, group_label: string, group_description: string, item_id: string, data: list<array{name: string, value: string}>}>, done: bool}
	 */
	public function export( $email, $page = 1 ): array {
		$page     = max( 1, (int) $page );
		$bookings = $this->privacy->bookings_by_email( trim( (string) $email ), self::PAGE_SIZE, ( $page - 1 ) * self::PAGE_SIZE );
		$items    = array();

		foreach ( $bookings as $booking ) {
			$items[] = array(
				'group_id'          => 'yangra-scheduling-bookings',
				'group_label'       => __( 'Bookings', 'yangra-scheduling' ),
				'group_description' => __( 'Appointments booked on this site with this email address.', 'yangra-scheduling' ),
				'item_id'           => 'yangra-booking-' . $booking->id(),
				'data'              => $this->fields( $booking ),
			);
		}

		return array(
			'data' => $items,
			'done' => count( $bookings ) < self::PAGE_SIZE,
		);
	}

	/**
	 * One page of the erasure. Erased bookings no longer match the email, so each page takes the next ones and
	 * the page number isn't needed.
	 *
	 * @param string $email Email the request is for.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( $email ): array {
		$erased = $this->privacy->anonymize_bookings_by_email( trim( (string) $email ), self::PAGE_SIZE, $this->clock->now() );

		return array(
			'items_removed'  => $erased > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $erased < self::PAGE_SIZE,
		);
	}

	/**
	 * What the export shows for one booking, leaving out empty fields. Times are in the calendar's timezone.
	 *
	 * @param Booking $booking Booking.
	 * @return list<array{name: string, value: string}>
	 */
	private function fields( Booking $booking ): array {
		$calendar = $this->storage->find_calendar( $booking->calendar_id() );
		$timezone = null === $calendar ? new DateTimeZone( 'UTC' ) : $calendar->timezone();
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T';
		$visitor  = $booking->visitor();
		$consent  = $booking->consent_at();
		$cancel   = $booking->cancelled_at();
		$when     = static function ( \DateTimeImmutable $time ) use ( $format, $timezone ): string {
			return (string) wp_date( $format, $time->getTimestamp(), $timezone );
		};

		$fields = array(
			array( __( 'Calendar', 'yangra-scheduling' ), null === $calendar ? '' : $calendar->name() ),
			array( __( 'Starts', 'yangra-scheduling' ), $when( $booking->start() ) ),
			array( __( 'Ends', 'yangra-scheduling' ), $when( $booking->end() ) ),
			array( __( 'Status', 'yangra-scheduling' ), $booking->is_active() ? __( 'Confirmed', 'yangra-scheduling' ) : __( 'Cancelled', 'yangra-scheduling' ) ),
			array( __( 'Name', 'yangra-scheduling' ), $visitor->name() ),
			array( __( 'Email', 'yangra-scheduling' ), $visitor->email() ),
			array( __( 'Phone', 'yangra-scheduling' ), $visitor->phone() ),
			array( __( 'Notes', 'yangra-scheduling' ), $visitor->notes() ),
		);

		// Answers to the owner's custom fields, under the label the visitor saw.
		foreach ( AnswerText::pairs( $visitor->answers() ) as $pair ) {
			$fields[] = $pair;
		}

		$fields[] = array( __( 'Your timezone', 'yangra-scheduling' ), $visitor->timezone() );
		$fields[] = array( __( 'Booked on', 'yangra-scheduling' ), $when( $booking->created_at() ) );
		$fields[] = array( __( 'Privacy consent given', 'yangra-scheduling' ), null === $consent ? '' : $when( $consent ) );
		$fields[] = array( __( 'Cancelled on', 'yangra-scheduling' ), null === $cancel ? '' : $when( $cancel ) );

		$data = array();
		foreach ( $fields as list( $name, $value ) ) {
			if ( '' !== $value ) {
				$data[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
		}

		return $data;
	}
}
