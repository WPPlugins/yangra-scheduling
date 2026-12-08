/**
 * The status filter's options, shared by the list and any views add-ons add.
 */

import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import { withApprovalStatuses } from './statuses';

/**
 * The status filter's options, with "Awaiting approval" and "Rejected". Extensions add theirs with the
 * `yangraScheduling.bookingStatusOptions` filter.
 *
 * @return {Object[]} `{ label, value }` options.
 */
export function statusOptions() {
	return applyFilters(
		'yangraScheduling.bookingStatusOptions',
		withApprovalStatuses( [
			{
				label: __( 'Any status', 'yangra-scheduling' ),
				value: '',
			},
			{
				label: __( 'Confirmed', 'yangra-scheduling' ),
				value: 'confirmed',
			},
			{
				label: __( 'Cancelled', 'yangra-scheduling' ),
				value: 'cancelled',
			},
		] )
	);
}
