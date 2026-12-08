/**
 * The Reports screen: one calendar's report on one period, with previous / this / next. The period lives in the
 * URL (`&period=week&start=Y-m-d`); without one, the last complete week. A calendar select (with "All calendars")
 * and a period select (`config.periods`, from PHP) pick the report; a custom range gets From and To dates.
 *
 * Extension point: `yangraScheduling.reportActions` (element|null, { report, state }), more buttons beside the
 * navigation.
 */

import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';

import StatusBadge from '../bookings/status-badge';
import Details from './sections';
import {
	ALL_CALENDARS,
	bookingsListUrl,
	formatRate,
	parseReport,
	reportApiPath,
	reportUrl,
} from './url';

/**
 * Navigation and wording for each period kind.
 *
 * @return {Object} By kind: `label`, `previous`, `current`, `next`, `soFar`.
 */
function kinds() {
	return {
		day: {
			label: __( 'Day', 'yangra-scheduling' ),
			previous: __( '‹ Previous day', 'yangra-scheduling' ),
			current: __( 'Today', 'yangra-scheduling' ),
			next: __( 'Next day ›', 'yangra-scheduling' ),
			soFar: __( 'Today, so far', 'yangra-scheduling' ),
		},
		week: {
			label: __( 'Week', 'yangra-scheduling' ),
			previous: __( '‹ Previous week', 'yangra-scheduling' ),
			current: __( 'This week', 'yangra-scheduling' ),
			next: __( 'Next week ›', 'yangra-scheduling' ),
			soFar: __( 'This week, so far', 'yangra-scheduling' ),
		},
		month: {
			label: __( 'Month', 'yangra-scheduling' ),
			previous: __( '‹ Previous month', 'yangra-scheduling' ),
			current: __( 'This month', 'yangra-scheduling' ),
			next: __( 'Next month ›', 'yangra-scheduling' ),
			soFar: __( 'This month, so far', 'yangra-scheduling' ),
		},
		custom: {
			label: __( 'Custom range', 'yangra-scheduling' ),
			previous: __( '‹ Previous range', 'yangra-scheduling' ),
			current: '',
			next: __( 'Next range ›', 'yangra-scheduling' ),
			soFar: '',
		},
	};
}

/**
 * @param {Object} props
 * @param {Object} props.config Screen config from PHP (`window.yangraSchedulingReports`).
 * @return {Element} Screen.
 */
