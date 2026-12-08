/**
 * Availability tab: weekly hours, with any number of time ranges per weekday, then date overrides.
 */

import { Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import DateOverrides from './date-overrides';
import { addRange, orderedWeekdays, removeRange, updateRange } from './hours';
import RangeRow from './range-row';

const weekdayFormat = new Intl.DateTimeFormat(
	document.documentElement.lang || undefined,
	{ weekday: 'long', timeZone: 'UTC' }
);

/**
 * A weekday's name in the page's language. 2024-01-01 was a Monday.
 *
 * @param {number} day ISO weekday.
 * @return {string} Name.
 */
function weekdayName( day ) {
	return weekdayFormat.format( Date.UTC( 2024, 0, day ) );
}

/**
 * @param {Object}   props
 * @param {Object}   props.draft  Draft settings.
 * @param {Function} props.change Updates the draft.
 * @param {Object}   props.errors Messages by field.
 * @param {Object}   props.config Screen config.
 * @return {Element} Tab.
 */
export default function AvailabilityTab( { draft, change, errors, config } ) {
	const hours = draft.weekly_hours;
	const set = ( weekly_hours ) => change( { weekly_hours } ); // eslint-disable-line camelcase

	return (
		<>
			<div className="yangra-hours">
				<h2>{ __( 'Weekly hours', 'yangra-scheduling' ) }</h2>
				<p className="description">
					{ sprintf(
						/* translators: %s: timezone name. */
						__(
							'When visitors can book each week, in %s. Add more than one range to a day for breaks, such as 9:00–12:00 and 13:00–17:00. End at 00:00 to stay open until midnight.',
							'yangra-scheduling'
						),
						draft.timezone
					) }
				</p>
				{ errors.weekly_hours && (
					<p className="yangra-error" role="alert">
						{ errors.weekly_hours }
					</p>
				) }
				{ orderedWeekdays( config.weekStart ).map( ( day ) => {
					const name = weekdayName( day );
					const error = errors[ `weekly_hours.${ day }` ];

					return (
						<fieldset
							key={ day }
							className={ `yangra-day${
								error ? ' has-error' : ''
							}` }
						>
							<legend className="yangra-day__name">
								{ name }
							</legend>
							<div className="yangra-day__ranges">
								{ hours[ day ].length === 0 && (
									<span className="yangra-day__closed">
										{ __( 'Closed', 'yangra-scheduling' ) }
									</span>
								) }
								{ hours[ day ].map( ( range, index ) => (
									<RangeRow
										key={ index }
										label={ sprintf(
											/* translators: 1: weekday, 2: range number. */
											__(
												'%1$s, range %2$d',
												'yangra-scheduling'
											),
											name,
											index + 1
										) }
										range={ range }
										onChange={ ( end, value ) =>
											set(
												updateRange(
													hours,
													day,
													index,
													end,
													value
												)
											)
										}
										onRemove={ () =>
											set(
												removeRange( hours, day, index )
											)
										}
									/>
								) ) }
								<div>
									<Button
										__next40pxDefaultSize
										variant="secondary"
										onClick={ () =>
											set( addRange( hours, day ) )
										}
									>
										{ hours[ day ].length === 0
											? __(
													'Open this day',
													'yangra-scheduling'
												)
											: __(
													'Add a range',
													'yangra-scheduling'
												) }
									</Button>
								</div>
								{ error && (
									<p className="yangra-error" role="alert">
										{ error }
									</p>
								) }
							</div>
						</fieldset>
					);
				} ) }
			</div>
			<DateOverrides
				calendarId={ draft.id }
				timezone={ draft.timezone }
			/>
		</>
	);
}
