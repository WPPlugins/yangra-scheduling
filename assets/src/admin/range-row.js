/**
 * One editable time range: from, to and a Remove button.
 */

import { Button, TextControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * @param {Object}        props
 * @param {string}        props.label    What the range belongs to, such as "Monday, range 2", for screen readers.
 * @param {string[]}      props.range    `[ start, end ]`, "HH:MM".
 * @param {Function}      props.onChange Called with `( 0 | 1, value )` when the start (0) or end (1) changes.
 * @param {Function|null} props.onRemove Called when Remove is chosen; no button when null.
 * @return {Element} Range.
 */
export default function RangeRow( { label, range, onChange, onRemove } ) {
	const [ start, end ] = range;

	return (
		<div className="yangra-range">
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				type="time"
				hideLabelFromVision
				label={ sprintf(
					/* translators: %s: which range, such as "Monday, range 2". */
					__( '%s, from', 'yangra-scheduling' ),
					label
				) }
				value={ start }
				onChange={ ( value ) => onChange( 0, value ) }
			/>
			<span aria-hidden="true">–</span>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				type="time"
				hideLabelFromVision
				label={ sprintf(
					/* translators: %s: which range, such as "Monday, range 2". */
					__( '%s, to', 'yangra-scheduling' ),
					label
				) }
				value={ end }
				onChange={ ( value ) => onChange( 1, value ) }
			/>
			{ onRemove && (
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					isDestructive
					label={ sprintf(
						/* translators: %s: which range, such as "Monday, range 2". */
						__( 'Remove %s', 'yangra-scheduling' ),
						label
					) }
					onClick={ onRemove }
				>
					{ __( 'Remove', 'yangra-scheduling' ) }
				</Button>
			) }
		</div>
	);
}
