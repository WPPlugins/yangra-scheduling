/**
 * Which fields the booking form shows, from the calendar's public `form` config. Pure, so it is tested alone.
 */

/**
 * What a form asks for before the calendar's config has arrived: name and email only.
 */
const NO_EXTRAS = { phone: 'off', notes: 'off', consent: false };

const MODES = [ 'off', 'optional', 'required' ];

/**
 * Custom field types the widget can show.
 */
const TYPES = [
	'text',
	'textarea',
	'select',
	'checkbox',
	'radio',
	'number',
	'email',
	'date',
];

/**
 * The form's custom fields, in order, skipping any the widget can't show.
 *
 * @param {Object|undefined} form The calendar's `form` config.
 * @return {{key: string, type: string, label: string, help: string, required: boolean, options: string[]}[]} Fields.
 */
export function customFields( form ) {
	const fields = Array.isArray( form?.fields ) ? form.fields : [];

	return fields
		.filter(
			( field ) =>
				typeof field?.key === 'string' &&
				field.key !== '' &&
				typeof field.label === 'string' &&
				TYPES.includes( field.type )
		)
		.map( ( field ) => ( {
			key: field.key,
			type: field.type,
			label: field.label,
			help: typeof field.help === 'string' ? field.help : '',
			required: field.required === true,
			options: Array.isArray( field.options )
				? field.options.filter(
						( option ) => typeof option === 'string'
					)
				: [],
		} ) );
}

/**
 * A custom field's value before the visitor answers: unticked for a checkbox, empty otherwise.
 *
 * @param {Object} field Field from customFields().
 * @return {boolean|string} Value.
 */
export function blankAnswer( field ) {
	return field.type === 'checkbox' ? false : '';
}

/**
 * The form config with anything missing or unknown read as off.
 *
 * @param {Object|undefined} form The calendar's `form` config.
 * @return {{phone: string, notes: string, consent: boolean, privacyUrl: string}} Settings.
 */
export function formSettings( form ) {
	const mode = ( value ) => ( MODES.includes( value ) ? value : 'off' );

	return {
		phone: mode( form?.phone ?? NO_EXTRAS.phone ),
		notes: mode( form?.notes ?? NO_EXTRAS.notes ),
		consent: form?.consent === true,
		privacyUrl:
			typeof form?.privacy_url === 'string' ? form.privacy_url : '',
	};
}

/**
 * The text fields to show, in order. Name and email are always there and required.
 *
 * @param {Object|undefined} form The calendar's `form` config.
 * @return {{name: string, required: boolean}[]} Fields.
 */
export function textFields( form ) {
	const settings = formSettings( form );

	return [
		{ name: 'name', required: true },
		{ name: 'email', required: true },
		...[ 'phone', 'notes' ]
			.filter( ( name ) => settings[ name ] !== 'off' )
			.map( ( name ) => ( {
				name,
				required: settings[ name ] === 'required',
			} ) ),
	];
}

/**
 * What to send with the booking: only the fields the form shows.
 *
 * @param {Object}           values What the visitor entered: `name`, `email`, `phone`, `notes`, `consent`, and
 *                                  `fields`, answers to custom fields by key.
 * @param {Object|undefined} form   The calendar's `form` config.
 * @return {Object} Details for the bookings endpoint.
 */
export function bookingDetails( values, form ) {
	const details = {};

	for ( const { name } of textFields( form ) ) {
		details[ name ] = values[ name ] ?? '';
	}
	if ( formSettings( form ).consent ) {
		details.consent = values.consent === true;
	}

	const fields = customFields( form );
	if ( fields.length ) {
		details.fields = Object.fromEntries(
			fields.map( ( field ) => [
				field.key,
				values.fields?.[ field.key ] ?? blankAnswer( field ),
			] )
		);
	}

	return details;
}
