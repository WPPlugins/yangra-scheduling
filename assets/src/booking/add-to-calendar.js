/**
 * "Add to your calendar": a confirmed booking's calendar file to download, and links that open Google Calendar
 * or Outlook.com with the event filled in. The links only navigate the visitor's own browser; the plugin itself
 * calls nothing outside the site. The file comes from the plugin, the same one the confirmation email attaches,
 * with the manage token sent in the request body, never in a URL.
 *
 * Used by the widget's success screen and by the manage page.
 */

import { __, sprintf } from '@wordpress/i18n';

import { el } from './dom';

/**
 * The token in a manage link's fragment, such as `#abc…`.
 *
 * @param {string} hash A link's fragment, as `location.hash` gives it.
 * @return {string} Token, or empty.
 */
export function tokenFromHash( hash ) {
	try {
		return decodeURIComponent( String( hash ).replace( /^#/, '' ) ).trim();
	} catch {
		return '';
	}
}

/**
 * The token in a whole manage link.
 *
 * @param {string} url Manage link.
 * @return {string} Token, or empty.
 */
export function tokenFromUrl( url ) {
	const at = String( url ).indexOf( '#' );

	return at === -1 ? '' : tokenFromHash( String( url ).slice( at ) );
}

/**
 * A time in UTC as calendar links write it, such as `20261103T031500Z`.
 *
 * @param {string} iso ISO 8601 time.
 * @return {string} Time.
 */
export function compactUtc( iso ) {
	return new Date( iso )
		.toISOString()
		.replace( /\.\d{3}Z$/, 'Z' )
		.replace( /[-:]/g, '' );
}

/**
 * A query string, every value percent-encoded (spaces as `%20`, which both calendar sites read, unlike `+`).
 *
 * @param {Array<Array<string>>} params Name and value pairs, in order.
 * @return {string} Query, without the `?`.
 */
function query( params ) {
	return params
		.map(
			( [ name, value ] ) =>
				`${ encodeURIComponent( name ) }=${ encodeURIComponent(
					value
				) }`
		)
		.join( '&' );
}

/**
 * The link that opens Google Calendar with the event filled in.
 *
 * @param {Object} event         Event.
 * @param {string} event.title   Title.
 * @param {string} event.start   ISO 8601 start.
 * @param {string} event.end     ISO 8601 end.
 * @param {string} event.details Description, plain text.
 * @return {string} URL.
 */
export function googleCalendarUrl( { title, start, end, details } ) {
	return (
		'https://calendar.google.com/calendar/render?' +
		query( [
			[ 'action', 'TEMPLATE' ],
			[ 'text', title ],
			[ 'dates', `${ compactUtc( start ) }/${ compactUtc( end ) }` ],
			[ 'details', details ],
		] )
	);
}

/**
 * The link that opens Outlook.com (personal accounts) with the event filled in.
 *
 * @param {Object} event         Event.
 * @param {string} event.title   Title.
 * @param {string} event.start   ISO 8601 start.
 * @param {string} event.end     ISO 8601 end.
 * @param {string} event.details Description, plain text.
 * @return {string} URL.
 */
export function outlookCalendarUrl( { title, start, end, details } ) {
	const utc = ( iso ) =>
		new Date( iso ).toISOString().replace( /\.\d{3}Z$/, 'Z' );

	return (
		'https://outlook.live.com/calendar/0/deeplink/compose?' +
		query( [
			[ 'path', '/calendar/action/compose' ],
			[ 'rru', 'addevent' ],
			[ 'startdt', utc( start ) ],
			[ 'enddt', utc( end ) ],
			[ 'subject', title ],
			[ 'body', details ],
		] )
	);
}

/**
 * The event's description: where the visitor can manage the booking.
 *
 * @param {string} manageUrl Manage link, or empty.
 * @return {string} Text.
 */
export function eventDetails( manageUrl ) {
	return manageUrl
		? sprintf(
				/* translators: %s: link to the booking. */
				__(
					'To view or cancel your booking, visit: %s',
					'yangra-scheduling'
				),
				manageUrl
			)
		: '';
}

/**
 * The file name a download response gives, or a default.
 *
 * @param {string|null} disposition `Content-Disposition` header.
 * @return {string} File name.
 */
export function fileName( disposition ) {
	const match = /filename="([^"\\/]+)"/.exec( disposition ?? '' );

	return match ? match[ 1 ] : 'booking.ics';
}

