/**
 * Date helpers for the booking widget. Slots arrive as UTC ISO strings and are shown in a display timezone the
 * visitor can change, so nothing here uses the browser's local time.
 *
 * Calendar dates (a day in the grid, the first of a month) are "civil" dates: Date objects at midnight UTC,
 * whose UTC fields are the year, month and day. They belong to no timezone; format them with `timeZone: 'UTC'`.
 */

const partFormats = new Map();

/**
 * A formatter for the numeric date parts of an instant in a timezone, cached: building one is slow.
 *
 * @param {string} timeZone IANA timezone.
 * @return {Intl.DateTimeFormat} Formatter.
 */
function partFormat( timeZone ) {
	if ( ! partFormats.has( timeZone ) ) {
		partFormats.set(
			timeZone,
			new Intl.DateTimeFormat( 'en-US', {
				timeZone,
				calendar: 'gregory',
				numberingSystem: 'latn',
				year: 'numeric',
				month: 'numeric',
				day: 'numeric',
			} )
		);
	}

	return partFormats.get( timeZone );
}

/**
 * A civil date.
 *
 * @param {number} year  Year.
 * @param {number} month Month, 0 for January; may overflow into other years.
 * @param {number} day   Day of the month; may overflow into other months.
 * @return {Date} Civil date.
 */
export function civilDate( year, month, day = 1 ) {
	return new Date( Date.UTC( year, month, day ) );
}

/**
 * The date an instant falls on in a timezone.
 *
 * @param {Date}   instant  Instant.
 * @param {string} timeZone IANA timezone.
 * @return {Date} Civil date.
 */
export function zonedDate( instant, timeZone ) {
	const parts = {};

	for ( const { type, value } of partFormat( timeZone ).formatToParts(
		instant
	) ) {
		parts[ type ] = Number( value );
	}

	return civilDate( parts.year, parts.month - 1, parts.day );
}

/**
 * A civil date as `YYYY-MM-DD`.
 *
 * @param {Date} date Civil date.
 * @return {string} Key.
 */
export function dayKey( date ) {
	return date.toISOString().slice( 0, 10 );
}

/**
 * The first of a civil date's month.
 *
 * @param {Date} date Civil date.
 * @return {Date} First of the month.
 */
export function startOfMonth( date ) {
	return civilDate( date.getUTCFullYear(), date.getUTCMonth() );
}

/**
 * The first of the month `offset` months from `month`.
 *
 * @param {Date}   month  First of a month.
 * @param {number} offset Months to move, negative for earlier.
 * @return {Date} First of that month.
 */
export function addMonths( month, offset ) {
	return civilDate( month.getUTCFullYear(), month.getUTCMonth() + offset );
}

/**
 * The weeks of a month for a calendar grid: each week has 7 cells, a civil date for days in the month and null
 * for padding before the first and after the last.
 *
 * @param {Date}   month    First of the month.
 * @param {number} firstDay First day of the week: 0 = Sunday, 1 = Monday.
 * @return {Array<Array<Date|null>>} Weeks.
 */
export function monthGrid( month, firstDay = 1 ) {
	const year = month.getUTCFullYear();
	const index = month.getUTCMonth();
	const days = civilDate( year, index + 1, 0 ).getUTCDate();
	const lead = ( month.getUTCDay() - firstDay + 7 ) % 7;
	const cells = Array( lead ).fill( null );

	for ( let day = 1; day <= days; day++ ) {
		cells.push( civilDate( year, index, day ) );
	}
	while ( cells.length % 7 ) {
		cells.push( null );
	}

	const weeks = [];
	for ( let i = 0; i < cells.length; i += 7 ) {
		weeks.push( cells.slice( i, i + 7 ) );
	}

	return weeks;
}

/**
 * The instants to fetch slots for to fill a month in any timezone: from a day before it starts in UTC to a day
 * after it ends. No timezone is more than 14 hours from UTC, so a day either side covers them all, and the
 * visitor can change timezone without another request.
 *
 * @param {Date} month First of the month.
 * @return {{from: Date, to: Date}} Range, `to` exclusive.
 */
export function fetchRange( month ) {
	const day = 24 * 60 * 60 * 1000;

	return {
		from: new Date( month.getTime() - day ),
		to: new Date( addMonths( month, 1 ).getTime() + day ),
	};
}

/**
 * Where to look for the next free time after a month whose grid showed none: a day before the next month starts
 * in UTC. That is before the next month starts in any timezone, so no date of it is skipped. Every slot from
 * there to the month's end in the display timezone was in the month's fetchRange(), so none can be in this
 * month: the first one found is in a later month, whatever the timezone.
 *
 * @param {Date} month First of the month that had no times.
 * @return {Date} Instant to search from.
 */
export function searchFromAfter( month ) {
	return new Date( addMonths( month, 1 ).getTime() - 24 * 60 * 60 * 1000 );
}

/**
 * The grid day and month a slot starts on in a timezone, for jumping to it.
 *
 * @param {string} start    Slot start, UTC ISO.
 * @param {string} timeZone IANA timezone.
 * @return {{month: Date, day: string}} First of the month, and the day's key.
 */
