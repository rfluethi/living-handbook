<?php
/**
 * Unit tests for reading front matter.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Unit\Import;

use LivingHandbook\Import\FrontMatter;
use LivingHandbook\Import\TransportBlock;
use PHPUnit\Framework\TestCase;

/**
 * Front matter as a source of page fields.
 */
final class FrontMatterTest extends TestCase {

	/**
	 * The block is split off; scalars, quotes and both list forms are read.
	 *
	 * @return void
	 */
	public function test_splits_and_parses_flat_yaml(): void {
		list( $front, $rest ) = FrontMatter::split(
			"---\ntitle: \"Erste Schritte: Anmelden\"\nSidebar_Position: 4\ntags: [a, 'b c']\naudience:\n  - Technik\n  - Alle Mitglieder\nnested:\n  key: skipped\ndescription: Kurz erklärt # comment\n---\n# Heading\n"
		);

		$this->assertSame( "# Heading\n", $rest );
		$this->assertSame( 'Erste Schritte: Anmelden', $front['title'] );
		$this->assertSame( '4', $front['sidebar position'] );
		$this->assertSame( array( 'a', 'b c' ), $front['tags'] );
		$this->assertSame( array( 'Technik', 'Alle Mitglieder' ), $front['audience'] );
		$this->assertSame( 'Kurz erklärt', $front['description'] );
		$this->assertArrayNotHasKey( 'key', $front );
	}

	/**
	 * Text without front matter comes back unchanged; an empty block is removed.
	 *
	 * @return void
	 */
	public function test_without_or_with_empty_front_matter(): void {
		$this->assertSame( array( array(), "# Title\n---\nmore" ), FrontMatter::split( "# Title\n---\nmore" ) );
		$this->assertSame( array( array(), "Text\n" ), FrontMatter::split( "---\n---\nText\n" ) );
	}

	/**
	 * The keys of other tools and the labels of the transport block both map
	 * to the fields, and the transport block reads them as it reads its own.
	 *
	 * @return void
	 */
	public function test_keys_map_to_transport_fields(): void {
		$front = FrontMatter::parse(
			"type: Anleitung\nowner: Redaktion\ntopics: [Applikation, Technik]\naudiences: [Technik, Alle]\nhandbook: Betrieb\nparent: Übersicht\nweight: 7\nsummary: Kurz.\nlast_reviewed: 2026-07-08\nreview-interval: 90 Tage\nslug: anmelden\nEltern-Seite: Label vor Fremdschlüssel\n"
		);
		$data  = ( new TransportBlock() )->parse( FrontMatter::as_transport( $front ) );

		$this->assertSame( 'Anleitung', $data['page_type'] );
		$this->assertSame( 'Redaktion', $data['role'] );
		$this->assertSame( 'Applikation', $data['topic'] );
		$this->assertSame( array( 'Technik', 'Alle' ), $data['audiences'] );
		$this->assertSame( 'Betrieb', $data['handbook'] );
		$this->assertSame( 7, $data['order'] );
		$this->assertSame( 'Kurz.', $data['excerpt'] );
		$this->assertSame( '2026-07-08', $data['reviewed'] );
		$this->assertSame( 90, $data['interval'] );
		$this->assertSame( 'anmelden', $data['slug'] );
		$this->assertSame( 'Label vor Fremdschlüssel', $data['parent'] );
	}

	/**
	 * The transport block wins; the front matter only fills its gaps.
	 *
	 * @return void
	 */
	public function test_transport_block_wins(): void {
		$merged = FrontMatter::merge(
			array(
				'page_type' => 'Referenz',
				'order'     => 0,
				'audiences' => array(),
			),
			array(
				'page_type' => 'Anleitung',
				'order'     => 3,
				'audiences' => array( 'Technik' ),
			)
		);

		$this->assertSame( 'Referenz', $merged['page_type'] );
		$this->assertSame( 3, $merged['order'] );
		$this->assertSame( array( 'Technik' ), $merged['audiences'] );
	}
}
