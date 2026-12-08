/**
 * One booking: every detail, the internal note, and the owner's actions on it.
 */

import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Notice,
	Spinner,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from './app';
import ApprovalActions from './approval-actions';
import { viewUrl } from './query';
import RescheduleAction from './reschedule';
import { bookingViews } from './screen-header';
import StatusBadge from './status-badge';

/**
 * @param {Object}  props
 * @param {number}  props.id     Booking ID.
 * @param {Object}  props.config Screen config.
 * @param {boolean} props.added  Whether the booking was just added.
 * @return {Element} Detail view.
 */
export default function BookingDetail( { id, config, added } ) {
	const path = `/yangra/v1/admin/bookings/${ id }`;

	const [ booking, setBooking ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ notice, setNotice ] = useState(
		added
			? {
					status: 'success',
					message: __(
						'Booking added. The confirmation email is on its way.',
						'yangra-scheduling'
					),
				}
			: null
	);
	const [ busy, setBusy ] = useState( '' );
	const [ confirming, setConfirming ] = useState( false );
	const [ reason, setReason ] = useState( '' );
	const heading = useRef();
	const pending = booking?.status === 'pending';

	useEffect( () => {
		apiFetch( { path } )
			.then( setBooking )
			.catch( ( e ) =>
				setLoadError(
					errorMessage(
						e,
						__(
							'This booking could not be loaded.',
							'yangra-scheduling'
						)
					)
				)
			);
	}, [ path ] );

	const act = async ( action, success, data = {} ) => {
		setBusy( action );
		setNotice( null );

		try {
			setBooking(
				await apiFetch( {
					path: `${ path }/${ action }`,
					method: 'POST',
					data,
				} )
			);
			setNotice( { status: 'success', message: success } );
			setReason( '' );
		} catch ( e ) {
			setNotice( {
				status: 'error',
				message: errorMessage(
					e,
					__(
						'That didn’t work. Please try again.',
						'yangra-scheduling'
					)
				),
			} );
		}

		setBusy( '' );
		setConfirming( false );
		heading.current?.focus();
	};

	// Opened from a view other than the list, such as the day view, Back returns to it as it was.
	const from = bookingViews( config ).find(
		( view ) =>
			view.backLabel &&
			view.key ===
				new URLSearchParams( window.location.search ).get( 'view' )
	);
	const back = (
		<p>
			<a
				href={
					from
						? viewUrl( config.pageUrl, window.location.search )
						: config.pageUrl
				}
			>
				{ from
					? from.backLabel
					: __( '← All bookings', 'yangra-scheduling' ) }
			</a>
		</p>
	);

	if ( loadError ) {
		return (
			<>
				{ back }
				<Notice status="error" isDismissible={ false }>
					{ loadError }
				</Notice>
			</>
		);
	}

	if ( booking === null ) {
		return <Spinner />;
	}

	return (
		<div className="yangra-booking">
			{ back }
			<h1 ref={ heading } tabIndex={ -1 }>
				{ booking.name } <StatusBadge status={ booking.status } />
			</h1>
			{ notice && (
				<Notice
					status={ notice.status }
					onDismiss={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<table className="form-table yangra-booking__details">
				<tbody>
					<Row label={ __( 'When', 'yangra-scheduling' ) }>
						{ booking.date }, { booking.time }{ ' ' }
						<span className="description">
							({ booking.timezone })
						</span>
						{ booking.visitor_time && (
							<>
								<br />
								<span className="description">
									{ sprintf(
										/* translators: 1: date and time, 2: timezone name. */
										__(
											'The visitor booked it as %1$s (%2$s).',
											'yangra-scheduling'
										),
										booking.visitor_time,
										booking.visitor_timezone
									) }
								</span>
							</>
						) }
					</Row>
					<Row label={ __( 'Calendar', 'yangra-scheduling' ) }>
						{ booking.calendar ? (
							<a
								href={ `${ config.calendarUrl }&calendar=${ booking.calendar_id }` }
							>
								{ booking.calendar }
							</a>
						) : (
							__( '(deleted)', 'yangra-scheduling' )
						) }
					</Row>
					<Row label={ __( 'Email', 'yangra-scheduling' ) }>
						<a href={ `mailto:${ booking.email }` }>
							{ booking.email }
						</a>
					</Row>
					{ booking.phone && (
						<Row label={ __( 'Phone', 'yangra-scheduling' ) }>
							<a
								href={ `tel:${ booking.phone.replace( /[^\d+]/g, '' ) }` }
							>
								{ booking.phone }
							</a>
						</Row>
					) }
					{ booking.notes && (
						<Row label={ __( 'Notes', 'yangra-scheduling' ) }>
							<span className="yangra-booking__text">
								{ booking.notes }
							</span>
						</Row>
					) }
					{ ( booking.fields ?? [] ).map( ( field, index ) => (
						// Answers to custom fields, under the label the visitor saw.
						<Row key={ index } label={ field.label }>
							<span className="yangra-booking__text">
								{ field.value }
							</span>
						</Row>
					) ) }
					{ booking.user && (
						<Row label={ __( 'Account', 'yangra-scheduling' ) }>
							{ booking.user.edit_url ? (
								<a href={ booking.user.edit_url }>
									{ booking.user.name }
								</a>
							) : (
								booking.user.name
							) }
						</Row>
					) }
					{ booking.consent_at && (
						<Row
							label={ __(
								'Privacy consent',
								'yangra-scheduling'
							) }
						>
							{ booking.consent_at }
						</Row>
					) }
					<Row label={ __( 'Booked', 'yangra-scheduling' ) }>
						{ booking.created }
					</Row>
					{ booking.cancel_reason && (
						<Row
							label={ __(
								'Cancellation reason',
								'yangra-scheduling'
							) }
						>
							<span className="yangra-booking__text">
								{ booking.cancel_reason }
							</span>
						</Row>
					) }
				</tbody>
			</table>

			<InternalNote
				path={ path }
				booking={ booking }
				onSaved={ setBooking }
			/>

			{ booking.active && (
				<div className="yangra-booking__actions">
					<h2>{ __( 'Actions', 'yangra-scheduling' ) }</h2>
					{ pending && <ApprovalActions act={ act } busy={ busy } /> }
					<RescheduleAction
						key={ `reschedule-${ booking.id }` }
						booking={ booking }
						act={ act }
						busy={ busy }
					/>
					<div className="yangra-booking__action">
						<Button
							__next40pxDefaultSize
							variant="secondary"
							isBusy={ busy === 'resend-confirmation' }
							disabled={ busy !== '' }
							onClick={ () =>
								act(
									'resend-confirmation',
									pending
										? __(
												'The request email is on its way, with a new manage link.',
												'yangra-scheduling'
											)
										: __(
												'The confirmation email is on its way, with a new manage link.',
												'yangra-scheduling'
											)
								)
							}
						>
							{ pending
								? __(
										'Resend request email',
										'yangra-scheduling'
									)
								: __(
										'Resend confirmation',
										'yangra-scheduling'
									) }
						</Button>
						<p className="description">
							{ pending
								? __(
										'Emails the visitor that their request is received and awaiting approval, with a new link to view or cancel it. The link in their earlier emails stops working.',
										'yangra-scheduling'
									)
								: __(
										'Emails the visitor their confirmation again, with a new link to view or cancel. The link in their earlier emails stops working.',
										'yangra-scheduling'
									) }
						</p>
					</div>
					<div className="yangra-booking__action">
						{ confirming ? (
							<div
								className="yangra-booking__confirm"
								role="group"
								aria-label={ __(
									'Confirm cancellation',
									'yangra-scheduling'
								) }
							>
								<p>
									{ __(
										'Cancel this booking? The time is freed, and the visitor and your recipients are emailed.',
										'yangra-scheduling'
									) }
								</p>
								<TextareaControl
									__nextHasNoMarginBottom
									label={ __(
										'Reason (optional)',
										'yangra-scheduling'
									) }
									help={ __(
										'Added to the cancellation emails, so the visitor sees it.',
										'yangra-scheduling'
									) }
									value={ reason }
									onChange={ setReason }
									maxLength={ 1000 }
									rows={ 3 }
									disabled={ busy !== '' }
								/>
								<Button
									__next40pxDefaultSize
									variant="primary"
									isDestructive
									isBusy={ busy === 'cancel' }
									disabled={ busy !== '' }
									onClick={ () =>
										act(
											'cancel',
											__(
												'Booking cancelled. The visitor and your recipients are being emailed.',
												'yangra-scheduling'
											),
											{ reason }
										)
									}
								>
									{ __(
										'Yes, cancel booking',
										'yangra-scheduling'
									) }
								</Button>
								<Button
									__next40pxDefaultSize
									variant="tertiary"
									disabled={ busy !== '' }
									onClick={ () => setConfirming( false ) }
								>
									{ __(
										'Keep booking',
										'yangra-scheduling'
									) }
								</Button>
							</div>
						) : (
							<Button
								__next40pxDefaultSize
								variant="secondary"
								isDestructive
								disabled={ busy !== '' }
								onClick={ () => setConfirming( true ) }
							>
								{ __( 'Cancel booking', 'yangra-scheduling' ) }
							</Button>
						) }
					</div>
				</div>
			) }
		</div>
	);
}

/**
 * One labelled row of details.
 *
 * @param {Object}  props
 * @param {string}  props.label    Label.
 * @param {Element} props.children Value.
 * @return {Element} Row.
 */
function Row( { label, children } ) {
	return (
		<tr>
			<th scope="row">{ label }</th>
			<td>{ children }</td>
		</tr>
	);
}

/**
 * The internal note, edited in place.
 *
 * @param {Object}   props
 * @param {string}   props.path    The booking's REST path.
 * @param {Object}   props.booking The booking.
 * @param {Function} props.onSaved Receives the booking once the note is saved.
 * @return {Element} Note editor.
 */
function InternalNote( { path, booking, onSaved } ) {
	const [ note, setNote ] = useState( booking.internal_note );
	const [ saving, setSaving ] = useState( false );
	const [ message, setMessage ] = useState( null );

	const save = async ( event ) => {
		event.preventDefault();
		setSaving( true );
		setMessage( null );

		try {
			const saved = await apiFetch( {
				path,
				method: 'PATCH',
				data: { internal_note: note },
			} );
			onSaved( saved );
			setNote( saved.internal_note );
			setMessage( {
				error: false,
				text: __( 'Note saved.', 'yangra-scheduling' ),
			} );
		} catch ( e ) {
			setMessage( {
				error: true,
				text:
					e?.data?.fields?.internal_note ||
					errorMessage(
						e,
						__(
							'The note could not be saved.',
							'yangra-scheduling'
						)
					),
			} );
		}

		setSaving( false );
	};

	return (
		<form className="yangra-booking__note" onSubmit={ save }>
			<h2>{ __( 'Internal note', 'yangra-scheduling' ) }</h2>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Internal note', 'yangra-scheduling' ) }
				hideLabelFromVision
				help={ __(
					'Only staff see this. It is never emailed.',
					'yangra-scheduling'
				) }
				value={ note }
				onChange={ ( value ) => {
					setNote( value );
					setMessage( null );
				} }
				rows={ 4 }
			/>
			<div className="yangra-booking__note-actions">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					type="submit"
					isBusy={ saving }
					disabled={ saving || note === booking.internal_note }
				>
					{ __( 'Save note', 'yangra-scheduling' ) }
				</Button>
				{ message && (
					<span
						role="status"
						className={
							message.error ? 'yangra-booking__error' : ''
						}
					>
						{ message.text }
					</span>
				) }
			</div>
		</form>
	);
}
