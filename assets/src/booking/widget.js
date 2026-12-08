/**
 * The booking widget: month grid → time list → inline form → inline success. Times are shown in a display
 * timezone, the browser's unless the visitor picks another, and exchanged with the server in UTC.
 *
 * With `config.move`, it moves an existing booking instead (reschedule): the same month grid and time list,
 * then a confirmation in place of the form. `move` is `{ from, submit, onDone }`: `from` is the booking's current
 * start (ISO), left out of the times; `submit( start )` returns a promise of the moved booking, or rejects with an
 * ApiError; `onDone( booking )` is called once it moved.
 */

import { __, sprintf } from '@wordpress/i18n';

import { addToCalendar, tokenFromUrl } from './add-to-calendar';
import { fillMessage, messageNodes, scheduleRedirect } from './after-booking';
import { createApi } from './api';
import { createCaptcha } from './captcha';
import {
	addMonths,
	bookableMonths,
	civilDate,
	dayKey,
	fetchRange,
	groupByDay,
	isTimezone,
	jumpTarget,
	monthGrid,
	moveFocus,
	searchFromAfter,
	startOfMonth,
	timezoneLabel,
	timezoneOptions,
	zonedDate,
} from './dates';
import { el, fill } from './dom';
import {
	blankAnswer,
	bookingDetails,
	customFields,
	formSettings,
	textFields,
} from './form-fields';
import { lockedDetails, loginLink, needsLogin } from './login';
import { seatsLabel } from './seats';
import { watchSlot } from './slot-watch';

/**
 * Error codes meaning the chosen slot can't be booked any more.
 */
const SLOT_GONE = [
	'yangra_scheduling_slot_full',
	'yangra_scheduling_slot_invalid',
	'yangra_scheduling_too_soon',
	'yangra_scheduling_outside_window',
	'yangra_scheduling_daily_cap_reached',
];

/**
 * Error codes meaning a booking can't move to the chosen time: those above, and two only a move meets.
 */
const MOVE_GONE = [
	...SLOT_GONE,
	'yangra_scheduling_same_slot',
	'yangra_scheduling_duplicate',
];

/**
 * What the visitor sees when someone else took their slot.
 *
 * @return {string} Message.
 */
const JUST_BOOKED = () =>
	__( 'Sorry, this time was just booked.', 'yangra-scheduling' );

/**
 * How each text field is shown.
 *
 * @return {Object<string, Object>} Label, input type and autocomplete token, by field.
 */
const FIELDS = () => ( {
	name: {
		label: __( 'Name', 'yangra-scheduling' ),
		type: 'text',
		autocomplete: 'name',
	},
	email: {
		label: __( 'Email', 'yangra-scheduling' ),
		type: 'email',
		autocomplete: 'email',
	},
	phone: {
		label: __( 'Phone', 'yangra-scheduling' ),
		type: 'tel',
		autocomplete: 'tel',
	},
	notes: {
		label: __( 'Notes', 'yangra-scheduling' ),
		type: 'textarea',
		autocomplete: 'off',
	},
} );

/**
 * Whether an element keeps a caret.
 *
 * @param {Element|null} node Element.
 * @return {boolean} True for text inputs and textareas.
 */
const isTextField = ( node ) =>
	node?.tagName === 'TEXTAREA' ||
	( node?.tagName === 'INPUT' && node.type !== 'checkbox' );

const DAY_LONG = { weekday: 'long', month: 'long', day: 'numeric' };

// Formatters for civil dates: grid days and months, which belong to no timezone.
const civilDayLong = new Intl.DateTimeFormat( undefined, {
	...DAY_LONG,
	timeZone: 'UTC',
} );
const monthName = new Intl.DateTimeFormat( undefined, {
	month: 'long',
	year: 'numeric',
	timeZone: 'UTC',
} );
const weekdayLong = new Intl.DateTimeFormat( undefined, {
	weekday: 'long',
	timeZone: 'UTC',
} );
const weekdayName = new Intl.DateTimeFormat( undefined, {
	weekday: 'short',
	timeZone: 'UTC',
} );

/**
 * Formatters for instants in a display timezone.
 *
 * @param {string} timeZone IANA timezone.
 * @return {Object<string, Intl.DateTimeFormat>} `dayLong`, `dayShort` and `time`.
 */
function zonedFormats( timeZone ) {
	return {
		dayLong: new Intl.DateTimeFormat( undefined, {
			...DAY_LONG,
			timeZone,
		} ),
		dayShort: new Intl.DateTimeFormat( undefined, {
			weekday: 'short',
			month: 'short',
			day: 'numeric',
			timeZone,
		} ),
		time: new Intl.DateTimeFormat( undefined, {
			hour: 'numeric',
			minute: '2-digit',
			timeZone,
		} ),
	};
}

let instances = 0;

/**
 * Starts the widget in its container.
 *
 * @param {HTMLElement} root   Container rendered by the shortcode.
 * @param {Object}      config Its config.
 */
