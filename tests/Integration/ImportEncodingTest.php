<?php
/**
 * A Markdown file that is not UTF-8 is imported, not a fatal error.
 *
 * The Markdown library accepts UTF-8 only and throws on anything else. A file
 * saved as Windows-1252, which in German is every older file with an umlaut,
 * ended a ZIP import with an error page and stopped the scheduled GitHub sync
 * at that page on every run, so the pages after it were never refreshed
 * (0.82.0 and earlier).
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Git\GitSync;
use LivingHandbook\Import\MarkdownConverter;
use LivingHandbook\PostType\Handbook;
use WP_UnitTestCase;

/**
 * Markdown in Windows-1252 through the converter and through the sync.
 */
final class ImportEncodingTest extends WP_UnitTestCase {

	/**
	 * What the fake repository answers with, per requested address.
	 *
	 * @var array<string, string>
	 */
	private array $bodies = array();

	/**
	 * Answer every request with the Markdown stored for its address.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $pre, $args );
				return array(
					'headers'  => array(),
					'body'     => $this->bodies[ (string) $url ] ?? '',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	/**
	 * A published page with GitHub as its source.
	 *
	 * @param string $file File name in the fake repository.
	 * @return int Post ID.
	 */
	private function github_page( string $file ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'    => Handbook::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Before',
				'post_content' => 'Before.',
			)
		);
		update_post_meta( $id, GitSync::META_SOURCE, GitSync::SOURCE_GITHUB );
		update_post_meta( $id, GitSync::META_URL, 'https://raw.githubusercontent.com/example/repo/main/' . $file );

		return $id;
	}

	/**
	 * The converter reads Windows-1252 and returns the umlauts.
	 *
	 * @return void
	 */
	public function test_converter_reads_windows_1252(): void {
		if ( ! MarkdownConverter::available() ) {
			$this->markTestSkipped( 'The Markdown library is not installed.' );
		}

		$result = ( new MarkdownConverter() )->convert( "# Pr\xFCfung\n\nGr\xF6sse und \x84Zitat\x93.\n" );

		$this->assertSame( 'Prüfung', $result['title'] );
		$this->assertStringContainsString( 'Grösse', $result['html'] );
		$this->assertStringContainsString( '„Zitat“', $result['html'] );
	}

	/**
	 * Valid UTF-8 passes through byte for byte.
	 *
	 * @return void
	 */
	public function test_utf8_is_left_alone(): void {
		$text = "Prüfung, 日本語, emoji 🙂\n";

		$this->assertSame( $text, MarkdownConverter::to_utf8( $text ) );
		$this->assertSame( '', MarkdownConverter::to_utf8( '' ) );
	}

	/**
	 * A scheduled sync gets past a file in Windows-1252 and reaches the next page.
	 *
	 * @return void
	 */
	public function test_sync_reaches_the_page_after_a_latin1_file(): void {
		if ( ! MarkdownConverter::available() ) {
			$this->markTestSkipped( 'The Markdown library is not installed.' );
		}

		$first  = $this->github_page( 'first.md' );
		$second = $this->github_page( 'second.md' );

		$this->bodies['https://raw.githubusercontent.com/example/repo/main/first.md']  = "# \xDCbersicht\n\nMit Umlaut \xE4.\n";
		$this->bodies['https://raw.githubusercontent.com/example/repo/main/second.md'] = "# Second\n\nReached.\n";

		wp_set_current_user( 0 );
		( new GitSync() )->run_sync();

		$this->assertSame( 'Übersicht', get_post( $first )->post_title );
		$this->assertStringContainsString( 'Mit Umlaut ä.', get_post( $first )->post_content );
		$this->assertSame( 'Second', get_post( $second )->post_title, 'The page after the Windows-1252 file is synced too.' );
		$this->assertSame( '', (string) get_post_meta( $first, '_living_handbook_sync_error', true ) );
	}
}
