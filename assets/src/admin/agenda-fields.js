/**
 * Daily agenda settings, on the Notifications tab after the recipients: whether this calendar's agenda goes out, and
 * at what time in the calendar's timezone.
 */

import { TextControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @return {Element} Fields.
 */
export default function AgendaFields( { draft, change, errors } ) {
	const on = draft.daily_agenda ?? true;

	return (
		<div className="yangra-fields">
			<ToggleControl
				__nextHasNoMarginBottom
				className={ errors.daily_agenda ? 'has-error' : undefined }
				label={ __( 'Send daily agenda', 'yangra-scheduling' ) }
				help={
					errors.daily_agenda ??
					__(
						'Every day, the people above get the bookings awaiting your approval and the day’s appointments. Days with neither are skipped.',
						'yangra-scheduling'
					)
				}
				checked={ Boolean( on ) }
				onChange={ ( dailyAgenda ) =>
					change( { daily_agenda: dailyAgenda } )
				}
			/>
			{ on && (
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					className={ errors.agenda_time ? 'has-error' : undefined }
					type="time"
					step={ 60 }
					label={ __( 'Send it at', 'yangra-scheduling' ) }
					help={
						errors.agenda_time ??
						__(
							'In this calendar’s timezone (General tab).',
							'yangra-scheduling'
						)
					}
					value={ draft.agenda_time ?? '07:00' }
					onChange={ ( time ) =>
						// Some browsers add seconds; the server takes hours and minutes.
						change( { agenda_time: String( time ).slice( 0, 5 ) } )
					}
				/>
			) }
		</div>
	);
}
