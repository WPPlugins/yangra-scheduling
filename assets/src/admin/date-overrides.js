/**
 * Date overrides on the Availability tab: close a date, give it different hours, or open a closed day. Unlike
 * the rest of the editor, each change is saved straight away.
 */

import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Modal,
	Notice,
	RadioControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import {
	addOverrideRange,
	describeRanges,
	formRanges,
	newOverride,
	toForm,
} from './overrides';
import { removeRange, updateRange } from './hours';
import RangeRow from './range-row';

const dateFormat = new Intl.DateTimeFormat(
	document.documentElement.lang || undefined,
	{ dateStyle: 'full', timeZone: 'UTC' }
);

/**
 * A "YYYY-MM-DD" date in words, in the page's language.
 *
 * @param {string} date Date.
 * @return {string} Such as "Friday, 25 December 2026".
 */
function dateName( date ) {
	const [ year, month, day ] = date.split( '-' ).map( Number );

	return dateFormat.format( Date.UTC( year, month - 1, day ) );
}

/**
 * The message to show for a failed request.
 *
 * @param {Object} error  Error from apiFetch.
 * @param {string} backup Message when the server gave none.
 * @return {string} Message.
 */
function messageOf( error, backup ) {
	return error?.message || backup;
}

/**
 * @param {Object} props
 * @param {number} props.calendarId Calendar ID.
 * @param {string} props.timezone   Calendar's timezone name.
 * @return {Element} Section.
 */
