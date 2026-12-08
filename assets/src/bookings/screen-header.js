/**
 * The Bookings screen's heading, its Add booking button and the switch between its views.
 */

import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * The screen's views: the list and the day view, then any extensions add with the `yangraScheduling.bookingViews`
 * filter, such as a week or month view. An added view has a `component`, rendered with `{ config, calendars }`
 * when `&view=<key>` is in the URL, and a `backLabel` for the detail view's link back to it.
 *
 * @param {Object} config Screen config.
 * @return {Object[]} `{ key, label, href, component?, backLabel? }` views.
 */
export function bookingViews( config ) {
	return applyFilters(
		'yangraScheduling.bookingViews',
		[
			{
				key: 'list',
				label: __( 'List', 'yangra-scheduling' ),
				href: config.pageUrl,
			},
			{
				key: 'day',
				label: __( 'Day', 'yangra-scheduling' ),
				href: `${ config.pageUrl }&view=day`,
				backLabel: __( '← Back to the day', 'yangra-scheduling' ),
			},
		],
		config
	);
}

/**
 * @param {Object} props
 * @param {Object} props.config Screen config.
 * @param {string} props.view   The view shown, such as "list" or "day".
 * @return {Element} Header.
 */
export default function ScreenHeader( { config, view } ) {
	const views = bookingViews( config );

	return (
		<>
			<h1 className="wp-heading-inline">
				{ __( 'Bookings', 'yangra-scheduling' ) }
			</h1>
			<a
				className="page-title-action"
				href={ `${ config.pageUrl }&add=1` }
			>
				{ __( 'Add booking', 'yangra-scheduling' ) }
			</a>
			<hr className="wp-header-end" />

			<nav aria-label={ __( 'Bookings view', 'yangra-scheduling' ) }>
				<ul className="subsubsub yangra-bookings__views">
					{ views.map( ( item, index ) => (
						<li key={ item.key }>
							<a
								href={ item.href }
								className={
									item.key === view ? 'current' : undefined
								}
								aria-current={
									item.key === view ? 'page' : undefined
								}
							>
								{ item.label }
							</a>
							{ index < views.length - 1 && ' |' }
						</li>
					) ) }
				</ul>
			</nav>
		</>
	);
}
