/**
 * Client for the plugin's public REST endpoints. Talks to nothing else.
 */

import { __ } from '@wordpress/i18n';

/**
 * A failed request: `code` is the REST error code, such as `yangra_scheduling_slot_full`, and `data` its data.
 */
export class ApiError extends Error {
	constructor( message, code = '', data = {} ) {
		super( message );
		this.code = code;
		this.data = data;
	}
}

/**
 * Creates a client for one calendar.
 *
 * @param {Object} config            Widget config from the shortcode.
 * @param {string} config.restUrl    Base URL of the yangra/v1 namespace, ending in a slash.
 * @param {string} config.nonce      `wp_rest` nonce.
 * @param {number} config.calendarId Calendar ID.
 * @return {Object} Client.
 */
export function createApi( { restUrl, nonce, calendarId } ) {
	const request = async ( path, { params, body } = {} ) => {
		let url = `${ restUrl }calendars/${ calendarId }${ path }`;

		if ( params ) {
			// With plain permalinks the base already has `?rest_route=`.
			url +=
				( url.includes( '?' ) ? '&' : '?' ) +
				new URLSearchParams( params );
		}

		let response;
		try {
			response = await window.fetch( url, {
				method: body ? 'POST' : 'GET',
				credentials: 'same-origin',
				// Only on POST: an expired nonce would make WordPress refuse even public GETs.
				headers: body
					? {
							'Content-Type': 'application/json',
							'X-WP-Nonce': nonce,
						}
					: {},
				body: body ? JSON.stringify( body ) : undefined,
			} );
		} catch {
			throw new ApiError(
				__(
					'Could not reach the server. Please check your connection and try again.',
					'yangra-scheduling'
				)
			);
		}

		const data = await response.json().catch( () => null );

		if ( ! response.ok ) {
			throw new ApiError(
				data?.message ||
					__(
						'Something went wrong. Please try again.',
						'yangra-scheduling'
					),
				data?.code,
				data?.data
			);
		}

		return data;
	};

	return {
		calendar: () => request( '' ),
		availability: ( from, to ) =>
			request( '/availability', {
				params: { from: from.toISOString(), to: to.toISOString() },
			} ).then( ( data ) => data.slots ),
		// The first open slot at or after `from` in the booking window, or null.
		nextAvailable: ( from ) =>
			request( '/availability/next', {
				params: { from: from.toISOString() },
			} ).then( ( data ) => data.slot ?? null ),
		// `start` is an ISO string from the API; its characters are all safe in a path.
		slotAvailability: ( start ) =>
			request( `/slots/${ start }/availability` ),
		book: ( start, details ) =>
			request( '/bookings', { body: { start, ...details } } ),
	};
}
