<?php
/**
 * The import screen's two dangerous jobs: reading a ZIP, and writing a page.
 *
 * Reading a ZIP means reading a file a user uploaded, so the bounds around it
 * are the only thing between a prepared archive and the server's memory. Writing
 * a page means deciding whether to create one or overwrite an existing one, and
 * a wrong decision costs somebody their text. Both had no test.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Import\MarkdownConverter;
use LivingHandbook\Import\MarkdownImportPage;
use LivingHandbook\Import\Postprocessor;
use LivingHandbook\PostType\Handbook;
use WP_Error;
use WP_REST_Request;
use WP_UnitTestCase;
use ZipArchive;

/**
 * ZIP reading and page writing on the import screen.
 */
final class MarkdownImportTest extends WP_UnitTestCase {

	/**
	 * ZIP files built for a test.
	 *
	 * @var array<int, string>
	 */
	private array $archives = array();

	/**
	 * Remove the built archives.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->archives as $path ) {
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}
		$this->archives = array();
		parent::tear_down();
	}

	/**
	 * Build a ZIP from a path to contents map.
	 *
	 * @param array<string, string> $entries Entry path to contents.
	 * @return string Path of the archive.
	 */
	private function make_zip( array $entries ): string {
		$path = (string) tempnam( sys_get_temp_dir(), 'lh-import-zip' );
		$zip  = new ZipArchive();
		$this->assertTrue( true === $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) );
		foreach ( $entries as $name => $contents ) {
			$zip->addFromString( $name, $contents );
		}
		$zip->close();