export function jumpTarget( start, timeZone ) {
	const date = zonedDate( new Date( start ), timeZone );

	return { month: startOfMonth( date ), day: dayKey( date ) };
}

/**
 * Groups slots by the day they start on in a timezone, keeping their order. Only days in `month` are kept.
 *
 * @param {Array<{start: string}>} slots    Slots with UTC ISO starts.
 * @param {Date}                   month    First of the month to keep.
 * @param {string}                 timeZone IANA timezone.
 * @return {Map<string, Array<Object>>} Slots by day key.
 */
export function groupByDay( slots, month, timeZone ) {
	const prefix = dayKey( month ).slice( 0, 8 );
	const days = new Map();

	for ( const slot of slots ) {
		const key = dayKey( zonedDate( new Date( slot.start ), timeZone ) );

		if ( ! key.startsWith( prefix ) ) {
			continue;
		}
		if ( ! days.has( key ) ) {
			days.set( key, [] );
		}
		days.get( key ).push( slot );
	}

	return days;
}

/**
 * The months a visitor may browse: from the one holding the earliest bookable start to the one holding the
 * last moment of the booking window, both in the display timezone.
 *
 * @param {string} bookableFrom  Earliest bookable start, UTC ISO.
 * @param {string} bookableUntil End of the booking window, exclusive, UTC ISO.
 * @param {string} timeZone      IANA timezone.
 * @return {{first: Date, last: Date}} First of each month.
 */
export function bookableMonths( bookableFrom, bookableUntil, timeZone ) {
	const first = startOfMonth(
		zonedDate( new Date( bookableFrom ), timeZone )
	);
	const last = startOfMonth(
		zonedDate( new Date( new Date( bookableUntil ) - 1 ), timeZone )
	);

	return { first, last: last < first ? first : last };
}

/**
 * Whether the browser knows a timezone.
 *
 * @param {string} timeZone Name to check.
 * @return {boolean} Whether it does.
 */
export function isTimezone( timeZone ) {
	if ( typeof timeZone !== 'string' || ! timeZone ) {
		return false;
	}

	try {
		partFormat( timeZone );
		return true;
	} catch {
		return false;
	}
}

/**
 * The timezones to offer, sorted: every one the browser lists, plus any of `extra` it knows but leaves out of
 * the list, such as `UTC` or an older alias like `Asia/Calcutta`.
 *
 * @param {string[]} extra     Timezones that must be offered.
 * @param {string[]} supported The browser's list; defaults to `Intl.supportedValuesOf`, empty where missing.
 * @return {string[]} Timezones.
 */
export function timezoneOptions(
	extra,
	supported = Intl.supportedValuesOf?.( 'timeZone' ) ?? []
) {
	return [
		...new Set( [ ...supported, ...extra.filter( isTimezone ) ] ),
	].sort( ( a, b ) => a.localeCompare( b ) );
}

/**
 * A timezone's name as people read it: `America/New_York` becomes `America/New York`.
 *
 * @param {string} timeZone IANA timezone.
 * @return {string} Name.
 */
export function timezoneLabel( timeZone ) {
	return timeZone.replace( /_/g, ' ' );
}

/**
 * Where a key moves focus in the month grid, following the date picker pattern of the WAI-ARIA Authoring
 * Practices: arrows move a day or a week, Home and End go to the start and end of the week, Page Up and Page
 * Down move a month, keeping the day of the month where it exists.
 *
 * @param {Date}    date     Civil date that has focus.
 * @param {string}  key      `KeyboardEvent.key`.
 * @param {number}  firstDay First day of the week: 0 = Sunday.
 * @param {boolean} rtl      Whether the page runs right to left, which swaps the left and right arrows.
 * @return {Date|null} Civil date to focus, or null when the key doesn't move.
 */
export function moveFocus( date, key, firstDay = 1, rtl = false ) {
	const year = date.getUTCFullYear();
	const month = date.getUTCMonth();
	const day = date.getUTCDate();
	const sinceWeekStart = ( date.getUTCDay() - firstDay + 7 ) % 7;
	const sameDayIn = ( offset ) =>
		civilDate(
			year,
			month + offset,
			Math.min(
				day,
				civilDate( year, month + offset + 1, 0 ).getUTCDate()
			)
		);

	switch ( key ) {
		case 'ArrowLeft':
			return civilDate( year, month, day + ( rtl ? 1 : -1 ) );
		case 'ArrowRight':
			return civilDate( year, month, day + ( rtl ? -1 : 1 ) );
		case 'ArrowUp':
			return civilDate( year, month, day - 7 );
		case 'ArrowDown':
			return civilDate( year, month, day + 7 );
		case 'Home':
			return civilDate( year, month, day - sinceWeekStart );
		case 'End':
			return civilDate( year, month, day + 6 - sinceWeekStart );
		case 'PageUp':
			return sameDayIn( -1 );
		case 'PageDown':
			return sameDayIn( 1 );
		default:
			return null;
	}
}
