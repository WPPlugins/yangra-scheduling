/**
 * Pure helpers for the Rules tab. The server keeps minimum notice in minutes; the editor shows it in the
 * largest unit it divides into evenly, so an hour reads "1 hour", not "60 minutes".
 */

/**
 * Minutes in each unit, largest first.
 */
export const NOTICE_UNITS = {
	days: 1440,
	hours: 60,
	minutes: 1,
};

/**
 * Splits minutes into an amount and the largest unit that holds them exactly. Zero is "0 hours".
 *
 * @param {number|string} minutes Minutes, as saved.
 * @return {{amount: string, unit: string}} Amount as typed into a field, and its unit.
 */
export function splitNotice( minutes ) {
	const value = Number( minutes );

	if ( minutes === '' || ! Number.isInteger( value ) ) {
		return { amount: String( minutes ), unit: 'minutes' };
	}
	if ( value === 0 ) {
		return { amount: '0', unit: 'hours' };
	}

	const unit = Object.keys( NOTICE_UNITS ).find(
		( name ) => value % NOTICE_UNITS[ name ] === 0
	);

	return { amount: String( value / NOTICE_UNITS[ unit ] ), unit };
}

/**
 * Turns an amount in a unit back into minutes. Anything that isn't a whole number of minutes is passed on as
 * typed, so the server rejects it with its own message.
 *
 * @param {string} amount Amount as typed.
 * @param {string} unit   One of NOTICE_UNITS.
 * @return {number|string} Minutes, or the amount unchanged.
 */
export function joinNotice( amount, unit ) {
	const trimmed = String( amount ).trim();
	const minutes = Number( trimmed ) * NOTICE_UNITS[ unit ];

	return trimmed !== '' && Number.isInteger( minutes ) && minutes >= 0
		? minutes
		: amount;
}
