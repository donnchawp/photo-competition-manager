<?php
/**
 * HTML comparison helper for tests.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

/**
 * Puts HTML in one canonical form, so tests compare what the markup says
 * and not how this WordPress version writes it. WordPress 7.2's output
 * filters rewrite markup: `&#039;` becomes `&#39;`, `&#038;` becomes
 * `&#38;`, attributes come out double-quoted and in name order, a style
 * loses its trailing semicolon, and core's notices change their class
 * order and drop the line breaks between tags.
 */
final class Html {

	/**
	 * The canonical form of some HTML: apostrophes as `&#039;`, ampersands
	 * as `&amp;`, no whitespace between tags, and each tag's attributes
	 * double-quoted and in name order, with class names sorted and styles
	 * without a trailing semicolon.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	public static function canonical( string $html ): string {
		$html = (string) preg_replace( '/&#0*39;/', '&#039;', $html );
		$html = (string) preg_replace( '/&#0*38;/', '&amp;', $html );
		$html = (string) preg_replace( '/>\s+</', '><', $html );

		return (string) preg_replace_callback(
			'/<([a-zA-Z][\w-]*)((?:\s+[\w:-]+(?:="[^"]*"|=\'[^\']*\')?)+)\s*(\/?)>/',
			static function ( array $tag ): string {
				preg_match_all( '/([\w:-]+)(?:="([^"]*)"|=\'([^\']*)\')?/', $tag[2], $attributes, PREG_SET_ORDER );

				$sorted = array();
				foreach ( $attributes as $attribute ) {
					$name = $attribute[1];
					if ( ! isset( $attribute[2] ) ) {
						$sorted[ $name ] = $name;
						continue;
					}
					$value = $attribute[3] ?? $attribute[2];
					if ( 'style' === $name ) {
						$value = rtrim( $value, '; ' );
					} elseif ( 'class' === $name ) {
						$classes = preg_split( '/\s+/', trim( $value ) );
						sort( $classes );
						$value = implode( ' ', $classes );
					}
					$sorted[ $name ] = $name . '="' . $value . '"';
				}
				ksort( $sorted );

				return '<' . $tag[1] . ' ' . implode( ' ', $sorted ) . ( '' !== $tag[3] ? ' /' : '' ) . '>';
			},
			$html
		);
	}
}
