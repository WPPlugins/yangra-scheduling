/**
 * Cancelling several bookings at once from the list: which rows can be chosen, and what to tell the owner after.
 * Pure, so it is tested alone; the list renders it.
 */

import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Statuses a booking can be cancelled from.
 */
const CANCELLABLE = [ 'confirmed', 'pending' ];

/**
 * Whether a row can be chosen: confirmed or awaiting approval, and not yet started.
 *
 * @param {Object} booking A booking as the list shows it.
 * @param {number} now     Now, in milliseconds.
 * @return {boolean} True when it can be cancelled.
 */
export function isCancellable( booking, now ) {
	return (
		CANCELLABLE.includes( booking.status ) &&
		Date.parse( booking.start ) > now
	);
}

/**
 * The rows on a page that can be chosen.
 *
 * @param {Object[]} bookings The page's bookings.
 * @param {number}   now      Now, in milliseconds.
 * @return {number[]} Their IDs, in list order.
 */
export function selectableIds( bookings, now ) {
	return bookings
		.filter( ( booking ) => isCancellable( booking, now ) )
		.map( ( booking ) => booking.id );
}

/**
 * The selection after "select all" is toggled: every choosable row when not all were chosen, else none.
 *
 * @param {Set<number>} selected   Chosen IDs.
 * @param {number[]}    selectable Choosable IDs on the page.
 * @return {Set<number>} New selection.
 */
export function toggleAll( selected, selectable ) {
	const all =
		selectable.length > 0 &&
		selectable.every( ( id ) => selected.has( id ) );

	return all ? new Set() : new Set( selectable );
}

/**
 * The selection with one row toggled.
 *
 * @param {Set<number>} selected Chosen IDs.
 * @param {number}      id       Row's booking ID.
 * @return {Set<number>} New selection.
 */
export function toggleOne( selected, id ) {
	const next = new Set( selected );

	if ( next.has( id ) ) {
		next.delete( id );
	} else {
		next.add( id );
	}

	return next;
}

/**
 * What to tell the owner after a bulk cancel.
 *
 * @param {Object}              response `{ cancelled, failed, results }` from the route.
 * @param {Map<number, Object>} bookings The page's bookings by ID, to name the ones left alone.
 * @return {{status: string, message: string}} `success` when every one was cancelled, else `warning`.
 */
export function bulkResult( response, bookings ) {
	const total = response.cancelled + response.failed;

	if ( response.failed === 0 ) {
		return {
			status: 'success',
			message: sprintf(
				/* translators: %d: number of bookings. */
				_n(
					'Cancelled %d booking. The visitor and your recipients are being emailed.',
					'Cancelled %d bookings. The visitors and your recipients are being emailed.',
					response.cancelled,
					'yangra-scheduling'
				),
				response.cancelled
			),
		};
	}

	const reasons = response.results
		.filter( ( result ) => ! result.cancelled )
		.map( ( result ) => {
			const booking = bookings.get( result.id );

			return booking
				? sprintf(
						/* translators: 1: visitor's name, 2: date, 3: why it wasn't cancelled, such as "already started". */
						__( '%1$s, %2$s (%3$s)', 'yangra-scheduling' ),
						booking.name,
						booking.date,
						result.message
					)
				: result.message;
		} );

	return {
		status: 'warning',
		message: sprintf(
			/* translators: 1: bookings cancelled, 2: bookings chosen, 3: bookings not cancelled, 4: list of them with why. */
			_n(
				'Cancelled %1$d of %2$d. %3$d couldn’t be cancelled: %4$s.',
				'Cancelled %1$d of %2$d. %3$d couldn’t be cancelled: %4$s.',
				response.failed,
				'yangra-scheduling'
			),
			response.cancelled,
			total,
			response.failed,
			reasons.join( '; ' )
		),
	};
}
