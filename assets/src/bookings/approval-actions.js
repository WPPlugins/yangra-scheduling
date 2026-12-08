/**
 * Approve and Reject on a pending booking's detail.
 */

import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * The decision an agenda email's link opened the booking for: `&decide=approve` or `&decide=reject`.
 *
 * @return {string} "approve", "reject" or empty.
 */
function decisionFromUrl() {
	const decide = new URLSearchParams( window.location.search ).get(
		'decide'
	);

	return [ 'approve', 'reject' ].includes( decide ) ? decide : '';
}

/**
 * Approve and Reject, for a pending booking. Rejecting asks first. Opened from an agenda email's Reject link, it
 * starts on that question; from its Approve link, on the Approve button. Either way the owner still clicks.
 *
 * @param {Object}   props
 * @param {Function} props.act  Runs an action on the booking.
 * @param {string}   props.busy The action running, or empty.
 * @return {Element} Actions.
 */
export default function ApprovalActions( { act, busy } ) {
	const [ decision ] = useState( decisionFromUrl );
	const [ confirming, setConfirming ] = useState( decision === 'reject' );

	return (
		<div className="yangra-booking__action">
			<p>
				{ __(
					'This booking is waiting for your approval. Its time is held until you decide, and the visitor is emailed either way.',
					'yangra-scheduling'
				) }
			</p>
			{ confirming ? (
				<div
					className="yangra-booking__confirm"
					role="group"
					aria-label={ __(
						'Confirm rejection',
						'yangra-scheduling'
					) }
				>
					<p>
						{ __(
							'Reject this booking? The time is freed and the visitor is told their request was declined.',
							'yangra-scheduling'
						) }
					</p>
					<Button
						__next40pxDefaultSize
						variant="primary"
						isDestructive
						// eslint-disable-next-line jsx-a11y/no-autofocus -- The owner followed a link to reject this booking.
						autoFocus={ decision === 'reject' }
						isBusy={ busy === 'reject' }
						disabled={ busy !== '' }
						onClick={ () =>
							act(
								'reject',
								__(
									'Booking rejected. The visitor is being emailed.',
									'yangra-scheduling'
								)
							)
						}
					>
						{ __( 'Yes, reject booking', 'yangra-scheduling' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						disabled={ busy !== '' }
						onClick={ () => setConfirming( false ) }
					>
						{ __( 'Keep it pending', 'yangra-scheduling' ) }
					</Button>
				</div>
			) : (
				<div className="yangra-booking__approval">
					<Button
						__next40pxDefaultSize
						variant="primary"
						// eslint-disable-next-line jsx-a11y/no-autofocus -- The owner followed a link to approve this booking.
						autoFocus={ decision === 'approve' }
						isBusy={ busy === 'approve' }
						disabled={ busy !== '' }
						onClick={ () =>
							act(
								'approve',
								__(
									'Booking approved. The visitor is being emailed their confirmation.',
									'yangra-scheduling'
								)
							)
						}
					>
						{ __( 'Approve', 'yangra-scheduling' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isDestructive
						disabled={ busy !== '' }
						onClick={ () => setConfirming( true ) }
					>
						{ __( 'Reject', 'yangra-scheduling' ) }
					</Button>
				</div>
			) }
		</div>
	);
}
