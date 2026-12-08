/**
 * Times for Reschedule on the Bookings screen. Pure, so they can be tested without the screen.
 */

/**
 * The local date an instant falls on in a timezone, as `Y-m-d`.
 *
 * @param {string} iso      Instant, ISO 8601.
 * @param {string} timeZone IANA timezone.
 * @return {string} Date, or empty when either is unusable.
 */
export function localDate( iso, timeZone ) {
	try {
		const parts = new Intl.DateTimeFormat( 'en-US', {
			timeZone,
			year: 'numeric',
			month: '2-digit',
			day: '2-digit',
		} ).formatToParts( new Date( iso ) );
		const part = ( type ) =>
			parts.find( ( item ) => item.type === type )?.value ?? '';

		return `${ part( 'year' ) }-${ part( 'month' ) }-${ part( 'day' ) }`;
	} catch {
		return '';
	}
}

/**
 * The open times the booking can move to: every slot on the date but the one it is in.
 *
 * @param {Object[]} slots Slots from the admin slots route, with ISO `start`.
 * @param {string}   from  The booking's current start, ISO.
 * @return {Object[]} Slots.
 */
export function movableSlots( slots, from ) {
	const current = Date.parse( from );

	return slots.filter( ( slot ) => Date.parse( slot.start ) !== current );
}