export function mount( root, config ) {
	const api = createApi( config );
	// Moving an existing booking rather than making one.
	const move = config.move ?? null;
	const id = `yangra-booking-${ ++instances }`;
	const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
	const initialTimezone = isTimezone( browserTimezone )
		? browserTimezone
		: 'UTC';
	const thisMonth = startOfMonth( zonedDate( new Date(), initialTimezone ) );
	const firstDay =
		Number.isInteger( config.firstDay ) &&
		config.firstDay >= 0 &&
		config.firstDay <= 6
			? config.firstDay
			: 1;
	let formats = zonedFormats( initialTimezone );
	let timezones = timezoneOptions( [ initialTimezone, 'UTC' ] );

	const state = {
		calendar: null,
		timezone: initialTimezone,
		month: thisMonth,
		// Months the visitor may browse. The last is unknown until the calendar's booking window arrives.
		firstMonth: thisMonth,
		lastMonth: null,
		// Slots fetched for the month, in UTC, and the same grouped by day in the display timezone.
		slots: [],
		days: new Map(),
		loading: true,
		// When the month has no times, the search for the first later one: `searching`, `found` (with `slot`),
		// `none` or `failed`. Null otherwise.
		next: null,
		day: null,
		// The one grid day in the tab order; arrow keys move it. Null for the default.
		focusDay: null,
		slot: null,
		step: 'pick',
		// `website` is the honeypot: hidden from people, so only a bot fills it in.
		values: {
			name: '',
			email: '',
			phone: '',
			notes: '',
			consent: false,
			// Answers to custom fields, by key.
			fields: {},
			website: '',
		},
		fieldErrors: {},
		// The chosen slot can't be booked any more, and why, for the form to say.
		slotGone: false,
		goneMessage: '',
		submitting: false,
		// The server said this visitor must log in: their session ended since the page loaded.
		loggedOut: false,
		// Why the CAPTCHA must be done again, shown under it.
		captchaError: '',
		// Where the visitor can view or cancel the booking just made.
		manageUrl: '',
		// Whether the booking just made awaits the owner's approval.
		pending: false,
		// After booking, as the calendar chose: the owner's message, filled in, or the page to go to next.
		message: '',
		redirectUrl: '',
		// Why the move failed, when not because the time was taken.
		moveError: '',
	};

	// Re-rendered on every change. The live region stays outside it, so screen readers hear its updates.
	const content = el( 'div', { className: 'yangra-booking__content' } );
	const status = el( 'p', {
		className: 'yangra-booking__status',
		role: 'status',
		'aria-live': 'polite',
	} );
	let focusAfterRender = null;
	let monthRequest = 0;
	// Stops the live check on the slot in the form; a no-op while none runs.
	let stopWatching = () => {};
	// Stops the wait before going to the owner's page; a no-op while none runs.
	let cancelRedirect = () => {};

	// The CAPTCHA lives outside the re-rendered content: re-creating it would reload the challenge.
	const captchaBox = el( 'div', { className: 'yangra-booking__captcha' } );
	const captchaNote = el( 'p', {
		id: `${ id }-captcha-error`,
		className: 'yangra-booking__error yangra-booking__captcha-error',
	} );
	captchaBox.hidden = true;
	captchaNote.hidden = true;

	root.replaceChildren( content, captchaBox, captchaNote, status );

	const announce = ( message ) => {
		status.textContent = message;
	};

	const showSlotGone = ( message ) => {
		state.slotGone = true;
		state.goneMessage = message;
		announce( message );
	};

	// While the form is open, checks that its slot is still free. No seat is held: the server decides at submit.
	const watchFormSlot = () => {
		const slot = state.slot;

		stopWatching();
		stopWatching = watchSlot( {
			check: () => api.slotAvailability( slot.start ),
			onGone: () => {
				if ( state.step !== 'form' || state.slot !== slot ) {
					return;
				}
				// Focus stays where the visitor is typing; the live region tells screen readers.
				showSlotGone( JUST_BOOKED() );
				render();
			},
			doc: root.ownerDocument,
		} );
	};

	// Whether the visitor has to log in before booking, rather than fill in the form. A move needs none: the
	// manage link authorizes it.
	const loginRequired = () =>
		! move &&
		( state.loggedOut || needsLogin( state.calendar, config.account ) );

	// The account's name and email, shown locked, on a calendar that requires login.
	const locked = () =>
		state.loggedOut
			? null
			: lockedDetails( state.calendar, config.account );

	const summary = ( slot ) =>
		sprintf(
			/* translators: 1: date, 2: start time, 3: end time, 4: calendar name. */
			__( '%1$s · %2$s–%3$s · %4$s', 'yangra-scheduling' ),
			formats.dayShort.format( new Date( slot.start ) ),
			formats.time.format( new Date( slot.start ) ),
			formats.time.format( new Date( slot.end ) ),
			state.calendar?.name ?? ''
		);

	// Every render rebuilds the content, so focus inside it is put back on the element with the same
	// `data-focus`, or, when that is gone or disabled, on the grid's day in the tab order.
	let captcha = null;

	// Shows the CAPTCHA only on the form, and only when the owner turned one on.
	const renderCaptcha = () => {
		const shown =
			captcha !== null && state.step === 'form' && ! loginRequired();

		captchaBox.hidden = ! shown;
		captchaNote.hidden = ! shown || ! state.captchaError;
		captchaNote.textContent = shown ? state.captchaError : '';
		if ( shown ) {
			captcha.show();
		}
	};

	const render = () => {
		const focused = content.contains( root.ownerDocument.activeElement )
			? root.ownerDocument.activeElement
			: null;
		const active = focused?.dataset.focus;
		// Where the caret was in a field, so a re-render while typing doesn't move it.
		const selection = isTextField( focused )
			? [ focused.selectionStart, focused.selectionEnd ]
			: null;

		fill(
			content,
			! move &&
				state.calendar &&
				el(
					'h3',
					{ className: 'yangra-booking__title' },
					state.calendar.name
				),
			! move &&
				state.calendar?.description &&
				el(
					'p',
					{ className: 'yangra-booking__description' },
					state.calendar.description
				),
			{ pick: renderPick, form: renderForm, done: renderDone }[
				state.step
			]()
		);

		const target =
			( focusAfterRender && content.querySelector( focusAfterRender ) ) ||
			( active && content.querySelector( `[data-focus="${ active }"]` ) );
		focusAfterRender = null;

		if ( target && ! target.disabled ) {
			target.focus();
			if (
				selection &&
				isTextField( target ) &&
				target.dataset.focus === active &&
				selection[ 0 ] !== null
			) {
				try {
					target.setSelectionRange( ...selection );
				} catch {}
			}
		} else if ( active ) {
			content
				.querySelector( '.yangra-booking__day[tabindex="0"]' )
				?.focus();
		}

		renderCaptcha();
	};

	captcha = createCaptcha( config.captcha, captchaBox, {
		win: root.ownerDocument.defaultView,
		onChange: () => {
			if ( state.captchaError ) {
				state.captchaError = '';
				renderCaptcha();
			}
		},
	} );

	// Regroups the fetched slots by day in the display timezone. A selected day with no slots left is cleared.
	const groupSlots = () => {
		state.days = groupByDay( state.slots, state.month, state.timezone );
		if ( state.day && ! state.days.has( state.day ) ) {
			state.day = null;
		}
	};

	const loadMonth = async () => {
		const request = ++monthRequest;
		const range = fetchRange( state.month );
		const from = new Date( Math.max( Date.now(), range.from.getTime() ) );

		state.loading = true;
		state.next = null;
		render();

		let slots = [];
		try {
			slots = await api.availability( from, range.to );
			announce( '' );
		} catch ( error ) {
			announce( error.message );
		}

		// The booking being moved isn't a time it can move to.
		if ( move ) {
			const current = Date.parse( move.from );
			slots = slots.filter(
				( slot ) => Date.parse( slot.start ) !== current
			);
		}

		// A newer month was asked for while this one loaded.
		if ( request !== monthRequest ) {
			return;
		}

		state.slots = slots;
		state.loading = false;
		groupSlots();
		checkEmpty();
		render();
	};

	// Starts the search for a later time once the month on show is known to be empty, in the display timezone,
	// and the calendar's config is in; forgets it once the month has times.
	const checkEmpty = () => {
		if ( state.loading || ! state.calendar || state.days.size ) {
			state.next = null;
		} else if ( ! state.next ) {
			findNext( monthRequest );
		}
	};

	// Looks for the first time after the empty month on show. Never jumps by itself: the visitor still sees the
	// month they asked for, and the button is their choice.
	const findNext = async ( request ) => {
		state.next = { status: 'searching' };

		let found = null;
		try {
			let from = searchFromAfter( state.month );
			found = await api.nextAvailable( from );
			// Moving a booking: its own time isn't one it can move to.
			if (
				move &&
				found &&
				Date.parse( found.start ) === Date.parse( move.from )
			) {
				from = new Date( Date.parse( found.start ) + 1000 );
				found = await api.nextAvailable( from );
			}
		} catch {
			found = undefined;
		}

		if ( request !== monthRequest ) {
			return;
		}

		if ( found === undefined ) {
			state.next = { status: 'failed' };
		} else {
			state.next = found
				? { status: 'found', slot: found }
				: { status: 'none' };
		}
		render();
	};

	// Shows the month of the first available time with its day selected, and puts focus on that day.
	const jumpToNext = async () => {
		const { month, day } = jumpTarget(
			state.next.slot.start,
			state.timezone
		);

		state.month = month;
		state.day = day;
		state.focusDay = day;
		focusAfterRender = `[data-day="${ day }"]`;
		await loadMonth();

		if ( state.day === day ) {
			announce(
				sprintf(
					/* translators: %s: a date, such as Tuesday, December 1. */
					__(
						'Showing %s, the next date with available times.',
						'yangra-scheduling'
					),
					civilDayLong.format( new Date( `${ day }T00:00:00Z` ) )
				)
			);
		}
	};

	// Sets the months the visitor may browse, in the display timezone, and moves into them. True when the
	// month changed, so its slots must be fetched.
	const fitMonths = () => {
		const { first, last } = bookableMonths(
			state.calendar.bookable_from,
			state.calendar.bookable_until,
			state.timezone
		);
		const month = new Date(
			Math.min( Math.max( state.month, first ), last )
		);
		const moved = month.getTime() !== state.month.getTime();

		state.firstMonth = first;
		state.lastMonth = last;
		if ( moved ) {
			state.month = month;
			state.day = null;
		}

		return moved;
	};

	// Shows times in another timezone. The fetched slots cover the month in every timezone, so this only
	// regroups them, unless the bookable months move.
	const changeTimezone = ( timeZone ) => {
		if ( ! isTimezone( timeZone ) || timeZone === state.timezone ) {
			return;
		}

		state.timezone = timeZone;
		formats = zonedFormats( timeZone );
		focusAfterRender = '.yangra-booking__timezone-select';
		announce(
			sprintf(
				/* translators: %s: timezone name, such as Asia/Kathmandu. */
				__( 'Times now shown in %s', 'yangra-scheduling' ),
				timezoneLabel( timeZone )
			)
		);

		if ( state.calendar && fitMonths() ) {
			loadMonth();
			return;
		}

		groupSlots();
		checkEmpty();
		render();
	};

	const showMonth = ( offset, focus ) => {
		state.month = addMonths( state.month, offset );
		state.day = null;
		state.focusDay = null;
		focusAfterRender = focus;
		loadMonth();
	};

	// The grid day in the tab order: the one arrow keys last moved to, else the selected day, else the
	// first day with times, else the 1st.
	const rovingDay = () => {
		const prefix = dayKey( state.month ).slice( 0, 8 );
		const inMonth = ( key ) => key?.startsWith( prefix ) && key;

		return (
			inMonth( state.focusDay ) ||
			inMonth( state.day ) ||
			state.days.keys().next().value ||
			dayKey( state.month )
		);
	};

	const onGridKey = ( event ) => {
		const button = event.target.closest( '[data-day]' );
		const rtl =
			root.ownerDocument.defaultView.getComputedStyle( root )
				.direction === 'rtl';
		const date = button
			? moveFocus(
					new Date( `${ button.dataset.day }T00:00:00Z` ),
					event.key,
					firstDay,
					rtl
				)
			: null;

		if ( ! date ) {
			return;
		}
		event.preventDefault();

		const month = startOfMonth( date );
		if (
			month < state.firstMonth ||
			( state.lastMonth && month > state.lastMonth )
		) {
			return;
		}

		const key = dayKey( date );
		state.focusDay = key;
		focusAfterRender = `[data-day="${ key }"]`;

		if ( month.getTime() === state.month.getTime() ) {
			render();
		} else {
			state.month = month;
			state.day = null;
			loadMonth();
		}
	};

	// Back to a refreshed time list. The form keeps what the visitor typed.
	const pickAnotherTime = () => {
		stopWatching();
		cancelRedirect();
		state.redirectUrl = '';
		state.step = 'pick';
		state.slot = null;
		state.slotGone = false;
		state.goneMessage = '';
		focusAfterRender = '.yangra-booking__day[tabindex="0"]';
		announce( '' );
		loadMonth();
	};

	function renderPick() {
		const roving = rovingDay();
		const today = dayKey( zonedDate( new Date(), state.timezone ) );
		const grid = el(
			'table',
			{
				className: 'yangra-booking__grid',
				'aria-labelledby': `${ id }-month`,
			},
			el(
				'thead',
				{},
				el(
					'tr',
					{},
					// 2026-11-01 is a Sunday, so weekday N is the (N + 1)th of that month.
					[ 0, 1, 2, 3, 4, 5, 6 ].map( ( offset ) => {
						const date = civilDate(
							2026,
							10,
							1 + ( ( firstDay + offset ) % 7 )
						);

						return el(
							'th',
							{
								scope: 'col',
								abbr: weekdayLong.format( date ),
							},
							weekdayName.format( date )
						);
					} )
				)
			),
			el(
				'tbody',
				{ onKeydown: onGridKey },
				monthGrid( state.month, firstDay ).map( ( week ) =>
					el(
						'tr',
						{},
						week.map( ( date ) => {
							if ( ! date ) {
								return el( 'td' );
							}

							const key = dayKey( date );
							const open = state.days.has( key );
							const selected = key === state.day;

							return el(
								'td',
								{},
								el(
									'button',
									{
										type: 'button',
										className: [
											'yangra-booking__day',
											open &&
												'yangra-booking__day--available',
											selected &&
												'yangra-booking__day--selected',
										]
											.filter( Boolean )
											.join( ' ' ),
										// Not `disabled`: arrow keys must be able to reach every day.
										'aria-disabled': open
											? undefined
											: 'true',
										'aria-pressed': open
											? String( selected )
											: undefined,
										'aria-current':
											key === today ? 'date' : undefined,
										'aria-label':
											civilDayLong.format( date ),
										tabindex: key === roving ? '0' : '-1',
										'data-day': key,
										'data-focus': `day-${ key }`,
										onClick: () => {
											if ( ! open ) {
												return;
											}
											state.day = key;
											state.focusDay = key;
											focusAfterRender =
												'.yangra-booking__time';
											render();
										},
									},
									String( date.getUTCDate() )
								)
							);
						} )
					)
				)
			)
		);

		return el(
			'div',
			{ className: 'yangra-booking__pick' },
			el(
				'div',
				{ className: 'yangra-booking__calendar' },
				el(
					'div',
					{ className: 'yangra-booking__month' },
					el(
						'button',
						{
							type: 'button',
							className: 'yangra-booking__nav',
							'data-nav': 'previous',
							'data-focus': 'nav-previous',
							'aria-label': __(
								'Previous month',
								'yangra-scheduling'
							),
							disabled: state.month <= state.firstMonth,
							onClick: () =>
								showMonth( -1, '[data-nav="previous"]' ),
						},
						'‹'
					),
					el(
						'span',
						{
							id: `${ id }-month`,
							className: 'yangra-booking__month-name',
							'aria-live': 'polite',
						},
						monthName.format( state.month )
					),
					el(
						'button',
						{
							type: 'button',
							className: 'yangra-booking__nav',
							'data-nav': 'next',
							'data-focus': 'nav-next',
							'aria-label': __(
								'Next month',
								'yangra-scheduling'
							),
							disabled:
								! state.lastMonth ||
								state.month >= state.lastMonth,
							onClick: () => showMonth( 1, '[data-nav="next"]' ),
						},
						'›'
					)
				),
				grid
			),
			el(
				'div',
				{
					className: 'yangra-booking__times',
					'aria-busy': state.loading ? 'true' : undefined,
				},
				renderTimes()
			),
			renderTimezoneSwitcher()
		);
	}

	function renderTimezoneSwitcher() {
		const selectId = `${ id }-timezone`;

		// The select names the timezone, so label and select read as "Times shown in Asia/Kathmandu".
		return el(
			'p',
			{ className: 'yangra-booking__timezone' },
			el(
				'label',
				{ for: selectId },
				__( 'Times shown in', 'yangra-scheduling' )
			),
			' ',
			el(
				'select',
				{
					id: selectId,
					className: 'yangra-booking__timezone-select',
					'data-focus': 'timezone',
					onChange: ( event ) => changeTimezone( event.target.value ),
				},
				timezones.map( ( timeZone ) =>
					el(
						'option',
						{
							value: timeZone,
							selected: timeZone === state.timezone,
						},
						timezoneLabel( timeZone )
					)
				)
			)
		);
	}

	function renderTimezoneNote() {
		return el(
			'p',
			{ className: 'yangra-booking__timezone' },
			sprintf(
				/* translators: %s: timezone name, such as Asia/Kathmandu. */
				__( 'Times shown in %s', 'yangra-scheduling' ),
				timezoneLabel( state.timezone )
			)
		);
	}

	function renderTimes() {
		if ( state.loading ) {
			return el(
				'p',
				{},
				__( 'Loading available times…', 'yangra-scheduling' )
			);
		}

		if ( ! state.day ) {
			return state.days.size
				? el(
						'p',
						{},
						__(
							'Pick a day to see available times.',
							'yangra-scheduling'
						)
					)
				: renderEmptyMonth();
		}

		const slots = state.days.get( state.day );

		return [
			el(
				'p',
				{
					id: `${ id }-day`,
					className: 'yangra-booking__times-heading',
				},
				formats.dayLong.format( new Date( slots[ 0 ].start ) )
			),
			el(
				'ul',
				{
					className: 'yangra-booking__time-list',
					'aria-labelledby': `${ id }-day`,
				},
				slots.map( ( slot ) => {
					const seats = seatsLabel(
						slot.seats_left,
						state.calendar?.capacity ?? 1
					);

					return el(
						'li',
						{},
						el(
							'button',
							{
								type: 'button',
								className: 'yangra-booking__time',
								'data-focus': `time-${ slot.start }`,
								onClick: () => {
									state.slot = slot;
									state.step = 'form';
									state.fieldErrors = {};
									state.moveError = '';
									announce( '' );
									if ( loginRequired() ) {
										// Nothing to fill in, so no need to watch the slot.
										focusAfterRender =
											'.yangra-booking__login';
										render();
										return;
									}
									focusAfterRender = move
										? '.yangra-booking__submit'
										: `#${ id }-name`;
									render();
									watchFormSlot();
								},
							},
							formats.time.format( new Date( slot.start ) ),
							seats &&
								el(
									'span',
									{ className: 'yangra-booking__seats' },
									seats
								)
						)
					);
				} )
			),
		];
	}

	// A month with no times: says so and, once a later time is found, offers to jump to it.
	function renderEmptyMonth() {
		const next = state.next?.status;
		const month = monthName.format( state.month );
		let message = sprintf(
			/* translators: %s: month and year, such as December 2026. */
			__( 'No times available in %s.', 'yangra-scheduling' ),
			month
		);

		if ( next === 'none' ) {
			// From the first bookable month, the search covered the whole booking window.
			message =
				state.month <= state.firstMonth && state.calendar?.window_days
					? sprintf(
							/* translators: %d: number of days, the calendar's booking window. */
							__(
								'No times available in the next %d days.',
								'yangra-scheduling'
							),
							state.calendar.window_days
						)
					: sprintf(
							/* translators: %s: month and year, such as December 2026. */
							__(
								'No times available in %s or later.',
								'yangra-scheduling'
							),
							month
						);
		}

		return el(
			'div',
			{ className: 'yangra-booking__empty' },
			el( 'p', {}, message ),
			next === 'searching' &&
				el(
					'p',
					{},
					__(
						'Looking for the next available date…',
						'yangra-scheduling'
					)
				),
			next === 'found' &&
				el(
					'button',
					{
						type: 'button',
						className: 'yangra-booking__jump',
						'data-focus': 'jump',
						onClick: jumpToNext,
					},
					__( 'Jump to next available', 'yangra-scheduling' )
				)
		);
	}

	// Required fields carry `required`; optional ones say so in their label, so neither relies on colour.
	function renderField( { name, required } ) {
		const { label, type, autocomplete } = FIELDS()[ name ];
		const error = state.fieldErrors[ name ];
		const errorId = `${ id }-${ name }-error`;
		const fromAccount = locked()?.[ name ];
		const hintId = `${ id }-account`;
		const describedBy = [
			fromAccount !== undefined && hintId,
			error && errorId,
		].filter( Boolean );

		if ( fromAccount !== undefined ) {
			state.values[ name ] = fromAccount;
		}

		const props = {
			id: `${ id }-${ name }`,
			'data-focus': `field-${ name }`,
			name,
			autocomplete,
			required,
			readonly: fromAccount !== undefined,
			'aria-invalid': error ? 'true' : undefined,
			'aria-describedby': describedBy.length
				? describedBy.join( ' ' )
				: undefined,
			onInput: ( event ) => {
				state.values[ name ] = event.target.value;
			},
		};

		return el(
			'p',
			{ className: 'yangra-booking__field' },
			el(
				'label',
				{ for: props.id },
				label,
				! required &&
					el(
						'span',
						{ className: 'yangra-booking__optional' },
						` ${ __( '(optional)', 'yangra-scheduling' ) }`
					)
			),
			type === 'textarea'
				? el(
						'textarea',
						{ ...props, rows: '4' },
						state.values[ name ]
					)
				: el( 'input', {
						...props,
						type,
						value: state.values[ name ],
					} ),
			name === 'email' &&
				fromAccount !== undefined &&
				el(
					'span',
					{ id: hintId, className: 'yangra-booking__hint' },
					__(
						'Your name and email come from your account.',
						'yangra-scheduling'
					)
				),
			error &&
				el(
					'span',
					{ id: errorId, className: 'yangra-booking__error' },
					error
				)
		);
	}

	// A custom field the owner added. Help text and errors are tied to the control with aria-describedby;
	// radio buttons are grouped under a legend.
	function renderCustomField( field ) {
		const { key, type, label, help, required, options } = field;
		const base = `${ id }-field-${ key }`;
		const error = state.fieldErrors[ `fields.${ key }` ];
		const helpId = `${ base }-help`;
		const errorId = `${ base }-error`;
		const describedBy =
			[ help && helpId, error && errorId ]
				.filter( Boolean )
				.join( ' ' ) || undefined;
		const value = state.values.fields[ key ] ?? blankAnswer( field );
		const set = ( answer ) => {
			state.values.fields[ key ] = answer;
		};
		const optional =
			! required &&
			el(
				'span',
				{ className: 'yangra-booking__optional' },
				` ${ __( '(optional)', 'yangra-scheduling' ) }`
			);
		const notes = [
			help &&
				el(
					'span',
					{ id: helpId, className: 'yangra-booking__hint' },
					help
				),
			error &&
				el(
					'span',
					{ id: errorId, className: 'yangra-booking__error' },
					error
				),
		];
		const common = {
			'aria-invalid': error ? 'true' : undefined,
			'aria-describedby': describedBy,
		};

		if ( type === 'checkbox' ) {
			return el(
				'p',
				{ className: 'yangra-booking__field yangra-booking__consent' },
				el(
					'span',
					{ className: 'yangra-booking__check' },
					el( 'input', {
						...common,
						id: base,
						'data-focus': `custom-${ key }`,
						type: 'checkbox',
						required,
						checked: value === true,
						onChange: ( event ) => set( event.target.checked ),
					} ),
					el( 'label', { for: base }, label )
				),
				notes
			);
		}

		if ( type === 'radio' ) {
			return el(
				'fieldset',
				{
					className: 'yangra-booking__field yangra-booking__choices',
					'aria-describedby': describedBy,
				},
				el( 'legend', {}, label, optional ),
				options.map( ( option, index ) =>
					el(
						'span',
						{ className: 'yangra-booking__check' },
						el( 'input', {
							id: `${ base }-${ index }`,
							'data-focus': `custom-${ key }-${ index }`,
							type: 'radio',
							name: base,
							value: option,
							required,
							checked: value === option,
							'aria-invalid': error ? 'true' : undefined,
							onChange: () => set( option ),
						} ),
						el( 'label', { for: `${ base }-${ index }` }, option )
					)
				),
				notes
			);
		}

		let control;
		if ( type === 'select' ) {
			control = el(
				'select',
				{
					...common,
					id: base,
					'data-focus': `custom-${ key }`,
					required,
					onChange: ( event ) => set( event.target.value ),
				},
				el(
					'option',
					{ value: '', selected: value === '' },
					__( 'Choose…', 'yangra-scheduling' )
				),
				options.map( ( option ) =>
					el(
						'option',
						{ value: option, selected: value === option },
						option
					)
				)
			);
		} else if ( type === 'textarea' ) {
			control = el(
				'textarea',
				{
					...common,
					id: base,
					'data-focus': `custom-${ key }`,
					rows: '4',
					required,
					onInput: ( event ) => set( event.target.value ),
				},
				value
			);
		} else {
			control = el( 'input', {
				...common,
				id: base,
				'data-focus': `custom-${ key }`,
				type,
				step: type === 'number' ? 'any' : undefined,
				autocomplete: type === 'email' ? 'email' : 'off',
				required,
				value,
				onInput: ( event ) => set( event.target.value ),
			} );
		}

		return el(
			'p',
			{ className: 'yangra-booking__field' },
			el( 'label', { for: base }, label, optional ),
			control,
			notes
		);
	}

	// In place of the form on a calendar that requires login. Login comes back to this page.
	function renderLoginPrompt() {
		const href = loginLink(
			config.loginUrl,
			root.ownerDocument.defaultView.location.href
		);

		return el(
			'div',
			{ className: 'yangra-booking__login-prompt' },
			el(
				'p',
				{},
				__(
					'You need to log in to book this calendar.',
					'yangra-scheduling'
				)
			),
			href &&
				el(
					'a',
					{ className: 'yangra-booking__login', href },
					__( 'Log in to book', 'yangra-scheduling' )
				)
		);
	}

	// The privacy consent checkbox. Its link opens in a new tab, so the visitor keeps what they typed.
	function renderConsent() {
		const { privacyUrl } = formSettings( state.calendar?.form );
		const error = state.fieldErrors.consent;
		const inputId = `${ id }-consent`;
		const errorId = `${ id }-consent-error`;
		let text;

		if ( privacyUrl ) {
			/* translators: %s: "privacy policy", linked to the site's privacy policy page. */
			const [ before, after = '' ] = __(
				'I agree to the %s.',
				'yangra-scheduling'
			).split( '%s' );

			text = [
				before,
				el(
					'a',
					{ href: privacyUrl, target: '_blank', rel: 'noopener' },
					__( 'privacy policy', 'yangra-scheduling' ),
					el(
						'span',
						{ className: 'yangra-booking__sr' },
						` ${ __( '(opens in a new tab)', 'yangra-scheduling' ) }`
					)
				),
				after,
			];
		} else {
			text = __(
				'I agree to my details being stored to manage this booking.',
				'yangra-scheduling'
			);
		}

		return el(
			'p',
			{ className: 'yangra-booking__field yangra-booking__consent' },
			el(
				'span',
				{ className: 'yangra-booking__check' },
				el( 'input', {
					id: inputId,
					'data-focus': 'field-consent',
					name: 'consent',
					type: 'checkbox',
					required: true,
					checked: state.values.consent,
					'aria-invalid': error ? 'true' : undefined,
					'aria-describedby': error ? errorId : undefined,
					onChange: ( event ) => {
						state.values.consent = event.target.checked;
					},
				} ),
				el( 'label', { for: inputId }, text )
			),
			error &&
				el(
					'span',
					{ id: errorId, className: 'yangra-booking__error' },
					error
				)
		);
	}

	// Moves the booking to the chosen time. Hands over to `move.onDone` once it moved.
	async function submitMove( event ) {
		event.preventDefault();
		if ( state.submitting || state.slotGone ) {
			return;
		}

		stopWatching();
		state.submitting = true;
		state.moveError = '';
		announce( __( 'Moving your booking…', 'yangra-scheduling' ) );
		render();

		try {
			const booking = await move.submit( state.slot.start );
			state.submitting = false;
			move.onDone( booking );
			return;
		} catch ( error ) {
			if ( MOVE_GONE.includes( error.code ) ) {
				showSlotGone(
					error.code === 'yangra_scheduling_slot_full'
						? JUST_BOOKED()
						: error.message
				);
				focusAfterRender = '.yangra-booking__another';
			} else {
				state.moveError = error.message;
				focusAfterRender = '.yangra-booking__move-error';
				announce( error.message );
				watchFormSlot();
			}
		}

		state.submitting = false;
		render();
	}

	// In place of the form when moving a booking: the new time, and a button to confirm it.
	function renderMoveForm() {
		const busy = state.submitting || state.slotGone;

		return el(
			'form',
			{
				className: 'yangra-booking__form yangra-booking__move',
				noValidate: true,
				onSubmit: submitMove,
			},
			el(
				'p',
				{ className: 'yangra-booking__summary' },
				sprintf(
					/* translators: %s: the new date and time, such as "Tue, Nov 3 · 9:00 AM–9:30 AM · Consultation". */
					__( 'New time: %s', 'yangra-scheduling' ),
					summary( state.slot )
				)
			),
			renderTimezoneNote(),
			state.slotGone &&
				el(
					'div',
					{ className: 'yangra-booking__gone' },
					el( 'p', {}, state.goneMessage ),
					el(
						'button',
						{
							type: 'button',
							className: 'yangra-booking__another',
							onClick: pickAnotherTime,
						},
						__( 'Pick another time', 'yangra-scheduling' )
					)
				),
			state.moveError &&
				el(
					'p',
					{
						className:
							'yangra-booking__error yangra-booking__move-error',
						tabindex: '-1',
					},
					state.moveError
				),
			el(
				'p',
				{ className: 'yangra-booking__actions' },
				el(
					'button',
					{
						type: 'submit',
						className: 'yangra-booking__submit',
						'data-focus': 'submit',
						// aria-disabled, so focus stays on it while moving; submitMove() ignores it then.
						'aria-disabled': busy ? 'true' : undefined,
					},
					state.submitting
						? __( 'Moving…', 'yangra-scheduling' )
						: __( 'Move to this time', 'yangra-scheduling' )
				),
				el(
					'button',
					{
						type: 'button',
						className: 'yangra-booking__back',
						'data-focus': 'back',
						disabled: state.submitting,
						onClick: () => {
							stopWatching();
							state.step = 'pick';
							state.slot = null;
							state.slotGone = false;
							state.goneMessage = '';
							state.moveError = '';
							focusAfterRender = '.yangra-booking__time';
							announce( '' );
							render();
						},
					},
					__( 'Back', 'yangra-scheduling' )
				)
			)
		);
	}

	async function submit( event ) {
		event.preventDefault();
		if ( state.submitting || state.slotGone ) {
			return;
		}

		const captchaToken = captcha?.token() ?? '';
		if ( captcha && ! captchaToken ) {
			state.captchaError = __(
				'Please complete the challenge below.',
				'yangra-scheduling'
			);
			announce( state.captchaError );
			render();
			return;
		}

		stopWatching();
		state.submitting = true;
		state.fieldErrors = {};
		state.captchaError = '';
		announce( __( 'Booking…', 'yangra-scheduling' ) );
		render();

		try {
			const booking = await api.book( state.slot.start, {
				...bookingDetails( state.values, state.calendar?.form ),
				timezone: state.timezone,
				website: state.values.website,
				form_token: state.calendar?.form_token ?? '',
				captcha_token: captchaToken,
			} );
			state.manageUrl = booking?.manage_url ?? '';
			// Approval: the booking is a request until the owner approves it.
			state.pending = booking?.status === 'pending';
			state.message = afterBookingMessage( booking );
			state.redirectUrl =
				typeof booking?.redirect_url === 'string'
					? booking.redirect_url
					: '';
			state.step = 'done';
			focusAfterRender = '.yangra-booking__done-heading';
			announce(
				[
					state.pending
						? __(
								'Your booking request is sent and awaiting approval.',
								'yangra-scheduling'
							)
						: __(
								'Your booking is confirmed.',
								'yangra-scheduling'
							),
					state.redirectUrl &&
						__(
							'Taking you to the next step…',
							'yangra-scheduling'
						),
				]
					.filter( Boolean )
					.join( ' ' )
			);
			if ( state.redirectUrl ) {
				cancelRedirect = scheduleRedirect( state.redirectUrl );
			}
		} catch ( error ) {
			state.fieldErrors = error.data?.fields ?? {};

			if ( error.code === 'yangra_scheduling_captcha_failed' ) {
				state.captchaError = error.message;
				announce( error.message );
				watchFormSlot();
			} else if ( error.code === 'yangra_scheduling_login_required' ) {
				state.loggedOut = true;
				focusAfterRender = '.yangra-booking__login';
				announce( error.message );
			} else if ( SLOT_GONE.includes( error.code ) ) {
				// A seat lost at submit reads the same as one the live check caught.
				showSlotGone(
					error.code === 'yangra_scheduling_slot_full'
						? JUST_BOOKED()
						: error.message
				);
				focusAfterRender = '.yangra-booking__another';
			} else {
				focusAfterRender = '[aria-invalid="true"]';
				announce( error.message );
				watchFormSlot();
			}
		}

		// A token is good for one check only, so every attempt gets a fresh challenge.
		captcha?.reset();
		state.submitting = false;
		render();
	}

	/**
	 * The owner's message from the booking response, its placeholders filled in as the confirmation shows them:
	 * the date and time in the display timezone and format.
	 *
	 * @param {Object|undefined} booking The booking just made.
	 * @return {string} Plain text; empty when the calendar shows none.
	 */
	function afterBookingMessage( booking ) {
		if ( typeof booking?.message !== 'string' || booking.message === '' ) {
			return '';
		}

		const start = new Date( state.slot.start );

		return fillMessage( booking.message, {
			name: locked()?.name ?? state.values.name,
			booking_id: String( booking.id ?? '' ),
			calendar: state.calendar?.name ?? '',
			date: formats.dayShort.format( start ),
			time: formats.time.format( start ),
			status: booking.status ?? '',
		} );
	}

	// The honeypot: off-screen and hidden from assistive technology, so only a bot fills it in.
	function renderHoneypot() {
		return el(
			'div',
			{ className: 'yangra-booking__hp', 'aria-hidden': 'true' },
			el(
				'label',
				{ for: `${ id }-website` },
				__( 'Leave this field empty', 'yangra-scheduling' )
			),
			el( 'input', {
				id: `${ id }-website`,
				name: 'website',
				type: 'text',
				tabindex: '-1',
				autocomplete: 'off',
				value: state.values.website,
				onInput: ( event ) => {
					state.values.website = event.target.value;
				},
			} )
		);
	}

	function renderForm() {
		if ( move ) {
			return renderMoveForm();
		}

		const login = loginRequired();

		return el(
			'form',
			{
				className: 'yangra-booking__form',
				noValidate: true,
				onSubmit: submit,
			},
			el(
				'p',
				{ className: 'yangra-booking__summary' },
				summary( state.slot )
			),
			renderTimezoneNote(),
			state.slotGone &&
				el(
					'div',
					{ className: 'yangra-booking__gone' },
					el( 'p', {}, state.goneMessage ),
					el(
						'button',
						{
							type: 'button',
							className: 'yangra-booking__another',
							onClick: pickAnotherTime,
						},
						__( 'Pick another time', 'yangra-scheduling' )
					)
				),
			login && renderLoginPrompt(),
			! login && textFields( state.calendar?.form ).map( renderField ),
			! login &&
				customFields( state.calendar?.form ).map( renderCustomField ),
			! login &&
				formSettings( state.calendar?.form ).consent &&
				renderConsent(),
			! login && renderHoneypot(),
			el(
				'p',
				{ className: 'yangra-booking__actions' },
				! login &&
					el(
						'button',
						{
							type: 'submit',
							className: 'yangra-booking__submit',
							'data-focus': 'submit',
							// aria-disabled, not disabled, so focus stays on it while booking; submit() ignores it then.
							'aria-disabled':
								state.submitting || state.slotGone
									? 'true'
									: undefined,
						},
						state.submitting
							? __( 'Booking…', 'yangra-scheduling' )
							: __( 'Book', 'yangra-scheduling' )
					),
				el(
					'button',
					{
						type: 'button',
						className: 'yangra-booking__back',
						'data-focus': 'back',
						onClick: () => {
							stopWatching();
							state.step = 'pick';
							state.slot = null;
							state.slotGone = false;
							state.goneMessage = '';
							focusAfterRender = '.yangra-booking__time';
							announce( '' );
							render();
						},
					},
					__( 'Back', 'yangra-scheduling' )
				)
			)
		);
	}

	function renderDone() {
		return el(
			'div',
			{ className: 'yangra-booking__done' },
			el(
				'p',
				{ className: 'yangra-booking__done-heading', tabindex: '-1' },
				state.pending
					? __( 'Request sent!', 'yangra-scheduling' )
					: __( 'You’re booked!', 'yangra-scheduling' )
			),
			el(
				'p',
				{ className: 'yangra-booking__summary' },
				summary( state.slot )
			),
			state.pending &&
				el(
					'p',
					{ className: 'yangra-booking__pending' },
					__(
						'Your booking is awaiting approval. We’ll hold this time for you and email you once it’s confirmed.',
						'yangra-scheduling'
					)
				),
			state.message &&
				el(
					'p',
					{ className: 'yangra-booking__message' },
					messageNodes( state.message )
				),
			state.redirectUrl &&
				el(
					'p',
					{ className: 'yangra-booking__next' },
					__( 'Taking you to the next step…', 'yangra-scheduling' ),
					' ',
					el(
						'a',
						{ href: state.redirectUrl },
						__( 'Continue now', 'yangra-scheduling' )
					)
				),
			renderTimezoneNote(),
			// Not for a request awaiting approval: its time isn't confirmed yet.
			! state.pending &&
				addToCalendar( {
					restUrl: config.restUrl,
					token: tokenFromUrl( state.manageUrl ),
					manageUrl: state.manageUrl,
					title: state.calendar?.name ?? '',
					start: state.slot.start,
					end: state.slot.end,
					announce,
				} ),
			state.manageUrl &&
				el(
					'p',
					{ className: 'yangra-booking__manage' },
					el(
						'a',
						{ href: state.manageUrl },
						state.pending
							? __(
									'View or cancel this request',
									'yangra-scheduling'
								)
							: __(
									'View or cancel this booking',
									'yangra-scheduling'
								)
					),
					' ',
					__(
						'We’ve also emailed you this link.',
						'yangra-scheduling'
					)
				),
			el(
				'button',
				{ type: 'button', onClick: pickAnotherTime },
				__( 'Book another time', 'yangra-scheduling' )
			)
		);
	}

	render();

	api.calendar()
		.then( ( calendar ) => {
			state.calendar = calendar;
			timezones = timezoneOptions( [
				initialTimezone,
				'UTC',
				calendar.timezone,
			] );

			// A long minimum notice can make the first bookable month a later one.
			if ( fitMonths() ) {
				loadMonth();
			} else {
				checkEmpty();
				render();
			}
		} )
		.catch( ( error ) => announce( error.message ) );

	loadMonth();
}
