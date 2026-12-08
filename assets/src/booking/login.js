/**
 * The login requirement, from the calendar's public config and the account in the widget config. Pure, so it
 * is tested alone. The server enforces the rule; this only decides what the widget shows.
 */

/**
 * The logged-in visitor's details, as the widget config gives them.
 *
 * @param {*} account `account` from the widget config.
 * @return {{name: string, email: string}|null} Null for a guest or anything unreadable.
 */
function readAccount( account ) {
	return account &&
		typeof account.name === 'string' &&
		typeof account.email === 'string'
		? { name: account.name, email: account.email }
		: null;
}

/**
 * Whether the visitor has to log in before they can book.
 *
 * @param {Object|null} calendar The calendar's public config, or null before it arrives.
 * @param {*}           account  `account` from the widget config.
 * @return {boolean} True only on a calendar that requires login, for a guest.
 */
export function needsLogin( calendar, account ) {
	return calendar?.require_login === true && readAccount( account ) === null;
}

/**
 * The name and email to show filled in and locked: the account's, on a calendar that requires login.
 *
 * @param {Object|null} calendar The calendar's public config, or null before it arrives.
 * @param {*}           account  `account` from the widget config.
 * @return {{name: string, email: string}|null} Null when the visitor types their own.
 */
export function lockedDetails( calendar, account ) {
	return calendar?.require_login === true ? readAccount( account ) : null;
}

/**
 * The login page, set to come back to this page afterwards.
 *
 * @param {string} loginUrl `loginUrl` from the widget config.
 * @param {string} here     This page's address.
 * @return {string} Address, or empty when there is no login page to link to.
 */
export function loginLink( loginUrl, here ) {
	if ( typeof loginUrl !== 'string' || loginUrl === '' ) {
		return '';
	}

	let url;

	try {
		url = new URL( loginUrl, here );
	} catch {
		return '';
	}

	url.searchParams.set( 'redirect_to', here.split( '#' )[ 0 ] );

	return url.toString();
}
