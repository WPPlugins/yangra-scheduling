/**
 * The Settings screen's "Send test email", next to the sender fields. Sends the first calendar's confirmation.
 */

import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import SendTestEmail from '../admin/test-email';
import './index.scss';

const root = document.getElementById( 'yangra-scheduling-test-email' );

if ( root ) {
	createRoot( root ).render(
		<SendTestEmail
			defaultTo={ window.yangraSchedulingSettings?.userEmail ?? '' }
			help={ __(
				'Sends the visitor’s confirmation email of your first calendar for a sample booking tomorrow, with its calendar file, marked [Test]. It comes from the saved sender, so save first to test a new one. No booking is made.',
				'yangra-scheduling'
			) }
		/>
	);
}
