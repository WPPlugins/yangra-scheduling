/**
 * A calendar's own email templates, on the Notifications tab: for each email, the built-in text or the
 * owner's own subject and body, in plain text with placeholders, and a way back to the built-in.
 */

import {
	Button,
	Panel,
	PanelBody,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * The templates without one email's, so it is built in again.
 *
 * @param {Object} templates Templates by kind.
 * @param {string} kind      Email.
 * @return {Object} Templates.
 */
export function withoutTemplate( templates, kind ) {
	return Object.fromEntries(
		Object.entries( templates ).filter( ( [ key ] ) => key !== kind )
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @param {Object}   props.config Screen config: `emails` is each email's built-in text, the placeholders and the
 *                                limits (CalendarsPage::email_templates()).
 * @return {Element} Section.
 */
export default function EmailTemplates( { draft, change, errors, config } ) {
	const { kinds = [], placeholders = {}, limits = {} } = config.emails ?? {};
	// PHP sends `{}`; an older calendar without any could still come as `[]`.
	const templates = Array.isArray( draft.email_templates )
		? {}
		: ( draft.email_templates ?? {} );

	const set = ( next ) => change( { email_templates: next } );

	const group = ( toVisitor ) =>
		kinds
			.filter( ( email ) => email.toVisitor === toVisitor )
			.map( ( email ) => (
				<TemplatePanel
					key={ email.kind }
					email={ email }
					template={ templates[ email.kind ] }
					errors={ errors }
					limits={ limits }
					onChange={ ( template ) =>
						set( { ...templates, [ email.kind ]: template } )
					}
					onReset={ () =>
						set( withoutTemplate( templates, email.kind ) )
					}
				/>
			) );

	return (
		<div className="yangra-email-templates">
			<h3>{ __( 'Email templates', 'yangra-scheduling' ) }</h3>
			<p className="yangra-fields__help">
				{ __(
					'Write your own subject and text for any email this calendar sends. Emails are plain text. Calendar files and reply-to addresses are added as usual.',
					'yangra-scheduling'
				) }
			</p>
			{ errors.email_templates && (
				<p className="yangra-email-templates__error">
					{ errors.email_templates }
				</p>
			) }
			<h4>{ __( 'To the people above', 'yangra-scheduling' ) }</h4>
			<Panel>{ group( false ) }</Panel>
			<h4>{ __( 'To the visitor', 'yangra-scheduling' ) }</h4>
			<Panel>{ group( true ) }</Panel>
			<Placeholders placeholders={ placeholders } />
		</div>
	);
}

/**
 * One email: built in, with a button to customize it, or the owner's own subject and body.
 *
 * @param {Object}      props
 * @param {Object}      props.email    The email: `{ kind, label, default }`.
 * @param {Object|null} props.template Its own subject and body, if customized.
 * @param {Object}      props.errors   Messages by field.
 * @param {Object}      props.limits   Most characters in a `subject` and a `body`.
 * @param {Function}    props.onChange Saves a new subject and body.
 * @param {Function}    props.onReset  Makes it built in again.
 * @return {Element} Panel.
 */
function TemplatePanel( {
	email,
	template,
	errors,
	limits,
	onChange,
	onReset,
} ) {
	const key = `email_templates.${ email.kind }`;
	const subjectError = errors[ `${ key }.subject` ];
	const bodyError = errors[ `${ key }.body` ];
	const hasError = Boolean( errors[ key ] || subjectError || bodyError );

	const title = template
		? sprintf(
				/* translators: %s: email name, such as Reminder. */
				__( '%s (customized)', 'yangra-scheduling' ),
				email.label
			)
		: email.label;

	return (
		<PanelBody
			title={ title }
			initialOpen={ hasError }
			className={ hasError ? 'has-error' : undefined }
		>
			{ errors[ key ] && (
				<p className="yangra-email-templates__error">
					{ errors[ key ] }
				</p>
			) }
			{ template ? (
				<div className="yangra-email-templates__form">
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						className={ subjectError ? 'has-error' : undefined }
						label={ __( 'Subject', 'yangra-scheduling' ) }
						help={ subjectError }
						maxLength={ limits.subject }
						value={ template.subject }
						onChange={ ( subject ) =>
							onChange( { ...template, subject } )
						}
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						className={ bodyError ? 'has-error' : undefined }
						label={ __( 'Text', 'yangra-scheduling' ) }
						help={
							bodyError ??
							__(
								'A line whose placeholders are all empty is left out, such as “Phone: {phone}” when the visitor gave none.',
								'yangra-scheduling'
							)
						}
						rows={ 14 }
						maxLength={ limits.body }
						value={ template.body }
						onChange={ ( body ) =>
							onChange( { ...template, body } )
						}
					/>
					<div>
						<Button
							variant="secondary"
							isDestructive
							onClick={ onReset }
						>
							{ __( 'Reset to default', 'yangra-scheduling' ) }
						</Button>
					</div>
				</div>
			) : (
				<div className="yangra-email-templates__form">
					<p className="description">
						{ __(
							'This email uses the built-in text, which leaves out lines that don’t apply and adapts to the visitor’s timezone.',
							'yangra-scheduling'
						) }
					</p>
					<pre className="yangra-email-templates__preview">
						{ `${ email.default.subject }\n\n${ email.default.body }` }
					</pre>
					<div>
						<Button
							variant="secondary"
							onClick={ () => onChange( { ...email.default } ) }
						>
							{ __( 'Customize', 'yangra-scheduling' ) }
						</Button>
					</div>
				</div>
			) }
		</PanelBody>
	);
}

/**
 * The placeholders a template can use, folded away until opened.
 *
 * @param {Object} props
 * @param {Object} props.placeholders Descriptions by name.
 * @return {Element} Reference.
 */
function Placeholders( { placeholders } ) {
	return (
		<details className="yangra-email-templates__placeholders">
			<summary>{ __( 'Placeholders', 'yangra-scheduling' ) }</summary>
			<p>
				{ __(
					'Type any of these, braces included, in a subject or text. They are replaced when the email is sent. Anything else in braces is left as written.',
					'yangra-scheduling'
				) }
			</p>
			<dl>
				{ Object.entries( placeholders ).map(
					( [ name, description ] ) => (
						<div key={ name }>
							<dt>
								<code>{ `{${ name }}` }</code>
							</dt>
							<dd>{ description }</dd>
						</div>
					)
				) }
				<div>
					<dt>
						<code>{ '{field:key}' }</code>
					</dt>
					<dd>
						{ __(
							'The answer to one custom field, as shown for each field on the Form tab, such as {field:company}',
							'yangra-scheduling'
						) }
					</dd>
				</div>
			</dl>
		</details>
	);
}
