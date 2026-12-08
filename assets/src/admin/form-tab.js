/**
 * Form tab: which extra fields the booking form asks for, then the custom field builder. Name and email are
 * always asked for.
 */

import { Notice, SelectControl, ToggleControl } from '@wordpress/components';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import FormFieldsBuilder from './form-fields';

/**
 * Choices for a field that can be off, optional or required.
 *
 * @return {Object[]} Options.
 */
const modes = () => [
	{ value: 'off', label: __( 'Off', 'yangra-scheduling' ) },
	{ value: 'optional', label: __( 'Optional', 'yangra-scheduling' ) },
	{ value: 'required', label: __( 'Required', 'yangra-scheduling' ) },
];

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @param {Object}   props.config Screen config.
 * @return {Element} Tab.
 */
export default function FormTab( { draft, change, errors, config } ) {
	const mode = ( field, label, help ) => (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			className={ errors[ field ] ? 'has-error' : undefined }
			label={ label }
			help={ errors[ field ] ?? help }
			value={ draft[ field ] }
			options={ modes() }
			onChange={ ( value ) => change( { [ field ]: value } ) }
		/>
	);

	return (
		<>
			<div className="yangra-fields">
				<p className="yangra-fields__help">
					{ __(
						'Visitors always give their name and email.',
						'yangra-scheduling'
					) }
				</p>
				{ mode( 'phone_field', __( 'Phone', 'yangra-scheduling' ) ) }
				{ mode(
					'notes_field',
					__( 'Notes', 'yangra-scheduling' ),
					__(
						'A box for anything the visitor wants you to know.',
						'yangra-scheduling'
					)
				) }
				<ToggleControl
					__nextHasNoMarginBottom
					className={ errors.consent ? 'has-error' : undefined }
					label={ __(
						'Ask for privacy consent',
						'yangra-scheduling'
					) }
					help={
						errors.consent ??
						__(
							'Visitors must tick a box agreeing to your privacy policy before they can book. The time they agreed is saved with the booking.',
							'yangra-scheduling'
						)
					}
					checked={ Boolean( draft.consent ) }
					onChange={ ( consent ) => change( { consent } ) }
				/>
				{ draft.consent && ! config.privacyUrl && (
					<Notice status="warning" isDismissible={ false }>
						{ config.privacyAdmin
							? createInterpolateElement(
									__(
										'Your site has no privacy policy page, so the checkbox can’t link to one. <a>Choose a privacy policy page</a>.',
										'yangra-scheduling'
									),
									// eslint-disable-next-line jsx-a11y/anchor-has-content -- The text is interpolated.
									{ a: <a href={ config.privacyAdmin } /> }
								)
							: __(
									'Your site has no privacy policy page, so the checkbox can’t link to one.',
									'yangra-scheduling'
								) }
					</Notice>
				) }
			</div>
			<FormFieldsBuilder
				draft={ draft }
				change={ change }
				errors={ errors }
			/>
		</>
	);
}
