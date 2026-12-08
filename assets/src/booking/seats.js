/**
 * Seat counts shown on group slots.
 */

import { _n, sprintf } from '@wordpress/i18n';

/**
 * The "seats left" note for a time button. One-seat calendars show none: a slot listed there is simply free.
 *
 * @param {number} seatsLeft Seats not yet booked.
 * @param {number} capacity  Seats per slot on the calendar.
 * @return {string} Label, or '' for none.
 */
export function seatsLabel( seatsLeft, capacity ) {
	if ( capacity <= 1 ) {
		return '';
	}

	return sprintf(
		/* translators: %d: number of seats left in a time slot. */
		_n( '%d seat left', '%d seats left', seatsLeft, 'yangra-scheduling' ),
		seatsLeft
	);
}
