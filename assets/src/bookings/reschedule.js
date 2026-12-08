/**
 * Reschedule on the Bookings screen's booking detail: a date in the calendar's timezone, its open times, and the
 * move. Only active bookings offer it.
 */

import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { localDate, movableSlots } from './times';

/**
 * @param {Object}   props
 * @param {Object}   props.booking The booking.
 * @param {Function} props.act     Runs an action on the booking.
 * @param {string}   props.busy    The action running, or empty.
 * @return {Element} Action.
 */
export default function RescheduleAction( { booking, act, busy } ) {
	const [ open, setOpen ] = useState( false );
	const [ date, setDate ] = useState( () =>
		localDate( booking.start, booking.timezone )
	);
	const [ skipRules, setSkipRules ] = useState( false );
	const [ slots, setSlots ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ start, setStart ] = useState( '' );

	// Closes once the booking has moved.
	useEffect( () => {
		setOpen( false );
		setStart( '' );
	}, [ booking.start ] );

	useEffect( () => {
		if ( ! open || ! date ) {
			return;
		}

		let current = true;
		setSlots( null );
		setLoadError( '' );

		const params = new URLSearchParams( {
			date,
			skip_rules: skipRules ? 'true' : 'false',
		} );
		apiFetch( {
			path: `/yangra/v1/admin/calendars/${ booking.calendar_id }/slots?${ params.toString() }`,
		} )
			.then( ( loaded ) => {
				if ( current ) {
					const movable = movableSlots( loaded, booking.start );
					setSlots( movable );
					setStart( ( chosen ) =>
						movable.some( ( slot ) => slot.start === chosen )
							? chosen
							: ''
					);
				}
			} )
			.catch( ( e ) => {
				if ( current ) {
					setSlots( [] );
					setLoadError(
						e?.message ||
							__(
								'The times could not be loaded.',
								'yangra-scheduling'
							)
					);
				}
			} );

		return () => {
			current = false;
		};
	}, [ open, date, skipRules, booking.calendar_id, booking.start ] );

	if ( ! booking.active || ! booking.calendar ) {
		return null;
	}

	if ( ! open ) {
		return (
			<div className="yangra-booking__action">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					disabled={ busy !== '' }
					onClick={ () => setOpen( true ) }
				>
					{ __( 'Reschedule', 'yangra-scheduling' ) }
				</Button>
			</div>
		);
	}

	let times;
	if ( slots === null ) {
		times = <Spinner />;
	} else if ( loadError ) {
		times = (
			<Notice status="error" isDismissible={ false }>
				{ loadError }
			</Notice>
		);
	} else if ( slots.length === 0 ) {
		times = (
			<p>
				{ __(
					'No open times on this date. Try another date, or ignore the minimum notice and booking window.',
					'yangra-scheduling'
				) }
			</p>
		);
	} else {
		times = (
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'New time', 'yangra-scheduling' ) }
				value={ start }
				options={ [
					{
						label: __( 'Choose a time', 'yangra-scheduling' ),
						value: '',
					},
					...slots.map( ( slot ) => ( {
						value: slot.start,
						label: slot.time,
					} ) ),
				] }
				onChange={ setStart }
			/>
		);
	}

	return (
		<div className="yangra-booking__action">
			<fieldset
				className="yangra-booking__reschedule"
				aria-label={ __( 'Reschedule', 'yangra-scheduling' ) }
			>
				<p>
					{ booking.status === 'pending'
						? __(
								'Move this request to another time on the same calendar. It stays awaiting your approval. The visitor and your recipients are emailed, and the visitor gets a new manage link.',
								'yangra-scheduling'
							)
						: __(
								'Move this booking to another time on the same calendar. The visitor and your recipients are emailed, and the visitor gets a new manage link.',
								'yangra-scheduling'
							) }
				</p>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'Date', 'yangra-scheduling' ) }
					help={ sprintf(
						/* translators: %s: timezone name. */
						__( 'Dates and times are in %s.', 'yangra-scheduling' ),
						booking.timezone
					) }
					value={ date }
					onChange={ setDate }
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Ignore minimum notice and booking window',
						'yangra-scheduling'
					) }
					help={ __(
						'Offers times visitors can’t book yet or any more. Full times are never offered.',
						'yangra-scheduling'
					) }
					checked={ skipRules }
					onChange={ setSkipRules }
				/>
				{ times }
				<div className="yangra-booking__approval">
					<Button
						__next40pxDefaultSize
						variant="primary"
						isBusy={ busy === 'reschedule' }
						disabled={ busy !== '' || ! start }
						onClick={ () =>
							act(
								'reschedule',
								__(
									'Booking moved. The visitor and your recipients are being emailed.',
									'yangra-scheduling'
								),
								{ start, skip_rules: skipRules }
							)
						}
					>
						{ __( 'Move booking', 'yangra-scheduling' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						disabled={ busy !== '' }
						onClick={ () => setOpen( false ) }
					>
						{ __( 'Keep the current time', 'yangra-scheduling' ) }
					</Button>
				</div>
			</fieldset>
		</div>
	);
}
