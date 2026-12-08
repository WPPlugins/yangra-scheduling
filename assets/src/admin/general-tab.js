/**
 * General tab: name, description, timezone, slot length, buffer, seats, the login requirement, and what visitors
 * see after booking.
 */

import {
	ComboboxControl,
	RadioControl,
	TextareaControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Props shared by every control: the newer WordPress sizes, and the server's message in place of the help
 * text when the field was rejected.
 *
 * @param {Object} errors Messages by field.
 * @param {string} field  Setting.
 * @param {string} help   Help text when there is no error.
 * @return {Object} Props.
 */
function fieldProps( errors, field, help ) {
	return {
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
		help: errors[ field ] ?? help,
		className: errors[ field ] ? 'has-error' : undefined,
	};
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @param {Object}   props.config Screen config.
 * @return {Element} Tab.
 */
export default function GeneralTab( { draft, change, errors, config } ) {
	const timezones = useMemo( () => {
		const names = config.timezones.includes( draft.timezone )
			? config.timezones
			: [ draft.timezone, ...config.timezones ];

		return names.map( ( name ) => ( {
			value: name,
			label: name.replace( /_/g, ' ' ),
		} ) );
		// Only a saved offset timezone adds to the list, so it never needs rebuilding while editing.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ config.timezones ] );

	const number = ( field ) => ( value ) => change( { [ field ]: value } );

	return (
		<div className="yangra-fields">
			<TextControl
				{ ...fieldProps(
					errors,
					'name',
					__(
						'Shown to visitors above the booking calendar.',
						'yangra-scheduling'
					)
				) }
				label={ __( 'Name', 'yangra-scheduling' ) }
				value={ draft.name }
				onChange={ ( name ) => change( { name } ) }
				maxLength={ 191 }
			/>
			<TextareaControl
				{ ...fieldProps(
					errors,
					'description',
					__(
						'Optional. Shown under the name, as plain text.',
						'yangra-scheduling'
					)
				) }
				label={ __( 'Description', 'yangra-scheduling' ) }
				value={ draft.description }
				onChange={ ( description ) => change( { description } ) }
				rows={ 3 }
			/>
			<ComboboxControl
				{ ...fieldProps(
					errors,
					'timezone',
					__(
						'Your weekly hours are in this timezone. Visitors see times in their own.',
						'yangra-scheduling'
					)
				) }
				label={ __( 'Timezone', 'yangra-scheduling' ) }
				value={ draft.timezone }
				options={ timezones }
				onChange={ ( timezone ) => timezone && change( { timezone } ) }
			/>
			<div className="yangra-fields__row">
				<TextControl
					{ ...fieldProps(
						errors,
						'slot_minutes',
						__(
							'How long each appointment is.',
							'yangra-scheduling'
						)
					) }
					type="number"
					min={ 1 }
					max={ 1440 }
					label={ __( 'Slot length (minutes)', 'yangra-scheduling' ) }
					value={ draft.slot_minutes }
					onChange={ number( 'slot_minutes' ) }
				/>
				<TextControl
					{ ...fieldProps(
						errors,
						'buffer_minutes',
						__( 'A break after each slot.', 'yangra-scheduling' )
					) }
					type="number"
					min={ 0 }
					max={ 1440 }
					label={ __( 'Buffer (minutes)', 'yangra-scheduling' ) }
					value={ draft.buffer_minutes }
					onChange={ number( 'buffer_minutes' ) }
				/>
				<TextControl
					{ ...fieldProps(
						errors,
						'capacity',
						__(
							'More than 1 for group sessions or classes.',
							'yangra-scheduling'
						)
					) }
					type="number"
					min={ 1 }
					max={ 1000 }
					label={ __( 'Seats per slot', 'yangra-scheduling' ) }
					value={ draft.capacity }
					onChange={ number( 'capacity' ) }
				/>
			</div>
			<ToggleControl
				__nextHasNoMarginBottom
				className={ errors.require_login ? 'has-error' : undefined }
				label={ __( 'Require login to book', 'yangra-scheduling' ) }
				help={
					errors.require_login ??
					__(
						'Anyone can see the times, but only logged-in visitors can book. Their name and email come from their account.',
						'yangra-scheduling'
					)
				}
				checked={ Boolean( draft.require_login ) }
				onChange={ ( requireLogin ) =>
					change( { require_login: requireLogin } )
				}
			/>
			<AfterBooking draft={ draft } change={ change } errors={ errors } />
		</div>
	);
}

/**
 * What visitors see after booking: the confirmation, the confirmation with the owner's message, or another page.
 * The message and address are kept when another choice is made, so switching back doesn't lose them.
 *
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @return {Element} Fields.
 */
function AfterBooking( { draft, change, errors } ) {
	const choice = draft.after_booking ?? 'confirmation';

	return (
		<>
			<RadioControl
				className={ errors.after_booking ? 'has-error' : undefined }
				label={ __( 'After booking', 'yangra-scheduling' ) }
				help={ errors.after_booking }
				selected={ choice }
				options={ [
					{
						label: __( 'Show confirmation', 'yangra-scheduling' ),
						value: 'confirmation',
					},
					{
						label: __(
							'Show confirmation with my message',
							'yangra-scheduling'
						),
						value: 'message',
					},
					{
						label: __( 'Go to a page', 'yangra-scheduling' ),
						value: 'redirect',
					},
				] }
				onChange={ ( value ) => change( { after_booking: value } ) }
			/>
			{ choice === 'message' && (
				<TextareaControl
					{ ...fieldProps(
						errors,
						'after_booking_text',
						__(
							'Plain text, up to 1,000 characters. Web addresses become links. Placeholders: {name}, {booking_id}, {calendar}, {date}, {time}, {status}. The date and time are written out in the visitor’s timezone, as in the confirmation.',
							'yangra-scheduling'
						)
					) }
					label={ __( 'Your message', 'yangra-scheduling' ) }
					value={ draft.after_booking_text ?? '' }
					onChange={ ( text ) =>
						change( { after_booking_text: text } )
					}
					rows={ 4 }
					maxLength={ 1000 }
				/>
			) }
			{ choice === 'redirect' && (
				<TextControl
					{ ...fieldProps(
						errors,
						'after_booking_url',
						__(
							'Visitors see the confirmation for 3 seconds, then go here. Starts with https:// or http://. Placeholders: {booking_id}, {calendar}, {date} (YYYY-MM-DD), {time} (24-hour HH:MM), {status} (confirmed or pending); the date and time are in this calendar’s timezone. No personal details are added to the address.',
							'yangra-scheduling'
						)
					) }
					type="url"
					label={ __( 'Page address', 'yangra-scheduling' ) }
					placeholder="https://example.com/thank-you"
					value={ draft.after_booking_url ?? '' }
					onChange={ ( url ) => change( { after_booking_url: url } ) }
				/>
			) }
		</>
	);
}
