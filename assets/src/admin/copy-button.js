/**
 * A shortcode shown as selectable text with a button that copies it.
 */

import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * How long the button reads "Copied!" after a copy, in milliseconds.
 */
export const COPIED_MS = 2000;

/**
 * The shortcode in a `<code>` element, so it can still be selected by hand where the clipboard is blocked, and a
 * button that copies it, says "Copied!" for a moment and announces the copy to screen readers.
 *
 * @param {Object} props
 * @param {string} props.text Shortcode to copy.
 * @return {Element} Shortcode and button.
 */
export default function CopyShortcode( { text } ) {
	const [ copied, setCopied ] = useState( false );

	const ref = useCopyToClipboard( text, () => {
		setCopied( true );
		speak( __( 'Shortcode copied.', 'yangra-scheduling' ), 'polite' );
	} );

	useEffect( () => {
		if ( ! copied ) {
			return undefined;
		}

		const timer = setTimeout( () => setCopied( false ), COPIED_MS );
		return () => clearTimeout( timer );
	}, [ copied ] );

	return (
		<span className="yangra-copy-shortcode">
			<code>{ text }</code>
			<Button
				ref={ ref }
				variant="secondary"
				size="small"
				label={ __( 'Copy shortcode', 'yangra-scheduling' ) }
				showTooltip={ false }
			>
				{ copied
					? __( 'Copied!', 'yangra-scheduling' )
					: __( 'Copy', 'yangra-scheduling' ) }
			</Button>
		</span>
	);
}
