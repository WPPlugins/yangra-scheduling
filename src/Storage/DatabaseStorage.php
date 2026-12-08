<?php
/**
 * Storage in the plugin's tables.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Storage;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use RuntimeException;
use Throwable;
use Yangra\Scheduling\Agenda\AgendaSource;
use Yangra\Scheduling\Booking\Answer;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\BookingError;
use Yangra\Scheduling\Booking\BookingForm;
use Yangra\Scheduling\Booking\BookingQuery;
use Yangra\Scheduling\Booking\BookingSearch;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarStore;
use Yangra\Scheduling\Booking\CustomField;
use Yangra\Scheduling\Booking\DailyCap;
use Yangra\Scheduling\Booking\ManageToken;
use Yangra\Scheduling\Booking\Storage;
use Yangra\Scheduling\Booking\Visitor;
use Yangra\Scheduling\Privacy\PrivacyStore;
use Yangra\Scheduling\Reports\ReportSource;
use Yangra\Scheduling\Schema;
use wpdb;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; nothing here is cacheable across requests.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from Schema, never input.

/**
 * The booking, calendar, privacy and report storage ports on the plugin's InnoDB tables. Times are stored as UTC
 * DATETIME.
 */
class DatabaseStorage implements Storage, CalendarStore, BookingSearch, PrivacyStore, ReportSource, AgendaSource {

	const DATETIME = 'Y-m-d H:i:s';

	/**
	 * Database.
	 *
	 * @var wpdb
	 */
	protected $db;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db Database. Each connection claims seats independently.
	 */
	public function __construct( wpdb $db ) {
		$this->db = $db;
	}

