/**
 * The Reports screen's state, kept in its URL as `&period=week&start=Y-m-d` (and `&end=Y-m-d` for a custom range,
 * `&calendar=<id>` or `&calendar=all`) so a report can be linked to, and the REST and Bookings links built from it.
 */

const DATE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Every calendar together, as the screen's state and URL name it.
 */
export const ALL_CALENDARS = 'all';

/**
 * Reads the screen's state from its query string. A missing or malformed `start` means the default period (the
 * last complete one), `calendar` 0 means the first calendar, and a period kind not offered means a week.
 *
 * @param {string}   search  `window.location.search`.
 * @param {string[]} periods Period kinds offered.
 * @return {{kind: string, start: string, end: string, calendar: (number|string)}} State.
 */
export function parseReport( search, periods = [ 'week' ] ) {
	const params = new URLSearchParams( search );
	const start = params.get( 'start' ) || '';
	const end = params.get( 'end' ) || '';
	const kind = periods.includes( params.get( 'period' ) )
		? params.get( 'period' )
		: 'week';
	const calendar =
		params.get( 'calendar' ) === ALL_CALENDARS
			? ALL_CALENDARS
			: Math.max( 0, parseInt( params.get( 'calendar' ), 10 ) || 0 );
	const custom = kind === 'custom' && DATE.test( start ) && DATE.test( end );

	if ( kind === 'custom' && ! custom ) {
		return { kind: 'week', start: '', end: '', calendar };
	}

	return {
		kind,
		start: DATE.test( start ) ? start : '',
		end: custom ? end : '',
		calendar,
	};
}

/**
 * The screen URL for a period.
 *
 * @param {string} pageUrl The screen's URL.
 * @param {Object} state   `{ kind, start, end, calendar }`.
 * @return {string} URL.
 */
export function reportUrl( pageUrl, state ) {
	const params = new URLSearchParams();

	if ( state.calendar === ALL_CALENDARS || state.calendar > 0 ) {
		params.set( 'calendar', String( state.calendar ) );
	}
	if ( state.start ) {
		params.set( 'period', state.kind || 'week' );
		params.set( 'start', state.start );
		if ( state.kind === 'custom' ) {
			params.set( 'end', state.end );
		}
	}

	const query = params.toString();
	return query ? `${ pageUrl }&${ query }` : pageUrl;
}

/**
 * The REST path for a report.
 *
 * @param {(number|string)} calendar Calendar ID, or ALL_CALENDARS.
 * @param {Object}          state    `{ kind, start, end }`; an empty start is the default period.
 * @return {string} Path.
 */
export function reportApiPath( calendar, state ) {
	const params = new URLSearchParams( {
		calendar: calendar === ALL_CALENDARS ? '0' : String( calendar ),
		period: state.kind || 'week',
	} );
	if ( state.start ) {
		params.set( 'start', state.start );
	}
	if ( state.kind === 'custom' && state.end ) {
		params.set( 'end', state.end );
	}

	return `/yangra/v1/admin/reports?${ params.toString() }`;
}

/**
 * The Bookings list showing a period's bookings on a calendar, for "and N more".
 *
 * @param {string}          bookingsUrl The Bookings screen's URL.
 * @param {(number|string)} calendar    Calendar ID, or ALL_CALENDARS.
 * @param {Object}          period      `{ start, end }`, inclusive dates.
 * @return {string} URL.
 */
export function bookingsListUrl( bookingsUrl, calendar, period ) {
	const params = new URLSearchParams();
	if ( calendar !== ALL_CALENDARS ) {
		params.set( 'calendar', String( calendar ) );
	}
	params.set( 'from', period.start );
	params.set( 'to', period.end );

	return `${ bookingsUrl }&${ params.toString() }`;
}

/**
 * A cancel rate as a whole percentage, or a dash when there's none.
 *
 * @param {?number} rate Cancellations ÷ new bookings, or null.
 * @return {string} Text.
 */
export function formatRate( rate ) {
	if ( rate === null || rate === undefined ) {
		return '—';
	}

	return `${ Math.round( rate * 100 ) }%`;
}
