/**
 * Starts every booking widget on the page.
 */

import { mount } from './widget';
import './widget.scss';

document.querySelectorAll( '[data-yangra-booking]' ).forEach( ( root ) => {
	let config;

	try {
		config = JSON.parse( root.dataset.yangraBooking );
	} catch {
		return;
	}

	mount( root, config );
} );
