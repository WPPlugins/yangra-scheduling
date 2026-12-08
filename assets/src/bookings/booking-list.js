/**
 * The bookings list: filters, search, a sortable table and paging. The filters live in the URL. Rows that can still
 * be cancelled can be chosen and cancelled together.
 */

import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';

import { bookingUrl, errorMessage } from './app';
import {
	bulkResult,
	isCancellable,
	selectableIds,
	toggleAll,
	toggleOne,
} from './bulk';
import BulkCancel from './bulk-cancel';
import { apiPath, defaultFilters, listUrl, parseFilters } from './query';
import ScreenHeader from './screen-header';
import StatusBadge from './status-badge';
import { statusOptions } from './status-options';

const PER_PAGE = 20;

/**
 * @param {Object}   props
 * @param {Object}   props.config    Screen config.
 * @param {Object[]} props.calendars Every calendar.
 * @return {Element} List.
 */
export default function BookingList( { config, calendars } ) {
	const [ filters, setFilters ] = useState( () =>
		parseFilters( window.location.search, config.today )
	);
	const [ draft, setDraft ] = useState( filters );
	const [ result, setResult ] = useState( null );
	const [ error, setError ] = useState( '' );
	// Bookings chosen on this page, by ID. Any reload or new filter clears it.
	const [ selected, setSelected ] = useState( () => new Set() );
	// What the last bulk cancel did, `{ status, message }`, shown above the list.
	const [ notice, setNotice ] = useState( null );
	// Bumped to load the same page again.
	const [ reload, setReload ] = useState( 0 );
	const noticeRef = useRef( null );

	useEffect( () => {
		let current = true;
		setError( '' );
		setSelected( new Set() );

		apiFetch( { path: apiPath( filters, PER_PAGE ), parse: false } )
			.then( async ( response ) => {
				const bookings = await response.json();
				if ( current ) {
					setResult( {
						bookings,
						total: Number( response.headers.get( 'X-WP-Total' ) ),
						pages: Number(
							response.headers.get( 'X-WP-TotalPages' )
						),
					} );
				}
			} )
			.catch( async ( e ) => {
				const body =
					typeof e?.json === 'function'
						? await e.json().catch( () => null )
						: e;
				if ( current ) {
					setError(
						errorMessage(
							body,
							__(
								'The bookings could not be loaded.',
								'yangra-scheduling'
							)
						)
					);
				}
			} );

		return () => {
			current = false;
		};
	}, [ filters, reload ] );

	// The bar the focus was in is gone once the bookings are cancelled, so the outcome takes it.
	useEffect( () => {
		if ( notice ) {
			noticeRef.current?.focus();
		}
	}, [ notice ] );

	const cancelled = ( response ) => {
		setNotice(
			bulkResult(
				response,
				new Map(
					( result?.bookings ?? [] ).map( ( booking ) => [
						booking.id,
						booking,
					] )
				)
			)
		);
		setReload( ( count ) => count + 1 );
	};

	const show = ( next ) => {
		setNotice( null );
		setFilters( next );
		setDraft( next );
		window.history.replaceState(
			null,
			'',
			listUrl( config.pageUrl, next, config.today )
		);
	};

	const apply = ( event ) => {
		event.preventDefault();
		show( { ...draft, page: 1 } );
	};

	const many = calendars.length > 1;

	return (
		<>
			<ScreenHeader config={ config } view="list" />

			<form className="yangra-bookings__filters" onSubmit={ apply }>
				{ many && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Calendar', 'yangra-scheduling' ) }
						value={ String( draft.calendar ) }
						options={ [
							{
								label: __(
									'All calendars',
									'yangra-scheduling'
								),
								value: '0',
							},
							...calendars.map( ( calendar ) => ( {
								label: calendar.name,
								value: String( calendar.id ),
							} ) ),
						] }
						onChange={ ( value ) =>
							setDraft( { ...draft, calendar: Number( value ) } )
						}
					/>
				) }
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Status', 'yangra-scheduling' ) }
					value={ draft.status }
					options={ statusOptions() }
					onChange={ ( status ) => setDraft( { ...draft, status } ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'From', 'yangra-scheduling' ) }
					value={ draft.from }
					onChange={ ( from ) => setDraft( { ...draft, from } ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'To', 'yangra-scheduling' ) }
					value={ draft.to }
					onChange={ ( to ) => setDraft( { ...draft, to } ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="search"
					label={ __( 'Name or email', 'yangra-scheduling' ) }
					value={ draft.search }
					onChange={ ( search ) => setDraft( { ...draft, search } ) }
				/>
				<Button __next40pxDefaultSize variant="secondary" type="submit">
					{ __( 'Filter', 'yangra-scheduling' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ () => show( defaultFilters( config.today ) ) }
				>
					{ __( 'Reset', 'yangra-scheduling' ) }
				</Button>
				{
					// Add-ons add buttons that act on the filtered list, such as an export.
					applyFilters( 'yangraScheduling.bookingListActions', null, {
						filters,
					} )
				}
			</form>
			<p className="description">
				{ __(
					'Dates and times are in each calendar’s timezone.',
					'yangra-scheduling'
				) }
			</p>

			{ notice && (
				<div ref={ noticeRef } tabIndex={ -1 }>
					<Notice
						status={ notice.status }
						onRemove={ () => setNotice( null ) }
					>
						{ notice.message }
					</Notice>
				</div>
			) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ selected.size > 0 && (
				<BulkCancel
					selected={ selected }
					onClear={ () => setSelected( new Set() ) }
					onDone={ cancelled }
				/>
			) }
			{ result === null && ! error && <Spinner /> }
			{ result !== null && (
				<BookingTable
					config={ config }
					result={ result }
					filters={ filters }
					showCalendar={ many }
					show={ show }
					selected={ selected }
					setSelected={ setSelected }
				/>
			) }
		</>
	);
}

/**
 * One page of bookings, with the paging controls.
 *
 * @param {Object}   props
 * @param {Object}   props.config       Screen config.
 * @param {Object}   props.result       `{ bookings, total, pages }`.
 * @param {Object}   props.filters      Filters the page was loaded with.
 * @param {boolean}  props.showCalendar Whether to show the Calendar column.
 * @param {Function} props.show         Shows the list with other filters.
 * @param {Set}      props.selected     Chosen booking IDs.
 * @param {Function} props.setSelected  Changes the choice.
 * @return {Element} Table.
 */
function BookingTable( {
	config,
	result,
	filters,
	showCalendar,
	show,
	selected,
	setSelected,
} ) {
	const { bookings, total, pages } = result;
	const sorted = filters.order === 'desc' ? 'desc' : 'asc';
	// Read once per render: a row that starts while the page is open can still be chosen until the next load,
	// and the server leaves it alone then.
	const now = Date.now();
	const selectable = selectableIds( bookings, now );
	const chosen = selectable.filter( ( id ) => selected.has( id ) ).length;

	if ( total === 0 ) {
		return (
			<p className="yangra-bookings__empty">
				{ filters.from === config.today &&
				! filters.to &&
				! filters.search &&
				! filters.status
					? __(
							'No upcoming bookings. To see past ones, clear the From date.',
							'yangra-scheduling'
						)
					: __(
							'No bookings match these filters.',
							'yangra-scheduling'
						) }
			</p>
		);
	}

	return (
		<>
			<Paging
				filters={ filters }
				total={ total }
				pages={ pages }
				show={ show }
			/>
			<table className="wp-list-table widefat striped yangra-bookings__table">
				<thead>
					<tr>
						<td className="manage-column check-column">
							<input
								type="checkbox"
								aria-label={ __(
									'Select all bookings on this page that can be cancelled',
									'yangra-scheduling'
								) }
								disabled={ selectable.length === 0 }
								checked={
									selectable.length > 0 &&
									chosen === selectable.length
								}
								ref={ ( input ) => {
									if ( input ) {
										input.indeterminate =
											chosen > 0 &&
											chosen < selectable.length;
									}
								} }
								onChange={ () =>
									setSelected(
										toggleAll( selected, selectable )
									)
								}
							/>
						</td>
						<th
							scope="col"
							className={ `sortable sorted ${ sorted }` }
							aria-sort={
								sorted === 'asc' ? 'ascending' : 'descending'
							}
						>
							<button
								type="button"
								className="yangra-bookings__sort"
								onClick={ () =>
									show( {
										...filters,
										order:
											sorted === 'asc' ? 'desc' : 'asc',
										page: 1,
									} )
								}
							>
								<span>
									{ __( 'When', 'yangra-scheduling' ) }
								</span>
								<span className="sorting-indicators">
									<span
										className="sorting-indicator asc"
										aria-hidden="true"
									/>
									<span
										className="sorting-indicator desc"
										aria-hidden="true"
									/>
								</span>
								<span className="screen-reader-text">
									{ sorted === 'asc'
										? __(
												'Sort latest first.',
												'yangra-scheduling'
											)
										: __(
												'Sort soonest first.',
												'yangra-scheduling'
											) }
								</span>
							</button>
						</th>
						<th scope="col">
							{ __( 'Name', 'yangra-scheduling' ) }
						</th>
						<th scope="col">
							{ __( 'Phone', 'yangra-scheduling' ) }
						</th>
						{ showCalendar && (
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
							<th scope="row" className="check-column">
								<input
									type="checkbox"
									aria-label={ sprintf(
										/* translators: 1: visitor's name, 2: date, 3: time. */
										__(
											'Select %1$s, %2$s %3$s',
											'yangra-scheduling'
										),
										booking.name,
										booking.date,
										booking.time
									) }
									title={
										isCancellable( booking, now )
											? undefined
											: __(
													'Only bookings that are confirmed or awaiting approval, and haven’t started, can be cancelled here.',
													'yangra-scheduling'
												)
									}
									disabled={ ! isCancellable( booking, now ) }
									checked={ selected.has( booking.id ) }
									onChange={ () =>
										setSelected(
											toggleOne( selected, booking.id )
										)
									}
								/>
							</th>
							<td>
								<a href={ bookingUrl( config, booking.id ) }>
									{ booking.date }
								</a>
								<br />
								{ booking.time }
							</td>
							<td>
								<strong>
									<a
										href={ bookingUrl(
											config,
											booking.id
										) }
									>
										{ booking.name }
									</a>
								</strong>
								<br />
								{ booking.email }
							</td>
							<td>{ booking.phone || '—' }</td>
							{ showCalendar && (
								<td>
									{ booking.calendar ||
										__( '(deleted)', 'yangra-scheduling' ) }
								</td>
							) }
							<td>
								<StatusBadge status={ booking.status } />
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
			<Paging
				filters={ filters }
				total={ total }
				pages={ pages }
				show={ show }
			/>
		</>
	);
}

/**
 * The count and previous/next page buttons.
 *
 * @param {Object}   props
 * @param {Object}   props.filters Current filters.
 * @param {number}   props.total   Bookings that match.
 * @param {number}   props.pages   Pages.
 * @param {Function} props.show    Shows the list with other filters.
 * @return {Element} Paging.
 */
function Paging( { filters, total, pages, show } ) {
	const go = ( page ) => show( { ...filters, page } );

	return (
		<div className="yangra-bookings__paging">
			<span>
				{ sprintf(
					/* translators: %d: number of bookings. */
					_n(
						'%d booking',
						'%d bookings',
						total,
						'yangra-scheduling'
					),
					total
				) }
			</span>
			{ pages > 1 && (
				<>
					<Button
						size="compact"
						variant="secondary"
						disabled={ filters.page <= 1 }
						onClick={ () => go( filters.page - 1 ) }
					>
						{ __( 'Previous', 'yangra-scheduling' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1: current page, 2: number of pages. */
							__( 'Page %1$d of %2$d', 'yangra-scheduling' ),
							filters.page,
							pages
						) }
					</span>
					<Button
						size="compact"
						variant="secondary"
						disabled={ filters.page >= pages }
						onClick={ () => go( filters.page + 1 ) }
					>
						{ __( 'Next', 'yangra-scheduling' ) }
					</Button>
				</>
			) }
		</div>
	);
}
