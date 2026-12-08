/**
 * Pure helpers for the Notifications tab. The server keeps recipients as a list; the editor shows one per line.
 */

/**
 * The addresses in the textarea, in order, one per line. Blank lines are dropped; the server checks the rest.
 *
 * @param {string} text Textarea value.
 * @return {string[]} Addresses as typed, trimmed.
 */
export function recipientsFromText( text ) {
	return String( text )
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( ( line ) => line !== '' );
}

/**
 * Every message the server gave about the recipients: the list's own, then each bad address's in order.
 *
 * @param {Object} errors Messages by field, such as `notification_emails.2`.
 * @return {string[]} Messages.
 */
export function recipientErrors( errors ) {
	const index = ( key ) => Number( key.split( '.' )[ 1 ] ?? -1 );

	return Object.keys( errors )
		.filter(
			( key ) =>
				key === 'notification_emails' ||
				key.startsWith( 'notification_emails.' )
		)
		.sort( ( a, b ) => index( a ) - index( b ) )
		.map( ( key ) => errors[ key ] );
}
