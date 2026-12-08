/**
 * Pure helpers for the Reports screen's figures.
 */

/**
 * A change since the period before.
 *
 * @param {number} difference Positive for more, negative for fewer.
 * @return {{symbol: string, amount: number}} `symbol` is ▲, ▼ or empty for none.
 */
export function change( difference ) {
	if ( ! difference ) {
		return { symbol: '', amount: 0 };
	}

	return {
		symbol: difference > 0 ? '▲' : '▼',
		amount: Math.abs( difference ),
	};
}
