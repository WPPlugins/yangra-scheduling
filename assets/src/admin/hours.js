/**
 * Pure helpers for the weekly hours editor. Hours are kept by ISO weekday (1 = Monday … 7 = Sunday) as lists of
 * `[ start, end ]` "HH:MM" pairs. None of these change what they are given.
 *
 * The server writes the end of the day as "24:00", which a time input can't show, so in the editor it is
 * "00:00" as an end time.
 */

export const WEEKDAYS = [ 1, 2, 3, 4, 5, 6, 7 ];

const NEW_DAY = [ '09:00', '17:00' ];

/**
 * ISO weekdays in the order the site's week runs.
 *
 * @param {number} weekStart The site's `start_of_week`: 0 = Sunday … 6 = Saturday.
 * @return {number[]} ISO weekdays.
 */
export function orderedWeekdays( weekStart ) {
	const first = weekStart === 0 ? 7 : weekStart;

	return WEEKDAYS.map( ( offset ) => ( ( first + offset - 2 ) % 7 ) + 1 );
}

/**
 * Hours from the server, ready to edit: every weekday present, midnight ends as "00:00".
 *
 * @param {Object} hours Ranges by weekday, from the REST API.
 * @return {Object} Ranges by weekday.
 */
export function fromServer( hours ) {
	return Object.fromEntries(
		WEEKDAYS.map( ( day ) => [
			day,
			( hours?.[ day ] ?? [] ).map( ( [ start, end ] ) => [
				start,
				end === '24:00' ? '00:00' : end,
			] ),
		] )
	);
}

/**
 * Edited hours, ready to send: midnight ends as "24:00".
 *
 * @param {Object} hours Ranges by weekday.
 * @return {Object} Ranges by weekday.
 */
export function toServer( hours ) {
	return Object.fromEntries(
		Object.entries( hours ).map( ( [ day, ranges ] ) => [
			day,
			ranges.map( ( [ start, end ] ) => [
				start,
				end === '00:00' ? '24:00' : end,
			] ),
		] )
	);
}

/**
 * Adds a range to a weekday: 9:00–17:00 on a closed day, otherwise the hour after the last range.
 *
 * @param {Object} hours Ranges by weekday.
 * @param {number} day   ISO weekday.
 * @return {Object} New hours.
 */
export function addRange( hours, day ) {
	const ranges = hours[ day ] ?? [];
	const last = ranges[ ranges.length - 1 ];
	let range = NEW_DAY;

	if ( last && last[ 1 ] !== '00:00' ) {
		const [ h, m ] = last[ 1 ].split( ':' ).map( Number );
		const end = Math.min( h * 60 + m + 60, 24 * 60 ) % ( 24 * 60 );

		range = [ last[ 1 ], minutesToTime( end ) ];
	}

	return { ...hours, [ day ]: [ ...ranges, range ] };
}

/**
 * Changes the start (0) or end (1) of one range.
 *
 * @param {Object} hours Ranges by weekday.
 * @param {number} day   ISO weekday.
 * @param {number} index Range's position.
 * @param {number} end   0 for the start, 1 for the end.
 * @param {string} value "HH:MM".
 * @return {Object} New hours.
 */
export function updateRange( hours, day, index, end, value ) {
	return {
		...hours,
		[ day ]: hours[ day ].map( ( range, i ) =>
			i === index
				? range.map( ( time, j ) => ( j === end ? value : time ) )
				: range
		),
	};
}

/**
 * Removes one range.
 *
 * @param {Object} hours Ranges by weekday.
 * @param {number} day   ISO weekday.
 * @param {number} index Range's position.
 * @return {Object} New hours.
 */
export function removeRange( hours, day, index ) {
	return {
		...hours,
		[ day ]: hours[ day ].filter( ( range, i ) => i !== index ),
	};
}

/**
 * Whether any error belongs to a tab's fields. A field also covers its sub-fields, such as `weekly_hours.3`.
 *
 * @param {Object}   errors Messages by field, from the REST API.
 * @param {string[]} fields The tab's fields.
 * @return {boolean} Whether the tab has errors.
 */
export function errorsForTab( errors, fields ) {
	return Object.keys( errors ).some( ( key ) =>
		fields.some(
			( field ) => key === field || key.startsWith( `${ field }.` )
		)
	);
}

/**
 * Drops the errors a change may have fixed: those of each changed field, and for `weekly_hours`, those of each
 * weekday whose ranges changed. The rest stay until the next save.
 *
 * @param {Object} errors Messages by field.
 * @param {Object} draft  Draft before the change.
 * @param {Object} patch  Changed settings.
 * @return {Object} Remaining messages by field.
 */
export function clearFixedErrors( errors, draft, patch ) {
	const changed = ( key ) => {
		const parts = key.split( '.' );

		if ( ! ( parts[ 0 ] in patch ) ) {
			return false;
		}

		const [ field, day ] = parts;

		return (
			day === undefined ||
			JSON.stringify( patch[ field ]?.[ day ] ) !==
				JSON.stringify( draft[ field ]?.[ day ] )
		);
	};

	return Object.fromEntries(
		Object.entries( errors ).filter( ( [ key ] ) => ! changed( key ) )
	);
}

/**
 * Formats minutes after midnight as "HH:MM".
 *
 * @param {number} minutes Minutes.
 * @return {string} Time.
 */
function minutesToTime( minutes ) {
	const pad = ( n ) => String( n ).padStart( 2, '0' );

	return `${ pad( Math.floor( minutes / 60 ) ) }:${ pad( minutes % 60 ) }`;
}