	/**
	 * Finds a calendar.
	 *
	 * @param int $id Calendar ID.
	 * @return Calendar|null Null when there is no such calendar.
	 */
	public function find_calendar( int $id ): ?Calendar {
		$table = Schema::calendars( $this->db );
		$row   = $this->db->get_row( $this->db->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? $this->calendar( $row ) : null;
	}

	/**
	 * Every calendar.
	 *
	 * @return list<Calendar> In ID order.
	 */
	public function all_calendars(): array {
		$table = Schema::calendars( $this->db );
		$rows  = $this->db->get_results( "SELECT * FROM {$table} ORDER BY id", ARRAY_A );

		return array_map( array( $this, 'calendar' ), (array) $rows );
	}

	/**
	 * Stores a new calendar.
	 *
	 * @param Calendar $calendar Unsaved calendar (ID 0).
	 * @return Calendar The stored calendar with its ID.
	 * @throws RuntimeException When the insert fails.
	 */
	public function insert_calendar( Calendar $calendar ): Calendar {
		$now = gmdate( self::DATETIME );

		$this->db->insert(
			Schema::calendars( $this->db ),
			self::calendar_row( $calendar ) + array(
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		$this->check();

		return $calendar->with_id( (int) $this->db->insert_id );
	}

	/**
	 * Replaces a stored calendar's settings.
	 *
	 * @param Calendar $calendar Calendar with its ID.
	 * @return void
	 * @throws RuntimeException When the update fails.
	 */
	public function update_calendar( Calendar $calendar ): void {
		$this->db->update(
			Schema::calendars( $this->db ),
			self::calendar_row( $calendar ) + array( 'updated_at' => gmdate( self::DATETIME ) ),
			array( 'id' => $calendar->id() ),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);
		$this->check();
	}

	/**
	 * The lowest calendar ID, for embeds that don't name a calendar.
	 *
	 * @return int|null Null when there are no calendars.
	 */
	public function first_calendar_id(): ?int {
		$table = Schema::calendars( $this->db );
		$id    = $this->db->get_var( "SELECT MIN(id) FROM {$table}" );

		return null === $id ? null : (int) $id;
	}

	/**
	 * Every date override of a calendar.
	 *
	 * @param int $calendar_id Calendar ID.
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by date, in date order.
	 */
	public function all_overrides( int $calendar_id ): array {
		$table = Schema::date_overrides( $this->db );

		return self::overrides(
			$this->db->get_results(
				$this->db->prepare( "SELECT override_date, ranges FROM {$table} WHERE calendar_id = %d ORDER BY override_date", $calendar_id ),
				ARRAY_A
			)
		);
	}

	/**
	 * A calendar's date overrides on the dates from `$first` to `$last`, inclusive.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $first       First date, "Y-m-d".
	 * @param string $last        Last date, "Y-m-d".
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by date.
	 */
	public function overrides_between( int $calendar_id, string $first, string $last ): array {
		$table = Schema::date_overrides( $this->db );

		return self::overrides(
			$this->db->get_results(
				$this->db->prepare(
					"SELECT override_date, ranges FROM {$table} WHERE calendar_id = %d AND override_date BETWEEN %s AND %s ORDER BY override_date",
					$calendar_id,
					$first,
					$last
				),
				ARRAY_A
			)
		);
	}

	/**
	 * Adds or replaces the override for one date.
	 *
	 * @param int                               $calendar_id Calendar ID.
	 * @param string                            $date        Date, "Y-m-d".
	 * @param list<array{0: string, 1: string}> $ranges      Ranges; empty closes the date.
	 * @return void
	 * @throws RuntimeException When the query fails.
	 */
	public function save_override( int $calendar_id, string $date, array $ranges ): void {
		$table = Schema::date_overrides( $this->db );
		$now   = gmdate( self::DATETIME );

		$this->db->query(
			$this->db->prepare(
				"INSERT INTO {$table} (calendar_id, override_date, ranges, created_at, updated_at) VALUES (%d, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE ranges = VALUES(ranges), updated_at = VALUES(updated_at)",
				$calendar_id,
				$date,
				(string) wp_json_encode( $ranges ),
				$now,
				$now
			)
		);
		$this->check();
	}

	/**
	 * Removes the override for one date, if there is one.
	 *
	 * @param int    $calendar_id Calendar ID.
	 * @param string $date        Date, "Y-m-d".
	 * @return void
	 * @throws RuntimeException When the query fails.
	 */
	public function delete_override( int $calendar_id, string $date ): void {
		$this->db->delete(
			Schema::date_overrides( $this->db ),
			array(
				'calendar_id'   => $calendar_id,
				'override_date' => $date,
			),
			array( '%d', '%s' )
		);
		$this->check();
	}

	/**
	 * Finds a booking.
	 *
	 * @param int $id Booking ID.
	 * @return Booking|null Null when there is no such booking.
	 */
	public function find_booking( int $id ): ?Booking {
		$table = Schema::bookings( $this->db );
		$row   = $this->db->get_row( $this->db->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? $this->with_answers( array( self::booking( $row ) ) )[0] : null;
	}

	/**
	 * Finds the booking a manage token opens.
	 *
	 * @param string $token_hash ManageToken::hash() of the token.
	 * @return Booking|null Null when no booking has that hash.
	 */
	public function find_booking_by_token_hash( string $token_hash ): ?Booking {
		$table = Schema::bookings( $this->db );
		$row   = $this->db->get_row( $this->db->prepare( "SELECT * FROM {$table} WHERE manage_token_hash = %s LIMIT 1", $token_hash ), ARRAY_A );

		return is_array( $row ) ? $this->with_answers( array( self::booking( $row ) ) )[0] : null;
	}

	/**
	 * Marks an active booking cancelled, recording when and by whom. One UPDATE that matches only while the booking
	 * is active, so of two cancels racing, only one changes a row.
	 *
	 * @param int               $id     Booking ID.
	 * @param DateTimeImmutable $now    When, for its cancelled and updated times.
	 * @param string            $by     Booking::CANCELLED_BY_VISITOR or CANCELLED_BY_OWNER.
	 * @param string            $reason The owner's reason, or empty for none.
	 * @return bool False when there is no such booking, or it was no longer active.
	 * @throws RuntimeException When the query fails.
	 */
	public function cancel_booking( int $id, DateTimeImmutable $now, string $by, string $reason = '' ): bool {
		$table   = Schema::bookings( $this->db );
		$when    = self::to_db( $now );
		$changed = $this->db->query(
			$this->db->prepare(
				"UPDATE {$table} SET status = %s, cancel_reason = %s, cancelled_at = %s, cancelled_by = %s, updated_at = %s
				WHERE id = %d AND status IN ({$this->active_statuses()})",
				Booking::STATUS_CANCELLED,
				$reason,
				$when,
				$by,
				$when,
				$id
			)
		);
		$this->check();

		return 1 === $changed;
	}

	/**
	 * Moves a booking from one status to another, only if it is still in the first. Atomic: of two changes
	 * racing from the same status, one succeeds. Leaving pending records its decided time in the same UPDATE.
	 *
	 * @param int               $id   Booking ID.
	 * @param string            $from Status it must be in.
	 * @param string            $to   Status to give it.
	 * @param DateTimeImmutable $now  When, for its updated time, and its decided time when it leaves pending.
	 * @return bool False when there is no such booking, or it was no longer in `$from`.
	 * @throws RuntimeException When the query fails.
	 */
	public function change_status( int $id, string $from, string $to, DateTimeImmutable $now ): bool {
		$table   = Schema::bookings( $this->db );
		$when    = self::to_db( $now );
		$changed = $this->db->query(
			$this->db->prepare(
				"UPDATE {$table} SET status = %s, updated_at = %s, decided_at = IF(%s = %s, %s, decided_at) WHERE id = %d AND status = %s",
				$to,
				$when,
				$from,
				Booking::STATUS_PENDING,
				$when,
				$id,
				$from
			)
		);
		$this->check();

		return 1 === $changed;
	}

	/**
	 * Replaces a booking's manage token, storing only its hash.
	 *
	 * @param int               $id    Booking ID.
	 * @param string            $token New raw token.
	 * @param DateTimeImmutable $now   When, for its updated time.
	 * @return bool False when there is no such booking.
	 * @throws RuntimeException When the query fails.
	 */
	public function replace_manage_token( int $id, string $token, DateTimeImmutable $now ): bool {
		return $this->update_booking( $id, array( 'manage_token_hash' => ManageToken::hash( $token ) ), $now );
	}

	/**
	 * Sets the owner's note on a booking.
	 *
	 * @param int               $id   Booking ID.
	 * @param string            $note Note, or empty for none.
	 * @param DateTimeImmutable $now  When, for its updated time.
	 * @return bool False when there is no such booking.
	 * @throws RuntimeException When the query fails.
	 */
	public function save_internal_note( int $id, string $note, DateTimeImmutable $now ): bool {
		return $this->update_booking( $id, array( 'internal_note' => $note ), $now );
	}

	/**
	 * One page of the bookings made with an email, oldest first. The column's collation ignores case.
	 *
	 * @param string $email  Email.
	 * @param int    $limit  Most to return.
	 * @param int    $offset How many to skip.
	 * @return list<Booking>
	 * @throws RuntimeException When the query fails.
	 */
	public function bookings_by_email( string $email, int $limit, int $offset ): array {
		$table = Schema::bookings( $this->db );
		$rows  = $this->db->get_results(
			$this->db->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY start_utc, id LIMIT %d OFFSET %d", $email, $limit, $offset ),
			ARRAY_A
		);
		$this->check();

		return $this->with_answers( array_map( array( self::class, 'booking' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Anonymizes up to `$limit` bookings made with an email.
	 *
	 * @param string            $email Email.
	 * @param int               $limit Most to anonymize.
	 * @param DateTimeImmutable $now   When.
	 * @return int How many were anonymized.
	 * @throws RuntimeException When the query fails.
	 */
	public function anonymize_bookings_by_email( string $email, int $limit, DateTimeImmutable $now ): int {
		$table = Schema::bookings( $this->db );

		return $this->anonymize( $this->db->prepare( "SELECT id FROM {$table} WHERE email = %s ORDER BY id LIMIT %d", $email, $limit ), $now );
	}

	/**
	 * Anonymizes every booking that ended before a time and isn't anonymized yet.
	 *
	 * @param DateTimeImmutable $cutoff Bookings ending before this.
	 * @param DateTimeImmutable $now    When.
	 * @return int How many were anonymized.
	 * @throws RuntimeException When the query fails.
	 */
	public function anonymize_bookings_ended_before( DateTimeImmutable $cutoff, DateTimeImmutable $now ): int {
		$table = Schema::bookings( $this->db );

		return $this->anonymize( $this->db->prepare( "SELECT id FROM {$table} WHERE end_utc < %s AND anonymized_at IS NULL", self::to_db( $cutoff ) ), $now );
	}

	/**
	 * Deletes every booking that ended before a time.
	 *
	 * @param DateTimeImmutable $cutoff Bookings ending before this.
	 * @return int How many were deleted.
	 * @throws RuntimeException When the query fails.
	 */
	public function delete_bookings_ended_before( DateTimeImmutable $cutoff ): int {
		$table = Schema::bookings( $this->db );
		$meta  = Schema::booking_meta( $this->db );
		$end   = self::to_db( $cutoff );

		$this->db->query( $this->db->prepare( "DELETE FROM {$meta} WHERE booking_id IN (SELECT id FROM {$table} WHERE end_utc < %s)", $end ) );
		$this->check();

		$deliveries = Schema::webhook_deliveries( $this->db );
		$this->db->query( $this->db->prepare( "DELETE FROM {$deliveries} WHERE booking_id IN (SELECT id FROM {$table} WHERE end_utc < %s)", $end ) );
		$this->check();

		$deleted = $this->db->query( $this->db->prepare( "DELETE FROM {$table} WHERE end_utc < %s", $end ) );
		$this->check();

		return (int) $deleted;
	}

	/**
	 * Anonymizes the bookings a query selects. The placeholders are WordPress's own, as its erase tool writes
	 * for comments.
	 *
	 * @param string            $select Prepared query selecting booking IDs.
	 * @param DateTimeImmutable $now    When.
	 * @return int How many were anonymized.
	 * @throws RuntimeException When a query fails.
	 */
	private function anonymize( string $select, DateTimeImmutable $now ): int {
		$ids = array_map( 'intval', (array) $this->db->get_col( $select ) );
		$this->check();

		if ( array() === $ids ) {
			return 0;
		}

		$table = Schema::bookings( $this->db );
		$when  = self::to_db( $now );
		$list  = implode( ',', $ids );

		// IDs are integers from our own table, so safe to inline.
		$this->db->query(
			$this->db->prepare(
				"UPDATE {$table} SET name = %s, email = %s, phone = '', notes = '', internal_note = '', cancel_reason = '', user_id = NULL,
					manage_token_hash = NULL, anonymized_at = %s, updated_at = %s WHERE id IN ({$list})",
				wp_privacy_anonymize_data( 'text' ),
				wp_privacy_anonymize_data( 'email' ),
				$when,
				$when
			)
		);
		$this->check();

		// Answers to custom fields are the visitor's own words, so they go entirely.
		$meta = Schema::booking_meta( $this->db );
		$this->db->query( "DELETE FROM {$meta} WHERE booking_id IN ({$list})" );
		$this->check();

		// Webhook payloads, which add-ons send, copy the visitor's details, so their log entries go too.
		$deliveries = Schema::webhook_deliveries( $this->db );
		$this->db->query( "DELETE FROM {$deliveries} WHERE booking_id IN ({$list})" );
		$this->check();

		return count( $ids );
	}

	/**
	 * Sets string columns on a booking, and its updated time.
	 *
	 * @param int                   $id      Booking ID.
	 * @param array<string, string> $columns Values by column.
	 * @param DateTimeImmutable     $now     When.
	 * @return bool False when there is no such booking.
	 * @throws RuntimeException When the query fails.
	 */
	private function update_booking( int $id, array $columns, DateTimeImmutable $now ): bool {
		$table = Schema::bookings( $this->db );

		// Asked first: MySQL counts only rows that changed, so an unchanged note would look like a missing booking.
		if ( null === $this->db->get_var( $this->db->prepare( "SELECT id FROM {$table} WHERE id = %d", $id ) ) ) {
			return false;
		}

		$this->db->update(
			$table,
			$columns + array( 'updated_at' => self::to_db( $now ) ),
			array( 'id' => $id ),
			'%s',
			array( '%d' )
		);
		$this->check();

		return true;
	}

	/**
	 * One page of the bookings that match a query, by start, then ID, with their answers to custom fields. A date
	 * filter is applied per calendar, in its own timezone, so bookings on calendars that no longer exist match only
	 * without one.
	 *
	 * @param BookingQuery $query Filters, search and page.
	 * @return array{0: list<Booking>, 1: int} The page, and how many bookings match in all.
	 * @throws RuntimeException When a query fails.
	 */
	public function search_bookings( BookingQuery $query ): array {
		$table                     = Schema::bookings( $this->db );
		list( $conditions, $args ) = $this->search_conditions( $query );
		$order                     = BookingQuery::ORDER_DESC === $query->order() ? 'DESC' : 'ASC';

		$count = "SELECT COUNT(*) FROM {$table} WHERE {$conditions}";
		// prepare() refuses a query with nothing to fill in.
		$total = (int) $this->db->get_var( $args ? $this->db->prepare( $count, $args ) : $count );
		$this->check();

		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table} WHERE {$conditions} ORDER BY start_utc {$order}, id {$order} LIMIT %d OFFSET %d",
				array_merge( $args, array( $query->per_page(), ( $query->page() - 1 ) * $query->per_page() ) )
			),
			ARRAY_A
		);
		$this->check();

		return array( $this->with_answers( array_map( array( self::class, 'booking' ), (array) $rows ) ), $total );
	}

	/**
	 * The WHERE clause, on the bookings table, for a query's filters and search.
	 *
	 * @param BookingQuery $query Query.
	 * @return array{0: string, 1: list<int|string>} Conditions with placeholders, and their values.
	 */
	protected function search_conditions( BookingQuery $query ): array {
		$where = array( '1=1' );
		$args  = array();

		if ( $query->calendar_id() > 0 ) {
			$where[] = 'calendar_id = %d';
			$args[]  = $query->calendar_id();
		}

		if ( BookingQuery::STATUS_ACTIVE === $query->status() ) {
			$where[] = "status IN ({$this->active_statuses()})";
		} elseif ( '' !== $query->status() ) {
			$where[] = 'status = %s';
			$args[]  = $query->status();
		}

		if ( '' !== $query->search() ) {
			$like    = '%' . $this->db->esc_like( $query->search() ) . '%';
			$where[] = '(name LIKE %s OR email LIKE %s)';
			$args[]  = $like;
			$args[]  = $like;
		}

		$from = self::local_date( $query->from_date() );
		$to   = self::local_date( $query->to_date() );
		$zone = $query->timezone();
		if ( null !== $zone && null !== $from ) {
			$where[] = 'start_utc >= %s';
			$args[]  = self::to_db( new DateTimeImmutable( $from, $zone ) );
		}
		if ( null !== $zone && null !== $to ) {
			$where[] = 'start_utc < %s';
			$args[]  = self::to_db( ( new DateTimeImmutable( $to, $zone ) )->modify( '+1 day' ) );
		}
		if ( null === $zone && ( null !== $from || null !== $to ) ) {
			$windows = array();

			foreach ( $this->all_calendars() as $calendar ) {
				if ( $query->calendar_id() > 0 && $calendar->id() !== $query->calendar_id() ) {
					continue;
				}

				$window = array( 'calendar_id = %d' );
				$args[] = $calendar->id();
				if ( null !== $from ) {
					$window[] = 'start_utc >= %s';
					$args[]   = self::to_db( new DateTimeImmutable( $from, $calendar->timezone() ) );
				}
				if ( null !== $to ) {
					$window[] = 'start_utc < %s';
					$args[]   = self::to_db( ( new DateTimeImmutable( $to, $calendar->timezone() ) )->modify( '+1 day' ) );
				}
				$windows[] = '(' . implode( ' AND ', $window ) . ')';
			}

			$where[] = $windows ? '(' . implode( ' OR ', $windows ) . ')' : '1=0';
		}

		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * A "Y-m-d" date, checked.
	 *
	 * @param string $date Date, or empty.
	 * @return string|null The date, or null when empty or not a real date.
	 */
	private static function local_date( string $date ): ?string {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );

		return false !== $parsed && $parsed->format( 'Y-m-d' ) === $date ? $date : null;
	}

	/**
	 * Bookings holding a seat on a calendar whose slot starts in a range.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $from        Range start, inclusive.
	 * @param DateTimeImmutable $to          Range end, exclusive.
	 * @return list<Booking> In start order.
	 */
	public function active_bookings( int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$table = Schema::bookings( $this->db );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table}
				WHERE calendar_id = %d AND start_utc >= %s AND start_utc < %s AND status IN ({$this->active_statuses()})
				ORDER BY start_utc, id",
				$calendar_id,
				self::to_db( $from ),
				self::to_db( $to )
			),
			ARRAY_A
		);

		return array_map( array( self::class, 'booking' ), (array) $rows );
	}

	/**
	 * Every booking a report on a period needs: those created in it, those cancelled in it, and those starting in
	 * it or before the end of what "Coming up" covers. One indexed range per part: `calendar_created`,
	 * `calendar_cancelled` and `calendar_slot`, led by the calendar, or by the list of every calendar's ID.
	 *
	 * @param int|null          $calendar_id Calendar ID, or null for every calendar.
	 * @param DateTimeImmutable $from        Period start, inclusive.
	 * @param DateTimeImmutable $to          Period end, exclusive.
	 * @param DateTimeImmutable $ahead       End of what "Coming up" covers, exclusive.
	 * @return list<Booking>
	 * @throws RuntimeException When the query fails.
	 */
	public function report_bookings( ?int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $ahead ): array {
		$calendar = $this->report_calendars( $calendar_id );
		if ( null === $calendar ) {
			return array();
		}

		$ends  = array(
			'created_at'   => $to,
			'cancelled_at' => $to,
			'start_utc'    => $ahead,
		);
		$parts = array();
		foreach ( $ends as $column => $end ) {
			$parts[] = $this->range( $calendar, $column, $from, $end );
		}

		return $this->union( $parts );
	}

	/**
	 * Bookings approved, rejected or rescheduled in a period, each once: one range per column, each on its own
	 * index (`calendar_decided`, `calendar_rescheduled`).
	 *
	 * @param int|null          $calendar_id Calendar ID, or null for every calendar.
	 * @param DateTimeImmutable $from        Period start, inclusive.
	 * @param DateTimeImmutable $to          Period end, exclusive.
	 * @return list<Booking>
	 */
	public function changed_bookings( ?int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$calendar = $this->report_calendars( $calendar_id );
		if ( null === $calendar ) {
			return array();
		}

		return $this->union(
			array(
				$this->range( $calendar, 'decided_at', $from, $to ),
				$this->range( $calendar, 'rescheduled_at', $from, $to ),
			)
		);
	}

	/**
	 * Bookings awaiting approval that start after an instant, on `calendar_slot`.
	 *
	 * @param int|null          $calendar_id Calendar ID, or null for every calendar.
	 * @param DateTimeImmutable $after       Instant, exclusive.
	 * @return list<Booking>
	 */
	public function report_pending( ?int $calendar_id, DateTimeImmutable $after ): array {
		$calendar = $this->report_calendars( $calendar_id );
		if ( null === $calendar ) {
			return array();
		}

		$table = Schema::bookings( $this->db );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table} WHERE {$calendar} AND start_utc > %s AND status = %s ORDER BY start_utc, id",
				self::to_db( $after ),
				Booking::STATUS_PENDING
			),
			ARRAY_A
		);
		$this->check();

