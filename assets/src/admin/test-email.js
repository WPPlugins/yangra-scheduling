/**
 * "Send test email": sends a calendar's confirmation email for a sample booking to one address, now, and says
 * whether it went. Used on the calendar editor's Notifications tab and on the Settings screen.
 */

import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * What the button says went wrong when the server gave no message.
 *
 * @param {Object} error Error from apiFetch.
 * @return {string} Message.
 */
function failureMessage( error ) {
	return (
		error?.message ||
		__(
			'The test email could not be sent. Reload the page and try again.',
			'yangra-scheduling'
		)
	);
}

/**
 * @param {Object} props
 * @param {number} props.calendarId Calendar whose confirmation to send, or 0 for the first.
 * @param {string} props.defaultTo  Address filled in at first: the current user's.
 * @param {string} props.help       What the email is, under the address field.
 * @return {Element} Address field, button and result.
 */
export default function SendTestEmail( {
	calendarId = 0,
	defaultTo = '',
	help,
} ) {
	const [ to, setTo ] = useState( defaultTo );
	const [ sending, setSending ] = useState( false );
	const [ result, setResult ] = useState( null );

	const send = async () => {
		if ( sending ) {
			return;
		}

		setSending( true );
		setResult( null );

		let next;
		try {
			const response = await apiFetch( {
				path: '/yangra/v1/admin/test-email',
				method: 'POST',
				data: { to: to.trim(), calendar: calendarId },
			} );
			next = { status: 'success', message: response.message };
		} catch ( e ) {
			next = { status: 'error', message: failureMessage( e ) };
		}

		setResult( next );
		speak( next.message, next.status === 'error' ? 'assertive' : 'polite' );
		setSending( false );
	};

	return (
		<div className="yangra-test-email">
			<div className="yangra-test-email__row">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="email"
					label={ __( 'Send a test email to', 'yangra-scheduling' ) }
					help={ help }
					value={ to }
					onChange={ ( value ) => {
						setTo( value );
						setResult( null );
					} }
					onKeyDown={ ( event ) => {
						// On the Settings screen the field is inside the settings form, which Enter would submit.
						if ( event.key === 'Enter' ) {
							event.preventDefault();
							send();
						}
					} }
				/>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ send }
					isBusy={ sending }
					disabled={ sending || to.trim() === '' }
					accessibleWhenDisabled
				>
					{ __( 'Send test email', 'yangra-scheduling' ) }
				</Button>
			</div>
			{ result && (
				<Notice status={ result.status } isDismissible={ false }>
					{ result.message }
				</Notice>
			) }
		</div>
	);
}
