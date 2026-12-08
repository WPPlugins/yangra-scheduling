/**
 * The Reports screen's sections from the report's `details`: the change since the period before,
 * approvals, cancellations by who made them with the owner's latest reasons, the busiest days and start times,
 * and on every calendar, a row per calendar.
 */

import { __, sprintf } from '@wordpress/i18n';

import { change } from './figures';

/**
 * The words for the period a report is compared with.
 *
 * @param {string} kind Period kind.
 * @return {string} Text.
 */
function before( kind ) {
	switch ( kind ) {
		case 'day':
			return __( 'Compared with the day before', 'yangra-scheduling' );
		case 'month':
			return __( 'Compared with the month before', 'yangra-scheduling' );
		case 'custom':
			return __(
				'Compared with the same number of days before',
				'yangra-scheduling'
			);
		default:
			return __( 'Compared with the week before', 'yangra-scheduling' );
	}
}

/**
 * A count with its change.
 *
 * @param {Object} props
 * @param {string} props.label    Label.
 * @param {number} props.value    This period's count.
 * @param {number} props.previous The period before's.
 * @param {number} props.change   The difference.
 * @return {Element} Row.
 */
function Trend( { label, value, previous, change: difference } ) {
	const { symbol, amount } = change( difference );
	let text = __( 'No change', 'yangra-scheduling' );
	if ( symbol === '▲' ) {
		/* translators: %d: how many more than the period before. */
		text = sprintf( __( '%d more', 'yangra-scheduling' ), amount );
	} else if ( symbol === '▼' ) {
		/* translators: %d: how many fewer than the period before. */
		text = sprintf( __( '%d fewer', 'yangra-scheduling' ), amount );
	}

	return (
		<tr>
			<th scope="row">{ label }</th>
			<td>{ value }</td>
			<td>{ previous }</td>
			<td
				className={ `yangra-report-trend yangra-report-trend--${
					// eslint-disable-next-line no-nested-ternary
					symbol === '▲' ? 'up' : symbol === '▼' ? 'down' : 'same'
				}` }
			>
				{ symbol && <span aria-hidden="true">{ symbol } </span> }
				{ text }
			</td>
		</tr>
	);
}

/**
 * @param {Object} props
 * @param {Object} props.report Report from the REST API, with `details`.
 * @return {Element} Sections.
 */
