<?php
/**
 * Placeholder rendering for email templates.
 *
 * @package Yangra\Scheduling
 */

namespace Yangra\Scheduling\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces `{placeholder}` tokens in a template with values. Pure.
 */
final class Placeholders {

	/**
	 * Fills in a template. Known placeholders are replaced, even with an empty value; anything else in braces is
	 * left as written, so a typo stays visible instead of vanishing. Values are inserted as given, never
	 * re-scanned, so a visitor typing `{email}` into their notes gets exactly that.
	 *
	 * @param string                $template Template, such as `Hi {name},`.
	 * @param array<string, string> $values   Values by placeholder name, without braces.
	 * @return string
	 */
	public static function render( string $template, array $values ): string {
		$pairs = array();

		foreach ( $values as $name => $value ) {
			$pairs[ '{' . $name . '}' ] = $value;
		}

		// strtr replaces each token once, in a single pass, so inserted values aren't scanned again.
		return strtr( $template, $pairs );
	}

	/**
	 * Fills in a template as render() does, line by line, leaving out each line that has known placeholders and
	 * where every one of them is empty, such as `Phone: {phone}` for a visitor who gave none. Lines without
	 * placeholders, blank ones included, are kept, except that a line left out between two blank lines takes one
	 * of them with it, so the gap doesn't double.
	 *
	 * @param string                $template Template, lines separated by "\n".
	 * @param array<string, string> $values   Values by placeholder name, without braces.
	 * @return string
	 */
	public static function render_lines( string $template, array $values ): string {
		$lines = explode( "\n", $template );
		$kept  = array();

		foreach ( $lines as $index => $line ) {
			preg_match_all( '/\{([^{}\s]+)\}/', $line, $matches );

			$known = array_values( array_intersect( $matches[1], array_keys( $values ) ) );
			$empty = array_filter(
				$known,
				static function ( string $name ) use ( $values ): bool {
					return '' === $values[ $name ];
				}
			);

			if ( array() !== $known && count( $empty ) === count( $known ) ) {
				$next = $lines[ $index + 1 ] ?? '';
				if ( array() !== $kept && '' === end( $kept ) && '' === trim( $next ) ) {
					array_pop( $kept );
				}
				continue;
			}

			$kept[] = self::render( $line, $values );
		}

		return implode( "\n", $kept );
	}
}
