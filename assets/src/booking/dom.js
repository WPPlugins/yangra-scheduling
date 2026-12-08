/**
 * Building DOM without HTML strings.
 */

/**
 * Creates an element. Strings among the children become text, never HTML.
 *
 * @param {string} tag      Tag name.
 * @param {Object} props    Attributes; `className`, and `on…` for listeners. False, null and undefined are skipped.
 * @param {...*}   children Nodes, strings, or arrays of them. False, null and undefined are skipped.
 * @return {HTMLElement} Element.
 */
export function el( tag, props = {}, ...children ) {
	const node = document.createElement( tag );

	for ( const [ key, value ] of Object.entries( props ) ) {
		if ( value === undefined || value === null || value === false ) {
			continue;
		}
		if ( key.startsWith( 'on' ) ) {
			node.addEventListener( key.slice( 2 ).toLowerCase(), value );
		} else if ( key === 'className' ) {
			node.className = value;
		} else {
			node.setAttribute( key, value === true ? '' : value );
		}
	}

	node.append( ...present( children ) );

	return node;
}

/**
 * Replaces a node's children, skipping false, null and undefined like el(). Plain `replaceChildren()` would
 * show them as the text "false" or "null".
 *
 * @param {HTMLElement} node     Node to fill.
 * @param {...*}        children Nodes, strings, or arrays of them.
 */
export function fill( node, ...children ) {
	node.replaceChildren( ...present( children ) );
}

/**
 * Children flattened, without false, null and undefined.
 *
 * @param {Array} children Nodes, strings, or arrays of them.
 * @return {Array} Children to add.
 */
function present( children ) {
	return children
		.flat( Infinity )
		.filter(
			( child ) =>
				child !== undefined && child !== null && child !== false
		);
}
