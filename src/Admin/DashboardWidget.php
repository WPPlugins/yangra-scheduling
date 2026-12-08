<?php
/**
 * The "Today's bookings" dashboard widget.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Admin;

use DateTimeImmutable;
use Yangra\Scheduling\Agenda\TodayList;
use Yangra\Scheduling\Booking\Booking;
use Yangra\Scheduling\Booking\Calendar;
use Yangra\Scheduling\Booking\CalendarService;
use Yangra\Scheduling\Booking\Clock;
use Yangra\Scheduling\Rest\CalendarAdminController;

defined( 'ABSPATH' ) || exit;

/**
 * Adds "Today's bookings" to the WordPress dashboard for users who may manage bookings: the next few bookings still
 * to come today across every calendar (see TodayList), each linking to its details, then a link to the day view.
 * With none left today, it says so and names the next booking. Server-rendered; no script.
 *
 * What only some editions show is added through filters: `yangra_scheduling_dashboard_booking_note` (HTML after
 * a booking's line, such as a pending marker) and `yangra_scheduling_dashboard_links` (HTML links after the
 * day view's).
 */
class DashboardWidget {

	const ID = 'yangra_scheduling_today';

	/**
	 * Calendars.
	 *
	 * @var CalendarService
	 */
	private $calendars;

	/**
	 * Today's bookings.
	 *
	 * @var TodayList
	 */
	private $today;

	/**
	 * Clock.
	 *
	 * @var Clock
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param CalendarService $calendars Calendars.
	 * @param TodayList       $today     Today's bookings.
	 * @param Clock           $clock     Clock.
	 */
	public function __construct( CalendarService $calendars, TodayList $today, Clock $clock ) {
		$this->calendars = $calendars;
		$this->today     = $today;
		$this->clock     = $clock;
	}

	/**
	 * Adds the widget for users who may manage bookings. Runs on `wp_dashboard_setup`; they can hide it through
	 * Screen Options like any other.
	 *
	 * @return void
	 */
	public function add(): void {
		if ( ! current_user_can( CalendarAdminController::CAPABILITY ) ) {
			return;
		}

		wp_add_dashboard_widget( self::ID, __( 'Today’s bookings', 'yangra-scheduling' ), array( $this, 'render' ) );
	}

	/**
	 * Prints the widget.
	 *
	 * @return void
	 */
	public function render(): void {
		echo $this->html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built escaped in html().
	}

	/**
	 * The widget's content.
	 *
	 * @return string HTML, escaped.
	 */
	public function html(): string {
		$calendars = $this->calendars->all();
		$list      = $this->today->build( $calendars, $this->clock->now() );
		$named     = count( $calendars ) > 1;
		$html      = '';

		if ( array() === $list['shown'] ) {
			$html .= '<p class="yangra-today__empty">' . esc_html__( 'No more bookings today.', 'yangra-scheduling' );
			if ( null !== $list['next'] ) {
				$next  = $list['next'];
				$html .= ' <a href="' . esc_url( BookingsPage::booking_url( $next['booking']->id() ) ) . '">'
					. esc_html(
						sprintf(
							/* translators: %s: date and time of the next booking, such as "Tue 18 Nov, 10:00". */
							__( 'Next: %s', 'yangra-scheduling' ),
							self::next_time( $next['booking'], $next['calendar'] )
						)
					)
					. '</a>';
			}
			$html .= '</p>';
		} else {
			$html .= '<ul class="yangra-today__list">';
			foreach ( $list['shown'] as $entry ) {
				$html .= self::line( $entry['booking'], $entry['calendar'], $named );
			}
			$html .= '</ul>';

			if ( $list['more'] > 0 ) {
				$html .= '<p class="yangra-today__more">' . esc_html(
					sprintf(
						/* translators: %s: number of bookings. */
						_n( 'and %s more today', 'and %s more today', $list['more'], 'yangra-scheduling' ),
						number_format_i18n( $list['more'] )
					)
				) . '</p>';
			}
		}

		$links = array( '<a href="' . esc_url( BookingsPage::day_url() ) . '">' . esc_html__( 'Open day view', 'yangra-scheduling' ) . '</a>' );

		/**
		 * Filters the links under the dashboard widget's list.
		 *
		 * @param string[] $links Links, as HTML.
		 */
		$links = (array) apply_filters( 'yangra_scheduling_dashboard_links', $links );

		$html .= '<p class="yangra-today__links">' . implode( ' | ', array_map( 'wp_kses_post', array_map( 'strval', $links ) ) ) . '</p>';

		return '<div class="yangra-today">' . $html . '</div>';
	}

	/**
	 * One booking's line: time, visitor and, with several calendars, the calendar, linking to its details.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @param bool     $named    Whether to name the calendar.
	 * @return string HTML.
	 */
	private static function line( Booking $booking, Calendar $calendar, bool $named ): string {
		/**
		 * Filters what follows a booking's line in the dashboard widget, such as a status marker.
		 *
		 * @param string  $note    HTML; empty by default.
		 * @param Booking $booking Booking.
		 */
		$note = (string) apply_filters( 'yangra_scheduling_dashboard_booking_note', '', $booking );

		return '<li><a href="' . esc_url( BookingsPage::booking_url( $booking->id() ) ) . '">'
			. '<strong>' . esc_html( self::time( $booking, $calendar ) ) . '</strong> '
			. esc_html( $booking->visitor()->name() )
			. '</a>'
			. ( $named ? ' <span class="yangra-today__calendar">· ' . esc_html( $calendar->name() ) . '</span>' : '' )
			. ( '' === $note ? '' : ' ' . wp_kses_post( $note ) )
			. '</li>';
	}

	/**
	 * A booking's start in its calendar's timezone, in the site's time format, with the timezone's abbreviation
	 * when the calendar's isn't the site's.
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return string
	 */
	private static function time( Booking $booking, Calendar $calendar ): string {
		return self::format( (string) get_option( 'time_format' ), $booking->start(), $calendar );
	}

	/**
	 * The next booking's date and start, such as "Tue 18 Nov, 10:00".
	 *
	 * @param Booking  $booking  Booking.
	 * @param Calendar $calendar Its calendar.
	 * @return string
	 */
	private static function next_time( Booking $booking, Calendar $calendar ): string {
		/* translators: PHP date format for the next booking's day in the dashboard widget, such as "Tue 18 Nov". */
		$day = __( 'D j M', 'yangra-scheduling' );

		return self::format( $day . ', ' . (string) get_option( 'time_format' ), $booking->start(), $calendar );
	}

	/**
	 * Formats a time in a calendar's timezone, adding the timezone's abbreviation when it isn't the site's.
	 *
	 * @param string            $format   PHP date format.
	 * @param DateTimeImmutable $time     Time.
	 * @param Calendar          $calendar Calendar.
	 * @return string
	 */
	private static function format( string $format, DateTimeImmutable $time, Calendar $calendar ): string {
		$timezone = $calendar->timezone();
		$text     = (string) wp_date( $format, $time->getTimestamp(), $timezone );

		if ( $timezone->getName() !== wp_timezone()->getName() ) {
			$text .= ' ' . (string) wp_date( 'T', $time->getTimestamp(), $timezone );
		}

		return $text;
	}
}
