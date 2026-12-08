/**
 * Notifications tab: who gets an email about each new booking, the calendar's daily agenda, its report, its own
 * reminders and its own email templates.
 */

import { TextareaControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import AgendaFields from './agenda-fields';
import EmailTemplates from './email-templates';
import { recipientErrors, recipientsFromText } from './recipients';
import ReminderFields from './reminder-fields';
import ReportFields from './report-fields';
import SendTestEmail from './test-email';

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @param {Object}   props.config Screen config.
 * @return {Element} Tab.
 */
export default function NotificationsTab( { draft, change, errors, config } ) {
	// The text is kept as typed, so a new empty line stays while the next address is written.
	const [ text, setText ] = useState( () =>
		( draft.notification_emails ?? [] ).join( '\n' )
	);
	const messages = recipientErrors( errors );

	return (
		<>
			<div className="yangra-fields">
				<TextareaControl
					__nextHasNoMarginBottom
					className={ messages.length ? 'has-error' : undefined }
					label={ __(
						'Send new-booking emails to',
						'yangra-scheduling'
					) }
					help={
						messages.length
							? messages.join( ' ' )
							: __(
									'One email address per line, up to 10. Leave empty to send none. Visitors always get their own confirmation.',
									'yangra-scheduling'
								)
					}
					rows={ 4 }
					value={ text }
					onChange={ ( value ) => {
						setText( value );
						change( {
							notification_emails: recipientsFromText( value ),
						} );
					} }
				/>
				<SendTestEmail
					calendarId={ draft.id }
					defaultTo={ config.userEmail ?? '' }
					help={ __(
						'Sends the visitor’s confirmation email for a sample booking tomorrow, with its calendar file, marked [Test]. It uses the saved settings, so save first to test your changes. No booking is made.',
						'yangra-scheduling'
					) }
				/>
				{ config.settingsUrl && (
					<p className="yangra-fields__help">
						<a href={ config.settingsUrl }>
							{ __(
								'Change who booking emails come from',
								'yangra-scheduling'
							) }
						</a>
					</p>
				) }
			</div>
			<AgendaFields draft={ draft } change={ change } errors={ errors } />
			<ReportFields draft={ draft } change={ change } errors={ errors } />
			<ReminderFields
				draft={ draft }
				change={ change }
				errors={ errors }
				config={ config }
			/>
			<EmailTemplates
				draft={ draft }
				change={ change }
				errors={ errors }
				config={ config }
			/>
		</>
	);
}
