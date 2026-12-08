/**
 * Editing a calendar's custom form fields as a list in the draft. Pure, so it is tested alone.
 *
 * Each field is `{ key, type, label, help, required, options }`. A new field has no key: the server makes one
 * from its label on save, and keeps it from then on.
 */

/**
 * Most fields a form may have, as the server allows.
 */
export const MAX_FIELDS = 20;

/**
 * Types whose visitor picks one of the field's options.
 */
export const CHOICE_TYPES = [ 'select', 'radio' ];

/**
 * A blank field, as Add field creates it.
 *
 * @return {Object} Field.
 */
export function newField() {
	return {
		key: '',
		type: 'text',
		label: '',
		help: '',
		required: false,
		options: [],
	};
}

/**
 * The draft's fields, or none.
 *
 * @param {Object} draft Draft settings.
 * @return {Object[]} Fields.
 */
export function fieldsOf( draft ) {
	return Array.isArray( draft?.form_fields ) ? draft.form_fields : [];
}

/**
 * The fields with one appended.
 *
 * @param {Object[]} fields Fields.
 * @return {Object[]} Fields.
 */
export function addField( fields ) {
	return fields.length >= MAX_FIELDS ? fields : [ ...fields, newField() ];
}

/**
 * The fields with one changed.
 *
 * @param {Object[]} fields Fields.
 * @param {number}   index  Which.
 * @param {Object}   patch  Changes.
 * @return {Object[]} Fields.
 */
export function updateField( fields, index, patch ) {
	return fields.map( ( field, at ) =>
		at === index ? { ...field, ...patch } : field
	);
}

/**
 * The fields with one removed.
 *
 * @param {Object[]} fields Fields.
 * @param {number}   index  Which.
 * @return {Object[]} Fields.
 */
export function removeField( fields, index ) {
	return fields.filter( ( field, at ) => at !== index );
}

/**
 * The fields with one moved up (-1) or down (1). Moving past either end changes nothing.
 *
 * @param {Object[]} fields Fields.
 * @param {number}   index  Which.
 * @param {number}   by     -1 or 1.
 * @return {Object[]} Fields.
 */
export function moveField( fields, index, by ) {
	const to = index + by;

	if ( to < 0 || to >= fields.length || index < 0 ) {
		return fields;
	}

	const moved = [ ...fields ];
	[ moved[ index ], moved[ to ] ] = [ moved[ to ], moved[ index ] ];

	return moved;
}

/**
 * Options as the textarea shows them, one per line.
 *
 * @param {string[]} options Options.
 * @return {string} Text.
 */
export function optionsToText( options ) {
	return Array.isArray( options ) ? options.join( '\n' ) : '';
}

/**
 * Options from the textarea, one per line. Blank lines are kept while the owner types; the server drops them.
 *
 * @param {string} text Text.
 * @return {string[]} Options.
 */
export function textToOptions( text ) {
	return text === '' ? [] : text.split( /\r?\n/ );
}

/**
 * The email placeholder for a saved field, such as `{field:company}`, or empty for one not saved yet.
 *
 * @param {Object} field Field.
 * @return {string} Placeholder.
 */
export function placeholderFor( field ) {
	return field.key ? `{field:${ field.key }}` : '';
}

/**
 * The server's messages for one field, by part: `label`, `type`, `help`, `options`, and `field` for the rest.
 *
 * @param {Object} errors Messages by setting.
 * @param {number} index  Which field.
 * @return {Object} Messages by part.
 */
export function errorsFor( errors, index ) {
	const prefix = `form_fields.${ index }`;
	const parts = {};

	for ( const [ key, message ] of Object.entries( errors ) ) {
		if ( key === prefix ) {
			parts.field = message;
		} else if ( key.startsWith( `${ prefix }.` ) ) {
			const part = key.slice( prefix.length + 1 );
			const known = [ 'label', 'type', 'help', 'options' ];

			parts[ known.includes( part ) ? part : 'field' ] = message;
		}
	}

	return parts;
}
