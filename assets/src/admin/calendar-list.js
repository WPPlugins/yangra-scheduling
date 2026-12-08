/**
 * Every calendar, and a form to add one while the edition's limit allows.
 */

import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner, TextControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';

import { editorUrl } from './app';
import { shortcodeFor } from './shortcode';
import CopyShortcode from './copy-button';

/**
 * @param {Object} props
 * @param {Object} props.config Screen config.
 * @return {Element} List.
 */
export default function CalendarList( { config } ) {
	const [ calendars, setCalendars ] = useState( null );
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

	return (
		<>
			<h1>{ __( 'Calendars', 'yangra-scheduling' ) }</h1>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ calendars === null && ! error && <Spinner /> }
			{ calendars?.length === 0 && (
				<p>
					{ __(
						'There are no calendars yet. Add one to start taking bookings.',
						'yangra-scheduling'
					) }
				</p>
			) }
			{ calendars?.length > 0 && (
				<table className="wp-list-table widefat striped yangra-calendar-list">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Name', 'yangra-scheduling' ) }
							</th>
							<th scope="col">
								{ __( 'Slot length', 'yangra-scheduling' ) }
							</th>
							<th scope="col">
								{ __( 'Seats per slot', 'yangra-scheduling' ) }
							</th>
							<th scope="col">
								{ __( 'Shortcode', 'yangra-scheduling' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ calendars.map( ( calendar ) => (
							<tr key={ calendar.id }>
								<td>
									<strong>
										<a
											href={ editorUrl(
												config,
												calendar.id
											) }
										>
											{ calendar.name }
										</a>
									</strong>
									{
										/**
										 * Filters the actions under a calendar's name, for add-ons.
										 *
										 * @param {Array}  actions          Elements, each with a `key`.
										 * @param {Object} context
										 * @param {Object} context.config   Screen config.
										 * @param {Object} context.calendar The calendar.
										 */
										applyFilters(
											'yangraScheduling.calendarRowActions',
											[],
											{ config, calendar }
										)
									}
								</td>
								<td>
									{ sprintf(
										/* translators: %d: number of minutes. */
										__( '%d min', 'yangra-scheduling' ),
										calendar.slot_minutes
									) }
								</td>
								<td>{ calendar.capacity }</td>
								<td>
									<CopyShortcode
										text={ shortcodeFor(
											config,
											calendar.id
										) }
									/>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
			{ calendars?.length > 0 &&
				/**
				 * Filters what shows under the calendar list, for add-ons.
				 *
				 * @param {Array}  extras            Elements, each with a `key`.
				 * @param {Object} context
				 * @param {Object} context.config    Screen config.
				 * @param {Array}  context.calendars The calendars.
				 */
				applyFilters( 'yangraScheduling.calendarListExtras', [], {
					config,
					calendars,
				} ) }
			{ calendars !== null && <AddCalendar config={ config } /> }
		</>
	);
}

/**
 * Names and creates a calendar, then opens it in the editor.
 *
 * @param {Object} props
 * @param {Object} props.config Screen config.
 * @return {Element} Form.
 */
function AddCalendar( { config } ) {
	const [ name, setName ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const create = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setError( '' );

		try {
			const calendar = await apiFetch( {
				path: '/yangra/v1/admin/calendars',
				method: 'POST',
				data: { name },
			} );
			window.location.assign( editorUrl( config, calendar.id ) );
		} catch ( e ) {
			setError(
				e?.data?.fields?.name ||
					e?.message ||
					__(
						'The calendar could not be created.',
						'yangra-scheduling'
					)
			);
			setBusy( false );
		}
	};

	return (
		<form className="yangra-add-calendar" onSubmit={ create }>
			<h2>{ __( 'Add a calendar', 'yangra-scheduling' ) }</h2>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Name', 'yangra-scheduling' ) }
				value={ name }
				onChange={ setName }
				help={ error }
				className={ error ? 'has-error' : undefined }
			/>
			<Button
				__next40pxDefaultSize
				variant="primary"
				type="submit"
				isBusy={ busy }
				disabled={ busy }
			>
				{ __( 'Add calendar', 'yangra-scheduling' ) }
			</Button>
		</form>
	);
}
