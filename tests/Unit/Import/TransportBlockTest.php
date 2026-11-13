<?php
/**
 * Unit tests for the transport block parser.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Unit\Import;

use LivingHandbook\Import\TransportBlock;
use PHPUnit\Framework\TestCase;

/**
 * Transport block parsing.
 */
final class TransportBlockTest extends TestCase {

	/**
	 * Reads every field and normalises the comma-separated audience list.
	 *
	 * @return void
	 */
	public function test_parses_fields(): void {
		$text = "## Transport-Metadaten\n"
			. "* Seitentyp: Anleitung\n"
			. "* Verantwortliche Rolle: Handbuch-Redaktion\n"
			. "* Themengebiet: Applikation\n"
			. "* Zielgruppe: Alle Mitglieder, Technik\n"
			. "* Eltern-Seite: Übersicht\n"
			. "* Reihenfolge: 3\n"
			. "* Textauszug: Kurz erklärt.\n"
			. "* Letzte Prüfung: 2026-07-08\n"
			. "* Prüfintervall: 90 Tage\n";

		$data = ( new TransportBlock() )->parse( $text );

		$this->assertSame( 'Anleitung', $data['page_type'] );
		$this->assertSame( 'Handbuch-Redaktion', $data['role'] );
		$this->assertSame( 'Applikation', $data['topic'] );
		$this->assertSame( array( 'Alle Mitglieder', 'Technik' ), $data['audiences'] );
		$this->assertSame( 'Übersicht', $data['parent'] );
		$this->assertSame( 3, $data['order'] );
		$this->assertSame( 'Kurz erklärt.', $data['excerpt'] );
		$this->assertSame( '2026-07-08', $data['reviewed'] );
		$this->assertSame( 90, $data['interval'] );
	}

	/**
	 * Treats bare placeholders as empty and resolves an assumption to its value.
	 *
	 * @return void
	 */
	public function test_handles_placeholders_and_assumptions(): void {
		$text = "* Seitentyp: [ANNAHME: FAQ]\n"
			. "* Verantwortliche Rolle: [Rolle]\n"
			. "* Letzte Prüfung: [JJJJ-MM-TT]\n"
			. "* Prüfintervall: [wird ergänzt]\n";

		$data = ( new TransportBlock() )->parse( $text );

		$this->assertSame( 'FAQ', $data['page_type'] );
		$this->assertSame( '', $data['role'] );
		$this->assertSame( '', $data['reviewed'] );
		$this->assertSame( 0, $data['interval'] );
	}

	/**
	 * Reads the English labels, so a team that writes in English can head its
	 * data sheet in English.
	 *
	 * @return void
	 */
	public function test_parses_english_labels(): void {
		$text = "## Transport metadata\n"
			. "* Page type: Guide\n"
			. "* Responsible role: Handbook editors\n"
			. "* Topic: Content\n"
			. "* Audience: All members, Tech\n"
			. "* Handbook: Team manual\n"
			. "* Parent page: Overview\n"
			. "* Order: 3\n"
			. "* Excerpt: Explained briefly.\n"
			. "* Last reviewed: 2026-07-08\n"
			. "* Review interval: 90 days\n"
			. "* Slug: writing-content\n";

		$data = ( new TransportBlock() )->parse( $text );

		$this->assertSame( 'Guide', $data['page_type'] );
		$this->assertSame( 'Handbook editors', $data['role'] );
		$this->assertSame( 'Content', $data['topic'] );
		$this->assertSame( array( 'All members', 'Tech' ), $data['audiences'] );
		$this->assertSame( 'Team manual', $data['handbook'] );
		$this->assertSame( 'Overview', $data['parent'] );
		$this->assertSame( 3, $data['order'] );
		$this->assertSame( 'Explained briefly.', $data['excerpt'] );
		$this->assertSame( '2026-07-08', $data['reviewed'] );
		$this->assertSame( 90, $data['interval'] );
		$this->assertSame( 'writing-content', $data['slug'] );
	}

	/**
	 * Within one field the German label wins, so a block that carries both
	 * reads the way it did before the English labels existed.
	 *
	 * @return void
	 */
	public function test_german_label_wins_over_english(): void {
		$data = ( new TransportBlock() )->parse( "* Topic: English\n* Thema: Deutsch\n* [ASSUMPTION: x]: y\n* Page type: [ASSUMPTION: FAQ]\n" );

		$this->assertSame( 'Deutsch', $data['topic'] );
		$this->assertSame( 'FAQ', $data['page_type'] );
	}

	/**
	 * The top level has a name in both languages, whatever its case.
	 *
	 * @return void
	 */
	public function test_top_level_in_both_languages(): void {
		$this->assertTrue( TransportBlock::is_top_level( 'oberste Ebene' ) );
		$this->assertTrue( TransportBlock::is_top_level( ' Top level ' ) );
		$this->assertFalse( TransportBlock::is_top_level( 'Overview' ) );
		$this->assertFalse( TransportBlock::is_top_level( '' ) );
	}
}
