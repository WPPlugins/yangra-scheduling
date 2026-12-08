/**
 * The day view: one calendar's bookings for one day, placed on a time grid in the calendar's timezone. The day,
 * calendar and cancelled toggle live in the URL.
 */

import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { bookingUrl } from './app';
import { DayTrack, formatDay, HOUR_HEIGHT, HourRuler } from './day-grid';
import {
	dayApiPath,
	dayQuery,
	dayUrl,
	layoutDay,
	parseDay,
	shiftDate,
	todayIn,
} from './day';
import { loadAllPages, loadError } from './load';
import ScreenHeader from './screen-header';

/** Bookings per request; a busy day takes several. */
const PER_PAGE = 100;

const DATE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * @param {Object}   props
 * @param {Object}   props.config    Screen config.
 * @param {Object[]} props.calendars Every calendar.
 * @return {Element} Day view.
 */
export default function DayView( { config, calendars } ) {
	const [ state, setState ] = useState( () =>
		parseDay( window.location.search )
	);
	const [ bookings, setBookings ] = useState( null );
	const [ error, setError ] = useState( '' );

	const calendar =
		calendars.find( ( item ) => item.id === state.calendar ) ||
		calendars[ 0 ];
	const timeZone = calendar?.timezone || 'UTC';
	const date = state.date || todayIn( timeZone );
	const calendarId = calendar?.id || 0;

	useEffect( () => {
		if ( ! calendarId ) {
			return;
		}

		let current = true;
		setBookings( null );
		setError( '' );

		loadAllPages( ( page ) =>
			dayApiPath(
				{ date, hideCancelled: state.hideCancelled },
				calendarId,
				page,
				PER_PAGE
			)
		)
			.then( ( loaded ) => current && setBookings( loaded ) )
			.catch( async ( e ) => {
				const message = await loadError(
					e,
					__(
						'The bookings could not be loaded.',
						'yangra-scheduling'
					)
				);
				if ( current ) {
					setError( message );
				}
			} );

		return () => {
			current = false;
		};
	}, [ date, calendarId, state.hideCancelled ] );

	const show = ( next ) => {
		setState( next );
		window.history.replaceState( null, '', dayUrl( config.pageUrl, next ) );
	};

	if ( ! calendar ) {
		return (
			<>
				<ScreenHeader config={ config } view="day" />
				<p className="yangra-bookings__empty">
					{ __(
						'There are no calendars yet, so there are no bookings to show.',
						'yangra-scheduling'
					) }{ ' ' }
					<a href={ config.calendarUrl }>
						{ __( 'Add a calendar', 'yangra-scheduling' ) }
					</a>
				</p>
			</>
		);
	}

	const today = todayIn( timeZone );
	const here = { ...state, date };

	return (
		<>
			<ScreenHeader config={ config } view="day" />

			<div className="yangra-bookings__filters yangra-day-nav">
				{ calendars.length > 1 && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Calendar', 'yangra-scheduling' ) }
						value={ String( calendar.id ) }
						options={ calendars.map( ( item ) => ( {
							label: item.name,
							value: String( item.id ),
						} ) ) }
						onChange={ ( value ) =>
							show( { ...state, calendar: Number( value ) } )
						}
					/>
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'Day', 'yangra-scheduling' ) }
					value={ date }
					onChange={ ( value ) =>
						DATE.test( value ) && show( { ...state, date: value } )
					}
				/>
				<div className="yangra-day-nav__steps">
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ () =>
							show( { ...state, date: shiftDate( date, -1 ) } )
						}
					>
						{ __( '‹ Previous day', 'yangra-scheduling' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						disabled={ date === today }
						onClick={ () => show( { ...state, date: '' } ) }
					>
						{ __( 'Today', 'yangra-scheduling' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ () =>
							show( { ...state, date: shiftDate( date, 1 ) } )
						}
					>
						{ __( 'Next day ›', 'yangra-scheduling' ) }
					</Button>
				</div>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __( 'Hide cancelled', 'yangra-scheduling' ) }
					checked={ state.hideCancelled }
					onChange={ ( hideCancelled ) =>
						show( { ...state, hideCancelled } )
					}
				/>
			</div>

			<h2 className="yangra-day-title" aria-live="polite">
				{ formatDay( date ) }
				{ date === today && (
					<span className="yangra-day-title__today">
						{ __( 'Today', 'yangra-scheduling' ) }
					</span>
				) }
			</h2>
			<p className="description">
				{ sprintf(
					/* translators: %s: timezone name, such as Asia/Kathmandu. */
					__(
						'Times are in the calendar’s timezone (%s).',
						'yangra-scheduling'
					),
					timeZone
				) }
			</p>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ bookings === null && ! error && <Spinner /> }
			{ bookings !== null && (
				<DayGrid
					bookings={ bookings }
					date={ date }
					timeZone={ timeZone }
					href={ ( id ) =>
						`${ bookingUrl( config, id ) }&${ dayQuery( here ) }`
					}
				/>
			) }
		</>
	);
}

/**
 * The grid: an hour ruler and the day's bookings as links, positioned by time and split into lanes where they
 * overlap.
 *
 * @param {Object}   props
 * @param {Object[]} props.bookings The day's bookings.
 * @param {string}   props.date     The day, "Y-m-d".
 * @param {string}   props.timeZone The calendar's timezone.
 * @param {Function} props.href     A booking's URL from its ID.
 * @return {Element} Grid.
 */
function DayGrid( { bookings, date, timeZone, href } ) {
	if ( bookings.length === 0 ) {
		return (
			<p className="yangra-bookings__empty">
				{ __( 'No bookings on this day.', 'yangra-scheduling' ) }
			</p>
		);
	}

	const { startHour, endHour, items } = layoutDay( bookings, date, timeZone );

	return (
		<>
			<p className="yangra-day-count">
				{ sprintf(
					/* translators: %d: number of bookings. */
					_n(
						'%d booking',
						'%d bookings',
						bookings.length,
						'yangra-scheduling'
					),
					bookings.length
				) }
			</p>
			<div
				className="yangra-day"
				style={ { height: ( endHour - startHour ) * HOUR_HEIGHT } }
			>
				<HourRuler startHour={ startHour } endHour={ endHour } />
				<DayTrack
					items={ items }
					startHour={ startHour }
					href={ href }
				/>
			</div>
		</>
	);
}
