/**
 * The shortcodes shown on the Calendars screen. Pure, so they can be unit-tested without the components.
 */

/**
 * The shortcode that embeds a calendar.
 *
 * @param {Object} config Screen config.
 * @param {number} id     Calendar ID.
 * @return {string} Shortcode.
 */
export function shortcodeFor( config, id ) {
	return `[${ config.shortcode } calendar="${ id }"]`;
}

/**
 * The shortcode with every option it takes, as an example to copy and trim.
 *
 * @param {Object} config Screen config.
 * @param {number} id     Calendar ID.
 * @return {string} Shortcode.
 */
export function fullShortcodeFor( config, id ) {
	return `[${ config.shortcode } calendar="${ id }" first_day="monday" accent="#2563eb"]`;
}
