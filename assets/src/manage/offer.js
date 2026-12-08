/**
 * What the manage page offers for rescheduling. Pure, so it can be tested without a page.
 */

import { __ } from '@wordpress/i18n';

/**
 * What to offer for moving a booking.
 *
 * @param {Object} booking Booking from the manage API.
 * @param {string} step    The page's step: only `view` offers anything.
 * @return {string} `button` when the visitor can move it, `note` when the server says why they can't any more,
 *                  or `none`.
 */
export function rescheduleOffer( booking, step ) {
	const active =
		booking?.status === 'confirmed' || booking?.status === 'pending';

	if ( step !== 'view' || ! active ) {
		return 'none';
	}

	if ( booking.can_reschedule ) {
		return 'button';
	}

	return booking.reschedule_note ? 'note' : 'none';
}

/**
 * What the page says once the booking moved.
 *
 * @param {Object} booking The moved booking.
 * @return {string} Message.
 */
export function movedMessage( booking ) {
	return booking?.status === 'pending'
		? __(
				'Your request has moved to the new time. It’s still awaiting approval. We’ve emailed you the details, with a new link to this page: links in earlier emails no longer work.',
				'yangra-scheduling'
			)
		: __(
				'Your booking has moved to the new time. We’ve emailed you the details, with a new link to this page: links in earlier emails no longer work.',
				'yangra-scheduling'
			);
}
