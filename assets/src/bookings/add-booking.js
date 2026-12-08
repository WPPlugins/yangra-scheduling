/**
 * Adds a booking on someone's behalf: pick a calendar, a date and one of its open times, then the person's
 * details. The owner may ignore the minimum notice and booking window; a full time can never be booked.
 */

import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { bookingUrl, errorMessage } from './app';

/**
 * A field's label, marked when the calendar's form makes it optional.
 *
 * @param {string} label Label.
 * @param {string} mode  `optional` or `required`.
 * @return {string} Label.
 */
function fieldLabel( label, mode ) {
	return mode === 'optional'
		? sprintf(
				/* translators: %s: field label. */
				__( '%s (optional)', 'yangra-scheduling' ),
				label
			)
		: label;
}

/**
 * @param {Object}   props
 * @param {Object}   props.config    Screen config.
 * @param {Object[]} props.calendars Every calendar.
 * @return {Element} Form.
 */
export default function AddBooking( { config, calendars } ) {
	const [ calendarId, setCalendarId ] = useState( calendars[ 0 ]?.id ?? 0 );
	const [ date, setDate ] = useState( config.today );
	const [ skipRules, setSkipRules ] = useState( false );
	const [ slots, setSlots ] = useState( null );
	const [ slotsError, setSlotsError ] = useState( '' );
	const [ start, setStart ] = useState( '' );
	const [ details, setDetails ] = useState( {
		name: '',
		email: '',
		phone: '',
		notes: '',
	} );
	const [ errors, setErrors ] = useState( {} );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	const calendar = calendars.find( ( c ) => c.id === calendarId );

	useEffect( () => {
		if ( ! calendarId || ! date ) {
			setSlots( [] );
			return;
		}

		let current = true;
		setSlots( null );
		setSlotsError( '' );

		const params = new URLSearchParams( {
			date,
			skip_rules: skipRules ? 'true' : 'false',
		} );
		apiFetch( {
			path: `/yangra/v1/admin/calendars/${ calendarId }/slots?${ params.toString() }`,
		} )
			.then( ( loaded ) => {
				if ( current ) {
					setSlots( loaded );
					setStart( ( chosen ) =>
						loaded.some( ( slot ) => slot.start === chosen )
							? chosen
							: ''
					);
				}
			} )
			.catch( ( e ) => {
				if ( current ) {
					setSlots( [] );
					setSlotsError(
						errorMessage(
							e,
							__(
								'The times could not be loaded.',
								'yangra-scheduling'
							)
						)
					);
				}
			} );

		return () => {
			current = false;
		};
	}, [ calendarId, date, skipRules ] );

	const change = ( field ) => ( value ) => {
		setDetails( ( current ) => ( { ...current, [ field ]: value } ) );
		setErrors( ( current ) => ( { ...current, [ field ]: undefined } ) );
	};

	const submit = async ( event ) => {
		event.preventDefault();

		if ( ! start ) {
			setErrors( {
				start: __( 'Choose a time.', 'yangra-scheduling' ),
			} );
			return;
		}

		setBusy( true );
		setError( '' );
		setErrors( {} );

		try {
			const booking = await apiFetch( {
				path: '/yangra/v1/admin/bookings',
				method: 'POST',
				data: {
					calendar_id: calendarId,
					start,
					skip_rules: skipRules,
					...details,
				},
			} );
			window.location.assign(
				`${ bookingUrl( config, booking.id ) }&added=1`
			);
		} catch ( e ) {
			setErrors( e?.data?.fields || {} );
			setError(
				errorMessage(
					e,
					__( 'The booking could not be added.', 'yangra-scheduling' )
				)
			);
			setBusy( false );
		}
	};

	if ( ! calendar ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'There are no calendars yet. Add one before adding bookings.',
					'yangra-scheduling'
				) }
			</Notice>
		);
	}

	return (
		<form className="yangra-add-booking" onSubmit={ submit } noValidate>
			<p>
				<a href={ config.pageUrl }>
					{ __( '← All bookings', 'yangra-scheduling' ) }
				</a>
			</p>
			<h1>{ __( 'Add booking', 'yangra-scheduling' ) }</h1>
			<p className="description">
				{ __(
					'Book a time for someone who contacted you by phone or email. They get the usual confirmation email, and your recipients are notified.',
					'yangra-scheduling'
				) }
			</p>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			<fieldset className="yangra-add-booking__when">
				<legend>{ __( 'When', 'yangra-scheduling' ) }</legend>
				{ calendars.length > 1 && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Calendar', 'yangra-scheduling' ) }
						value={ String( calendarId ) }
						options={ calendars.map( ( c ) => ( {
							label: c.name,
							value: String( c.id ),
						} ) ) }
						onChange={ ( value ) =>
							setCalendarId( Number( value ) )
						}
					/>
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'Date', 'yangra-scheduling' ) }
					help={ sprintf(
						/* translators: %s: timezone name. */
						__( 'Dates and times are in %s.', 'yangra-scheduling' ),
						calendar.timezone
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
				<TimeChoice
					slots={ slots }
					error={ slotsError }
					value={ start }
					onChange={ ( value ) => {
						setStart( value );
						setErrors( ( current ) => ( {
							...current,
							start: undefined,
						} ) );
					} }
					invalid={ errors.start }
					showSeats={ calendar.capacity > 1 }
				/>
			</fieldset>

			<fieldset className="yangra-add-booking__who">
				<legend>{ __( 'Who', 'yangra-scheduling' ) }</legend>
				<Field
					label={ __( 'Name', 'yangra-scheduling' ) }
					value={ details.name }
					onChange={ change( 'name' ) }
					error={ errors.name }
					autoComplete="off"
				/>
				<Field
					type="email"
					label={ __( 'Email', 'yangra-scheduling' ) }
					value={ details.email }
					onChange={ change( 'email' ) }
					error={ errors.email }
					autoComplete="off"
				/>
				{ calendar.phone_field !== 'off' && (
					<Field
						type="tel"
						label={ fieldLabel(
							__( 'Phone', 'yangra-scheduling' ),
							calendar.phone_field
						) }
						value={ details.phone }
						onChange={ change( 'phone' ) }
						error={ errors.phone }
						autoComplete="off"
					/>
				) }
				{ calendar.notes_field !== 'off' && (
					<TextareaControl
						__nextHasNoMarginBottom
						label={ fieldLabel(
							__( 'Notes', 'yangra-scheduling' ),
							calendar.notes_field
						) }
						help={ errors.notes }
						className={ errors.notes ? 'has-error' : undefined }
						value={ details.notes }
						onChange={ change( 'notes' ) }
						rows={ 3 }
					/>
				) }
			</fieldset>

			<Button
				__next40pxDefaultSize
				variant="primary"
				type="submit"
				isBusy={ busy }
				disabled={ busy }
			>
				{ __( 'Add booking', 'yangra-scheduling' ) }
			</Button>
		</form>
	);
}

