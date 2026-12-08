/**
 * The bar shown while bookings are chosen on the list, and its confirmation dialog.
 */

import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, TextareaControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { errorMessage } from './app';

/**
 * @param {Object}      props
 * @param {Set<number>} props.selected Chosen booking IDs.
 * @param {Function}    props.onClear  Clears the choice.
 * @param {Function}    props.onDone   Called with the route's answer once the bookings are cancelled.
 * @return {Element} Bar.
 */
export default function BulkCancel( { selected, onClear, onDone } ) {
	const [ open, setOpen ] = useState( false );
	const [ reason, setReason ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const count = selected.size;

	const close = () => {
		if ( ! busy ) {
			setOpen( false );
			setError( '' );
		}
	};

	const confirm = async () => {
		setBusy( true );
		setError( '' );

		try {
			const response = await apiFetch( {
				path: '/yangra/v1/admin/bookings/cancel',
				method: 'POST',
				data: { ids: [ ...selected ], reason },
			} );
			setBusy( false );
			setOpen( false );
			setReason( '' );
			onDone( response );
		} catch ( e ) {
			setBusy( false );
			setError(
				e?.data?.fields?.cancel_reason ??
					errorMessage(
						e,
						__(
							'The bookings could not be cancelled. Reload the page and try again.',
							'yangra-scheduling'
						)
					)
			);
		}
	};

	return (
		<div
			className="yangra-bookings__bulk"
			role="group"
			aria-label={ __( 'Selected bookings', 'yangra-scheduling' ) }
		>
			<span>
				{ sprintf(
					/* translators: %d: number of bookings. */
					_n(
						'%d selected',
						'%d selected',
						count,
						'yangra-scheduling'
					),
					count
				) }
			</span>
			<Button
				size="compact"
				variant="secondary"
				isDestructive
				onClick={ () => setOpen( true ) }
			>
				{ __( 'Cancel selected', 'yangra-scheduling' ) }
			</Button>
			<Button size="compact" variant="tertiary" onClick={ onClear }>
				{ __( 'Clear', 'yangra-scheduling' ) }
			</Button>

			{ open && (
				<Modal
					title={ sprintf(
						/* translators: %d: number of bookings. */
						_n(
							'Cancel %d booking?',
							'Cancel %d bookings?',
							count,
							'yangra-scheduling'
						),
						count
					) }
					onRequestClose={ close }
					isDismissible={ ! busy }
					shouldCloseOnClickOutside={ ! busy }
					shouldCloseOnEsc={ ! busy }
					size="medium"
				>
					<p>
						{ __(
							'Each one is cancelled as if you cancelled it on its own: the time is freed, and the visitor and your recipients are emailed. Bookings that have started or were cancelled in the meantime are left as they are.',
							'yangra-scheduling'
						) }
					</p>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Reason (optional)', 'yangra-scheduling' ) }
						help={ __(
							'Added to every cancellation email, so the visitors see it.',
							'yangra-scheduling'
						) }
						value={ reason }
						onChange={ setReason }
						maxLength={ 1000 }
						rows={ 3 }
						disabled={ busy }
					/>
					{ error && (
						<p className="yangra-bookings__error" role="alert">
							{ error }
						</p>
					) }
					<div className="yangra-bookings__modal-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							isDestructive
							isBusy={ busy }
							aria-disabled={ busy }
							onClick={ busy ? undefined : confirm }
						>
							{ sprintf(
								/* translators: %d: number of bookings. */
								_n(
									'Yes, cancel %d booking',
									'Yes, cancel %d bookings',
									count,
									'yangra-scheduling'
								),
								count
							) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							disabled={ busy }
							onClick={ close }
						>
							{ __( 'Keep bookings', 'yangra-scheduling' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
