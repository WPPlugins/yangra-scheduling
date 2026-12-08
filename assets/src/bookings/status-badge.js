/**
 * A booking's status as a small label.
 */

import { __ } from '@wordpress/i18n';

/**
 * A status in words.
 *
 * @param {string} status Status from the REST API.
 * @return {string} Label.
 */
export function statusLabel( status ) {
	switch ( status ) {
		case 'confirmed':
			return __( 'Confirmed', 'yangra-scheduling' );
		case 'cancelled':
			return __( 'Cancelled', 'yangra-scheduling' );
		case 'pending':
			return __( 'Awaiting approval', 'yangra-scheduling' );
		case 'rejected':
			return __( 'Rejected', 'yangra-scheduling' );
		default:
			return status;
	}
}

/**
 * @param {Object} props
 * @param {string} props.status Status from the REST API.
 * @return {Element} Badge.
 */
export default function StatusBadge( { status } ) {
	return (
		<span className={ `yangra-status yangra-status--${ status }` }>
			{ statusLabel( status ) }
		</span>
	);
}