/**
 * A text field that shows its error as help.
 *
 * @param {Object} props       TextControl props.
 * @param {string} props.error Error, if any.
 * @return {Element} Field.
 */
function Field( { error, ...props } ) {
	return (
		<TextControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			{ ...props }
			help={ error }
			className={ error ? 'has-error' : undefined }
		/>
	);
}

/**
 * The open times on the chosen date.
 *
 * @param {Object}        props
 * @param {Object[]|null} props.slots     Slots, or null while loading.
 * @param {string}        props.error     Why they couldn't load.
 * @param {string}        props.value     Chosen start.
 * @param {Function}      props.onChange  Receives a start.
 * @param {string}        props.invalid   Error to show.
 * @param {boolean}       props.showSeats Whether to show seats left.
 * @return {Element} Choice.
 */
function TimeChoice( { slots, error, value, onChange, invalid, showSeats } ) {
	if ( slots === null ) {
		return <Spinner />;
	}

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}

	if ( slots.length === 0 ) {
		return (
			<p className="yangra-add-booking__none">
				{ __(
					'No open times on this date. Try another date, or ignore the minimum notice and booking window.',
					'yangra-scheduling'
				) }
			</p>
		);
	}

	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Time', 'yangra-scheduling' ) }
			value={ value }
			help={ invalid }
			className={ invalid ? 'has-error' : undefined }
			options={ [
				{
					label: __( 'Choose a time', 'yangra-scheduling' ),
					value: '',
				},
				...slots.map( ( slot ) => ( {
					value: slot.start,
					label: showSeats
						? sprintf(
								/* translators: 1: time range, 2: number of seats. */
								_n(
									'%1$s (%2$d seat left)',
									'%1$s (%2$d seats left)',
									slot.seats_left,
									'yangra-scheduling'
								),
								slot.time,
								slot.seats_left
							)
						: slot.time,
				} ) ),
			] }
			onChange={ onChange }
		/>
	);
}
