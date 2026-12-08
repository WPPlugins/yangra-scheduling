/**
 * The pieces of a time grid: the hour ruler, and one day's bookings placed by time and split into lanes. The day
 * view draws one day with them; other views can draw several side by side.
 */

import { __, sprintf } from '@wordpress/i18n';

import { statusLabel } from './status-badge';

/** Grid height of one hour, in pixels. */
export const HOUR_HEIGHT = 80;

/** The shortest a booking is drawn, in pixels, so a short one stays readable. */
const MIN_HEIGHT = 24;

/**
 * The hour lines and labels, from `startHour` to `endHour`.
 *
 * @param {Object} props
 * @param {number} props.startHour First hour shown.
 * @param {number} props.endHour   Hour the grid ends at.
 * @return {Element} Ruler.
 */
export function HourRuler( { startHour, endHour } ) {
	const hours = [];
	for ( let hour = startHour; hour < endHour; hour++ ) {
		hours.push( hour );
	}

	return (
		<ol className="yangra-day__hours" aria-hidden="true">
			{ hours.map( ( hour ) => (
				<li
					key={ hour }
					style={ {
						top: ( hour - startHour ) * HOUR_HEIGHT,
						height: HOUR_HEIGHT,
					} }
				>
					<span>{ formatHour( hour ) }</span>
				</li>
			) ) }
		</ol>
	);
}

/**
 * One day's bookings as links, from `layoutDay`'s items.
 *
 * @param {Object}   props
 * @param {Object[]} props.items          Items from `layoutDay`.
 * @param {number}   props.startHour      The grid's first hour.
 * @param {Function} props.href           A booking's URL from its ID.
 * @param {string}   [props.label]        The list's accessible name, such as the day.
 * @param {boolean}  [props.showCalendar] Whether each booking's name includes its calendar's.
 * @return {Element} Track.
 */
export function DayTrack( { items, startHour, href, label, showCalendar } ) {
	const minuteHeight = HOUR_HEIGHT / 60;

	return (
		<ul className="yangra-day__track" aria-label={ label }>
			{ items.map( ( { booking, start, end, lane, lanes } ) => (
				<li
					key={ booking.id }
					className="yangra-day__slot"
					style={ {
						top: ( start - startHour * 60 ) * minuteHeight,
						height: Math.max(
							( end - start ) * minuteHeight,
							MIN_HEIGHT
						),
						left: `${ ( lane / lanes ) * 100 }%`,
						width: `${ 100 / lanes }%`,
					} }
				>
					<BookingLink
						booking={ booking }
						href={ href }
						showCalendar={ showCalendar }
					/>
				</li>
			) ) }
		</ul>
	);
}

/**
 * A booking as a link, colored by status: its time, name and, unless confirmed, its status. A booking with a
 * `color` (its calendar's) has a stripe of it down its side.
 *
 * @param {Object}   props
 * @param {Object}   props.booking        Booking from the REST API.
 * @param {Function} props.href           A booking's URL from its ID.
 * @param {boolean}  [props.showCalendar] Whether its accessible name includes its calendar's, as when bookings
 *                                        are told apart by their calendar's colour.
 * @return {Element} Link.
 */
export function BookingLink( { booking, href, showCalendar = false } ) {
	const classes = [
		'yangra-day__booking',
		`yangra-day__booking--${ booking.status }`,
	];
	if ( booking.color ) {
		classes.push( 'yangra-day__booking--calendar' );
	}

	return (
		<a
			className={ classes.join( ' ' ) }
			style={
				booking.color
					? { '--yangra-calendar-color': booking.color }
					: undefined
			}
			href={ href( booking.id ) }
			aria-label={
				showCalendar && booking.calendar
					? sprintf(
							/* translators: 1: time range, 2: visitor name, 3: status, 4: calendar name. */
							__( '%1$s, %2$s, %3$s, %4$s', 'yangra-scheduling' ),
							booking.time,
							booking.name,
							statusLabel( booking.status ),
							booking.calendar
						)
					: sprintf(
							/* translators: 1: time range, 2: visitor name, 3: status. */
							__( '%1$s, %2$s, %3$s', 'yangra-scheduling' ),
							booking.time,
							booking.name,
							statusLabel( booking.status )
						)
			}
		>
			<span className="yangra-day__time">{ booking.time }</span>{ ' ' }
			<span className="yangra-day__name">{ booking.name }</span>
			{ booking.status !== 'confirmed' && (
				<>
					{ ' ' }
					<span className="yangra-day__status">
						{ statusLabel( booking.status ) }
					</span>
				</>
			) }
		</a>
	);
}

/**
 * The page's locale, for dates and hours.
 *
 * @return {string|undefined} BCP 47 tag, or undefined for the browser's.
 */
function locale() {
	return document.documentElement.lang || undefined;
}

/**
 * A date formatted in the page's locale, falling back to the browser's when the page's is unknown.
 *
 * @param {string} date    "Y-m-d".
 * @param {Object} options `Intl.DateTimeFormat` options.
 * @return {string} Date.
 */
export function formatDate( date, options ) {
	const day = new Date( `${ date }T00:00:00Z` );
	const all = { ...options, timeZone: 'UTC' };

	try {
		return new Intl.DateTimeFormat( locale(), all ).format( day );
	} catch {
		return new Intl.DateTimeFormat( undefined, all ).format( day );
	}
}

/**
 * A day as words, such as "Monday, January 7, 2030".
 *
 * @param {string} date "Y-m-d".
 * @return {string} Day.
 */
export function formatDay( date ) {
	return formatDate( date, {
		weekday: 'long',
		year: 'numeric',
		month: 'long',
		day: 'numeric',
	} );
}

/**
 * An hour on the ruler, such as "9 AM" or "09".
 *
 * @param {number} hour 0 to 23.
 * @return {string} Hour.
 */
function formatHour( hour ) {
	const options = { hour: 'numeric', timeZone: 'UTC' };
	const time = new Date( Date.UTC( 2000, 0, 1, hour ) );

	try {
		return new Intl.DateTimeFormat( locale(), options ).format( time );
	} catch {
		return new Intl.DateTimeFormat( undefined, options ).format( time );
	}
}
