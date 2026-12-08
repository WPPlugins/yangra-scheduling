/**
 * The custom field builder, under the Form tab's own settings: add, edit, reorder and delete the fields
 * visitors fill in after their name and email.
 */

import {
	Button,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	VisuallyHidden,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	CHOICE_TYPES,
	MAX_FIELDS,
	addField,
	errorsFor,
	fieldsOf,
	moveField,
	optionsToText,
	placeholderFor,
	removeField,
	textToOptions,
	updateField,
} from './custom-fields';

/**
 * Field types, in the order the builder offers them.
 *
 * @return {Object[]} Options.
 */
const types = () => [
	{ value: 'text', label: __( 'Text', 'yangra-scheduling' ) },
	{ value: 'textarea', label: __( 'Paragraph', 'yangra-scheduling' ) },
	{ value: 'select', label: __( 'Dropdown', 'yangra-scheduling' ) },
	{ value: 'radio', label: __( 'Multiple choice', 'yangra-scheduling' ) },
	{ value: 'checkbox', label: __( 'Checkbox', 'yangra-scheduling' ) },
	{ value: 'number', label: __( 'Number', 'yangra-scheduling' ) },
	{ value: 'email', label: __( 'Email', 'yangra-scheduling' ) },
	{ value: 'date', label: __( 'Date', 'yangra-scheduling' ) },
];

/**
 * DOM ID of a control in the builder, so focus can follow a field when it moves.
 *
 * @param {number} index Field.
 * @param {string} part  Control.
 * @return {string} ID.
 */
const domId = ( index, part ) => `yangra-custom-field-${ index }-${ part }`;

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by setting.
 * @return {Element} Builder.
 */
export default function FormFieldsBuilder( { draft, change, errors } ) {
	const fields = fieldsOf( draft );
	const [ confirming, setConfirming ] = useState( null );
	// Where focus goes once the list has re-rendered after a change.
	const focusNext = useRef( null );

	useEffect( () => {
		if ( focusNext.current ) {
			document.getElementById( focusNext.current )?.focus();
			focusNext.current = null;
		}
	} );

	const set = ( next, focus = null ) => {
		focusNext.current = focus;
		change( { form_fields: next } );
	};

	const add = () => {
		setConfirming( null );
		set( addField( fields ), domId( fields.length, 'label' ) );
	};

	// Focus follows the field to its new place, on the same button: disabled buttons stay focusable.
	const move = ( index, by, part ) => {
		setConfirming( null );
		set( moveField( fields, index, by ), domId( index + by, part ) );
	};

	const remove = ( index ) => {
		setConfirming( null );
		const left = fields.length - 1;
		set(
			removeField( fields, index ),
			left === 0
				? 'yangra-custom-field-add'
				: domId( Math.min( index, left - 1 ), 'heading' )
		);
	};

	return (
		<section
			className="yangra-custom-fields"
			aria-labelledby="yangra-custom-fields-title"
		>
			<h3 id="yangra-custom-fields-title">
				{ __( 'Custom fields', 'yangra-scheduling' ) }
			</h3>
			<p className="yangra-fields__help">
				{ __(
					'Ask visitors for anything else, after their name and email. Answers are saved with the booking, shown on its details, and listed in your new-booking email.',
					'yangra-scheduling'
				) }
			</p>

			{ errors.form_fields && (
				<Notice status="error" isDismissible={ false }>
					{ errors.form_fields }
				</Notice>
			) }

			{ fields.length > 0 && (
				<ol className="yangra-custom-fields__list">
					{ fields.map( ( field, index ) => (
						<FieldEditor
							// Fields have no stable ID until saved; inputs are controlled, so the index is safe.
							key={ index }
							field={ field }
							index={ index }
							count={ fields.length }
							errors={ errorsFor( errors, index ) }
							confirming={ confirming === index }
							onChange={ ( patch ) =>
								set( updateField( fields, index, patch ) )
							}
							onMove={ ( by, part ) => move( index, by, part ) }
							onAskDelete={ () => {
								focusNext.current = domId( index, 'keep' );
								setConfirming( index );
							} }
							onKeep={ () => {
								focusNext.current = domId( index, 'delete' );
								setConfirming( null );
							} }
							onDelete={ () => remove( index ) }
						/>
					) ) }
				</ol>
			) }

			<p>
				<Button
					__next40pxDefaultSize
					id="yangra-custom-field-add"
					variant="secondary"
					accessibleWhenDisabled
					disabled={ fields.length >= MAX_FIELDS }
					onClick={ add }
				>
					{ __( 'Add field', 'yangra-scheduling' ) }
				</Button>
			</p>
			{ fields.length >= MAX_FIELDS && (
				<p className="description">
					{ sprintf(
						/* translators: %d: most custom fields allowed. */
						__(
							'A form can have up to %d custom fields.',
							'yangra-scheduling'
						),
						MAX_FIELDS
					) }
				</p>
			) }
		</section>
	);
}