export default function App( { config } ) {
	const periods = config.periods || [ 'week' ];
	const [ state, setState ] = useState( () =>
		parseReport( window.location.search, periods )
	);
	const [ calendars, setCalendars ] = useState( null );
	const [ report, setReport ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/yangra/v1/admin/calendars' } )
			.then( setCalendars )
			.catch( ( e ) =>
				setError(
					e?.message ||
						__(
							'The calendars could not be loaded.',
							'yangra-scheduling'
						)
				)
			);
	}, [] );

	const calendar =
		calendars &&
		( calendars.find( ( item ) => item.id === state.calendar ) ||
			calendars[ 0 ] );
	let subject = calendar?.id || 0;
	if ( state.calendar === ALL_CALENDARS && calendars?.length ) {
		subject = ALL_CALENDARS;
	}

	useEffect( () => {
		if ( ! subject ) {
			return;
		}

		let current = true;
		setReport( null );
		setError( '' );

		apiFetch( {
			path: reportApiPath( subject, state ),
		} )
			.then( ( loaded ) => current && setReport( loaded ) )
			.catch(
				( e ) =>
					current &&
					setError(
						e?.message ||
							__(
								'The report could not be loaded.',
								'yangra-scheduling'
							)
					)
			);

		return () => {
			current = false;
		};
	}, [ subject, state.kind, state.start, state.end ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const go = ( changes ) => {
		const next = { ...state, ...changes };
		setState( next );
		window.history.replaceState(
			null,
			'',
			reportUrl( config.pageUrl, next )
		);
	};

	const heading = (
		<>
			<h1 className="wp-heading-inline">
				{ __( 'Reports', 'yangra-scheduling' ) }
			</h1>
			<hr className="wp-header-end" />
		</>
	);

	if ( calendars !== null && ! calendar ) {
		return (
			<>
				{ heading }
				<p className="yangra-report__empty">
					{ __(
						'There are no calendars yet, so there is nothing to report.',
						'yangra-scheduling'
					) }{ ' ' }
					<a href={ config.calendarUrl }>
						{ __( 'Add a calendar', 'yangra-scheduling' ) }
					</a>
				</p>
			</>
		);
	}

	const controls = calendars && (
		<Controls
			periods={ periods }
			calendars={ calendars }
			state={ state }
			subject={ subject }
			report={ report }
			go={ go }
		/>
	);

	if ( error ) {
		return (
			<>
				{ heading }
				{ controls }
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			</>
		);
	}

	if ( report === null ) {
		return (
			<>
				{ heading }
				{ controls }
				<Spinner />
			</>
		);
	}

	const words = kinds()[ report.period.kind ] || kinds().week;
	const isCurrent = report.current && report.period.start === report.current;
	const isWeek = report.period.kind === 'week';

	return (
		<>
			{ heading }
			{ controls }

			<div className="yangra-report-nav">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () =>
						go( {
							start: report.previous.start,
							end: report.previous.end,
						} )
					}
				>
					{ words.previous }
				</Button>
				{ report.current && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						disabled={ isCurrent }
						onClick={ () => go( { start: report.current } ) }
					>
						{ words.current }
					</Button>
				) }
				<Button
					__next40pxDefaultSize
					variant="secondary"
					disabled={ ! report.next }
					onClick={ () =>
						go( { start: report.next.start, end: report.next.end } )
					}
				>
					{ words.next }
				</Button>
				{ applyFilters( 'yangraScheduling.reportActions', null, {
					report,
					state,
				} ) }
			</div>

			<h2 className="yangra-report-title" aria-live="polite">
				{ report.period.label }
				{ isCurrent && (
					<span className="yangra-report-title__current">
						{ words.soFar }
					</span>
				) }
			</h2>
			<p className="description">
				{ report.calendar
					? sprintf(
							/* translators: 1: calendar name, 2: timezone name, such as Asia/Kathmandu. */
							__(
								'%1$s. Dates are in the calendar’s timezone (%2$s).',
								'yangra-scheduling'
							),
							report.calendar.name,
							report.calendar.timezone
						)
					: sprintf(
							/* translators: %s: timezone name, such as Asia/Kathmandu. */
							__(
								'All calendars. Dates are in the site’s timezone (%s).',
								'yangra-scheduling'
							),
							report.timezone
						) }
			</p>

			<div className="yangra-report">
				<section className="yangra-report__card">
					<h3>{ __( 'New activity', 'yangra-scheduling' ) }</h3>
					<dl className="yangra-report__figures">
						<Figure
							label={ __( 'New bookings', 'yangra-scheduling' ) }
							value={ report.new_activity.new_bookings }
						/>
						<Figure
							label={ __( 'Cancellations', 'yangra-scheduling' ) }
							value={ report.new_activity.cancellations }
						/>
						<Figure
							label={ __( 'Cancel rate', 'yangra-scheduling' ) }
							value={ formatRate(
								report.new_activity.cancel_rate
							) }
						/>
					</dl>
					<p className="yangra-report__note">
						{ isWeek
							? __(
									'Bookings made and cancelled this week, whenever their appointments are.',
									'yangra-scheduling'
								)
							: __(
									'Bookings made and cancelled in this period, whenever their appointments are.',
									'yangra-scheduling'
								) }
					</p>
				</section>

				<section className="yangra-report__card">
					<h3>{ __( 'Appointments held', 'yangra-scheduling' ) }</h3>
					<dl className="yangra-report__figures">
						<Figure
							label={ __( 'Appointments', 'yangra-scheduling' ) }
							value={ report.held }
						/>
					</dl>
					<p className="yangra-report__note">
						{ isWeek
							? __(
									'Appointments this week that weren’t cancelled or rejected.',
									'yangra-scheduling'
								)
							: __(
									'Appointments in this period that weren’t cancelled or rejected.',
									'yangra-scheduling'
								) }
					</p>
				</section>
			</div>

			<Details report={ report } />

			<ComingUp report={ report } config={ config } subject={ subject } />
		</>
	);
}

/**
 * The calendar and period selects, and a custom range's dates.
 *
 * @param {Object}          props
 * @param {string[]}        props.periods   Period kinds offered.
 * @param {Object[]}        props.calendars Calendars to choose from, with "All calendars".
 * @param {Object}          props.state     Screen state.
 * @param {(number|string)} props.subject   The calendar shown, or ALL_CALENDARS.
 * @param {?Object}         props.report    The report shown, once loaded.
 * @param {Function}        props.go        Changes the state.
 * @return {Element} Controls.
 */