/**
 * Fetches the booking's calendar file and has the browser save it.
 *
 * @param {string} restUrl Base URL of the yangra/v1 namespace, ending in a slash.
 * @param {string} token   Manage token.
 * @return {Promise<void>} Rejects with an Error whose message is for the visitor.
 */
export async function downloadCalendarFile( restUrl, token ) {
	let response;

	try {
		response = await window.fetch( `${ restUrl }manage/ics`, {
			method: 'POST',
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { token } ),
		} );
	} catch {
		throw new Error(
			__(
				'Could not reach the server. Please check your connection and try again.',
				'yangra-scheduling'
			)
		);
	}

	if ( ! response.ok ) {
		const data = await response.json().catch( () => null );
		throw new Error(
			data?.message ||
				__(
					'Something went wrong. Please try again.',
					'yangra-scheduling'
				)
		);
	}

	const blob = await response.blob();
	const url = window.URL.createObjectURL( blob );
	const link = el( 'a', {
		href: url,
		download: fileName( response.headers.get( 'Content-Disposition' ) ),
		hidden: true,
	} );

	document.body.append( link );
	link.click();
	link.remove();
	// Some browsers start the download only after the click returns.
	setTimeout( () => window.URL.revokeObjectURL( url ), 1000 );
}

let groups = 0;

/**
 * The "Add to your calendar" group.
 *
 * @param {Object}   options           Options.
 * @param {string}   options.restUrl   Base URL of the yangra/v1 namespace, ending in a slash.
 * @param {string}   options.token     Manage token.
 * @param {string}   options.manageUrl Manage link, for the event's description.
 * @param {string}   options.title     Event title: the calendar's name.
 * @param {string}   options.start     ISO 8601 start.
 * @param {string}   options.end       ISO 8601 end.
 * @param {Function} options.announce  Tells screen readers a message.
 * @return {HTMLElement} The group.
 */
export function addToCalendar( {
	restUrl,
	token,
	manageUrl,
	title,
	start,
	end,
	announce = () => {},
} ) {
	const id = `yangra-add-to-calendar-${ ++groups }`;
	const event = { title, start, end, details: eventDetails( manageUrl ) };
	const newTab = el(
		'span',
		{ className: 'yangra-booking__sr' },
		` ${ __( '(opens in a new tab)', 'yangra-scheduling' ) }`
	);
	const external = ( href, label ) =>
		el(
			'li',
			{},
			el(
				'a',
				{ href, target: '_blank', rel: 'noopener noreferrer' },
				label,
				newTab.cloneNode( true )
			)
		);

	const error = el( 'p', {
		className: 'yangra-booking__error',
		tabindex: '-1',
		hidden: true,
	} );
	const label = __( 'Download calendar file (.ics)', 'yangra-scheduling' );
	const button = el(
		'button',
		{
			type: 'button',
			className: 'yangra-booking__add-ics',
			onClick: async () => {
				if ( button.getAttribute( 'aria-disabled' ) === 'true' ) {
					return;
				}
				// aria-disabled, not disabled, so focus stays on it.
				button.setAttribute( 'aria-disabled', 'true' );
				button.textContent = __( 'Downloading…', 'yangra-scheduling' );
				error.hidden = true;

				try {
					await downloadCalendarFile( restUrl, token );
					announce(
						__( 'Calendar file downloaded.', 'yangra-scheduling' )
					);
				} catch ( failure ) {
					error.textContent = failure.message;
					error.hidden = false;
					announce( failure.message );
				}

				button.removeAttribute( 'aria-disabled' );
				button.textContent = label;
			},
		},
		label
	);

	return el(
		'div',
		{
			className: 'yangra-booking__add-to-calendar',
			role: 'group',
			'aria-labelledby': id,
		},
		el(
			'p',
			{ id, className: 'yangra-booking__add-heading' },
			__( 'Add to your calendar', 'yangra-scheduling' )
		),
		el(
			'ul',
			{ className: 'yangra-booking__add-list' },
			token && el( 'li', {}, button ),
			external(
				googleCalendarUrl( event ),
				__( 'Google Calendar', 'yangra-scheduling' )
			),
			external(
				outlookCalendarUrl( event ),
				__( 'Outlook.com', 'yangra-scheduling' )
			)
		),
		error
	);
}
