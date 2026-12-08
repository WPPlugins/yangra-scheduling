/**
 * Pure helpers for the daily cap field. The server keeps "no cap" as 0; the field shows it empty, so an owner
 * clears the field rather than typing 0.
 */

/**
 * The field's text for a saved cap.
 *
 * @param {number|string|undefined} cap Cap as saved, or as typed.
 * @return {string} Field text: empty for no cap.
 */
export function capToField( cap ) {
	if ( cap === undefined || cap === null ) {
		return '';
	}

	return Number( cap ) === 0 && String( cap ).trim() !== ''
		? ''
		: String( cap );
}

/**
 * The cap to send for the field's text. Anything that isn't blank is passed on as typed, so the server rejects
 * what isn't a whole number with its own message.
 *
 * @param {string} text Field text.
 * @return {number|string} 0 for a blank field, otherwise the text.
 */
export function fieldToCap( text ) {
	return String( text ).trim() === '' ? 0 : text;
}
