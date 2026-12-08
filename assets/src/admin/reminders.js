/**
 * A calendar's own reminders as the editor shows them: rows of an amount and a unit, saved as minutes
 * before the appointment.
 */

/**
 * Minutes in each unit.
 */
export const UNITS = { minutes: 1, hours: 60, days: 1440 };

/**
 * A row for an offset, in the largest unit it is a whole number of: 1440 is 1 day, 90 is 90 minutes.
 *
 * @param {number} minutes Minutes before the appointment.
 * @return {{amount: string, unit: string}} Row.
 */
export function toRow( minutes ) {
	if ( minutes > 0 && minutes % UNITS.days === 0 ) {
		return { amount: String( minutes / UNITS.days ), unit: 'days' };
	}
	if ( minutes > 0 && minutes % UNITS.hours === 0 ) {
		return { amount: String( minutes / UNITS.hours ), unit: 'hours' };
	}

	return { amount: String( minutes ), unit: 'minutes' };
}

/**
 * Rows for saved offsets.
 *
 * @param {number[]|undefined} minutes Offsets.
 * @return {Object[]} Rows.
 */
export function toRows( minutes ) {
	return ( minutes ?? [] ).map( toRow );
}

/**
 * A row's offset in minutes, as sent to the server. Anything that isn't a number is sent as typed, so the server
 * can say what is wrong with it.
 *
 * @param {{amount: string, unit: string}} row Row.
 * @return {number|string} Minutes, or the text typed.
 */
export function rowMinutes( row ) {
	const text = String( row.amount ).trim();
	const amount = Number( text );

	if ( text === '' || ! Number.isFinite( amount ) ) {
		return text;
	}

	return Math.round( amount * ( UNITS[ row.unit ] ?? 1 ) * 1000 ) / 1000;
}

/**
 * Every row's offset, in row order.
 *
 * @param {Object[]} rows Rows.
 * @return {Array<number|string>} Offsets.
 */
export function rowsMinutes( rows ) {
	return rows.map( rowMinutes );
}

/**
 * The offset a new reminder starts at: the global one when the calendar has none yet, then a day, then an hour
 * before, then the first whole hour no reminder uses.
 *
 * @param {Array<number|string>} minutes     Offsets so far.
 * @param {number}               globalHours The global reminder's hours.
 * @return {number} Minutes.
 */
export function nextOffset( minutes, globalHours ) {
	const taken = new Set( minutes.map( Number ) );
	const candidates = [ globalHours * 60, UNITS.days, UNITS.hours ];

	for ( const candidate of candidates ) {
		if ( ! taken.has( candidate ) ) {
			return candidate;
		}
	}

	let hours = 2;
	while ( taken.has( hours * 60 ) ) {
		hours++;
	}

	return hours * 60;
}
