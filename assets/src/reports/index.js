/**
 * Starts the Reports admin screen.
 */

import { createRoot } from '@wordpress/element';

import App from './app';
import './index.scss';

const root = document.getElementById( 'yangra-scheduling-reports' );

if ( root ) {
	createRoot( root ).render(
		<App config={ window.yangraSchedulingReports } />
	);
}
