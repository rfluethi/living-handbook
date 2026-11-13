<?php
/**
 * Integration tests for the handbook in the breadcrumb trail.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Frontend\Breadcrumbs;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\Onboarding;
use WP_UnitTestCase;

/**
 * The trail of a handbook page names its handbook.
 */
final class BreadcrumbsTest extends WP_UnitTestCase {

	/**
	 * Overview, parent handbook and handbook come between home and the parent
	 * pages; items the block already has are not repeated.
	 *
	 * @return void
	 */
	public function test_handbook_trail_is_inserted_after_home(): void {
		$parent   = wp_insert_term( 'Betrieb', Handbooks::TAXONOMY );
		$child    = wp_insert_term( 'Server', Handbooks::TAXONOMY, array( 'parent' => (int) $parent['term_id'] ) );
		$overview = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Handbücher',
			)
		);
		update_option( Onboarding::OPTION_OVERVIEW_PAGE, $overview );

		$page = self::factory()->post->create(
			array(
				'post_type'  => Handbook::POST_TYPE,
				'post_title' => 'Installation',
			)
		);
		wp_set_object_terms( $page, array( (int) $child['term_id'] ), Handbooks::TAXONOMY );
		$this->go_to( get_permalink( $page ) );

		$items = ( new Breadcrumbs() )->add_handbook(
			array(
				array(
					'label' => 'Home',
					'url'   => home_url( '/' ),
				),
				array(
					'label' => 'Installation',
				),
			)
		);

		$this->assertSame( array( 'Home', 'Handbücher', 'Betrieb', 'Server', 'Installation' ), array_column( $items, 'label' ) );
		$this->assertSame( get_term_link( (int) $child['term_id'], Handbooks::TAXONOMY ), $items[3]['url'] );

		// With "prefers taxonomy" the block lists the handbooks itself.
		$again = ( new Breadcrumbs() )->add_handbook( $items );
		$this->assertCount( 5, $again );
	}

	/**
	 * Other pages keep the trail the block built.
	 *
	 * @return void
	 */
	public function test_other_pages_are_left_alone(): void {
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );

		$items = array( array( 'label' => 'Home' ) );
		$this->assertSame( $items, ( new Breadcrumbs() )->add_handbook( $items ) );
	}

	/**
	 * The template carries the block where WordPress has it.
	 *
	 * @return void
	 */
	public function test_template_has_breadcrumbs_when_available(): void {
		$template = get_block_template( 'living-handbook//single-' . Handbook::POST_TYPE );
		$this->assertNotNull( $template );
		if ( Breadcrumbs::available() ) {
			$this->assertStringContainsString( 'wp:breadcrumbs', $template->content );
		} else {
			$this->assertStringNotContainsString( 'wp:breadcrumbs', $template->content );
		}
	}
}
