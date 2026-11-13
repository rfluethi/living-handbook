<?php
/**
 * Integration tests for the warning about a parent in a stricter handbook.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Admin\ParentNotice;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The parent's handbook is compared with the page's own.
 */
final class ParentNoticeTest extends WP_UnitTestCase {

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
	 * A page in a handbook.
	 *
	 * @param int $term   Handbook.
	 * @param int $parent Parent page.
	 * @return int
	 */
	private function page( int $term, int $parent = 0 ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_parent' => $parent,
				'post_title'  => 'Page ' . $term,
			)
		);
		wp_set_object_terms( $id, array( $term ), Handbooks::TAXONOMY );

		return $id;
	}

	/**
	 * Which combinations warn.
	 *
	 * @return void
	 */
	public function test_warns_only_below_a_stricter_handbook(): void {
		$public     = $this->handbook( Handbooks::VISIBILITY_PUBLIC );
		$members    = $this->handbook( Handbooks::VISIBILITY_MEMBERS );
		$restricted = $this->handbook( Handbooks::VISIBILITY_RESTRICTED );
		$other      = $this->handbook( Handbooks::VISIBILITY_RESTRICTED );

		$this->assertStringContainsString( 'HB restricted', ParentNotice::message( $this->page( $public, $this->page( $restricted ) ) ) );
		$this->assertNotSame( '', ParentNotice::message( $this->page( $public, $this->page( $members ) ) ) );
		$this->assertNotSame( '', ParentNotice::message( $this->page( $other, $this->page( $restricted ) ) ) );

		$this->assertSame( '', ParentNotice::message( $this->page( $restricted, $this->page( $public ) ) ) );
		$this->assertSame( '', ParentNotice::message( $this->page( $public, $this->page( $public ) ) ) );
		$this->assertSame( '', ParentNotice::message( $this->page( $members ) ) );
	}

	/**
	 * The editor gets the text through the REST field, in the edit context.
	 *
	 * @return void
	 */
	public function test_rest_field_in_edit_context(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page = $this->page( $this->handbook( Handbooks::VISIBILITY_PUBLIC ), $this->page( $this->handbook( Handbooks::VISIBILITY_RESTRICTED ) ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/' . Handbook::POST_TYPE . '/' . $page );
		$request->set_param( 'context', 'edit' );
		$data = rest_do_request( $request )->get_data();
		$this->assertNotSame( '', $data[ ParentNotice::FIELD ] ?? '' );

		$request->set_param( 'context', 'view' );
		$this->assertArrayNotHasKey( ParentNotice::FIELD, rest_do_request( $request )->get_data() );
	}
}
