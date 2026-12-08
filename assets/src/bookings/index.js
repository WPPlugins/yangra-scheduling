/**
 * Starts the Bookings admin screen.
 */

import { createRoot } from '@wordpress/element';

import App from './app';
import './index.scss';

const root = document.getElementById( 'yangra-scheduling-bookings' );

if ( root ) {
	createRoot( root ).render(
		<App config={ window.yangraSchedulingBookings } />
	);
}
