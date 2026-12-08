/**
 * The Calendars screen: the list, or with `&calendar=<id>` in the URL, that calendar's editor.
 */

import CalendarEditor from './calendar-editor';
import CalendarList from './calendar-list';

/**
 * @param {Object} props
 * @param {Object} props.config Screen config from PHP (`window.yangraSchedulingAdmin`).
 * @return {Element} Screen.
 */
export default function App( { config } ) {
	const id = Number(
		new URLSearchParams( window.location.search ).get( 'calendar' )
	);

	return id > 0 ? (
		<CalendarEditor id={ id } config={ config } />
	) : (
		<CalendarList config={ config } />
	);
}

/**
 * The editor's URL for a calendar.
 *
 * @param {Object} config Screen config.
 * @param {number} id     Calendar ID.
 * @return {string} URL.
 */
export function editorUrl( config, id ) {
	return `${ config.pageUrl }&calendar=${ id }`;
}
