/**
 * A calendar's own reminder schedule, on the Notifications tab: any number of reminders up to the limit,
 * each some minutes, hours or days before the appointment. With none, the calendar follows the global reminder
 * on the Settings screen.
 */

import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { nextOffset, rowsMinutes, toRows } from './reminders';

/**
 * The global reminder in words.
 *
 * @param {Object} global The global reminder: `enabled` and `hours`.
 * @return {string} Text.
 */
function globalReminderText( global ) {
	return global.enabled
		? sprintf(
				/* translators: %d: hours before the appointment. */
				_n(
					'Visitors get the global reminder, %d hour before the appointment.',
					'Visitors get the global reminder, %d hours before the appointment.',
					global.hours,
					'yangra-scheduling'
				),
				global.hours
			)
		: __(
				'Reminders are off in Settings, so visitors get none.',
				'yangra-scheduling'
			);
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @param {Object}   props.config Screen config: `reminders` is the global reminder and the limits
 *                                (CalendarsPage::reminders()).
 * @return {Element} Fields.
 */
export default function ReminderFields( { draft, change, errors, config } ) {
	const saved = draft.reminder_minutes ?? [];
	const global = config.reminders?.global ?? { enabled: true, hours: 24 };
	const limits = config.reminders?.limits ?? { reminders: 5 };
	const globalHours = global.hours;

	// Rows keep the unit and the text as typed; the draft gets minutes.
	const [ rows, setRows ] = useState( () => toRows( saved ) );

	// Follow the draft when it changes from outside, such as after a save sorts the reminders.
	useEffect( () => {
		if (
			JSON.stringify( rowsMinutes( rows ) ) !== JSON.stringify( saved )
		) {
			setRows( toRows( saved ) );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only an outside change to the draft matters.
	}, [ JSON.stringify( saved ) ] );

	const update = ( next ) => {
		setRows( next );
		change( { reminder_minutes: rowsMinutes( next ) } );
	};

	const own = rows.length > 0;

	return (
		<div className="yangra-fields yangra-reminders">
			<h3>{ __( 'Reminders', 'yangra-scheduling' ) }</h3>
			<ToggleControl
				__nextHasNoMarginBottom
				className={ errors.reminder_minutes ? 'has-error' : undefined }
				label={ __(
					'Use this calendar’s own reminders',
					'yangra-scheduling'
				) }
				help={
					errors.reminder_minutes ??
					( own
						? __(
								'Each reminder is emailed to the visitor at its time before the appointment. One whose time had already passed when the booking was made is skipped.',
								'yangra-scheduling'
							)
						: globalReminderText( global ) )
				}
				checked={ own }
				onChange={ ( on ) =>
					update(
						on ? toRows( [ nextOffset( [], globalHours ) ] ) : []
					)
				}
			/>
			{ ! own && config.settingsUrl && (
				<p className="yangra-fields__help">
					<a href={ config.settingsUrl }>
						{ __(
							'Change the global reminder',
							'yangra-scheduling'
						) }
					</a>
				</p>
			) }
			{ own && (
				<ul className="yangra-reminders__list">
					{ rows.map( ( row, index ) => {
						const error = errors[ `reminder_minutes.${ index }` ];

						return (
							<li
								key={ index }
								className={ `yangra-reminders__row${
									error ? ' has-error' : ''
								}` }
							>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									type="number"
									min={ 1 }
									label={ sprintf(
										/* translators: %d: reminder number, starting at 1. */
										__(
											'Reminder %d',
											'yangra-scheduling'
										),
										index + 1
									) }
									help={ error }
									value={ row.amount }
									onChange={ ( amount ) =>
										update(
											rows.map( ( r, i ) =>
												i === index
													? { ...r, amount }
													: r
											)
										)
									}
								/>
								<SelectControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __( 'Unit', 'yangra-scheduling' ) }
									hideLabelFromVision
									value={ row.unit }
									options={ [
										{
											value: 'minutes',
											label: __(
												'minutes before',
												'yangra-scheduling'
											),
										},
										{
											value: 'hours',
											label: __(
												'hours before',
												'yangra-scheduling'
											),
										},
										{
											value: 'days',
											label: __(
												'days before',
												'yangra-scheduling'
											),
										},
									] }
									onChange={ ( unit ) =>
										update(
											rows.map( ( r, i ) =>
												i === index ? { ...r, unit } : r
											)
										)
									}
								/>
								<Button
									__next40pxDefaultSize
									variant="tertiary"
									isDestructive
									label={ sprintf(
										/* translators: %d: reminder number, starting at 1. */
										__(
											'Remove reminder %d',
											'yangra-scheduling'
										),
										index + 1
									) }
									onClick={ () =>
										update(
											rows.filter(
												( r, i ) => i !== index
											)
										)
									}
								>
									{ __( 'Remove', 'yangra-scheduling' ) }
								</Button>
							</li>
						);
					} ) }
				</ul>
			) }
			{ own && rows.length < limits.reminders && (
				<Button
					variant="secondary"
					onClick={ () =>
						update( [
							...rows,
							...toRows( [
								nextOffset( rowsMinutes( rows ), globalHours ),
							] ),
						] )
					}
				>
					{ __( 'Add reminder', 'yangra-scheduling' ) }
				</Button>
			) }
		</div>
	);
}
