/**
 * The Bookings screen: the list; with `&booking=<id>` in the URL, that booking; with `&add=1`, the form that adds
 * one; with `&view=day`, one day's bookings on a time grid; with another `view`, a view an extension adds. Every view needs the calendars, for names, timezones and form fields, so they load here once.
 */

import apiFetch from '@wordpress/api-fetch';
import { Notice, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import AddBooking from './add-booking';
import BookingDetail from './booking-detail';
import BookingList from './booking-list';
import DayView from './day-view';
import { bookingViews } from './screen-header';

/**
 * @param {Object} props
 * @param {Object} props.config Screen config from PHP (`window.yangraSchedulingBookings`).
 * @return {Element} Screen.
 */
export default function App( { config } ) {
	const params = new URLSearchParams( window.location.search );
	const id = Number( params.get( 'booking' ) );

	const [ calendars, setCalendars ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/yangra/v1/admin/calendars' } )
			.then( setCalendars )
			.catch( ( e ) =>
				setError(
					e?.message ||
						__(
							'The calendars could not be loaded.',
							'yangra-scheduling'
						)
				)
			);
	}, [] );

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}

	if ( calendars === null ) {
		return <Spinner />;
	}

	if ( id > 0 ) {
		return (
			<BookingDetail
				id={ id }
				config={ config }
				added={ params.has( 'added' ) }
			/>
		);
	}

	if ( params.has( 'add' ) ) {
		return <AddBooking config={ config } calendars={ calendars } />;
	}

	if ( params.get( 'view' ) === 'day' ) {
		return <DayView config={ config } calendars={ calendars } />;
	}

	const added = bookingViews( config ).find(
		( view ) => view.key === params.get( 'view' ) && view.component
	);
	if ( added ) {
		const View = added.component;
		return <View config={ config } calendars={ calendars } />;
	}

	return <BookingList config={ config } calendars={ calendars } />;
}

/**
 * The URL of one booking.
 *
 * @param {Object} config Screen config.
 * @param {number} id     Booking ID.
 * @return {string} URL.
 */
export function bookingUrl( config, id ) {
	return `${ config.pageUrl }&booking=${ id }`;
}

/**
 * A REST error's message, or a fallback.
 *
 * @param {Object} e        Error apiFetch threw.
 * @param {string} fallback Message when it has none.
 * @return {string} Message.
 */
export function errorMessage( e, fallback ) {
	return e?.message || fallback;
}
