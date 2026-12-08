/**
 * The manage page: shows the booking a manage link opens and lets the visitor cancel it, reschedule it where the
 * calendar allows, and, while it is confirmed and still to come, add it to their calendar. The token comes from
 * the page's fragment and goes to the server only in request bodies.
 */

import { __, sprintf } from '@wordpress/i18n';

import { addToCalendar } from '../booking/add-to-calendar';
import { isTimezone, timezoneLabel } from '../booking/dates';
import { el, fill } from '../booking/dom';

import { rescheduleActions } from './reschedule';

export { tokenFromHash } from '../booking/add-to-calendar';

/**
 * The booking's date and time in a timezone, such as `Tuesday, November 3 · 9:00 AM–9:30 AM`.
 *
 * @param {Object} booking  Booking from the API, with ISO `start` and `end`.
 * @param {string} timeZone IANA timezone.
 * @return {string} Text.
 */
export function bookingTime( booking, timeZone ) {
	const day = new Intl.DateTimeFormat( undefined, {
		weekday: 'long',
		month: 'long',
		day: 'numeric',
		year: 'numeric',
		timeZone,
	} );
	const time = new Intl.DateTimeFormat( undefined, {
		hour: 'numeric',
		minute: '2-digit',
		timeZone,
	} );

	return sprintf(
		/* translators: 1: date, 2: start time, 3: end time. */
		__( '%1$s · %2$s–%3$s', 'yangra-scheduling' ),
		day.format( new Date( booking.start ) ),
		time.format( new Date( booking.start ) ),
		time.format( new Date( booking.end ) )
	);
}

/**
 * Sends the token to one of the manage endpoints.
 *
 * @param {string} restUrl Base URL of the yangra/v1 namespace, ending in a slash.
 * @param {string} path    `manage` or `manage/cancel`.
 * @param {string} token   Manage token.
 * @return {Promise<Object>} The booking.
 */
