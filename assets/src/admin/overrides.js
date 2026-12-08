/**
 * Pure helpers for date overrides. An override is `{ date, ranges }`: a "YYYY-MM-DD" date in the calendar's
 * timezone and its `[ start, end ]` ranges, with no ranges meaning closed all day. None of these change what
 * they are given.
 *
 * As in the weekly hours, the server's "24:00" end is "00:00" in the editor.
 */

import { addRange, fromServer, toServer } from './hours';

/**
 * Ranges from the server, ready to edit.
 *
 * @param {Array[]} ranges Ranges from the REST API.
 * @return {Array[]} Ranges with midnight ends as "00:00".
 */
export function rangesFromServer( ranges ) {
	return fromServer( { 1: ranges } )[ 1 ];
}

/**
 * Edited ranges, ready to send.
 *
 * @param {Array[]} ranges Ranges.
 * @return {Array[]} Ranges with midnight ends as "24:00".
 */
export function rangesToServer( ranges ) {
	return toServer( { 1: ranges } )[ 1 ];
}

/**
 * Adds a range: 9:00–17:00 when there are none, otherwise the hour after the last one.
 *
 * @param {Array[]} ranges Ranges.
 * @return {Array[]} New ranges.
 */
export function addOverrideRange( ranges ) {
	return addRange( { 1: ranges }, 1 )[ 1 ];
}

/**
 * A new override's starting state: tomorrow, closed all day.
 *
 * @param {Date} now The current time.
 * @return {Object} `{ date, closed, ranges }`.
 */
export function newOverride( now ) {
	const tomorrow = new Date(
		now.getFullYear(),
		now.getMonth(),
		now.getDate() + 1
	);
	const pad = ( n ) => String( n ).padStart( 2, '0' );

	return {
		date: `${ tomorrow.getFullYear() }-${ pad( tomorrow.getMonth() + 1 ) }-${ pad( tomorrow.getDate() ) }`,
		closed: true,
		ranges: addOverrideRange( [] ),
		isNew: true,
	};
}

/**
 * An override from the server as an editable form.
 *
 * @param {Object} override `{ date, ranges }` from the REST API.
 * @return {Object} `{ date, closed, ranges }`.
 */
export function toForm( override ) {
	const ranges = rangesFromServer( override.ranges );

	return {
		date: override.date,
		closed: ranges.length === 0,
		ranges: ranges.length ? ranges : addOverrideRange( [] ),
		isNew: false,
	};
}

/**
 * The ranges to send for a form: none when it is closed.
 *
 * @param {Object} form `{ closed, ranges }`.
 * @return {Array[]} Ranges for the REST API.
 */
export function formRanges( form ) {
	return form.closed ? [] : rangesToServer( form.ranges );
}

/**
 * An override's hours in words: "Closed", or its ranges such as "09:00–12:00, 13:00–17:00".
 *
 * @param {Array[]} ranges Ranges from the REST API.
 * @param {string}  closed The word for closed, translated.
 * @return {string} Description.
 */
export function describeRanges( ranges, closed ) {
	if ( ranges.length === 0 ) {
		return closed;
	}

	return rangesFromServer( ranges )
		.map( ( [ start, end ] ) => `${ start }–${ end }` )
		.join( ', ' );
}
