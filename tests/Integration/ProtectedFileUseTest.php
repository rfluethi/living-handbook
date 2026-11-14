<?php
/**
 * Integration tests for protected files on pages more people may read.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Admin\EditorNotices;
use LivingHandbook\Files\ProtectedFiles;
use LivingHandbook\Files\ProtectedFileUse;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The readership of a file's handbook is compared with the page's.
 */
final class ProtectedFileUseTest extends WP_UnitTestCase {

	/**
	 * A handbook with a visibility.
	 *
	 * @param string $visibility Visibility.
	 * @return int
	 */
	private function handbook( string $visibility ): int {
		$term = (int) self::factory()->term->create(
			array(
				'taxonomy' => Handbooks::TAXONOMY,
				'name'     => 'HB ' . $visibility . ' ' . wp_generate_password( 4, false ),
			)
		);
		update_term_meta( $term, Handbooks::META_VISIBILITY, $visibility );

		return $term;
	}

	/**
	 * A handbook page.
	 *
	 * @param int    $term    Handbook.
	 * @param string $content Content.
	 * @return int
	 */
	private function page( int $term, string $content = '' ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'    => Handbook::POST_TYPE,
				'post_content' => $content,
			)
		);
		wp_set_object_terms( $id, array( $term ), Handbooks::TAXONOMY );

		return $id;
	}

	/**
	 * A file of a page, recorded in the protected folder.
	 *
	 * @param int    $parent Page.
	 * @param string $name   File name.
	 * @return int
	 */
	private function file( int $parent, string $name ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_parent'    => $parent,
				'post_title'     => $name,
				'post_mime_type' => 'image/png',
			)
		);
		update_post_meta( $id, '_wp_attached_file', ProtectedFiles::DIR . '/2026/11/' . $name . '.png' );
		wp_update_attachment_metadata(
			$id,
			array(
				'file'  => ProtectedFiles::DIR . '/2026/11/' . $name . '.png',
				'sizes' => array(
					'medium' => array( 'file' => $name . '-300x200.png' ),
				),
			)
		);

		return $id;
	}

	/**
	 * The address of a protected file.
	 *
	 * @param string $file Name below the protected folder.
	 * @return string
	 */
	private function url( string $file ): string {
		return ProtectedFiles::folder()['url'] . '/2026/11/' . $file;
	}

	/**
	 * Address, size address, image class and block id all count as use.
	 *
	 * @return void
	 */
	public function test_finds_files_by_address_class_and_block_id(): void {
		$owner = $this->page( $this->handbook( Handbooks::VISIBILITY_RESTRICTED ) );
		$a     = $this->file( $owner, 'plan-a' );
		$b     = $this->file( $owner, 'plan-b' );
		$c     = $this->file( $owner, 'plan-c' );
		$d     = $this->file( $owner, 'plan-d' );
		$open  = (int) self::factory()->attachment->create_object( 'open.png', 0, array( 'post_mime_type' => 'image/png' ) );

		$content = '<img src="' . $this->url( 'plan-a.png' ) . '">'
			. '<img src="' . $this->url( 'plan-b-300x200.png' ) . '">'
			. '<img class="wp-image-' . $c . '" src="/x.png">'
			. '<!-- wp:file {"id":' . $d . ',"href":"/y.pdf"} --><!-- /wp:file -->'
			. '<img class="wp-image-' . $open . '" src="/open.png">';

		$found = ProtectedFileUse::attachments_in( $content );
		sort( $found );
		$this->assertSame( array( $a, $b, $c, $d ), $found );
	}

	/**
	 * Which combinations warn.
	 *
	 * @return void
	 */
	public function test_warns_only_where_fewer_may_read_the_file(): void {
		$restricted = $this->handbook( Handbooks::VISIBILITY_RESTRICTED );
		$members    = $this->handbook( Handbooks::VISIBILITY_MEMBERS );
		$public     = $this->handbook( Handbooks::VISIBILITY_PUBLIC );
		$secret     = $this->file( $this->page( $restricted ), 'secret' );
		$internal   = $this->file( $this->page( $members ), 'internal' );
		$use_secret = '<img class="wp-image-' . $secret . '">';
		$use_intern = '<img class="wp-image-' . $internal . '">';

		$post = static fn( string $content, string $status = 'publish' ): int => (int) self::factory()->post->create(
			array(
				'post_content' => $content,
				'post_status'  => $status,
			)
		);

		// Pages more people may read.
		$this->assertSame( array( $secret ), ProtectedFileUse::conflicts( $this->page( $public, $use_secret ) ) );
		$this->assertSame( array( $internal ), ProtectedFileUse::conflicts( $this->page( $public, $use_intern ) ) );
		$this->assertSame( array( $secret ), ProtectedFileUse::conflicts( $this->page( $members, $use_secret ) ) );
		$this->assertSame( array( $secret ), ProtectedFileUse::conflicts( $post( $use_secret ) ) );
		$this->assertSame( array( $secret ), ProtectedFileUse::conflicts( $post( $use_secret, 'draft' ) ) );
		// Another restricted handbook: its list need not cover the file's.
		$this->assertSame( array( $secret ), ProtectedFileUse::conflicts( $this->page( $this->handbook( Handbooks::VISIBILITY_RESTRICTED ), $use_secret ) ) );

		// Same handbook, a stricter page, a private post.
		$this->assertSame( array(), ProtectedFileUse::conflicts( $this->page( $restricted, $use_secret ) ) );
		$this->assertSame( array(), ProtectedFileUse::conflicts( $this->page( $restricted, $use_intern ) ) );
		$this->assertSame( array(), ProtectedFileUse::conflicts( $post( $use_secret, 'private' ) ) );

		$message = ProtectedFileUse::message( $post( $use_secret . $use_intern ) );
		$this->assertStringContainsString( '"secret"', $message );
		$this->assertStringContainsString( '"internal"', $message );
	}

	/**
	 * An address from before the move counts too, through the map of moved files.
	 *
	 * @return void
	 */
	public function test_old_address_counts_through_the_map(): void {
		$file = $this->file( $this->page( $this->handbook( Handbooks::VISIBILITY_RESTRICTED ) ), 'moved' );
		$old  = wp_get_upload_dir()['baseurl'] . '/2026/11/moved.png';
		update_option( ProtectedFiles::OPTION_MOVED, array( $old => $this->url( 'moved.png' ) ), false );

		$this->assertSame( array( $file ), ProtectedFileUse::attachments_in( '<img src="' . $old . '">' ) );
	}

	/**
	 * The check lists the pages; the editor gets the warning on any public type.
	 *
	 * @return void
	 */
	public function test_scan_and_rest_field(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$file  = $this->file( $this->page( $this->handbook( Handbooks::VISIBILITY_RESTRICTED ) ), 'scan' );
		$bad   = (int) self::factory()->post->create( array( 'post_content' => '<img class="wp-image-' . $file . '" src="/a.png">' ) );
		$good  = (int) self::factory()->post->create( array( 'post_content' => '<img class="wp-image-999999" src="/b.png">' ) );
		$draft = (int) self::factory()->post->create(
			array(
				'post_content' => '<img class="wp-image-' . $file . '">',
				'post_status'  => 'draft',
			)
		);

		$report = ProtectedFileUse::scan();
		$this->assertArrayHasKey( $bad, $report['pages'] );
		$this->assertArrayNotHasKey( $good, $report['pages'] );
		$this->assertArrayNotHasKey( $draft, $report['pages'] );

		$this->assertContains( ProtectedFileUse::FIELD, EditorNotices::fields_for( 'post' ) );
		$this->assertContains( ProtectedFileUse::FIELD, EditorNotices::fields_for( 'page' ) );
		$this->assertContains( ProtectedFileUse::FIELD, EditorNotices::fields_for( Handbook::POST_TYPE ) );
		$this->assertNotContains( ProtectedFileUse::FIELD, EditorNotices::fields_for( 'attachment' ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $bad );
		$request->set_param( 'context', 'edit' );
		$this->assertStringContainsString( '"scan"', (string) ( rest_do_request( $request )->get_data()[ ProtectedFileUse::FIELD ] ?? '' ) );

		$request->set_param( 'context', 'view' );
		$this->assertArrayNotHasKey( ProtectedFileUse::FIELD, rest_do_request( $request )->get_data() );
	}
}
