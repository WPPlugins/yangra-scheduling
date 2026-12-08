/**
 * The "Yangra Booking Calendar" block's editor side. It renders on the server (Block.php); the editor shows the
 * real widget as a preview that can't be clicked, so no booking is made from the editor.
 */

import { registerBlockType } from '@wordpress/blocks';
import {
	InspectorControls,
	PanelColorSettings,
	useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody, Placeholder, SelectControl } from '@wordpress/components';
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { mount } from '../booking/widget';
import { civilDate } from '../booking/dates';
import { accentStyle } from './accent';
import metadata from './block.json';

const config = window.yangraSchedulingBlock ?? {
	calendars: [],
	restUrl: '',
	nonce: '',
	siteFirstDay: 1,
};

const weekday = new Intl.DateTimeFormat( undefined, {
	weekday: 'long',
	timeZone: 'UTC',
} );
// 1 November 2026 is a Sunday, so day N of that month is weekday N - 1.
const weekdayName = ( day ) => weekday.format( civilDate( 2026, 10, 1 + day ) );

function Preview( { calendarId, firstDay } ) {
	const ref = useRef();

	useEffect( () => {
		mount( ref.current, {
			calendarId,
			firstDay,
			restUrl: config.restUrl,
			nonce: config.nonce,
		} );
	}, [ calendarId, firstDay ] );

	return <div className="yangra-booking" ref={ ref } />;
}

function Edit( { attributes, setAttributes } ) {
	const { calendar, firstDay, accentColor } = attributes;
	const blockProps = useBlockProps( { style: accentStyle( accentColor ) } );
	const inertRef = useRef();
	const chosen = config.calendars.find( ( { id } ) => id === calendar );
	const calendarId = calendar ? chosen?.id : config.calendars[ 0 ]?.id;
	const day = firstDay >= 0 && firstDay <= 6 ? firstDay : config.siteFirstDay;

	// React 18 drops a boolean `inert` prop, so set the attribute directly.
	useEffect( () => {
		inertRef.current?.setAttribute( 'inert', '' );
	} );

	const inspector = (
		<InspectorControls>
			<PanelBody title={ __( 'Booking calendar', 'yangra-scheduling' ) }>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Calendar', 'yangra-scheduling' ) }
					value={ String( calendar ) }
					options={ [
						{
							value: '0',
							label: __( 'First calendar', 'yangra-scheduling' ),
						},
						...config.calendars.map( ( { id, name } ) => ( {
							value: String( id ),
							label: name,
						} ) ),
					] }
					onChange={ ( value ) =>
						setAttributes( { calendar: Number( value ) } )
					}
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'First day of the week', 'yangra-scheduling' ) }
					value={ String( firstDay ) }
					options={ [
						{
							value: '-1',
							label: sprintf(
								/* translators: %s: weekday name, such as Monday. */
								__( 'Site setting (%s)', 'yangra-scheduling' ),
								weekdayName( config.siteFirstDay )
							),
						},
						...[ 0, 1, 2, 3, 4, 5, 6 ].map( ( value ) => ( {
							value: String( value ),
							label: weekdayName( value ),
						} ) ),
					] }
					onChange={ ( value ) =>
						setAttributes( { firstDay: Number( value ) } )
					}
				/>
			</PanelBody>
			<PanelColorSettings
				title={ __( 'Color', 'yangra-scheduling' ) }
				colorSettings={ [
					{
						label: __( 'Accent', 'yangra-scheduling' ),
						value: accentColor || undefined,
						onChange: ( value ) =>
							setAttributes( { accentColor: value ?? '' } ),
						disableCustomGradients: true,
					},
				] }
			/>
		</InspectorControls>
	);

	if ( ! calendarId ) {
		return (
			<div { ...blockProps }>
				{ inspector }
				<Placeholder
					icon="calendar-alt"
					label={ metadata.title }
					instructions={
						config.calendars.length
							? __(
									'This calendar no longer exists. Choose another in the block settings.',
									'yangra-scheduling'
								)
							: __(
									'Add a calendar under Yangra Scheduling → Calendars first.',
									'yangra-scheduling'
								)
					}
				/>
			</div>
		);
	}

	return (
		<div { ...blockProps }>
			{ inspector }
			<div ref={ inertRef }>
				<Preview calendarId={ calendarId } firstDay={ day } />
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} );
