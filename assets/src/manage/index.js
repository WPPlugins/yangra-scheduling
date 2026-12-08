/**
 * Starts the manage page.
 */

import { mount, tokenFromHash } from './manage';
import './manage.scss';

const root = document.querySelector( '[data-yangra-manage]' );

if ( root ) {
	let config = null;

	try {
		config = JSON.parse( root.dataset.yangraManage );
	} catch {}

	if ( config ) {
		mount( root, config, tokenFromHash( window.location.hash ) );
	}
}
