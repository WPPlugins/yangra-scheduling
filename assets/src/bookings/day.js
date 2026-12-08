/**
 * The day view's logic, kept apart from React: where a booking falls on a calendar's day, how overlapping
 * bookings share the width, which hours the grid spans, and the view's state in the screen's URL.
 */

/** Hours the grid always shows, so a quiet day still reads as a working day. */
export const DAY_START_HOUR = 9;
export const DAY_END_HOUR = 17;

const DATE = /^\d{4}-\d{2}-\d{2}$/;
const OFFSET = /^([+-])(\d{2}):(\d{2})$/;
const MINUTES_PER_DAY = 1440;

/**
 * The date and the minutes since midnight of an instant on a timezone's clock.
 *
 * @param {string} iso      Instant, ISO 8601.
 * @param {string} timeZone IANA name, or a fixed offset such as "+05:45" (WordPress allows both).
 * @return {{date: string, minutes: number}} Date ("Y-m-d") and minutes.
 */
export function zoned( iso, timeZone ) {
	const time = Date.parse( iso );
	const offset = OFFSET.exec( timeZone );

	if ( offset ) {
		const sign = offset[ 1 ] === '-' ? -1 : 1;
		const shifted = new Date(
			time +
				sign *
					( Number( offset[ 2 ] ) * 60 + Number( offset[ 3 ] ) ) *
					60000
		);
		return {
			date: shifted.toISOString().slice( 0, 10 ),
			minutes: shifted.getUTCHours() * 60 + shifted.getUTCMinutes(),
		};
	}

	const parts = {};
	new Intl.DateTimeFormat( 'en-US', {
		timeZone,
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
		hourCycle: 'h23',
	} )
		.formatToParts( new Date( time ) )
		.forEach( ( part ) => {
			parts[ part.type ] = part.value;
		} );

	return {
		date: `${ parts.year }-${ parts.month }-${ parts.day }`,
		minutes: ( Number( parts.hour ) % 24 ) * 60 + Number( parts.minute ),
	};
}

/**
 * Today's date on a timezone's clock.
 *
 * @param {string} timeZone Timezone.
 * @param {Date}   [now]    The current time.
 * @return {string} "Y-m-d".
 */
export function todayIn( timeZone, now = new Date() ) {
	return zoned( now.toISOString(), timeZone ).date;
}

/**
 * A date some days away.
 *
 * @param {string} date "Y-m-d".
 * @param {number} days Days to add; negative goes back.
 * @return {string} "Y-m-d".
 */
export function shiftDate( date, days ) {
	const day = new Date( `${ date }T00:00:00Z` );
	day.setUTCDate( day.getUTCDate() + days );
	return day.toISOString().slice( 0, 10 );
}

/**
 * The timezone a booking is placed in: the one given, or, when given a function, the one it returns for the
 * booking, such as its own calendar's.
 *
 * @param {string|Function} timeZone Timezone, or a booking's timezone from the booking.
 * @param {Object}          booking  Booking.
 * @return {string} Timezone.
 */
export function zoneOf( timeZone, booking ) {
	return typeof timeZone === 'function' ? timeZone( booking ) : timeZone;
}

/**
 * An instant's minutes into a day, held to that day: before it is 0, after it is the day's end.
 *
 * @param {string} iso      Instant.
 * @param {string} date     The day, "Y-m-d".
 * @param {string} timeZone Timezone.
 * @return {number} Minutes, 0 to 1440.
 */
function minutesOn( iso, date, timeZone ) {
	const local = zoned( iso, timeZone );

	if ( local.date < date ) {
		return 0;
	}
	if ( local.date > date ) {
		return MINUTES_PER_DAY;
	}
	return local.minutes;
}

/**
 * Lays out a day's bookings. Each one gets its minutes on the day and a lane: bookings that overlap, directly or
 * through others, form a group whose members split the width evenly, each in the leftmost lane free when it starts.
 * The hours widen past the working day, to whole hours, to fit every booking.
 *
 * @param {Object[]}        bookings Bookings from the REST API, with `start` and `end`.
 * @param {string}          date     The day, "Y-m-d".
 * @param {string|Function} timeZone The calendar's timezone, or each booking's from the booking (see `zoneOf`).
 * @return {{startHour: number, endHour: number, items: Object[]}} Hours and `{ booking, start, end, lane, lanes }`
 *                                                                 items, soonest first.
 */
