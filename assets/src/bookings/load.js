/**
 * Loading every page of a bookings request.
 */

import apiFetch from '@wordpress/api-fetch';

/**
 * Every booking a request matches, following `X-WP-TotalPages`.
 *
 * @param {Function} pathOf The REST path for a page, from 1.
 * @return {Promise<Object[]>} Bookings.
 */
export async function loadAllPages( pathOf ) {
	const bookings = [];
	let page = 1;
	let pages = 1;

	do {
		const response = await apiFetch( {
			path: pathOf( page ),
			parse: false,
		} );
		bookings.push( ...( await response.json() ) );
		pages = Number( response.headers.get( 'X-WP-TotalPages' ) ) || 1;
		page++;
	} while ( page <= pages );

	return bookings;
}

/**
 * A REST error's message, read from the response when apiFetch threw one.
 *
 * @param {Object} e        What apiFetch threw: a parsed error, or a Response.
 * @param {string} fallback Message when there is none.
 * @return {Promise<string>} Message.
 */
export async function loadError( e, fallback ) {
	const body =
		typeof e?.json === 'function' ? await e.json().catch( () => null ) : e;

	return body?.message || fallback;
}