export default function DateOverrides( { calendarId, timezone } ) {
	const path = `/yangra/v1/admin/calendars/${ calendarId }/overrides`;

	const [ overrides, setOverrides ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ form, setForm ] = useState( null );
	const [ formErrors, setFormErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ offSchedule, setOffSchedule ] = useState( null );

	useEffect( () => {
		apiFetch( { path } )
			.then( setOverrides )
			.catch( ( e ) =>
				setLoadError(
					messageOf(
						e,
						__(
							'Date overrides could not be loaded.',
							'yangra-scheduling'
						)
					)
				)
			);
	}, [ path ] );

	/**
	 * Applies a change's answer: the new list, and a warning for bookings now outside the hours.
	 *
	 * @param {Object} result  `{ overrides, off_schedule }`.
	 * @param {string} date    Date changed.
	 * @param {string} message Success message.
	 */
	const applied = ( result, date, message ) => {
		setOverrides( result.overrides );
		setOffSchedule(
			result.off_schedule.length
				? { date, bookings: result.off_schedule }
				: null
		);
		setNotice( { status: 'success', message } );
	};

	const open = ( next ) => {
		setForm( next );
		setFormErrors( {} );
		setNotice( null );
	};

	const save = async () => {
		setBusy( true );
		setFormErrors( {} );

		try {
			const result = await apiFetch( {
				path: `${ path }/${ form.date }`,
				method: 'PUT',
				data: { ranges: formRanges( form ) },
			} );
			applied(
				result,
				form.date,
				sprintf(
					/* translators: %s: date. */
					__( 'Override for %s saved.', 'yangra-scheduling' ),
					dateName( form.date )
				)
			);
			setForm( null );
		} catch ( e ) {
			// A date the route can't read never reaches the service, so it has no field message.
			setFormErrors(
				e?.data?.fields ??
					( e?.code === 'rest_no_route'
						? {
								date: __(
									'Choose a valid date.',
									'yangra-scheduling'
								),
							}
						: {
								form: messageOf(
									e,
									__(
										'The override could not be saved.',
										'yangra-scheduling'
									)
								),
							} )
			);
		}

		setBusy( false );
	};

	const remove = async ( date ) => {
		setBusy( true );
		setNotice( null );

		try {
			const result = await apiFetch( {
				path: `${ path }/${ date }`,
				method: 'DELETE',
			} );
			applied(
				result,
				date,
				sprintf(
					/* translators: %s: date. */
					__(
						'Override for %s removed. The weekly hours apply again.',
						'yangra-scheduling'
					),
					dateName( date )
				)
			);
		} catch ( e ) {
			setNotice( {
				status: 'error',
				message: messageOf(
					e,
					__(
						'The override could not be removed.',
						'yangra-scheduling'
					)
				),
			} );
		}

		setBusy( false );
	};

	return (
		<section className="yangra-overrides">
			<h2>{ __( 'Date overrides', 'yangra-scheduling' ) }</h2>
			<p className="description">
				{ sprintf(
					/* translators: %s: timezone name. */
					__(
						'Close a date, such as a holiday, or give it different hours, without changing the weekly hours. Dates and times are in %s. Overrides are saved as soon as you add, change or remove them.',
						'yangra-scheduling'
					),
					timezone
				) }
			</p>

			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			{ offSchedule && (
				<Notice
					status="warning"
					onRemove={ () => setOffSchedule( null ) }
				>
					<p>
						{ sprintf(
							/* translators: 1: number of bookings, 2: date. */
							_n(
								'%1$d booking on %2$s is outside the new hours:',
								'%1$d bookings on %2$s are outside the new hours:',
								offSchedule.bookings.length,
								'yangra-scheduling'
							),
							offSchedule.bookings.length,
							dateName( offSchedule.date )
						) }
					</p>
					<ul className="yangra-overrides__bookings">
						{ offSchedule.bookings.map( ( booking ) => (
							<li key={ booking.id }>
								{ sprintf(
									/* translators: 1: date and time, 2: visitor name, 3: email address. */
									__(
										'%1$s: %2$s (%3$s)',
										'yangra-scheduling'
									),
									booking.when,
									booking.name,
									booking.email
								) }
							</li>
						) ) }
					</ul>
					<p>
						{ __(
							'They have not been cancelled. Contact the visitors if they need to move.',
							'yangra-scheduling'
						) }
					</p>
				</Notice>
			) }

			{ loadError && (
				<Notice status="error" isDismissible={ false }>
					{ loadError }
				</Notice>
			) }

			{ overrides === null && ! loadError && <Spinner /> }

			{ overrides !== null && overrides.length === 0 && (
				<p className="yangra-overrides__empty">
					{ __(
						'No date overrides. Every date follows the weekly hours.',
						'yangra-scheduling'
					) }
				</p>
			) }

			{ overrides !== null && overrides.length > 0 && (
				<ul className="yangra-overrides__list">
					{ overrides.map( ( override ) => (
						<li
							key={ override.date }
							className="yangra-overrides__item"
						>
							<span className="yangra-overrides__date">
								{ dateName( override.date ) }
							</span>
							<span
								className={
									override.ranges.length
										? 'yangra-overrides__hours'
										: 'yangra-overrides__hours is-closed'
								}
							>
								{ describeRanges(
									override.ranges,
									__( 'Closed', 'yangra-scheduling' )
								) }
							</span>
							<span className="yangra-overrides__actions">
								<Button
									__next40pxDefaultSize
									variant="tertiary"
									disabled={ busy }
									label={ sprintf(
										/* translators: %s: date. */
										__(
											'Edit the override for %s',
											'yangra-scheduling'
										),
										dateName( override.date )
									) }
									onClick={ () => open( toForm( override ) ) }
								>
									{ __( 'Edit', 'yangra-scheduling' ) }
								</Button>
								<Button
									__next40pxDefaultSize
									variant="tertiary"
									isDestructive
									disabled={ busy }
									label={ sprintf(
										/* translators: %s: date. */
										__(
											'Remove the override for %s',
											'yangra-scheduling'
										),
										dateName( override.date )
									) }
									onClick={ () => remove( override.date ) }
								>
									{ __( 'Remove', 'yangra-scheduling' ) }
								</Button>
							</span>
						</li>
					) ) }
				</ul>
			) }

			<Button
				__next40pxDefaultSize
				variant="secondary"
				disabled={ overrides === null || busy }
				onClick={ () => open( newOverride( new Date() ) ) }
			>
				{ __( 'Add a date override', 'yangra-scheduling' ) }
			</Button>

			{ form && (
				<OverrideForm
					form={ form }
					errors={ formErrors }
					busy={ busy }
					exists={
						form.isNew &&
						( overrides ?? [] ).some(
							( override ) => override.date === form.date
						)
					}
					change={ ( patch ) =>
						setForm( ( current ) => ( { ...current, ...patch } ) )
					}
					save={ save }
					close={ () => setForm( null ) }
				/>
			) }
		</section>
	);
}