		return array_map( array( self::class, 'booking' ), (array) $rows );
	}

	/**
	 * The calendar condition of a report query. Every calendar is the list of their IDs, not no condition, so each
	 * range still leads its index with `calendar_id` rather than scanning the table. Bookings of deleted calendars
	 * are left out.
	 *
	 * @param int|null $calendar_id Calendar ID, or null for every calendar.
	 * @return string|null SQL, or null when there are no calendars to report on.
	 */
	private function report_calendars( ?int $calendar_id ): ?string {
		if ( null !== $calendar_id ) {
			return $this->db->prepare( 'calendar_id = %d', $calendar_id );
		}

		$ids = array_map(
			static function ( Calendar $calendar ): int {
				return $calendar->id();
			},
			$this->all_calendars()
		);

		return array() === $ids ? null : 'calendar_id IN (' . implode( ',', $ids ) . ')';
	}

	/**
	 * One report range: bookings whose column falls from one instant to another.
	 *
	 * @param string            $calendar Calendar condition, from report_calendars().
	 * @param string            $column   A datetime column: constant, never input.
	 * @param DateTimeImmutable $from     Inclusive.
	 * @param DateTimeImmutable $to       Exclusive.
	 * @return string SQL.
	 */
	private function range( string $calendar, string $column, DateTimeImmutable $from, DateTimeImmutable $to ): string {
		$table = Schema::bookings( $this->db );

		return (string) $this->db->prepare(
			"SELECT * FROM {$table} WHERE {$calendar} AND {$column} >= %s AND {$column} < %s",
			self::to_db( $from ),
			self::to_db( $to )
		);
	}

	/**
	 * Runs report ranges as one query, by start.
	 *
	 * @param string[] $parts SELECTs from range().
	 * @return list<Booking>
	 */
	private function union( array $parts ): array {
		// UNION, not UNION ALL: a booking in several ranges is read once. No parentheses around the parts: SQLite (as
		// WordPress Playground runs) refuses them, and without them ORDER BY still sorts the whole union.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Each part was prepared by range().
		$rows = $this->db->get_results( implode( ' UNION ', $parts ) . ' ORDER BY start_utc, id', ARRAY_A );
		$this->check();

		return array_map( array( self::class, 'booking' ), (array) $rows );
	}

	/**
	 * A calendar's bookings starting in a range, whatever their status, by start. One range on `calendar_slot`.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $from        Range start, inclusive.
	 * @param DateTimeImmutable $to          Range end, exclusive.
	 * @return list<Booking>
	 */
	public function agenda_bookings( int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$table = Schema::bookings( $this->db );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table} WHERE calendar_id = %d AND start_utc >= %s AND start_utc < %s ORDER BY start_utc, id",
				$calendar_id,
				self::to_db( $from ),
				self::to_db( $to )
			),
			ARRAY_A
		);
		$this->check();

		return array_map( array( self::class, 'booking' ), (array) $rows );
	}

	/**
	 * A calendar's pending bookings starting after a moment, on any date, by start.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $after       Only those starting after this.
	 * @return list<Booking>
	 */
	public function pending_bookings( int $calendar_id, DateTimeImmutable $after ): array {
		$table = Schema::bookings( $this->db );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM {$table} WHERE calendar_id = %d AND start_utc > %s AND status = %s ORDER BY start_utc, id",
				$calendar_id,
				self::to_db( $after ),
				Booking::STATUS_PENDING
			),
			ARRAY_A
		);
		$this->check();

		return array_map( array( self::class, 'booking' ), (array) $rows );
	}

	/**
	 * Builds a booking from its row.
	 *
	 * @param array<string, mixed> $row Bookings table row.
	 * @return Booking
	 */
	protected static function booking( array $row ): Booking {
		$booking = ( new Booking(
			(int) $row['id'],
			(int) $row['calendar_id'],
			self::from_db( (string) $row['start_utc'] ),
			self::from_db( (string) $row['end_utc'] ),
			(string) $row['status'],
			new Visitor(
				(string) $row['name'],
				(string) $row['email'],
				(string) $row['visitor_timezone'],
				(string) $row['phone'],
				(string) $row['notes'],
				null !== $row['consent_at']
			),
			self::from_db( (string) $row['created_at'] ),
			null === $row['consent_at'] ? null : self::from_db( (string) $row['consent_at'] ),
			null === $row['user_id'] ? null : (int) $row['user_id']
		) )->with_internal_note( (string) $row['internal_note'] )
			->with_cancel_reason( (string) $row['cancel_reason'] );

		if ( ! empty( $row['anonymized_at'] ) ) {
			$booking = $booking->with_anonymized_at( self::from_db( (string) $row['anonymized_at'] ) );
		}
		if ( ! empty( $row['cancelled_at'] ) ) {
			$booking = $booking->with_cancellation(
				self::from_db( (string) $row['cancelled_at'] ),
				empty( $row['cancelled_by'] ) ? null : (string) $row['cancelled_by']
			);
		}
		if ( ! empty( $row['decided_at'] ) ) {
			$booking = $booking->with_decided_at( self::from_db( (string) $row['decided_at'] ) );
		}
		if ( ! empty( $row['rescheduled_at'] ) ) {
			$booking = $booking->with_rescheduled_at( self::from_db( (string) $row['rescheduled_at'] ) );
		}

		return $booking;
	}

	/**
	 * Counts seats held by active bookings for each slot starting in a range.
	 *
	 * @param int               $calendar_id Calendar ID.
	 * @param DateTimeImmutable $from        Range start, inclusive.
	 * @param DateTimeImmutable $to          Range end, exclusive.
	 * @return array<int, int> Seats taken, keyed by slot start as a Unix timestamp.
	 */
	public function booked_seats( int $calendar_id, DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$table = Schema::bookings( $this->db );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT start_utc, COUNT(*) AS taken FROM {$table}
				WHERE calendar_id = %d AND start_utc >= %s AND start_utc < %s AND status IN ({$this->active_statuses()})
				GROUP BY start_utc",
				$calendar_id,
				self::to_db( $from ),
				self::to_db( $to )
			),
			ARRAY_A
		);

		$taken = array();
		foreach ( (array) $rows as $row ) {
			$taken[ self::from_db( $row['start_utc'] )->getTimestamp() ] = (int) $row['taken'];
		}

		return $taken;
	}

	/**
	 * Stores a booking only if its slot still has a seat, and its day is under the cap when there is one. Locking
	 * the calendar row serializes claims per calendar, so a second claim waits for the first to commit, then counts
	 * its booking.
	 *
	 * @param Booking       $booking   Unsaved booking (ID 0).
	 * @param DailyCap|null $daily_cap The cap on the booking's day, or null for none.
	 * @return Booking|null The stored booking with its ID, or null when the slot is full.
	 * @throws BookingError DUPLICATE when that email already holds an active booking in the slot, or
	 *                      DAILY_CAP_REACHED when the day is at its cap.
	 * @throws Throwable RuntimeException when a query fails, or anything else that interrupts the claim. Nothing
	 *                   is stored: the transaction is rolled back first.
	 */
	public function claim_seat( Booking $booking, ?DailyCap $daily_cap = null ): ?Booking {
		$calendars = Schema::calendars( $this->db );
		$bookings  = Schema::bookings( $this->db );
		$start     = self::to_db( $booking->start() );

		$this->query( 'START TRANSACTION' );

		try {
			$capacity = $this->db->get_var(
				$this->db->prepare( "SELECT capacity FROM {$calendars} WHERE id = %d FOR UPDATE", $booking->calendar_id() )
			);
			$this->check();

			$taken = (int) $this->db->get_var(
				$this->db->prepare(
					"SELECT COUNT(*) FROM {$bookings} WHERE calendar_id = %d AND start_utc = %s AND status IN ({$this->active_statuses()})",
					$booking->calendar_id(),
					$start
				)
			);
			$this->check();

			$this->after_seats_counted();

			if ( null === $capacity || $taken >= (int) $capacity ) {
				$this->query( 'ROLLBACK' );
				return null;
			}

			// The table's collation compares emails without regard to case.
			$same_email = (int) $this->db->get_var(
				$this->db->prepare(
					"SELECT COUNT(*) FROM {$bookings} WHERE calendar_id = %d AND start_utc = %s AND email = %s AND status IN ({$this->active_statuses()})",
					$booking->calendar_id(),
					$start,
					$booking->visitor()->email()
				)
			);
			$this->check();

			if ( $same_email > 0 ) {
				$this->query( 'ROLLBACK' );
				throw new BookingError( BookingError::DUPLICATE );
			}

			if ( null !== $daily_cap ) {
				$on_day = (int) $this->db->get_var(
					$this->db->prepare(
						"SELECT COUNT(*) FROM {$bookings} WHERE calendar_id = %d AND start_utc >= %s AND start_utc < %s AND status IN ({$this->active_statuses()})",
						$booking->calendar_id(),
						self::to_db( $daily_cap->from() ),
						self::to_db( $daily_cap->to() )
					)
				);
				$this->check();

				if ( $on_day >= $daily_cap->limit() ) {
					$this->query( 'ROLLBACK' );
					throw new BookingError( BookingError::DAILY_CAP_REACHED );
				}
			}

			$created = self::to_db( $booking->created_at() );
			$this->db->insert(
				$bookings,
				array(
					'calendar_id'       => $booking->calendar_id(),
					'start_utc'         => $start,
					'end_utc'           => self::to_db( $booking->end() ),
					'status'            => $booking->status(),
					'name'              => $booking->visitor()->name(),
					'email'             => $booking->visitor()->email(),
					'visitor_timezone'  => $booking->visitor()->timezone(),
					'phone'             => $booking->visitor()->phone(),
					'notes'             => $booking->visitor()->notes(),
					'consent_at'        => null === $booking->consent_at() ? null : self::to_db( $booking->consent_at() ),
					'user_id'           => $booking->user_id(),
					'manage_token_hash' => null === $booking->manage_token() ? null : ManageToken::hash( $booking->manage_token() ),
					'created_at'        => $created,
					'updated_at'        => $created,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
			);
			$this->check();
			$id = (int) $this->db->insert_id;

			// In the same transaction, so a booking is never stored without its answers.
			$this->insert_answers( $id, $booking->visitor()->answers() );

			$this->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			$this->db->query( 'ROLLBACK' );
			throw $e;
		}

		return $booking->with_id( $id );
	}

	/**
	 * Moves an active booking to another slot, under the same calendar row lock as claim_seat(), so a move and a
	 * claim for the last seat can't both succeed. The booking's own row is locked and read again inside, so the
	 * checks see it as it is now.
	 *
	 * @param int               $id        Booking ID.
	 * @param DateTimeImmutable $start     New slot start.
	 * @param DateTimeImmutable $end       New slot end.
	 * @param string            $token     New raw manage token.
	 * @param DailyCap|null     $daily_cap The cap on the new slot's day, or null for none.
	 * @param DateTimeImmutable $now       When, for its updated time.
	 * @return Booking|null The booking as stored before the move, or null when the new slot is full.
	 * @throws BookingError BOOKING_NOT_FOUND, NOT_ACTIVE, SAME_SLOT, DUPLICATE or DAILY_CAP_REACHED. Nothing
	 *                      changes.
	 * @throws Throwable RuntimeException when a query fails, or anything else that interrupts the move. The
	 *                   transaction is rolled back first.
	 */
	public function move_booking( int $id, DateTimeImmutable $start, DateTimeImmutable $end, string $token, ?DailyCap $daily_cap, DateTimeImmutable $now ): ?Booking {
		$calendars = Schema::calendars( $this->db );
		$bookings  = Schema::bookings( $this->db );
		$new_start = self::to_db( $start );

		// Read before the transaction: a booking never changes calendar. Inside it, a plain read would fix the
		// snapshot before the lock is held, and the counts below would miss a claim that committed meanwhile.
		$calendar_id = $this->db->get_var( $this->db->prepare( "SELECT calendar_id FROM {$bookings} WHERE id = %d", $id ) );
		$this->check();

		if ( null === $calendar_id ) {
			throw new BookingError( BookingError::BOOKING_NOT_FOUND ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason; callers map it to a message.
		}

		$this->query( 'START TRANSACTION' );

		try {
			// The calendar first, as claim_seat() does, so the two never deadlock. Its lock is the first read in the
			// transaction, so every count after it sees what other claims committed.
			$capacity = $this->db->get_var(
				$this->db->prepare( "SELECT capacity FROM {$calendars} WHERE id = %d FOR UPDATE", (int) $calendar_id )
			);
			$this->check();

			$row = $this->db->get_row( $this->db->prepare( "SELECT * FROM {$bookings} WHERE id = %d FOR UPDATE", $id ), ARRAY_A );
			$this->check();

			if ( ! is_array( $row ) ) {
				throw new BookingError( BookingError::BOOKING_NOT_FOUND );
			}

			$booking = self::booking( $row );

			if ( ! $booking->is_active() ) {
				throw new BookingError( BookingError::NOT_ACTIVE );
			}
			if ( $booking->start()->getTimestamp() === $start->getTimestamp() ) {
				throw new BookingError( BookingError::SAME_SLOT );
			}

			$taken = (int) $this->db->get_var(
				$this->db->prepare(
					"SELECT COUNT(*) FROM {$bookings} WHERE calendar_id = %d AND start_utc = %s AND id <> %d AND status IN ({$this->active_statuses()})",
					$booking->calendar_id(),
					$new_start,
					$id
				)
			);
			$this->check();

			$this->after_seats_counted();

			if ( null === $capacity || $taken >= (int) $capacity ) {
				$this->query( 'ROLLBACK' );
				return null;
			}

			// The table's collation compares emails without regard to case.
			$same_email = (int) $this->db->get_var(
				$this->db->prepare(
					"SELECT COUNT(*) FROM {$bookings} WHERE calendar_id = %d AND start_utc = %s AND email = %s AND id <> %d AND status IN ({$this->active_statuses()})",
					$booking->calendar_id(),
					$new_start,
					$booking->visitor()->email(),
					$id
				)
			);
			$this->check();

			if ( $same_email > 0 ) {
				throw new BookingError( BookingError::DUPLICATE );
			}

			if ( null !== $daily_cap ) {
				$on_day = (int) $this->db->get_var(
					$this->db->prepare(
						"SELECT COUNT(*) FROM {$bookings} WHERE calendar_id = %d AND start_utc >= %s AND start_utc < %s AND id <> %d AND status IN ({$this->active_statuses()})",
						$booking->calendar_id(),
						self::to_db( $daily_cap->from() ),
						self::to_db( $daily_cap->to() ),
						$id
					)
				);
				$this->check();

				if ( $on_day >= $daily_cap->limit() ) {
					throw new BookingError( BookingError::DAILY_CAP_REACHED );
				}
			}

			$this->db->update(
				$bookings,
				array(
					'start_utc'         => $new_start,
					'end_utc'           => self::to_db( $end ),
					'manage_token_hash' => ManageToken::hash( $token ),
					'rescheduled_at'    => self::to_db( $now ),
					'updated_at'        => self::to_db( $now ),
				),
				array( 'id' => $id ),
				'%s',
				array( '%d' )
			);
			$this->check();

			$this->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			$this->db->query( 'ROLLBACK' );
			throw $e;
		}

		return $booking;
	}

	/**
	 * Stores a booking's answers to custom fields, keeping each field's label and type as they are now.
	 *
	 * @param int                $booking_id Booking ID.
	 * @param array<int, Answer> $answers    Answers, in order.
	 * @return void
	 * @throws RuntimeException When an insert fails.
	 */
	private function insert_answers( int $booking_id, array $answers ): void {
		foreach ( $answers as $answer ) {
			$this->db->insert(
				Schema::booking_meta( $this->db ),
				array(
					'booking_id' => $booking_id,
					'field_key'  => $answer->key(),
					'label'      => $answer->label(),
					'type'       => $answer->type(),
					'value'      => $answer->value(),
				),
				array( '%d', '%s', '%s', '%s', '%s' )
			);
			$this->check();
		}
	}

	/**
	 * The same bookings with their answers to custom fields, read in one query.
	 *
	 * @param array<int, Booking> $bookings Bookings.
	 * @return list<Booking>
	 * @throws RuntimeException When the query fails.
	 */
	private function with_answers( array $bookings ): array {
		if ( array() === $bookings ) {
			return array();
		}

		$table = Schema::booking_meta( $this->db );
		$ids   = implode(
			',',
			array_map(
				static function ( Booking $booking ): int {
					return $booking->id();
				},
				$bookings
			)
		);

		// IDs are integers from our own table, so safe to inline.
		$rows = $this->db->get_results( "SELECT booking_id, field_key, label, type, value FROM {$table} WHERE booking_id IN ({$ids}) ORDER BY id", ARRAY_A );
		$this->check();

		$answers = array();
		foreach ( (array) $rows as $row ) {
			$answers[ (int) $row['booking_id'] ][] = new Answer( (string) $row['field_key'], (string) $row['label'], (string) $row['type'], (string) $row['value'] );
		}

		return array_map(
			static function ( Booking $booking ) use ( $answers ): Booking {
				return isset( $answers[ $booking->id() ] ) ? $booking->with_answers( $answers[ $booking->id() ] ) : $booking;
			},
			$bookings
		);
	}

	/**
	 * Runs between counting a slot's seats and inserting, while the calendar row is locked. Does nothing;
	 * tests override it to widen the window two racing claims could slip through without the lock.
	 *
	 * @return void
	 */
	protected function after_seats_counted(): void {
	}

	/**
	 * Builds a calendar from its row.
	 *
	 * @param array<string, mixed> $row Calendars table row.
	 * @return Calendar
	 */
	private function calendar( array $row ): Calendar {
		try {
			$timezone = new DateTimeZone( (string) $row['timezone'] );
		} catch ( Exception $e ) {
			$timezone = new DateTimeZone( 'UTC' );
		}

		$hours        = json_decode( (string) $row['weekly_hours'], true );
		$weekly_hours = array();
		foreach ( is_array( $hours ) ? $hours : array() as $weekday => $ranges ) {
			foreach ( (array) $ranges as $range ) {
				if ( is_array( $range ) && isset( $range[0], $range[1] ) ) {
					$weekly_hours[ (int) $weekday ][] = array( (string) $range[0], (string) $range[1] );
				}
			}
		}

		return new Calendar(
			(int) $row['id'],
			(string) $row['name'],
			(string) $row['description'],
			$timezone,
			(int) $row['slot_minutes'],
			(int) $row['buffer_minutes'],
			(int) $row['capacity'],
			$weekly_hours,
			(int) $row['notice_minutes'],
			(int) $row['window_days'],
			new BookingForm( self::mode( $row['phone_field'] ), self::mode( $row['notes_field'] ), (bool) (int) $row['consent'], self::custom_fields( $row['form_fields'] ?? null ) ),
			(bool) (int) $row['require_login'],
			self::emails( $row['notification_emails'] ),
			(bool) (int) $row['allow_cancel'],
			(int) $row['cancel_cutoff_hours'],
			(int) $row['daily_cap'],
			(bool) (int) $row['require_approval'],
			(bool) (int) $row['allow_reschedule'],
			(bool) (int) ( $row['daily_agenda'] ?? 1 ),
			self::agenda_time( $row['agenda_time'] ?? null ),
			in_array( $row['report_cadence'] ?? null, Calendar::REPORT_CADENCES, true ) ? (string) $row['report_cadence'] : Calendar::REPORT_WEEKLY,
			(bool) (int) ( $row['report_admin'] ?? 0 ),
			self::reminder_minutes( $row['reminder_minutes'] ?? null ),
			self::email_templates( $row['email_templates'] ?? null ),
			in_array( $row['after_booking'] ?? null, Calendar::AFTER_BOOKING, true ) ? (string) $row['after_booking'] : Calendar::AFTER_CONFIRMATION,
			(string) ( $row['after_booking_text'] ?? '' ),
			(string) ( $row['after_booking_url'] ?? '' ),
			self::color( $row['color'] ?? null, (int) $row['id'] ),
			max( 0, (int) ( $row['booking_page_id'] ?? 0 ) )
		);
	}

	/**
	 * Notification addresses from their column.
	 *
	 * @param mixed $value Column value: a JSON list, or null.
	 * @return list<string>
	 */
	private static function emails( $value ): array {
		$emails = json_decode( (string) $value, true );

		return is_array( $emails ) ? array_values( array_filter( $emails, 'is_string' ) ) : array();
	}

	/**
	 * Custom form fields from their column, skipping any entry that isn't a whole field.
	 *
	 * @param mixed $value Column value: a JSON list, or null.
	 * @return list<CustomField>
	 */
	private static function custom_fields( $value ): array {
		$entries = json_decode( (string) $value, true );
		$fields  = array();

		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['key'], $entry['type'], $entry['label'] )
				|| ! in_array( $entry['type'], CustomField::TYPES, true ) ) {
				continue;
			}

			$fields[] = new CustomField(
				(string) $entry['key'],
				(string) $entry['type'],
				(string) $entry['label'],
				(string) ( $entry['help'] ?? '' ),
				! empty( $entry['required'] ),
				array_values( array_map( 'strval', (array) ( $entry['options'] ?? array() ) ) )
			);
		}

		return $fields;
	}

	/**
	 * A form field mode from its column, falling back to optional for anything unknown.
	 *
	 * @param mixed $value Column value.
	 * @return string One of BookingForm::MODES.
	 */
	private static function mode( $value ): string {
		return in_array( $value, BookingForm::MODES, true ) ? (string) $value : BookingForm::OPTIONAL;
	}

	/**
	 * A daily agenda time from its column, or 07:00 when it isn't one.
	 *
	 * @param mixed $value Column value.
	 * @return string "H:i".
	 */
	private static function agenda_time( $value ): string {
		return is_string( $value ) && preg_match( Calendar::AGENDA_TIME_PATTERN, $value ) ? $value : Calendar::DEFAULT_AGENDA_TIME;
	}

	/**
	 * A calendar's own reminder offsets from their column, skipping anything that isn't a positive whole number.
	 *
	 * @param mixed $value Column value: a JSON list of minutes, or null.
	 * @return list<int>
	 */
	private static function reminder_minutes( $value ): array {
		$entries = json_decode( (string) $value, true );
		$minutes = array();

		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			if ( is_int( $entry ) && $entry > 0 ) {
				$minutes[] = $entry;
			}
		}

		return array_values( array_unique( $minutes ) );
	}

	/**
	 * A calendar's own email templates from their column, skipping unknown kinds and entries that aren't whole.
	 *
	 * @param mixed $value Column value: a JSON object of `{ subject, body }` by kind, or null.
	 * @return array<string, array{subject: string, body: string}>
	 */
	private static function email_templates( $value ): array {
		$entries   = json_decode( (string) $value, true );
		$templates = array();

		foreach ( is_array( $entries ) ? $entries : array() as $kind => $entry ) {
			if ( in_array( $kind, Calendar::EMAIL_KINDS, true ) && is_array( $entry )
				&& isset( $entry['subject'], $entry['body'] ) && is_string( $entry['subject'] ) && is_string( $entry['body'] ) ) {
				$templates[ (string) $kind ] = array(
					'subject' => $entry['subject'],
					'body'    => $entry['body'],
				);
			}
		}

		return $templates;
	}

	/**
	 * A calendar's colour from its column. One that isn't "#rrggbb", which the upgrade to schema 25 fills, gets a
	 * palette colour by ID, so calendars still differ.
	 *
	 * @param mixed $value Column value.
	 * @param int   $id    Calendar ID.
	 * @return string
	 */
	private static function color( $value, int $id ): string {
		$color = strtolower( (string) $value );

		return preg_match( Calendar::COLOR_PATTERN, $color ) ? $color : Calendar::PALETTE[ max( 0, $id - 1 ) % count( Calendar::PALETTE ) ];
	}

	/**
	 * Date overrides from their rows.
	 *
	 * @param mixed $rows Date overrides table rows with `override_date` and `ranges`.
	 * @return array<string, list<array{0: string, 1: string}>> Ranges by date.
	 */
	private static function overrides( $rows ): array {
		$overrides = array();

		foreach ( (array) $rows as $row ) {
			$ranges = json_decode( (string) $row['ranges'], true );
			$date   = (string) $row['override_date'];

			$overrides[ $date ] = array();
			foreach ( is_array( $ranges ) ? $ranges : array() as $range ) {
				if ( is_array( $range ) && isset( $range[0], $range[1] ) ) {
					$overrides[ $date ][] = array( (string) $range[0], (string) $range[1] );
				}
			}
		}

		return $overrides;
	}

	/**
	 * A calendar's settings as calendars table columns, in the order the insert and update formats list them.
	 *
	 * @param Calendar $calendar Calendar.
	 * @return array<string, int|string>
	 */
	private static function calendar_row( Calendar $calendar ): array {
		return array(
			'name'                => $calendar->name(),
			'description'         => $calendar->description(),
			'timezone'            => $calendar->timezone()->getName(),
			'slot_minutes'        => $calendar->slot_minutes(),
			'buffer_minutes'      => $calendar->buffer_minutes(),
			'capacity'            => $calendar->capacity(),
			'weekly_hours'        => (string) wp_json_encode( (object) $calendar->weekly_hours() ),
			'notice_minutes'      => $calendar->notice_minutes(),
			'window_days'         => $calendar->window_days(),
			'phone_field'         => $calendar->form()->phone(),
			'notes_field'         => $calendar->form()->notes(),
			'consent'             => $calendar->form()->consent() ? 1 : 0,
			'require_login'       => $calendar->requires_login() ? 1 : 0,
			'notification_emails' => (string) wp_json_encode( $calendar->notification_emails() ),
			'allow_cancel'        => $calendar->allows_cancel() ? 1 : 0,
			'cancel_cutoff_hours' => $calendar->cancel_cutoff_hours(),
			'daily_cap'           => $calendar->daily_cap(),
			'require_approval'    => $calendar->requires_approval() ? 1 : 0,
			'allow_reschedule'    => $calendar->allows_reschedule() ? 1 : 0,
			'form_fields'         => (string) wp_json_encode(
				array_map(
					static function ( CustomField $field ): array {
						return $field->to_array();
					},
					$calendar->form()->fields()
				)
			),
			'daily_agenda'        => $calendar->sends_daily_agenda() ? 1 : 0,
			'agenda_time'         => $calendar->agenda_time(),
			'report_cadence'      => $calendar->report_cadence(),
			'report_admin'        => $calendar->reports_to_admin() ? 1 : 0,
			'reminder_minutes'    => (string) wp_json_encode( $calendar->reminder_minutes() ),
			'email_templates'     => (string) wp_json_encode( (object) $calendar->email_templates() ),
			'after_booking'       => $calendar->after_booking(),
			'after_booking_text'  => $calendar->after_booking_text(),
			'after_booking_url'   => $calendar->after_booking_url(),
			'color'               => $calendar->color(),
			'booking_page_id'     => $calendar->booking_page_id(),
		);
	}

	/**
	 * Active statuses as a quoted SQL list. They are constants, so safe to inline.
	 *
	 * @return string
	 */
	private function active_statuses(): string {
		return "'" . implode( "','", Booking::ACTIVE_STATUSES ) . "'";
	}

	/**
	 * Runs a statement that returns no rows.
	 *
	 * @param string $sql Statement.
	 * @return void
	 * @throws RuntimeException When it fails.
	 */
	protected function query( string $sql ): void {
		$this->db->query( $sql );
		$this->check();
	}

	/**
	 * Throws if the last query failed.
	 *
	 * @return void
	 * @throws RuntimeException When it failed.
	 */
	protected function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Yangra Scheduling database error: ' . $this->db->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- For logs, never shown.
		}
	}

	/**
	 * Formats a time for a UTC DATETIME column.
	 *
	 * @param DateTimeImmutable $time Time.
	 * @return string
	 */
	protected static function to_db( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::DATETIME );
	}

	/**
	 * Reads a UTC DATETIME column.
	 *
	 * @param string $value Column value.
	 * @return DateTimeImmutable
	 */
	private static function from_db( string $value ): DateTimeImmutable {
		return new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) );
	}
}
