/**
 * The bookings list's filters, kept in the screen's URL so a reload or the back button returns to the same list.
 */

/**
 * Statuses the list can be filtered by.
 */
const STATUSES = [ 'confirmed', 'pending', 'cancelled', 'rejected' ];

/**
 * Filters a list starts with: upcoming bookings, soonest first.
 *
 * @param {string} today Today's date, "Y-m-d".
 * @return {Object} Filters.
 */
export function defaultFilters( today ) {
	return {
		calendar: 0,
		status: '',
		from: today,
		to: '',
		search: '',
		page: 1,
		order: 'asc',
	};
}

const DATE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Reads the filters from the screen's query string. Anything missing or malformed takes its default; an empty
 * `from` in the URL means no start date, so "all dates" survives a reload.
 *
 * @param {string} search `window.location.search`.
 * @param {string} today  Today's date, "Y-m-d".
 * @return {Object} Filters.
 */
export function parseFilters( search, today ) {
	const params = new URLSearchParams( search );
	const filters = defaultFilters( today );
	const number = ( name ) =>
		Math.max( 0, parseInt( params.get( name ), 10 ) || 0 );

	filters.calendar = number( 'calendar' );
	filters.page = Math.max( 1, number( 'paged' ) );

	if ( STATUSES.includes( params.get( 'status' ) ) ) {
		filters.status = params.get( 'status' );
	}
	if ( params.has( 'from' ) ) {
		filters.from = DATE.test( params.get( 'from' ) )
			? params.get( 'from' )
			: '';
	}
	if ( DATE.test( params.get( 'to' ) || '' ) ) {
		filters.to = params.get( 'to' );
	}
	filters.search = ( params.get( 's' ) || '' ).trim();
	filters.order = params.get( 'order' ) === 'desc' ? 'desc' : 'asc';

	return filters;
}

/**
 * The screen URL for a list with these filters. Defaults are left out, except `from`, whose empty value means
 * "no start date".
 *
 * @param {string} pageUrl The screen's URL.
 * @param {Object} filters Filters.
 * @param {string} today   Today's date, "Y-m-d".
 * @return {string} URL.
 */
export function listUrl( pageUrl, filters, today ) {
	const params = new URLSearchParams();

	if ( filters.calendar > 0 ) {
		params.set( 'calendar', String( filters.calendar ) );
	}
	if ( filters.status ) {
		params.set( 'status', filters.status );
	}
	if ( filters.from !== today ) {
		params.set( 'from', filters.from );
	}
	if ( filters.to ) {
		params.set( 'to', filters.to );
	}
	if ( filters.search ) {
		params.set( 's', filters.search );
	}
	if ( filters.order === 'desc' ) {
		params.set( 'order', 'desc' );
	}
	if ( filters.page > 1 ) {
		params.set( 'paged', String( filters.page ) );
	}

	const query = params.toString();
	return query ? `${ pageUrl }&${ query }` : pageUrl;
}

/**
 * The REST path that lists bookings with these filters.
 *
 * @param {Object} filters Filters.
 * @param {number} perPage Bookings per page.
 * @return {string} Path.
 */
export function apiPath( filters, perPage ) {
	const params = new URLSearchParams( {
		calendar: String( filters.calendar ),
		status: filters.status,
		from: filters.from,
		to: filters.to,
		search: filters.search,
		page: String( filters.page ),
		per_page: String( perPage ),
		order: filters.order,
	} );

	return `/yangra/v1/admin/bookings?${ params.toString() }`;
}

/**
 * The screen URL of the view a booking was opened from: the booking's URL without the booking.
 *
 * @param {string} pageUrl The screen's URL.
 * @param {string} search  The booking's `window.location.search`.
 * @return {string} URL.
 */
export function viewUrl( pageUrl, search ) {
	const params = new URLSearchParams( search );
	[ 'page', 'booking', 'added' ].forEach( ( name ) => params.delete( name ) );

	const query = params.toString();
	return query ? `${ pageUrl }&${ query }` : pageUrl;
}
