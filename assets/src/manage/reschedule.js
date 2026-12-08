/**
 * Reschedule on the manage page. It opens the booking widget's month grid and time list on the booking's calendar,
 * in place of the page's other actions, and moves the booking to the time the visitor confirms.
 */

import { __ } from '@wordpress/i18n';

import { ApiError } from '../booking/api';
import { el } from '../booking/dom';
import { mount } from '../booking/widget';

import { movedMessage, rescheduleOffer } from './offer';

/**
 * Moves the booking a token opens.
 *
 * @param {string} restUrl Base URL of the yangra/v1 namespace, ending in a slash.
 * @param {string} token   Manage token.
 * @param {string} start   New start, ISO.
 * @return {Promise<Object>} The moved booking, with its new `token`.
 */
async function reschedule( restUrl, token, start ) {
	let response;

	try {
		response = await window.fetch( restUrl + 'manage/reschedule', {
			method: 'POST',
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { token, start } ),
		} );
	} catch {
		throw new ApiError(
			__(
				'Could not reach the server. Please check your connection and try again.',
				'yangra-scheduling'
			)
		);
	}

	const data = await response.json().catch( () => null );

	if ( ! response.ok ) {
		throw new ApiError(
			data?.message ||
				__(
					'Something went wrong. Please try again.',
					'yangra-scheduling'
				),
			data?.code,
			data?.data
		);
	}

	return data;
}

// The open time picker, while the visitor is choosing: kept across the page's re-renders, so it keeps its month.
let picker = null;

/**
 * Opens the time picker for a booking.
 *
 * @param {Object} context See rescheduleActions().
 */
function open( context ) {
	const { booking, config } = context;
	const widget = el( 'div', { className: 'yangra-manage__picker' } );

	const close = () => {
		picker = null;
		context.render();
		widget.ownerDocument
			.querySelector( '.yangra-manage__reschedule' )
			?.focus();
	};

	picker = el(
		'div',
		{ className: 'yangra-manage__reschedule-panel' },
		el(
			'h2',
			{ className: 'yangra-manage__reschedule-heading', tabindex: '-1' },
			__( 'Pick a new time', 'yangra-scheduling' )
		),
		widget,
		el(
			'p',
			{ className: 'yangra-booking__actions' },
			el(
				'button',
				{
					type: 'button',
					className: 'yangra-booking__back yangra-manage__keep',
					onClick: close,
				},
				__( 'Keep the current time', 'yangra-scheduling' )
			)
		)
	);

	mount( widget, {
		restUrl: config.restUrl,
		calendarId: booking.calendar.id,
		firstDay: config.firstDay,
		move: {
			from: booking.start,
			submit: ( start ) =>
				reschedule( config.restUrl, context.token(), start ),
			onDone: ( moved ) => {
				picker = null;
				context.update(
					moved,
					moved.token,
					movedMessage( moved ),
					__( 'Your booking has moved.', 'yangra-scheduling' )
				);
			},
		},
	} );

	context.render();
	picker.querySelector( '.yangra-manage__reschedule-heading' )?.focus();
}

/**
 * The page's actions with Reschedule: its button or note before them, or the open time picker in their place.
 *
 * @param {Array}    nodes           The page's own: the cancel button, confirmation or note. DOM nodes.
 * @param {Object}   context
 * @param {Object}   context.booking The booking, from the API.
 * @param {string}   context.step    `view`, `confirm`, `cancelling` or `cancelled`.
 * @param {Object}   context.config  The page's config.
 * @param {Function} context.token   Returns the current manage token.
 * @param {Function} context.render  Draws the page again.
 * @param {Function} context.update  Shows a changed booking: `update( booking, newToken, message, announcement )`.
 * @return {Array} Nodes.
 */
export function rescheduleActions( nodes, context ) {
	const offer = rescheduleOffer( context.booking, context.step );

	if ( offer === 'none' ) {
		picker = null;
		return nodes;
	}

	if ( picker ) {
		return [ picker ];
	}

	if ( offer === 'note' ) {
		return [
			...nodes,
			el(
				'p',
				{ className: 'yangra-manage__note' },
				context.booking.reschedule_note
			),
		];
	}

	return [
		el(
			'p',
			{ className: 'yangra-booking__actions' },
			el(
				'button',
				{
					type: 'button',
					className: 'yangra-manage__reschedule',
					onClick: () => open( context ),
				},
				__( 'Reschedule', 'yangra-scheduling' )
			)
		),
		...nodes,
	];
}