function Controls( { periods, calendars, state, subject, report, go } ) {
	const [ from, setFrom ] = useState( state.end ? state.start : '' );
	const [ to, setTo ] = useState( state.end );

	const words = kinds();
	const changeKind = ( kind ) => {
		const start = report?.period.start || state.start;
		const end = report?.period.end || state.end;
		if ( kind === 'custom' ) {
			setFrom( start );
			setTo( end );
			go( { kind, start, end } );
			return;
		}
		go( { kind, start, end: '' } );
	};

	return (
		<div className="yangra-report-controls">
			{ calendars.length > 0 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Calendar', 'yangra-scheduling' ) }
					value={ String( subject ) }
					options={ [
						{
							value: ALL_CALENDARS,
							label: __( 'All calendars', 'yangra-scheduling' ),
						},
						...calendars.map( ( item ) => ( {
							value: String( item.id ),
							label: item.name,
						} ) ),
					] }
					onChange={ ( value ) =>
						go( {
							calendar:
								value === ALL_CALENDARS
									? ALL_CALENDARS
									: parseInt( value, 10 ),
						} )
					}
				/>
			) }
			{ periods.length > 1 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Period', 'yangra-scheduling' ) }
					value={ state.kind }
					options={ periods.map( ( kind ) => ( {
						value: kind,
						label: words[ kind ]?.label || kind,
					} ) ) }
					onChange={ changeKind }
				/>
			) }
			{ state.kind === 'custom' && (
				<form
					className="yangra-report-controls__range"
					onSubmit={ ( event ) => {
						event.preventDefault();
						go( { start: from, end: to } );
					} }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="date"
						label={ __( 'From', 'yangra-scheduling' ) }
						value={ from }
						onChange={ setFrom }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="date"
						label={ __( 'To', 'yangra-scheduling' ) }
						value={ to }
						onChange={ setTo }
					/>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						type="submit"
						disabled={ ! from || ! to }
					>
						{ __( 'Show', 'yangra-scheduling' ) }
					</Button>
				</form>
			) }
		</div>
	);
}

/**
 * One number with its label.
 *
 * @param {Object}        props
 * @param {string}        props.label Label.
 * @param {number|string} props.value Value.
 * @return {Element} Figure.
 */
function Figure( { label, value } ) {
	return (
		<div className="yangra-report__figure">
			<dt>{ label }</dt>
			<dd>{ value }</dd>
		</div>
	);
}

/**
 * What's ahead, each appointment linked to its details, and "and N more" linked to the Bookings list.
 *
 * @param {Object}          props
 * @param {Object}          props.report  Report from the REST API.
 * @param {Object}          props.config  Screen config.
 * @param {(number|string)} props.subject The calendar shown, or ALL_CALENDARS.
 * @return {Element} Section.
 */
function ComingUp( { report, config, subject } ) {
	const { period, bookings, more } = report.coming_up;
	const every = report.calendar === null;

	return (
		<section className="yangra-report__coming-up">
			<h3>
				{ __( 'Coming up', 'yangra-scheduling' ) }{ ' ' }
				<span className="yangra-report__period">{ period.label }</span>
			</h3>

			{ bookings.length === 0 ? (
				<p className="yangra-report__empty">
					{ report.period.kind === 'week'
						? __(
								'Nothing booked for the week after.',
								'yangra-scheduling'
							)
						: __( 'Nothing booked yet.', 'yangra-scheduling' ) }
				</p>
			) : (
				<table className="wp-list-table widefat striped yangra-report__table">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Date', 'yangra-scheduling' ) }
							</th>
							<th scope="col">
								{ __( 'Time', 'yangra-scheduling' ) }
							</th>
							<th scope="col">
								{ __( 'Name', 'yangra-scheduling' ) }
							</th>
							{ every && (
								<th scope="col">
									{ __( 'Calendar', 'yangra-scheduling' ) }
								</th>
							) }
							<th scope="col">
								{ __( 'Status', 'yangra-scheduling' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ bookings.map( ( booking ) => (
							<tr key={ booking.id }>
								<td>{ booking.date }</td>
								<td>{ booking.time }</td>
								<td>
									<a
										href={ `${ config.bookingsUrl }&booking=${ booking.id }` }
									>
										{ booking.name }
									</a>
								</td>
								{ every && <td>{ booking.calendar }</td> }
								<td>
									<StatusBadge status={ booking.status } />
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }

			{ more > 0 && (
				<p className="yangra-report__more">
					<a
						href={ bookingsListUrl(
							config.bookingsUrl,
							subject,
							period
						) }
					>
						{ sprintf(
							/* translators: %d: number of appointments not listed. */
							_n(
								'and %d more',
								'and %d more',
								more,
								'yangra-scheduling'
							),
							more
						) }
					</a>
				</p>
			) }
		</section>
	);
}
