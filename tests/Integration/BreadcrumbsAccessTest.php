<?php
/**
 * The core Breadcrumbs block stays inside what the reader may view.
 *
 * The block, new in WordPress 7.0, builds its trail from get_post_ancestors()
 * and get_ancestors() and prints the title and the address of every step. No
 * query runs that the access layer could filter. A public page below a page of
 * a restricted handbook showed a guest the title of that page, and a public
 * handbook below a restricted one showed its name (0.82.0 and earlier).
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use WP_UnitTestCase;

/**
 * Breadcrumb trail of a handbook page and of a handbook.
 */
final class BreadcrumbsAccessTest extends WP_UnitTestCase {

	/**
	 * A handbook with a visibility.
	 *
	 * @param string $visibility One of the VISIBILITY_* constants.
	 * @param string $name       Name.
	 * @param int    $parent     Parent handbook, 0 for none.
	 * @return int Term id.
	 */
	private function handbook( string $visibility, string $name, int $parent = 0 ): int {
		$term = (int) self::factory()->term->create(
			array(
				'taxonomy' => Handbooks::TAXONOMY,
				'name'     => $name,
				'parent'   => $parent,
			)
		);
		update_term_meta( $term, Handbooks::META_VISIBILITY, $visibility );

		return $term;
	}

	/**
	 * A published page in a handbook.
	 *
	 * @param int    $term_id Handbook.
	 * @param string $title   Title.
	 * @param int    $parent  Parent page, 0 for none.
	 * @return int Post id.
	 */
	private function page( int $term_id, string $title, int $parent = 0 ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_parent' => $parent,
			)
		);
		wp_set_object_terms( $id, array( $term_id ), Handbooks::TAXONOMY );

		return $id;
	}

	/**
	 * The items core would hand to the filter for a page with these ancestors.
	 *
	 * Built by hand, so the test also runs against a WordPress that does not
	 * have the block yet: what is under test is the filter.
	 *
	 * @param int[] $post_ids Pages, outermost first.
	 * @return array<int, array<string, mixed>>
	 */
	private function items_for_posts( array $post_ids ): array {
		$items = array(
			array(
				'label' => 'Home',
				'url'   => home_url( '/' ),
			),
		);
		foreach ( $post_ids as $post_id ) {
			$items[] = array(
				'label'      => get_the_title( $post_id ),
				'url'        => get_permalink( $post_id ),
				'allow_html' => true,
			);
		}

		return $items;
	}

	/**
	 * The labels of a trail.
	 *
	 * @param mixed $items Items.
	 * @return string[]
	 */
	private function labels( $items ): array {
		return array_values( array_map( 'strval', wp_list_pluck( (array) $items, 'label' ) ) );
	}

	/**
	 * A guest on a public page does not see the restricted page above it.
	 *
	 * @return void
	 */
	public function test_guest_does_not_see_restricted_ancestor(): void {
		$secret = $this->handbook( Handbooks::VISIBILITY_RESTRICTED, 'Board' );
		$public = $this->handbook( Handbooks::VISIBILITY_PUBLIC, 'Manual' );
		$parent = $this->page( $secret, 'Merger plan' );
		$child  = $this->page( $public, 'Opening hours', $parent );

		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $child ) );

		$filtered = apply_filters( 'block_core_breadcrumbs_items', $this->items_for_posts( array( $parent, $child ) ) );

		$this->assertSame( array( 'Home', 'Manual', 'Opening hours' ), $this->labels( $filtered ) );
	}

	/**
	 * An ancestor the reader may view stays in the trail.
	 *
	 * @return void
	 */
	public function test_viewable_ancestor_stays(): void {
		$public = $this->handbook( Handbooks::VISIBILITY_PUBLIC, 'Manual' );
		$parent = $this->page( $public, 'Office' );
		$child  = $this->page( $public, 'Opening hours', $parent );

		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $child ) );

		$filtered = apply_filters( 'block_core_breadcrumbs_items', $this->items_for_posts( array( $parent, $child ) ) );

		$this->assertSame( array( 'Home', 'Manual', 'Office', 'Opening hours' ), $this->labels( $filtered ) );
	}

	/**
	 * An administrator reads every handbook and sees the whole trail.
	 *
	 * @return void
	 */
	public function test_administrator_sees_everything(): void {
		$secret = $this->handbook( Handbooks::VISIBILITY_RESTRICTED, 'Board' );
		$public = $this->handbook( Handbooks::VISIBILITY_PUBLIC, 'Manual' );
		$parent = $this->page( $secret, 'Merger plan' );
		$child  = $this->page( $public, 'Opening hours', $parent );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->go_to( get_permalink( $child ) );

		$filtered = apply_filters( 'block_core_breadcrumbs_items', $this->items_for_posts( array( $parent, $child ) ) );

		$this->assertSame( array( 'Home', 'Manual', 'Merger plan', 'Opening hours' ), $this->labels( $filtered ) );
	}

	/**
	 * The handbook trail the plugin adds to a page goes through the same
	 * guard: a public handbook below a restricted one shows only itself.
	 *
	 * @return void
	 */
	public function test_added_handbook_trail_hides_restricted_parent_handbook(): void {
		$secret = $this->handbook( Handbooks::VISIBILITY_RESTRICTED, 'Board' );
		$public = $this->handbook( Handbooks::VISIBILITY_PUBLIC, 'Manual', $secret );
		$page   = $this->page( $public, 'Opening hours' );

		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $page ) );

		$filtered = apply_filters( 'block_core_breadcrumbs_items', $this->items_for_posts( array( $page ) ) );

		$this->assertSame( array( 'Home', 'Manual', 'Opening hours' ), $this->labels( $filtered ) );
	}

	/**
	 * A guest on the entry page of a public handbook does not see the name of
	 * the restricted handbook above it.
	 *
	 * @return void
	 */
	public function test_guest_does_not_see_restricted_parent_handbook(): void {
		$secret = $this->handbook( Handbooks::VISIBILITY_RESTRICTED, 'Board' );
		$public = $this->handbook( Handbooks::VISIBILITY_PUBLIC, 'Manual', $secret );
		$this->page( $public, 'Opening hours' );

		wp_set_current_user( 0 );
		$this->go_to( get_term_link( $public, Handbooks::TAXONOMY ) );

		$items = array(
			array(
				'label' => 'Home',
				'url'   => home_url( '/' ),
			),
			array(
				'label' => 'Board',
				'url'   => get_term_link( $secret, Handbooks::TAXONOMY ),
			),
			array( 'label' => 'Manual' ),
		);

		$filtered = apply_filters( 'block_core_breadcrumbs_items', $items );

		$this->assertSame( array( 'Home', 'Manual' ), $this->labels( $filtered ) );
	}

	/**
	 * The block itself, where WordPress has it: the title is not in its output.
	 *
	 * @return void
	 */
	public function test_rendered_block_hides_the_title(): void {
		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'core/breadcrumbs' ) ) {
			$this->markTestSkipped( 'The Breadcrumbs block needs WordPress 7.0.' );
		}

		$secret = $this->handbook( Handbooks::VISIBILITY_RESTRICTED, 'Board' );
		$public = $this->handbook( Handbooks::VISIBILITY_PUBLIC, 'Manual' );
		$parent = $this->page( $secret, 'Merger plan' );
		$child  = $this->page( $public, 'Opening hours', $parent );

		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $child ) );
		$this->assertTrue( have_posts() );
		the_post();

		$html = do_blocks( '<!-- wp:breadcrumbs /-->' );

		$this->assertStringContainsString( 'Opening hours', $html );
		$this->assertStringNotContainsString( 'Merger plan', $html );
	}
}
