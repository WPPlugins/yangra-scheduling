/**
 * The tab the calendar editor opens on.
 */

/**
 * The tab named by `tab` in the query string, such as `notifications` from an agenda email's link, or the first
 * tab when it names none of them.
 *
 * @param {Object[]} tabs   The editor's tabs, each with a `name`.
 * @param {string}   search `window.location.search`.
 * @return {string} Tab name.
 */
export function initialTab( tabs, search ) {
	const wanted = new URLSearchParams( search ).get( 'tab' );

	return tabs.some( ( tab ) => tab.name === wanted )
		? wanted
		: tabs[ 0 ].name;
}
