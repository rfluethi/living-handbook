<?php
/**
 * Parser for the transport block that accompanies a Markdown draft.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the transport block (a bullet list of «Label: Value» lines) into a
 * normalised array. Placeholders such as [JJJJ-MM-TT] or [Rolle] count as
 * empty; [ANNAHME: X] and [ASSUMPTION: X] resolve to X. Pure string handling,
 * no WordPress calls.
 *
 * Some fields accept more than one label. The taxonomy that is shown as "Topics"
 * in the interface ("Themen" in German) accepts, in order of preference,
 * «Thema», then «Bereich» and «Themengebiet». «Thema» matches the current
 * interface label and is the preferred one for new drafts; «Bereich» and the
 * older «Themengebiet» keep the existing corpus of drafts working.
 *
 * The labels are data, not interface text, so they are not translated with
 * the site: a file has to mean the same on every installation. They began as
 * German only, because the first drafts were. Since 0.83.0 every field has an
 * English label as well, and a team that writes in English no longer has to
 * head its data sheet «Prüfintervall». Both are read on every site, whatever
 * its language; within one field the German label wins when a block carries
 * both. The export keeps writing the German ones, which every version reads.
 *
 * One value has a meaning of its own: «Eltern-Seite: oberste Ebene», or
 * «Parent page: top level», puts the page at the top level
 * (Postprocessor::apply_transport()).
 */
final class TransportBlock {

	/**
	 * Accepted labels per field, in order of preference. The first label that
	 * carries a value wins.
	 *
	 * @var array<string, string[]>
	 */
	public const LABELS = array(
		'page_type' => array( 'seitentyp', 'page type' ),
		'role'      => array( 'verantwortliche rolle', 'responsible role' ),
		'topic'     => array( 'thema', 'bereich', 'themengebiet', 'topic' ),
		'audiences' => array( 'zielgruppe', 'audience', 'audiences' ),
		'handbook'  => array( 'handbuch', 'handbook' ),
		'parent'    => array( 'eltern-seite', 'parent page' ),
		'order'     => array( 'reihenfolge', 'order' ),
		'excerpt'   => array( 'textauszug', 'excerpt' ),
		'reviewed'  => array( 'letzte prüfung', 'last reviewed' ),
		'interval'  => array( 'prüfintervall', 'review interval' ),
		'slug'      => array( 'slug' ),
	);

	/**
	 * The heading that starts the block, as a pattern for one line: «##
	 * Transport-Metadaten», or in English «## Transport metadata». Matched
	 * without regard to case.
	 *
	 * @since 0.83.0
	 */
	public const HEADING_PATTERN = '/^##[ \t]*Transport(?:-Metadaten|[ -]metadata)\b/i';

	/**
	 * The parent values that mean the top level rather than a page title.
	 *
	 * @since 0.83.0
	 */
	private const TOP_LEVEL = array( 'oberste ebene', 'top level' );

	/**
	 * Determines whether a parent value names the top level.
	 *
	 * @since 0.83.0
	 *
	 * @param string $value Value of the parent line.
	 * @return bool
	 */
	public static function is_top_level( string $value ): bool {
		return in_array( mb_strtolower( trim( $value ) ), self::TOP_LEVEL, true );
	}

	/**
	 * Parses the raw transport section.
	 *
	 * @param string $text The transport section (from its heading to the end).
	 * @return array{page_type:string,role:string,topic:string,audiences:array<int,string>,handbook:string,parent:string,order:int,excerpt:string,reviewed:string,interval:int,slug:string}
	 */
	public function parse( string $text ): array {
		$values = array();
		if ( preg_match_all( '/^\*\s*([^:]+):\s*(.+)$/m', $text, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $line ) {
				$values[ mb_strtolower( trim( $line[1] ) ) ] = trim( $line[2] );
			}
		}

		$audiences = array();
		foreach ( explode( ',', $this->first( $values, self::LABELS['audiences'] ) ) as $audience ) {
			$audience = trim( $audience );
			if ( '' !== $audience ) {
				$audiences[] = $audience;
			}
		}

		$reviewed = $this->first( $values, self::LABELS['reviewed'] );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $reviewed ) ) {
			$reviewed = '';
		}

		$interval = 0;
		if ( preg_match( '/(\d+)/', $this->first( $values, self::LABELS['interval'] ), $found ) ) {
			$interval = (int) $found[1];
		}

		return array(
			'page_type' => $this->first( $values, self::LABELS['page_type'] ),
			'role'      => $this->first( $values, self::LABELS['role'] ),
			'topic'     => $this->first( $values, self::LABELS['topic'] ),
			'audiences' => $audiences,
			'handbook'  => $this->first( $values, self::LABELS['handbook'] ),
			'parent'    => $this->first( $values, self::LABELS['parent'] ),
			'order'     => (int) $this->first( $values, self::LABELS['order'] ),
			'excerpt'   => $this->first( $values, self::LABELS['excerpt'] ),
			'reviewed'  => $reviewed,
			'interval'  => $interval,
			'slug'      => $this->first( $values, self::LABELS['slug'] ),
		);
	}

	/**
	 * Read the first label that carries a value, so a field can accept more
	 * than one spelling.
	 *
	 * @param array<string, string> $values Parsed label and value pairs.
	 * @param string[]              $keys   Lower-case labels, most preferred first.
	 * @return string
	 */
	private function first( array $values, array $keys ): string {
		foreach ( $keys as $key ) {
			$value = $this->value( $values, $key );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Read one transport value, resolving assumptions and treating a bare
	 * placeholder as empty.
	 *
	 * @param array<string, string> $values Parsed label and value pairs.
	 * @param string                $key    Lower-case label to read.
	 * @return string
	 */
	private function value( array $values, string $key ): string {
		$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
		if ( preg_match( '/\[(?:ANNAHME|ASSUMPTION):\s*(.+?)\]/', $value, $assumption ) ) {
			$value = trim( $assumption[1] );
		}
		if ( preg_match( '/^\[.*\]$/', trim( $value ) ) ) {
			return '';
		}
		return trim( $value );
	}
}
