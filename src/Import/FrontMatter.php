<?php
/**
 * YAML front matter as a source of the fields of a page.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the front matter at the head of a Markdown file.
 *
 * MkDocs, Docusaurus, Hugo, Jekyll and Obsidian keep the data of a page in a
 * YAML block between two lines of three dashes at the start of the file. Up to
 * 0.82.0 the import threw that block away; the data had to be repeated in the
 * transport block at the end. Since 0.83.0 the front matter fills every field
 * the transport block leaves empty. Where both name a field, the transport
 * block wins: a file that has both was written for this plugin, and its
 * transport block is what earlier versions imported.
 *
 * Only flat front matter is read: "key: value", a quoted value, a list in
 * brackets or as lines starting with a dash. Anything nested is skipped. That
 * covers what these tools write for a page, and it needs no YAML library, so
 * the fields come through also where the bundled one is unavailable.
 *
 * The keys are matched without regard to case, and "_" and "-" count as a
 * space. Each field has the label of the transport block, English or German,
 * and the names these tools use for the same thing (TransportBlock::LABELS
 * and KEYS below).
 *
 * @since 0.83.0
 */
final class FrontMatter {

	/**
	 * Front matter keys of other tools for a field of the transport block,
	 * keyed by the field. The labels of the transport block are read as well.
	 */
	private const KEYS = array(
		'page_type' => array( 'type', 'pagetype' ),
		'role'      => array( 'role', 'owner' ),
		'topic'     => array( 'topics', 'category', 'categories' ),
		'audiences' => array(),
		'handbook'  => array(),
		'parent'    => array( 'parent' ),
		'order'     => array( 'weight', 'sidebar position', 'nav order', 'position' ),
		'excerpt'   => array( 'description', 'summary' ),
		'reviewed'  => array( 'reviewed', 'last review' ),
		'interval'  => array(),
		'slug'      => array(),
	);

	/**
	 * Splits a leading front matter block off a Markdown text.
	 *
	 * @param string $markdown The file, a byte order mark already removed.
	 * @return array{0: array<string, string|array<int, string>>, 1: string} The keys and values, and the text without the block.
	 */
	public static function split( string $markdown ): array {
		if ( ! preg_match( '/\A---[ \t]*\r?\n(?:(.*?)\r?\n)?---[ \t]*(?:\r?\n|\z)/s', $markdown, $found ) ) {
			return array( array(), $markdown );
		}

		return array( self::parse( $found[1] ?? '' ), (string) substr( $markdown, strlen( $found[0] ) ) );
	}

	/**
	 * Reads flat YAML: scalars, quoted strings and lists of scalars.
	 *
	 * @param string $yaml The text between the two dash lines.
	 * @return array<string, string|array<int, string>> Keys normalised (lower case, "_" and "-" as spaces).
	 */
	public static function parse( string $yaml ): array {
		$out   = array();
		$list  = '';
		$lines = preg_split( '/\r?\n/', $yaml );
		foreach ( false === $lines ? array() : $lines as $line ) {
			if ( '' === trim( $line ) || str_starts_with( ltrim( $line ), '#' ) ) {
				continue;
			}
			// A list item belongs to the key above it, as long as that key had no
			// value of its own.
			if ( '' !== $list && preg_match( '/^\s+-\s*(.*)$/', $line, $item ) ) {
				$value = self::scalar( $item[1] );
				if ( '' !== $value ) {
					$out[ $list ]   = is_array( $out[ $list ] ) ? $out[ $list ] : array();
					$out[ $list ][] = $value;
				}
				continue;
			}
			$list = '';
			// Indented: part of something nested, which this does not read.
			if ( preg_match( '/^\s/', $line ) ) {
				continue;
			}
			if ( ! preg_match( '/^([^:#]+):(?:\s+(.*))?$/', $line, $pair ) ) {
				continue;
			}
			$key   = self::key( $pair[1] );
			$value = isset( $pair[2] ) ? trim( $pair[2] ) : '';
			if ( '' === $value ) {
				$list        = $key;
				$out[ $key ] = array();
				continue;
			}
			if ( preg_match( '/^\[(.*)\]$/', $value, $inline ) ) {
				$out[ $key ] = array_values( array_filter( array_map( array( __CLASS__, 'scalar' ), str_getcsv( $inline[1], ',', '"', '\\' ) ), static fn( string $item ): bool => '' !== $item ) );
				continue;
			}
			$out[ $key ] = self::scalar( $value );
		}

		return $out;
	}

	/**
	 * Writes the front matter as transport block lines, so the transport
	 * block's own reading of each value applies (dates, intervals, lists).
	 *
	 * @param array<string, string|array<int, string>> $front The parsed front matter.
	 * @return string Lines of the form "* label: value"; empty when nothing matches.
	 */
	public static function as_transport( array $front ): string {
		$lines = array();
		foreach ( TransportBlock::LABELS as $field => $labels ) {
			foreach ( array_merge( $labels, self::KEYS[ $field ] ) as $key ) {
				$key = self::key( $key );
				if ( ! isset( $front[ $key ] ) ) {
					continue;
				}
				$value = $front[ $key ];
				if ( is_array( $value ) ) {
					// A page has one topic and one type; several audiences.
					$value = 'audiences' === $field ? implode( ', ', $value ) : (string) ( $value[0] ?? '' );
				}
				if ( '' === trim( $value ) ) {
					continue;
				}
				$lines[] = '* ' . $labels[0] . ': ' . str_replace( array( "\r", "\n" ), ' ', $value );
				break;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * The title of the page, when the front matter names one.
	 *
	 * @param array<string, string|array<int, string>> $front The parsed front matter.
	 * @return string
	 */
	public static function title( array $front ): string {
		return isset( $front['title'] ) && is_string( $front['title'] ) ? trim( $front['title'] ) : '';
	}

	/**
	 * Fills the fields the transport block left empty from the front matter.
	 *
	 * @param array<string, mixed> $transport From the transport block.
	 * @param array<string, mixed> $front     From the front matter, in the same shape.
	 * @return array<string, mixed>
	 */
	public static function merge( array $transport, array $front ): array {
		foreach ( $front as $field => $value ) {
			$current = $transport[ $field ] ?? null;
			if ( null === $current || '' === $current || array() === $current || 0 === $current ) {
				$transport[ $field ] = $value;
			}
		}

		return $transport;
	}

	/**
	 * A key as it is looked up.
	 *
	 * @param string $key The key as written.
	 * @return string
	 */
	private static function key( string $key ): string {
		return trim( (string) preg_replace( '/[\s_-]+/', ' ', mb_strtolower( trim( $key ) ) ) );
	}

	/**
	 * One value, without its quotes and without a comment after it.
	 *
	 * @param string $value The value as written.
	 * @return string
	 */
	private static function scalar( string $value ): string {
		$value = trim( $value );
		if ( preg_match( '/^"((?:[^"\\\\]|\\\\.)*)"/', $value, $quoted ) ) {
			return stripcslashes( $quoted[1] );
		}
		if ( preg_match( "/^'((?:[^']|'')*)'/", $value, $quoted ) ) {
			return str_replace( "''", "'", $quoted[1] );
		}

		return trim( (string) preg_replace( '/\s+#.*$/', '', $value ) );
	}
}
