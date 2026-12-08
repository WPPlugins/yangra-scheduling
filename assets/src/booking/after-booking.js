/**
 * What the visitor sees after booking, beyond the built-in confirmation: the owner's message, or a short wait
 * before going to the owner's page. The server decides which, and builds the page's address; this fills in the
 * message and follows the address.
 */

import { __ } from '@wordpress/i18n';

import { el } from './dom';

/**
 * How long the confirmation shows before the visitor is taken to the owner's page, in milliseconds.
 */
export const REDIRECT_DELAY = 3000;

/**
 * Leaving the page. An object, so tests can replace `go`: jsdom can't navigate.
 */
export const navigation = {
	go( url ) {
		window.location.assign( url );
	},
};

/**
 * Fills in a message's placeholders. Known ones are replaced, even with an empty value; anything else in braces
 * stays as written, as in the owner's email templates. One pass, so a value is never scanned again: a visitor
 * named "{date}" stays "{date}".
 *
 * @param {string}                 template Message as the owner wrote it.
 * @param {Object<string, string>} values   Values by placeholder name, without braces.
 * @return {string} Plain text.
 */
export function fillMessage( template, values ) {
	return template.replace( /\{([a-z_]+)\}/g, ( token, name ) =>
		Object.prototype.hasOwnProperty.call( values, name )
			? String( values[ name ] )
			: token
	);
}

// A bare web address, up to the next space. Trailing punctuation is the sentence's, not the address's.
const URL_PATTERN = /\bhttps?:\/\/[^\s<>"]+/gi;
const TRAILING = /[.,;:!?'")\]]+$/;

/**
 * A message as nodes: text stays text, never HTML, and bare web addresses become links that open in a new tab.
 * Line breaks are kept by the paragraph's `white-space: pre-line`.
 *
 * @param {string} text Filled-in message.
 * @return {Array<string|HTMLElement>} Children for el().
 */
export function messageNodes( text ) {
	const nodes = [];
	let last = 0;

	for ( const match of text.matchAll( URL_PATTERN ) ) {
		const href = match[ 0 ].replace( TRAILING, '' );
		if ( match.index > last ) {
			nodes.push( text.slice( last, match.index ) );
		}
		nodes.push(
			el(
				'a',
				{ href, target: '_blank', rel: 'noopener noreferrer' },
				href,
				el(
					'span',
					{ className: 'yangra-booking__sr' },
					` ${ __( '(opens in a new tab)', 'yangra-scheduling' ) }`
				)
			)
		);
		last = match.index + href.length;
	}

	if ( last < text.length ) {
		nodes.push( text.slice( last ) );
	}

	return nodes;
}

/**
 * Takes the visitor to a page after REDIRECT_DELAY.
 *
 * @param {string} url Address, as the server built it.
 * @return {Function} Cancels it, if it hasn't happened yet.
 */
export function scheduleRedirect( url ) {
	const timer = setTimeout( () => navigation.go( url ), REDIRECT_DELAY );

	return () => clearTimeout( timer );
}
