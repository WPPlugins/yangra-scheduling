/**
 * Report settings, at the end of the Notifications tab: how often this calendar's report goes out, and whether
 * the site admin still gets it while the site-wide roll-up is on.
 */

import { CheckboxControl, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @return {Element} Fields.
 */
export default function ReportFields( { draft, change, errors } ) {
	const cadence = draft.report_cadence ?? 'weekly';

	return (
		<div className="yangra-fields">
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				className={ errors.report_cadence ? 'has-error' : undefined }
				label={ __( 'Send report', 'yangra-scheduling' ) }
				help={
					errors.report_cadence ??
					__(
						'A summary of new bookings, cancellations and appointments, with what’s coming up, emailed to the people above and the site admin at 08:00 in this calendar’s timezone. A daily report leaves out the day ahead while the daily agenda is on. Reports with nothing to report are skipped.',
						'yangra-scheduling'
					)
				}
				value={ cadence }
				options={ [
					{ value: 'off', label: __( 'Off', 'yangra-scheduling' ) },
					{
						value: 'daily',
						label: __( 'Daily', 'yangra-scheduling' ),
					},
					{
						value: 'weekly',
						label: __( 'Weekly', 'yangra-scheduling' ),
					},
					{
						value: 'monthly',
						label: __( 'Monthly', 'yangra-scheduling' ),
					},
				] }
				onChange={ ( value ) => change( { report_cadence: value } ) }
			/>
			{ cadence !== 'off' && (
				<CheckboxControl
					__nextHasNoMarginBottom
					className={ errors.report_admin ? 'has-error' : undefined }
					label={ __(
						'Also send to site admin',
						'yangra-scheduling'
					) }
					help={
						errors.report_admin ??
						__(
							'While the site-wide roll-up is on (Settings), the site admin gets the roll-up instead of this report. Tick this to send them both.',
							'yangra-scheduling'
						)
					}
					checked={ Boolean( draft.report_admin ) }
					onChange={ ( reportAdmin ) =>
						change( { report_admin: reportAdmin } )
					}
				/>
			) }
		</div>
	);
}