async function post( restUrl, path, token ) {
	let response;

	try {
		response = await window.fetch( restUrl + path, {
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

	const data = await response.json().catch( () => null );

	if ( ! response.ok ) {
		throw new Error(
			data?.message ||
				__(
					'Something went wrong. Please try again.',
					'yangra-scheduling'
				)
		);
	}

	return data;
}

/**
 * Starts the manage page in its container.
 *
 * @param {HTMLElement} root   Container.
 * @param {Object}      config `restUrl`, `homeUrl`, `siteName` and `firstDay`.
 * @param {string}      first  Manage token from the link.
 */
export function mount( root, config, first ) {
	// Replaced when the booking gets a new link, such as after a reschedule.
	let token = first;
	const browser = Intl.DateTimeFormat().resolvedOptions().timeZone;
	const timeZone = isTimezone( browser ) ? browser : 'UTC';
	const state = {
		booking: null,
		error: '',
		// `view`, `confirm` (asking "are you sure?"), `cancelling` or `cancelled`.
		step: 'view',
		loading: true,
		// What just changed, such as a move to a new time, shown under the booking.
		notice: '',
	};
	let focusAfterRender = null;

	const content = el( 'div', { className: 'yangra-booking__content' } );
	const status = el( 'p', {
		className: 'yangra-booking__status',
		role: 'status',
		'aria-live': 'polite',
	} );

	root.replaceChildren( content, status );

	const announce = ( message ) => {
		status.textContent = message;
	};

	const backToSite = () =>
		config.homeUrl &&
		el(
			'p',
			{ className: 'yangra-manage__home' },
			el(
				'a',
				{ href: config.homeUrl },
				sprintf(
					/* translators: %s: site name. */
					__( 'Back to %s', 'yangra-scheduling' ),
					config.siteName || config.homeUrl
				)
			)
		);

	const details = ( booking ) => {
		const note =
			booking.calendar.timezone && booking.calendar.timezone !== timeZone
				? sprintf(
						/* translators: 1: timezone, 2: the booking's date and time in the calendar's timezone. */
						__(
							'Times shown in %1$s. In the calendar’s timezone: %2$s.',
							'yangra-scheduling'
						),
						timezoneLabel( timeZone ),
						isTimezone( booking.calendar.timezone )
							? bookingTime( booking, booking.calendar.timezone )
							: booking.calendar.timezone
					)
				: '';

		return [
			el(
				'p',
				{ className: 'yangra-booking__summary' },
				booking.calendar.name
			),
			el(
				'p',
				{ className: 'yangra-manage__when' },
				bookingTime( booking, timeZone )
			),
			note && el( 'p', { className: 'yangra-booking__timezone' }, note ),
		];
	};

	// Shows the booking after a change made elsewhere on the page, with its new token when it got one: the old one
	// no longer opens it, so the address bar gets the new one too. `message` shows under the booking; the status
	// line says `announcement`, a shorter version, when given.
	const update = ( booking, newToken, message, announcement = message ) => {
		if ( newToken ) {
			token = newToken;
			try {
				root.ownerDocument.defaultView.history.replaceState(
					null,
					'',
					`#${ encodeURIComponent( newToken ) }`
				);
			} catch {}
		}

		state.booking = booking;
		state.step = 'view';
		state.error = '';
		state.notice = message;
		focusAfterRender = '.yangra-manage__heading';
		announce( announcement );
		render();
	};

	const cancel = async () => {
		state.step = 'cancelling';
		state.error = '';
		state.notice = '';
		announce( __( 'Cancelling…', 'yangra-scheduling' ) );
		render();

		try {
			state.booking = await post(
				config.restUrl,
				'manage/cancel',
				token
			);
			state.step = 'cancelled';
			focusAfterRender = '.yangra-manage__heading';
			announce( __( 'Your booking is cancelled.', 'yangra-scheduling' ) );
		} catch ( error ) {
			state.step = 'view';
			state.error = error.message;
			focusAfterRender = '.yangra-booking__error';
			announce( error.message );
			// The rules may have changed, such as the cutoff passing while the page was open.
			post( config.restUrl, 'manage', token )
				.then( ( booking ) => {
					state.booking = booking;
					render();
				} )
				.catch( () => {} );
		}

		render();
	};

	const actions = ( booking ) =>
		rescheduleActions( ownActions( booking ), {
			booking,
			step: state.step,
			config,
			token: () => token,
			render,
			update,
		} );

	const ownActions = ( booking ) => [ cancelActions( booking ) ];

	// A confirmed booking still to come, at its current time (after a move, too) and with its current link.
	const calendarActions = ( booking ) =>
		booking.status === 'confirmed' &&
		state.step !== 'cancelled' &&
		Date.parse( booking.end ) > Date.now() &&
		addToCalendar( {
			restUrl: config.restUrl,
			token,
			manageUrl: root.ownerDocument.defaultView.location.href,
			title: booking.calendar.name,
			start: booking.start,
			end: booking.end,
			announce,
		} );

	const cancelActions = ( booking ) => {
		if ( booking.status === 'cancelled' || booking.status === 'rejected' ) {
			return null;
		}

		if ( ! booking.can_cancel ) {
			return booking.cancel_note
				? el(
						'p',
						{ className: 'yangra-manage__note' },
						booking.cancel_note
					)
				: null;
		}

		if ( state.step === 'confirm' || state.step === 'cancelling' ) {
			const busy = state.step === 'cancelling';

			return el(
				'div',
				{ className: 'yangra-manage__confirm' },
				el(
					'p',
					{},
					__(
						'Cancel this booking? This can’t be undone.',
						'yangra-scheduling'
					)
				),
				el(
					'p',
					{ className: 'yangra-booking__actions' },
					el(
						'button',
						{
							type: 'button',
							className: 'yangra-manage__cancel-confirm',
							'aria-disabled': busy ? 'true' : undefined,
							onClick: () => ! busy && cancel(),
						},
						busy
							? __( 'Cancelling…', 'yangra-scheduling' )
							: __( 'Yes, cancel booking', 'yangra-scheduling' )
					),
					el(
						'button',
						{
							type: 'button',
							className: 'yangra-booking__back',
							disabled: busy,
							onClick: () => {
								state.step = 'view';
								focusAfterRender = '.yangra-manage__cancel';
								render();
							},
						},
						__( 'Keep booking', 'yangra-scheduling' )
					)
				)
			);
		}

		return el(
			'p',
			{ className: 'yangra-booking__actions' },
			el(
				'button',
				{
					type: 'button',
					className: 'yangra-manage__cancel',
					onClick: () => {
						state.step = 'confirm';
						state.error = '';
						state.notice = '';
						focusAfterRender = '.yangra-manage__cancel-confirm';
						render();
					},
				},
				__( 'Cancel booking', 'yangra-scheduling' )
			)
		);
	};

	function heading( booking ) {
		if ( state.step === 'cancelled' ) {
			return __( 'Your booking is cancelled', 'yangra-scheduling' );
		}

		switch ( booking.status ) {
			case 'cancelled':
				return __( 'This booking was cancelled', 'yangra-scheduling' );
			// Approval.
			case 'pending':
				return __( 'Your booking request', 'yangra-scheduling' );
			case 'rejected':
				return __(
					'This booking request was declined',
					'yangra-scheduling'
				);
			default:
				return __( 'Your booking', 'yangra-scheduling' );
		}
	}

	function render() {
		const booking = state.booking;

		if ( state.loading ) {
			content.replaceChildren();
			return;
		}

		fill(
			content,
			...( booking
				? [
						el(
							'h1',
							{
								className: 'yangra-manage__heading',
								tabindex: '-1',
							},
							heading( booking )
						),
						...details( booking ),
						booking.status === 'pending' &&
							state.step !== 'cancelled' &&
							el(
								'p',
								{ className: 'yangra-manage__pending' },
								__(
									'This booking is awaiting approval. Its time is held for you, and we’ll email you once it’s confirmed.',
									'yangra-scheduling'
								)
							),
						state.step === 'cancelled' &&
							el(
								'p',
								{},
								__(
									'The time is free again. We’ve emailed you a confirmation.',
									'yangra-scheduling'
								)
							),
						state.notice &&
							el(
								'p',
								{ className: 'yangra-manage__notice' },
								state.notice
							),
						state.error &&
							el(
								'p',
								{
									className: 'yangra-booking__error',
									tabindex: '-1',
								},
								state.error
							),
						calendarActions( booking ),
						actions( booking ),
					]
				: [
						el(
							'h1',
							{ className: 'yangra-manage__heading' },
							__(
								'We couldn’t open this booking',
								'yangra-scheduling'
							)
						),
						el(
							'p',
							{ className: 'yangra-booking__error' },
							state.error
						),
					] ),
			backToSite()
		);

		if ( focusAfterRender ) {
			content.querySelector( focusAfterRender )?.focus();
			focusAfterRender = null;
		}
	}

	if ( ! token ) {
		state.loading = false;
		state.error = __(
			'This link is incomplete. Open the whole link from your confirmation email.',
			'yangra-scheduling'
		);
		announce( '' );
		render();
		return;
	}

	post( config.restUrl, 'manage', token )
		.then( ( booking ) => {
			state.booking = booking;
		} )
		.catch( ( error ) => {
			state.error = error.message;
		} )
		.finally( () => {
			state.loading = false;
			announce( '' );
			render();
		} );
}
