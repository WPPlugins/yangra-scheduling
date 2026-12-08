/**
 * The calendar editor's tabs.
 *
 * Each tab is `{ name, title, fields, Component }`:
 * - `fields`: the settings it edits, so a tab is marked when the server rejects one of them.
 * - `Component`: receives `{ draft, change, errors, config }`. `change( { field: value } )` updates the draft.
 *
 * The tabs are listed in CORE_TABS. Add-ons add theirs through the filter below.
 */

import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import AvailabilityTab from './availability-tab';
import FormTab from './form-tab';
import GeneralTab from './general-tab';
import NotificationsTab from './notifications-tab';
import RulesTab from './rules-tab';

const CORE_TABS = [
	{
		name: 'general',
		title: __( 'General', 'yangra-scheduling' ),
		fields: [
			'name',
			'description',
			'timezone',
			'slot_minutes',
			'buffer_minutes',
			'capacity',
			'require_login',
			'after_booking',
			'after_booking_text',
			'after_booking_url',
		],
		Component: GeneralTab,
	},
	{
		name: 'availability',
		title: __( 'Availability', 'yangra-scheduling' ),
		fields: [ 'weekly_hours' ],
		Component: AvailabilityTab,
	},
	{
		name: 'rules',
		title: __( 'Rules', 'yangra-scheduling' ),
		fields: [
			'notice_minutes',
			'window_days',
			'daily_cap',
			'allow_cancel',
			'cancel_cutoff_hours',
			'require_approval',
			'allow_reschedule',
		],
		Component: RulesTab,
	},
	{
		name: 'form',
		title: __( 'Form', 'yangra-scheduling' ),
		fields: [ 'phone_field', 'notes_field', 'consent', 'form_fields' ],
		Component: FormTab,
	},
	{
		name: 'notifications',
		title: __( 'Notifications', 'yangra-scheduling' ),
		fields: [
			'notification_emails',
			'daily_agenda',
			'agenda_time',
			'report_cadence',
			'report_admin',
			'reminder_minutes',
			'email_templates',
		],
		Component: NotificationsTab,
	},
];

/**
 * The editor's tabs, after other scripts have added theirs.
 *
 * @return {Object[]} Tabs, in order.
 */
export function editorTabs() {
	/**
	 * Filters the calendar editor's tabs.
	 *
	 * @param {Object[]} tabs Tabs, in order.
	 */
	return applyFilters( 'yangraScheduling.calendarEditorTabs', CORE_TABS );
}
