/**
 * Rules tab: minimum notice, booking window, daily cap, whether and until when visitors can cancel, whether
 * visitors' bookings wait for approval, and whether visitors can reschedule.
 */

import {
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { capToField, fieldToCap } from './daily-cap';
import { joinNotice, splitNotice } from './rules';

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @return {Element} Tab.
 */
export default function RulesTab( { draft, change, errors } ) {
	// The unit is kept while typing, so "90" stays in minutes instead of jumping to "1.5 hours".
	const [ notice, setNotice ] = useState( () =>
		splitNotice( draft.notice_minutes )
	);

	const changeNotice = ( patch ) => {
		const next = { ...notice, ...patch };

		setNotice( next );
		change( { notice_minutes: joinNotice( next.amount, next.unit ) } );
	};

	return (
		<div className="yangra-fields">
			<fieldset
				className={ errors.notice_minutes ? 'has-error' : undefined }
			>
				<legend className="yangra-fields__legend">
					{ __( 'Minimum notice', 'yangra-scheduling' ) }
				</legend>
				<div className="yangra-fields__inline">
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min={ 0 }
						label={ __( 'Amount', 'yangra-scheduling' ) }
						hideLabelFromVision
						value={ notice.amount }
						onChange={ ( amount ) => changeNotice( { amount } ) }
						aria-describedby="yangra-notice-help"
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Unit', 'yangra-scheduling' ) }
						hideLabelFromVision
						value={ notice.unit }
						options={ [
							{
								value: 'minutes',
								label: __( 'minutes', 'yangra-scheduling' ),
							},
							{
								value: 'hours',
								label: __( 'hours', 'yangra-scheduling' ),
							},
							{
								value: 'days',
								label: __( 'days', 'yangra-scheduling' ),
							},
						] }
						onChange={ ( unit ) => changeNotice( { unit } ) }
					/>
				</div>
				<p id="yangra-notice-help" className="yangra-fields__help">
					{ errors.notice_minutes ??
						__(
							'Visitors can’t book a time that starts sooner than this.',
							'yangra-scheduling'
						) }
				</p>
			</fieldset>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				className={ errors.window_days ? 'has-error' : undefined }
				type="number"
				min={ 1 }
				max={ 730 }
				label={ __( 'Booking window (days)', 'yangra-scheduling' ) }
				help={
					errors.window_days ??
					__(
						'How far ahead visitors can book. The booking calendar shows no months past this.',
						'yangra-scheduling'
					)
				}
				value={ draft.window_days }
				onChange={ ( windowDays ) =>
					change( { window_days: windowDays } )
				}
			/>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				className={ errors.daily_cap ? 'has-error' : undefined }
				type="number"
				min={ 1 }
				max={ 10000 }
				label={ __( 'Max bookings per day', 'yangra-scheduling' ) }
				help={
					errors.daily_cap ??
					__(
						'Once a day has this many bookings, its other times show as full. Leave empty for no limit.',
						'yangra-scheduling'
					)
				}
				value={ capToField( draft.daily_cap ) }
				onChange={ ( text ) =>
					change( { daily_cap: fieldToCap( text ) } )
				}
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				className={ errors.allow_cancel ? 'has-error' : undefined }
				label={ __(
					'Visitors can cancel online',
					'yangra-scheduling'
				) }
				help={
					errors.allow_cancel ??
					__(
						'From the link in their confirmation email. You can always cancel a booking yourself.',
						'yangra-scheduling'
					)
				}
				checked={ Boolean( draft.allow_cancel ) }
				onChange={ ( allowCancel ) =>
					change( { allow_cancel: allowCancel } )
				}
			/>
			{ /* Visitor reschedule shares the cutoff, so it shows for either. */ }
			{ ( draft.allow_cancel || draft.allow_reschedule ) && (
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					className={
						errors.cancel_cutoff_hours ? 'has-error' : undefined
					}
					type="number"
					min={ 0 }
					max={ 8760 }
					label={ __(
						'Cancellation cutoff (hours)',
						'yangra-scheduling'
					) }
					help={
						errors.cancel_cutoff_hours ??
						__(
							'Visitors can’t cancel online once a booking is this close. 0 lets them cancel until it starts.',
							'yangra-scheduling'
						)
					}
					value={ draft.cancel_cutoff_hours }
					onChange={ ( hours ) =>
						change( { cancel_cutoff_hours: hours } )
					}
				/>
			) }
			<ToggleControl
				__nextHasNoMarginBottom
				className={ errors.require_approval ? 'has-error' : undefined }
				label={ __( 'Require approval', 'yangra-scheduling' ) }
				help={
					errors.require_approval ??
					__(
						'Visitors’ bookings wait for you to approve or reject them on the Bookings screen. The time is held meanwhile, and the visitor is emailed either way. Bookings you add yourself are confirmed straight away.',
						'yangra-scheduling'
					)
				}
				checked={ Boolean( draft.require_approval ) }
				onChange={ ( requireApproval ) =>
					change( { require_approval: requireApproval } )
				}
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				className={ errors.allow_reschedule ? 'has-error' : undefined }
				label={ __( 'Allow visitor reschedule', 'yangra-scheduling' ) }
				help={
					errors.allow_reschedule ??
					__(
						'Visitors can move their booking to another time from the link in their emails, until the cancellation cutoff. You can always reschedule a booking yourself.',
						'yangra-scheduling'
					)
				}
				checked={ Boolean( draft.allow_reschedule ) }
				onChange={ ( allowReschedule ) =>
					change( { allow_reschedule: allowReschedule } )
				}
			/>
		</div>
	);
}
