/**
 * Accent color custom properties, as BookingWidget::accent_style() writes them on the front end, so the editor
 * preview matches.
 */

/**
 * Whether white text reads better than near-black (#1e1e1e) on a color, by WCAG relative luminance.
 *
 * @param {string} hex `#abc` or `#aabbcc`.
 * @return {boolean} Whether it does.
 */
export function isDark( hex ) {
	let digits = hex.replace( '#', '' );
	if ( digits.length === 3 ) {
		digits = digits.replace( /./g, '$&$&' );
	}

	const luminance = [ 0.2126, 0.7152, 0.0722 ].reduce( ( sum, weight, i ) => {
		const channel = parseInt( digits.slice( i * 2, i * 2 + 2 ), 16 ) / 255;
		const linear =
			channel <= 0.04045
				? channel / 12.92
				: ( ( channel + 0.055 ) / 1.055 ) ** 2.4;

		return sum + weight * linear;
	}, 0 );

	// White and #1e1e1e contrast equally on a luminance of about 0.207.
	return luminance < 0.207;
}

/**
 * Inline style for an accent color.
 *
 * @param {string} accent Hex color, or empty for none.
 * @return {Object} Style object for React; empty without a valid color.
 */
export function accentStyle( accent ) {
	if ( ! /^#([0-9a-f]{3}){1,2}$/i.test( accent ?? '' ) ) {
		return {};
	}

	return {
		'--yangra-booking-accent': accent,
		'--yangra-booking-accent-text': isDark( accent )
			? '#ffffff'
			: '#1e1e1e',
	};
}