export function layoutDay( bookings, date, timeZone ) {
	const items = bookings
		.map( ( booking ) => {
			const zone = zoneOf( timeZone, booking );
			const start = minutesOn( booking.start, date, zone );
			const end = minutesOn( booking.end, date, zone );
			return {
				booking,
				start,
				end: Math.max( start, end ),
				lane: 0,
				lanes: 1,
			};
		} )
		.sort( ( a, b ) => a.start - b.start || b.end - a.end );

	let group = [];
	let groupEnd = -1;
	let laneEnds = [];

	const close = () => {
		group.forEach( ( item ) => {
			item.lanes = laneEnds.length;
		} );
		group = [];
		laneEnds = [];
	};

	items.forEach( ( item ) => {
		if ( item.start >= groupEnd ) {
			close();
		}

		let lane = laneEnds.findIndex( ( end ) => end <= item.start );
		if ( lane === -1 ) {
			lane = laneEnds.length;
		}
		laneEnds[ lane ] = Math.max( item.end, item.start + 1 );
		item.lane = lane;
		group.push( item );
		groupEnd = Math.max( groupEnd, laneEnds[ lane ] );
	} );
	close();

	let startHour = DAY_START_HOUR;
	let endHour = DAY_END_HOUR;
	items.forEach( ( item ) => {
		startHour = Math.min( startHour, Math.floor( item.start / 60 ) );
		endHour = Math.max( endHour, Math.ceil( item.end / 60 ) );
	} );

	return {
		startHour,
		endHour: Math.min( 24, Math.max( endHour, startHour + 1 ) ),
		items,
	};
}

/**
 * Reads the day view's state from the screen's query string. An absent or malformed date is empty, meaning
 * "today in the calendar's timezone".
 *
 * @param {string} search `window.location.search`.
 * @return {{date: string, calendar: number, hideCancelled: boolean}} State.
 */
export function parseDay( search ) {
	const params = new URLSearchParams( search );
	const date = params.get( 'date' ) || '';

	return {
		date: DATE.test( date ) ? date : '',
		calendar: Math.max( 0, parseInt( params.get( 'calendar' ), 10 ) || 0 ),
		hideCancelled: params.get( 'cancelled' ) === 'hide',
	};
}

/**
 * The query string for the day view with this state, without the leading "&".
 *
 * @param {Object} state State, as `parseDay` returns it.
 * @return {string} Query.
 */
export function dayQuery( state ) {
	const params = new URLSearchParams( { view: 'day' } );

	if ( state.date ) {
		params.set( 'date', state.date );
	}
	if ( state.calendar > 0 ) {
		params.set( 'calendar', String( state.calendar ) );
	}
	if ( state.hideCancelled ) {
		params.set( 'cancelled', 'hide' );
	}

	return params.toString();
}

/**
 * The screen URL for the day view with this state.
 *
 * @param {string} pageUrl The screen's URL.
 * @param {Object} state   State.
 * @return {string} URL.
 */
export function dayUrl( pageUrl, state ) {
	return `${ pageUrl }&${ dayQuery( state ) }`;
}

/**
 * The REST path for one page of a day's bookings.
 *
 * @param {Object} state    State, with a date.
 * @param {number} calendar Calendar ID.
 * @param {number} page     Page, from 1.
 * @param {number} perPage  Bookings per page.
 * @return {string} Path.
 */
export function dayApiPath( state, calendar, page, perPage ) {
	const params = new URLSearchParams( {
		calendar: String( calendar ),
		// `active`: confirmed and pending, leaving out cancelled and rejected.
		status: state.hideCancelled ? 'active' : '',
		from: state.date,
		to: state.date,
		page: String( page ),
		per_page: String( perPage ),
		order: 'asc',
	} );

	return `/yangra/v1/admin/bookings?${ params.toString() }`;
}