		$this->archives[] = $path;
		return $path;
	}

	/**
	 * A ZIP with Markdown, an image and a mkdocs.yml is sorted into three piles.
	 *
	 * @return void
	 */
	public function test_a_zip_is_sorted_into_markdown_images_and_config(): void {
		$png  = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A one pixel PNG for the test archive.
		$path = $this->make_zip(
			array(
				'docs/index.md'       => "# Start\n",
				'docs/second.md'      => "# Second\n",
				'docs/img/plan.png'   => (string) $png,
				'mkdocs.yml'          => "nav:\n  - Home: index.md\n",
				'docs/notes.txt'      => 'ignored',
			)
		);

		$read = MarkdownImportPage::read_zip( $path );

		$this->assertIsArray( $read );
		$this->assertSame( array( 'docs/index.md', 'docs/second.md' ), array_keys( $read['markdown'] ) );
		$this->assertSame( array( 'plan.png' ), array_keys( $read['images'] ), 'Images are keyed by file name, not by path.' );
		$this->assertStringContainsString( 'nav:', $read['mkdocs'] );
	}

	/**
	 * Hidden files and the folder macOS packs into every ZIP are skipped, so a
	 * "._page.md" does not become a page.
	 *
	 * @return void
	 */
	public function test_hidden_and_macos_entries_are_skipped(): void {
		$path = $this->make_zip(
			array(
				'docs/real.md'            => "# Real\n",
				'docs/.hidden.md'         => "# Hidden\n",
				'__MACOSX/docs/._real.md' => 'resource fork',
				'.DS_Store'               => 'junk',
			)
		);

		$read = MarkdownImportPage::read_zip( $path );

		$this->assertSame( array( 'docs/real.md' ), array_keys( $read['markdown'] ) );
	}

	/**
	 * Past the entry limit the archive is refused, and the message names the
	 * limit the code applies, not a number written into the sentence.
	 *
	 * @return void
	 */
	public function test_too_many_entries_names_the_limit(): void {
		$entries = array();
		for ( $i = 0; $i <= MarkdownImportPage::ZIP_MAX_ENTRIES; $i++ ) {
			$entries[ 'docs/p' . $i . '.md' ] = '';
		}
		$read = MarkdownImportPage::read_zip( $this->make_zip( $entries ) );

		$this->assertInstanceOf( WP_Error::class, $read );
		$this->assertSame( 'The ZIP has too many entries (maximum is ' . MarkdownImportPage::ZIP_MAX_ENTRIES . ').', $read->get_error_message() );
	}

	/**
	 * A single oversized file is skipped, the rest of the archive is still
	 * imported: one huge file is not a reason to lose the other pages.
	 *
	 * @return void
	 */
	public function test_an_oversized_file_is_skipped_and_the_rest_survives(): void {
		$path = $this->make_zip(
			array(
				'docs/small.md' => "# Small\n",
				'docs/huge.md'  => str_repeat( 'x', 5242880 + 1024 ),
			)
		);

		$read = MarkdownImportPage::read_zip( $path );

		$this->assertSame( array( 'docs/small.md' ), array_keys( $read['markdown'] ), 'The 5 MB per-file limit holds.' );
	}

	/**
	 * The oversized file the import would have used is named, so the screen
	 * can say what is missing; a file the import never reads is not.
	 *
	 * @return void
	 */
	public function test_an_oversized_file_is_named(): void {
		$path = $this->make_zip(
			array(
				'docs/small.md'    => "# Small\n",
				'docs/huge.md'     => str_repeat( 'x', 5242880 + 1024 ),
				'docs/archive.bin' => str_repeat( 'y', 5242880 + 1024 ),
			)
		);

		$read = MarkdownImportPage::read_zip( $path );

		$this->assertIsArray( $read );
		$this->assertSame( array( 'docs/huge.md' ), $read['skipped'] ?? null );
	}

	/**
	 * Past the total size the reading stops with an error rather than filling
	 * memory. The limit is lowered through its filter, so the test does not have
	 * to build a hundred megabytes to prove it.
	 *
	 * @return void
	 */
	public function test_the_total_size_limit_stops_the_import(): void {
		add_filter(
			'living_handbook_zip_max_bytes',
			static function (): int {
				return 4096;
			}
		);

		$path = $this->make_zip(
			array(
				'docs/a.md' => str_repeat( 'a', 3000 ),
				'docs/b.md' => str_repeat( 'b', 3000 ),
			)
		);

		$read = MarkdownImportPage::read_zip( $path );

		$this->assertInstanceOf( WP_Error::class, $read );
		$this->assertSame( 400, $read->get_error_data()['status'] ?? 0 );
	}

	/**
	 * A file that is not a ZIP is refused, not half read.
	 *
	 * @return void
	 */
	public function test_something_that_is_not_a_zip_is_refused(): void {
		$path = (string) tempnam( sys_get_temp_dir(), 'lh-not-a-zip' );
		file_put_contents( $path, 'this is not an archive' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test fixture on the local disk.
		$this->archives[] = $path;

		$read = MarkdownImportPage::read_zip( $path );

		$this->assertInstanceOf( WP_Error::class, $read );
	}

	/**
	 * Build a REST request for the page-creating endpoint.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 * @return WP_REST_Request
	 */
	private function create_request( array $params ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/create' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $request;
	}

	/**
	 * A second import of the same source path refreshes the page instead of
	 * creating a second one. This is what keeps a repeated folder or MkDocs
	 * import from doubling a handbook.
	 *
	 * @return void
	 */
	public function test_a_re_import_by_source_path_updates_instead_of_duplicating(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$first = $page->create_callback(
			$this->create_request(
				array(
					'title'      => 'First',
					'content'    => '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->',
					'sourcePath' => 'docs/guide.md',
				)
			)
		);
		$this->assertArrayHasKey( 'id', $first );

		$second = $page->create_callback(
			$this->create_request(
				array(
					'title'      => 'Second',
					'content'    => '<!-- wp:paragraph --><p>Two</p><!-- /wp:paragraph -->',
					'sourcePath' => 'docs/guide.md',
				)
			)
		);

		$this->assertSame( $first['id'], $second['id'], 'The same source path is the same page.' );
		$this->assertStringContainsString( 'Two', (string) get_post_field( 'post_content', (int) $second['id'] ) );
		$this->assertSame( 'docs/guide.md', get_post_meta( (int) $second['id'], Postprocessor::META_SOURCE_PATH, true ) );

		$all = get_posts(
			array(
				'post_type'      => Handbook::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$this->assertCount( 1, $all, 'A re-import must not leave two pages behind.' );
	}

	/**
	 * A different source path is a different page, even with the same title.
	 *
	 * @return void
	 */
	public function test_a_different_source_path_creates_its_own_page(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$first  = $page->create_callback( $this->create_request( array( 'title' => 'Guide', 'sourcePath' => 'docs/a.md' ) ) );
		$second = $page->create_callback( $this->create_request( array( 'title' => 'Guide', 'sourcePath' => 'docs/b.md' ) ) );

		$this->assertNotSame( $first['id'], $second['id'] );
	}

	/**
	 * A pasted draft carries neither a source path nor an explicit slug, so it
	 * always becomes a new page: two pastes of the same text are two drafts, not
	 * one silently overwritten.
	 *
	 * @return void
	 */
	public function test_a_pasted_draft_never_overwrites_anything(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$first  = $page->create_callback( $this->create_request( array( 'title' => 'Pasted' ) ) );
		$second = $page->create_callback( $this->create_request( array( 'title' => 'Pasted' ) ) );

		$this->assertNotSame( $first['id'], $second['id'] );
	}

	/**
	 * A re-import may not overwrite a page the current user cannot edit. The
	 * endpoint only requires edit_posts, which a contributor has, and a match on
	 * somebody else's published page must become a new page instead.
	 *
	 * @return void
	 */
	public function test_a_contributor_cannot_overwrite_another_authors_page(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$page = new MarkdownImportPage();

		$owned = $page->create_callback(
			$this->create_request(
				array(
					'title'      => 'Owned',
					'content'    => '<!-- wp:paragraph --><p>Mine</p><!-- /wp:paragraph -->',
					'sourcePath' => 'docs/owned.md',
				)
			)
		);
		wp_update_post(
			array(
				'ID'          => (int) $owned['id'],
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$attempt = $page->create_callback(
			$this->create_request(
				array(
					'title'      => 'Taken over',
					'content'    => '<!-- wp:paragraph --><p>Theirs</p><!-- /wp:paragraph -->',
					'sourcePath' => 'docs/owned.md',
				)
			)
		);

		$this->assertNotSame( $owned['id'], $attempt['id'], 'A page somebody else published must not be overwritten.' );
		$this->assertStringContainsString( 'Mine', (string) get_post_field( 'post_content', (int) $owned['id'] ) );
	}

	/**
	 * The written content is sanitized here, not only on the way in through the
	 * conversion endpoint: this endpoint can be called directly.
	 *
	 * @return void
	 */
	public function test_the_written_content_is_sanitized(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$result = $page->create_callback(
			$this->create_request(
				array(
					'title'   => 'Hostile',
					'content' => '<!-- wp:paragraph --><p>Text<script>alert(1)</script><a href="javascript:alert(2)">link</a></p><!-- /wp:paragraph -->',
				)
			)
		);

		$content = (string) get_post_field( 'post_content', (int) $result['id'] );
		$this->assertStringNotContainsString( '<script', $content );
		$this->assertStringNotContainsString( 'javascript:', $content );
		$this->assertStringContainsString( 'Text', $content );
	}

	/**
	 * A page is created as a draft and a re-import keeps the status it has, so a
	 * published page does not silently return to draft.
	 *
	 * @return void
	 */
	public function test_a_re_import_keeps_the_publication_status(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$first = $page->create_callback( $this->create_request( array( 'title' => 'Draft first', 'sourcePath' => 'docs/status.md' ) ) );
		$this->assertSame( 'draft', get_post_status( (int) $first['id'] ), 'An import lands as a draft for review.' );

		wp_update_post(
			array(
				'ID'          => (int) $first['id'],
				'post_status' => 'publish',
			)
		);

		$page->create_callback( $this->create_request( array( 'title' => 'Draft first', 'sourcePath' => 'docs/status.md' ) ) );

		$this->assertSame( 'publish', get_post_status( (int) $first['id'] ), 'A re-import must not unpublish a page.' );
	}

	/**
	 * A slug match only applies within the chosen handbook, so the same file
	 * name in two handbooks stays two pages.
	 *
	 * @return void
	 */
	public function test_a_slug_match_stays_inside_its_handbook(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$one = wp_insert_term( 'Handbook one', Handbooks::TAXONOMY );
		$two = wp_insert_term( 'Handbook two', Handbooks::TAXONOMY );

		$first = $page->create_callback(
			$this->create_request(
				array(
					'title'    => 'Onboarding',
					'slug'     => 'onboarding',
					'handbook' => (int) $one['term_id'],
				)
			)
		);
		$second = $page->create_callback(
			$this->create_request(
				array(
					'title'    => 'Onboarding',
					'slug'     => 'onboarding',
					'handbook' => (int) $two['term_id'],
				)
			)
		);

		$this->assertNotSame( $first['id'], $second['id'], 'The same slug in another handbook is another page.' );

		$again = $page->create_callback(
			$this->create_request(
				array(
					'title'    => 'Onboarding',
					'slug'     => 'onboarding',
					'handbook' => (int) $one['term_id'],
				)
			)
		);
		$this->assertSame( $first['id'], $again['id'], 'Inside the same handbook the slug matches.' );
	}

	/**
	 * A "# comment" in the first code block is code, not the page title. Up to
	 * 0.75.0 the title was the first line anywhere starting with "# ", so a page
	 * opening with a shell example lost that line from its code and got it as
	 * its title.
	 *
	 * @return void
	 */
	public function test_a_comment_in_a_code_block_is_not_the_title(): void {
		$result = ( new MarkdownConverter() )->convert( "```bash\n# install deps\nnpm ci\n```\n\n# Setup\n\nText.\n" );

		$this->assertSame( 'Setup', $result['title'] );
		$this->assertStringContainsString( '# install deps', $result['html'], 'The comment stays in the code.' );
		$this->assertStringNotContainsString( '<h1', $result['html'], 'The real heading became the title.' );
	}

	/**
	 * A file without a heading outside code has no title, and keeps its code.
	 *
	 * @return void
	 */
	public function test_only_a_code_comment_gives_no_title(): void {
		$result = ( new MarkdownConverter() )->convert( "```\n# just a comment\n```\n" );

		$this->assertSame( '', $result['title'] );
		$this->assertStringContainsString( '# just a comment', $result['html'] );
	}

	/**
	 * An image whose name has a space or an umlaut is linked to its upload.
	 * CommonMark writes the src percent-encoded, the map is keyed by the plain
	 * name, and the two never met: the image was uploaded and not shown.
	 *
	 * @return void
	 */
	public function test_an_image_with_a_space_and_an_umlaut_is_linked(): void {
		$map    = array( 'Bild ä.png' => 'https://example.org/wp-content/uploads/bild-a.png' );
		$result = ( new MarkdownConverter() )->convert( "# T\n\n![Plan](<assets/Bild ä.png>)\n", $map );

		$this->assertStringContainsString( 'src="https://example.org/wp-content/uploads/bild-a.png"', $result['html'] );
	}

	/**
	 * Front matter after a byte order mark is still front matter.
	 *
	 * @return void
	 */
	public function test_front_matter_after_a_byte_order_mark_is_removed(): void {
		$result = ( new MarkdownConverter() )->convert( "\xEF\xBB\xBF---\ntitle: Hidden\n---\n# Visible\n\nText.\n" );

		$this->assertSame( 'Visible', $result['title'] );
		$this->assertStringNotContainsString( 'Hidden', $result['html'] );
		$this->assertStringNotContainsString( '<hr', $result['html'] );
	}

	/**
	 * The import routes describe their arguments, and a value of the wrong
	 * type is refused before the callback runs.
	 *
	 * @return void
	 */
	public function test_import_routes_describe_their_arguments(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$routes = rest_get_server()->get_routes();
		foreach ( array( '/convert', '/create', '/finalize', '/import-github' ) as $route ) {
			$this->assertNotEmpty( $routes[ '/living-handbook/v1' . $route ][0]['args'], $route );
		}

		$request = new \WP_REST_Request( 'POST', '/living-handbook/v1/finalize' );
		$request->set_param( 'ids', 'abc' );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );

		$request = new \WP_REST_Request( 'POST', '/living-handbook/v1/create' );
		$request->set_param( 'handbook', 'not a number' );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	/**
	 * Front matter fills the fields the transport block leaves open, and its
	 * title stands in when the text has no heading.
	 *
	 * @return void
	 */
	public function test_front_matter_fills_what_the_transport_block_leaves_open(): void {
		$result = ( new MarkdownConverter() )->convert(
			"---\ntitle: Aus dem Kopf\ndescription: Kurz.\nsidebar_position: 2\ntype: Anleitung\n---\nText.\n\n## Transport-Metadaten\n* Seitentyp: Referenz\n"
		);

		$this->assertSame( 'Aus dem Kopf', $result['title'] );
		$this->assertSame( 'Referenz', $result['transport']['page_type'] );
		$this->assertSame( 'Kurz.', $result['transport']['excerpt'] );
		$this->assertSame( 2, $result['transport']['order'] );
		$this->assertStringNotContainsString( 'sidebar', $result['html'] );
	}

	/**
	 * Two sources that share a path ("index.md" in two MkDocs projects) stay two
	 * pages when they go into two handbooks, also when one handbook sits below
	 * the other. The lookup used to include the child handbooks, so an import
	 * into the parent overwrote the child's page of the same path.
	 *
	 * @return void
	 */
	public function test_a_source_path_match_does_not_reach_into_a_child_handbook(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$parent = wp_insert_term( 'Parent handbook', Handbooks::TAXONOMY );
		$child  = wp_insert_term( 'Child handbook', Handbooks::TAXONOMY, array( 'parent' => (int) $parent['term_id'] ) );

		$in_child = $page->create_callback(
			$this->create_request(
				array(
					'title'      => 'Child start',
					'sourcePath' => 'index.md',
					'handbook'   => (int) $child['term_id'],
				)
			)
		);
		$in_parent = $page->create_callback(
			$this->create_request(
				array(
					'title'      => 'Parent start',
					'sourcePath' => 'index.md',
					'handbook'   => (int) $parent['term_id'],
				)
			)
		);

		$this->assertNotSame( $in_child['id'], $in_parent['id'], 'The parent import must not take over the child handbook\'s page.' );
		$this->assertSame( 'Child start', get_the_title( (int) $in_child['id'] ) );
	}

	/**
	 * A file that names its handbook in the transport block is matched in that
	 * handbook, where apply_transport() puts it, not in the one chosen on screen.
	 *
	 * @return void
	 */
	public function test_a_re_import_is_matched_in_the_handbook_the_file_names(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = new MarkdownImportPage();

		$chosen = wp_insert_term( 'Chosen handbook', Handbooks::TAXONOMY );
		wp_insert_term( 'Named handbook', Handbooks::TAXONOMY );
		$params = array(
			'title'      => 'Moves itself',
			'sourcePath' => 'docs/moves.md',
			'handbook'   => (int) $chosen['term_id'],
			'transport'  => array( 'handbook' => 'Named handbook' ),
		);

		$first  = $page->create_callback( $this->create_request( $params ) );
		$second = $page->create_callback( $this->create_request( $params ) );

		$this->assertSame( $first['id'], $second['id'], 'The second import refreshes the page instead of doubling it.' );
	}
}
