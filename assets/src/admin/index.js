/**
 * Starts the Calendars admin screen.
 *
 * It starts once the page has been read, so scripts loaded after this one, such as add-ons', have added their
 * filters before the editor reads its tabs: React may otherwise render while the next script is still loading.
 */

import { createRoot } from '@wordpress/element';

import App from './app';
import './index.scss';

/**
 * Renders the screen into its root, if the page has one.
 *
 * @return {void}
 */
function start() {
	const root = document.getElementById( 'yangra-scheduling-admin' );

	if ( root ) {
		createRoot( root ).render(
			<App config={ window.yangraSchedulingAdmin } />
		);
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}