export default function Details( { report } ) {
	const details = report.details;

	const labels = {
		new_bookings: __( 'New bookings', 'yangra-scheduling' ),
		cancellations: __( 'Cancellations', 'yangra-scheduling' ),
		held: __( 'Appointments held', 'yangra-scheduling' ),
		approved: __( 'Approved', 'yangra-scheduling' ),
		rejected: __( 'Rejected', 'yangra-scheduling' ),
		rescheduled: __( 'Rescheduled', 'yangra-scheduling' ),
	};
	const approvals =
		details.counts.approved +
			details.counts.rejected +
			details.previous.approved +
			details.previous.rejected +
			details.pending >
		0;
	const shown = Object.keys( labels ).filter(
		( key ) => approvals || ( key !== 'approved' && key !== 'rejected' )
	);
	const by = details.cancelled_by;

	return (
		<>
			<div className="yangra-report">
				<section className="yangra-report__card yangra-report__card--wide">
					<h3>{ before( report.period.kind ) }</h3>
					<table className="yangra-report-trends">
						<thead>
							<tr>
								<td />
								<th scope="col">
									{ __( 'This period', 'yangra-scheduling' ) }
								</th>
								<th scope="col">
									{ __( 'Before', 'yangra-scheduling' ) }
								</th>
								<th scope="col">
									{ __( 'Change', 'yangra-scheduling' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ shown.map( ( key ) => (
								<Trend
									key={ key }
									label={ labels[ key ] }
									value={ details.counts[ key ] }
									previous={ details.previous[ key ] }
									change={ details.change[ key ] }
								/>
							) ) }
						</tbody>
					</table>
					{ details.pending > 0 && (
						<p className="yangra-report__note">
							<a href={ details.pending_url }>
								{ sprintf(
									/* translators: %d: bookings awaiting approval now. */
									__(
										'%d awaiting approval now — review',
										'yangra-scheduling'
									),
									details.pending
								) }
							</a>
						</p>
					) }
				</section>

				{ report.new_activity.cancellations > 0 && (
					<section className="yangra-report__card">
						<h3>{ __( 'Who cancelled', 'yangra-scheduling' ) }</h3>
						<dl className="yangra-report__figures">
							<div className="yangra-report__figure">
								<dt>
									{ __( 'Visitors', 'yangra-scheduling' ) }
								</dt>
								<dd>{ by.visitor }</dd>
							</div>
							<div className="yangra-report__figure">
								<dt>{ __( 'You', 'yangra-scheduling' ) }</dt>
								<dd>{ by.owner }</dd>
							</div>
							{ by.unknown > 0 && (
								<div className="yangra-report__figure">
									<dt>
										{ __(
											'Not recorded',
											'yangra-scheduling'
										) }
									</dt>
									<dd>{ by.unknown }</dd>
								</div>
							) }
						</dl>
						{ details.reasons.length > 0 && (
							<>
								<h4>
									{ __(
										'Your latest reasons',
										'yangra-scheduling'
									) }
								</h4>
								<ul className="yangra-report__reasons">
									{ details.reasons.map( ( item ) => (
										<li key={ item.booking }>
											<span className="yangra-report__period">
												{ item.date }
											</span>{ ' ' }
											{ item.reason }
										</li>
									) ) }
								</ul>
							</>
						) }
					</section>
				) }

				{ details.weekdays.length > 0 && (
					<section className="yangra-report__card">
						<h3>{ __( 'Busiest times', 'yangra-scheduling' ) }</h3>
						<Busiest
							title={ __( 'Days', 'yangra-scheduling' ) }
							items={ details.weekdays }
						/>
						<Busiest
							title={ __( 'Start times', 'yangra-scheduling' ) }
							items={ details.hours }
						/>
						<p className="yangra-report__note">
							{ __(
								'Among the appointments held.',
								'yangra-scheduling'
							) }
						</p>
					</section>
				) }
			</div>

			{ details.calendars.length > 0 && (
				<section className="yangra-report__coming-up">
					<h3>{ __( 'By calendar', 'yangra-scheduling' ) }</h3>
					<table className="wp-list-table widefat striped yangra-report__table">
						<thead>
							<tr>
								<th scope="col">
									{ __( 'Calendar', 'yangra-scheduling' ) }
								</th>
								<th scope="col">
									{ __( 'New', 'yangra-scheduling' ) }
								</th>
								<th scope="col">
									{ __( 'Cancelled', 'yangra-scheduling' ) }
								</th>
								<th scope="col">
									{ __( 'Held', 'yangra-scheduling' ) }
								</th>
								<th scope="col">
									{ __( 'Coming up', 'yangra-scheduling' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ details.calendars.map( ( row ) => (
								<tr key={ row.id }>
									<td>{ row.name }</td>
									<td>{ row.new_bookings }</td>
									<td>{ row.cancellations }</td>
									<td>{ row.held }</td>
									<td>{ row.coming_up }</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</section>
			) }
		</>
	);
}

/**
 * A short ranked list.
 *
 * @param {Object}   props
 * @param {string}   props.title Title.
 * @param {Object[]} props.items `{ label, count }`, busiest first.
 * @return {Element} List.
 */
function Busiest( { title, items } ) {
	return (
		<>
			<h4>{ title }</h4>
			<ol className="yangra-report__busiest">
				{ items.map( ( item ) => (
					<li key={ item.label }>
						{ sprintf(
							/* translators: 1: a weekday or start time, 2: appointments. */
							__( '%1$s (%2$d)', 'yangra-scheduling' ),
							item.label,
							item.count
						) }
					</li>
				) ) }
			</ol>
		</>
	);
}