/**
 * One field's settings.
 *
 * @param {Object}   props
 * @param {Object}   props.field       Field.
 * @param {number}   props.index       Its position.
 * @param {number}   props.count       How many fields there are.
 * @param {Object}   props.errors      Messages by part.
 * @param {boolean}  props.confirming  Whether the delete confirmation shows.
 * @param {Function} props.onChange    Receives changes.
 * @param {Function} props.onMove      Receives -1 or 1, and the button used.
 * @param {Function} props.onAskDelete Shows the delete confirmation.
 * @param {Function} props.onKeep      Hides it.
 * @param {Function} props.onDelete    Deletes the field.
 * @return {Element} Field editor.
 */
function FieldEditor( {
	field,
	index,
	count,
	errors,
	confirming,
	onChange,
	onMove,
	onAskDelete,
	onKeep,
	onDelete,
} ) {
	const name =
		field.label.trim() || __( '(no label yet)', 'yangra-scheduling' );
	const placeholder = placeholderFor( field );
	const hasError = Object.keys( errors ).length > 0;

	return (
		<li
			className={ `yangra-custom-field${ hasError ? ' has-error' : '' }` }
		>
			<h4 id={ domId( index, 'heading' ) } tabIndex={ -1 }>
				{ sprintf(
					/* translators: 1: position of the field, 2: its label. */
					__( 'Field %1$d: %2$s', 'yangra-scheduling' ),
					index + 1,
					name
				) }
			</h4>

			{ errors.field && (
				<Notice status="error" isDismissible={ false }>
					{ errors.field }
				</Notice>
			) }

			<div className="yangra-fields__row">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					id={ domId( index, 'label' ) }
					className={ errors.label ? 'has-error' : undefined }
					label={ __( 'Label', 'yangra-scheduling' ) }
					help={ errors.label }
					value={ field.label }
					onChange={ ( label ) => onChange( { label } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					className={ errors.type ? 'has-error' : undefined }
					label={ __( 'Type', 'yangra-scheduling' ) }
					help={ errors.type }
					value={ field.type }
					options={ types() }
					onChange={ ( type ) => onChange( { type } ) }
				/>
			</div>

			{ CHOICE_TYPES.includes( field.type ) && (
				<TextareaControl
					__nextHasNoMarginBottom
					className={ errors.options ? 'has-error' : undefined }
					label={ __( 'Options', 'yangra-scheduling' ) }
					help={
						errors.options ??
						__( 'One per line.', 'yangra-scheduling' )
					}
					rows={ 4 }
					value={ optionsToText( field.options ) }
					onChange={ ( text ) =>
						onChange( { options: textToOptions( text ) } )
					}
				/>
			) }

			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				className={ errors.help ? 'has-error' : undefined }
				label={ __( 'Help text', 'yangra-scheduling' ) }
				help={
					errors.help ??
					__(
						'Optional. Shown under the field.',
						'yangra-scheduling'
					)
				}
				value={ field.help }
				onChange={ ( help ) => onChange( { help } ) }
			/>

			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Required', 'yangra-scheduling' ) }
				help={
					field.type === 'checkbox'
						? __(
								'Visitors must tick it to book.',
								'yangra-scheduling'
							)
						: __(
								'Visitors must answer to book.',
								'yangra-scheduling'
							)
				}
				checked={ Boolean( field.required ) }
				onChange={ ( required ) => onChange( { required } ) }
			/>

			<p className="description">
				{ placeholder
					? sprintf(
							/* translators: %s: placeholder such as {field:company}. */
							__(
								'In emails, %s is replaced with the answer.',
								'yangra-scheduling'
							),
							placeholder
						)
					: __(
							'Its email placeholder is made from the label when you save.',
							'yangra-scheduling'
						) }
			</p>

			{ confirming ? (
				<div className="yangra-custom-field__confirm" role="group">
					<p>
						{ __(
							'Delete this field? Answers already given stay on their bookings.',
							'yangra-scheduling'
						) }
					</p>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isDestructive
						onClick={ onDelete }
					>
						{ __( 'Delete field', 'yangra-scheduling' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						id={ domId( index, 'keep' ) }
						variant="tertiary"
						onClick={ onKeep }
					>
						{ __( 'Keep it', 'yangra-scheduling' ) }
					</Button>
				</div>
			) : (
				<div className="yangra-custom-field__actions">
					<Button
						__next40pxDefaultSize
						id={ domId( index, 'up' ) }
						variant="tertiary"
						accessibleWhenDisabled
						disabled={ index === 0 }
						onClick={ () => onMove( -1, 'up' ) }
					>
						{ __( 'Move up', 'yangra-scheduling' ) }
						<VisuallyHidden> { name }</VisuallyHidden>
					</Button>
					<Button
						__next40pxDefaultSize
						id={ domId( index, 'down' ) }
						variant="tertiary"
						accessibleWhenDisabled
						disabled={ index === count - 1 }
						onClick={ () => onMove( 1, 'down' ) }
					>
						{ __( 'Move down', 'yangra-scheduling' ) }
						<VisuallyHidden> { name }</VisuallyHidden>
					</Button>
					<Button
						__next40pxDefaultSize
						id={ domId( index, 'delete' ) }
						variant="tertiary"
						isDestructive
						onClick={ onAskDelete }
					>
						{ __( 'Delete', 'yangra-scheduling' ) }
						<VisuallyHidden> { name }</VisuallyHidden>
					</Button>
				</div>
			) }
		</li>
	);
}