/**
 * The add/edit dialog.
 *
 * @param {Object}   props
 * @param {Object}   props.form   `{ date, closed, ranges, isNew }`.
 * @param {Object}   props.errors Messages by field: `date`, `ranges`, or `form` for anything else.
 * @param {boolean}  props.busy   Whether a save is running.
 * @param {boolean}  props.exists Whether a new override's date already has one, which saving replaces.
 * @param {Function} props.change Updates the form.
 * @param {Function} props.save   Saves the form.
 * @param {Function} props.close  Closes without saving.
 * @return {Element} Dialog.
 */
function OverrideForm( { form, errors, busy, exists, change, save, close } ) {
	const title = form.isNew
		? __( 'Add a date override', 'yangra-scheduling' )
		: sprintf(
				/* translators: %s: date. */
				__( 'Override for %s', 'yangra-scheduling' ),
				dateName( form.date )
			);

	return (
		<Modal title={ title } onRequestClose={ close } size="medium">
			<form
				className="yangra-override-form"
				onSubmit={ ( event ) => {
					event.preventDefault();
					save();
				} }
			>
				{ errors.form && (
					<Notice status="error" isDismissible={ false }>
						{ errors.form }
					</Notice>
				) }

				{ form.isNew && (
					<div className={ errors.date ? 'has-error' : undefined }>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="date"
							label={ __( 'Date', 'yangra-scheduling' ) }
							value={ form.date }
							onChange={ ( date ) => change( { date } ) }
							help={
								errors.date ||
								( exists
									? __(
											'This date already has an override. Saving replaces it.',
											'yangra-scheduling'
										)
									: undefined )
							}
							required
						/>
					</div>
				) }

				<RadioControl
					label={ __( 'Hours on this date', 'yangra-scheduling' ) }
					selected={ form.closed ? 'closed' : 'custom' }
					options={ [
						{
							label: __( 'Closed all day', 'yangra-scheduling' ),
							value: 'closed',
						},
						{
							label: __( 'Custom hours', 'yangra-scheduling' ),
							value: 'custom',
						},
					] }
					onChange={ ( value ) =>
						change( { closed: value === 'closed' } )
					}
				/>

				{ ! form.closed && (
					<fieldset
						className={ `yangra-override-form__ranges${
							errors.ranges ? ' has-error' : ''
						}` }
					>
						<legend className="screen-reader-text">
							{ __( 'Custom hours', 'yangra-scheduling' ) }
						</legend>
						{ form.ranges.map( ( range, index ) => (
							<RangeRow
								key={ index }
								label={ sprintf(
									/* translators: %d: range number. */
									__( 'Range %d', 'yangra-scheduling' ),
									index + 1
								) }
								range={ range }
								onChange={ ( end, value ) =>
									change( {
										ranges: updateRange(
											{ 1: form.ranges },
											1,
											index,
											end,
											value
										)[ 1 ],
									} )
								}
								onRemove={
									form.ranges.length > 1
										? () =>
												change( {
													ranges: removeRange(
														{ 1: form.ranges },
														1,
														index
													)[ 1 ],
												} )
										: null
								}
							/>
						) ) }
						<div>
							<Button
								__next40pxDefaultSize
								variant="secondary"
								onClick={ () =>
									change( {
										ranges: addOverrideRange( form.ranges ),
									} )
								}
							>
								{ __( 'Add a range', 'yangra-scheduling' ) }
							</Button>
						</div>
						{ errors.ranges && (
							<p className="yangra-error" role="alert">
								{ errors.ranges }
							</p>
						) }
					</fieldset>
				) }

				<div className="yangra-override-form__actions">
					<Button
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || ! form.date }
					>
						{ __( 'Save override', 'yangra-scheduling' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ close }
					>
						{ __( 'Cancel', 'yangra-scheduling' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}
