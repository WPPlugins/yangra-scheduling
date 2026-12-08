/**
 * The approval statuses in the Bookings screen's status filter.
 */

import { __ } from '@wordpress/i18n';

/**
 * The status filter's options with "Awaiting approval" after "Confirmed" and "Rejected" at the end. Options
 * already there are kept as they are.
 *
 * @param {Object[]} options `{ label, value }` options.
 * @return {Object[]} Options.
 */
export function withApprovalStatuses( options ) {
	const values = options.map( ( option ) => option.value );
	const result = [ ...options ];

	if ( ! values.includes( 'pending' ) ) {
		const confirmed = values.indexOf( 'confirmed' );

		result.splice( confirmed === -1 ? result.length : confirmed + 1, 0, {
			label: __( 'Awaiting approval', 'yangra-scheduling' ),
			value: 'pending',
		} );
	}

	if ( ! values.includes( 'rejected' ) ) {
		result.push( {
			label: __( 'Rejected', 'yangra-scheduling' ),
			value: 'rejected',
		} );
	}

	return result;
}
