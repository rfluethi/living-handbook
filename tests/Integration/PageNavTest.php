<?php
/**
 * The page before and the page after, in the order of the navigation.
 *
 * A handbook page ended with feedback and dates, and the reader who wanted to
 * go on had to find their place in the navigation again. The block links the
 * two neighbours in reading order: every branch open, read from top to bottom.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Frontend\PageNav;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Training\Lessons;
use LivingHandbook\Training\PathView;
use LivingHandbook\Training\Training;
use WP_UnitTestCase;

/**
 * PageNav on a small tree.
 */
final class PageNavTest extends WP_UnitTestCase {

	/**
	 * The handbook of the test.
	 *
	 * @var int
	 */
	private int $handbook = 0;

	/**
	 * A public handbook, so a guest reads it.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->handbook = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		update_term_meta( $this->handbook, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_PUBLIC );
		wp_set_current_user( 0 );
	}

	/**
	 * A published page of the handbook.
	 *
	 * @param string $title    Title.
	 * @param int    $parent   Parent page, 0 for none.
	 * @param int    $order    Menu order.
	 * @param int    $handbook Handbook, 0 for the one of the test.
	 * @return int Post id.
	 */
	private function page( string $title, int $parent = 0, int $order = 0, int $handbook = 0 ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_parent' => $parent,
				'menu_order'  => $order,
			)
		);
		wp_set_object_terms( $id, array( $handbook > 0 ? $handbook : $this->handbook ), Handbooks::TAXONOMY );

		return $id;
	}

	/**
	 * The neighbours of a page.
	 *
	 * @param int $id Page.
	 * @return array{prev:int, next:int}
	 */
	private function around( int $id ): array {
		return PageNav::neighbours( get_post( $id ), $this->handbook );
	}

	/**
	 * Walking "next" from the first page visits every page once, in the order
	 * of the navigation, and "previous" walks the same way back.
	 *
	 * @return void
	 */
	public function test_the_order_is_the_open_navigation_from_top_to_bottom(): void {
		// Start
		// Area A (1)
		//   A one (1)
		//   A two (2)
		//     A two deep
		// Area B (2)
		//   B one
		// Zebra, Alpha: no order, so by title.
		$area_a = $this->page( 'Area A', 0, 1 );
		$area_b = $this->page( 'Area B', 0, 2 );
		$start  = $this->page( 'Start', 0, 0 );
		$alpha  = $this->page( 'Alpha', 0, 5 );
		$zebra  = $this->page( 'Zebra', 0, 5 );
		$a_two  = $this->page( 'A two', $area_a, 2 );
		$a_one  = $this->page( 'A one', $area_a, 1 );
		$a_deep = $this->page( 'A two deep', $a_two );
		$b_one  = $this->page( 'B one', $area_b );

		$expected = array( $start, $area_a, $a_one, $a_two, $a_deep, $area_b, $b_one, $alpha, $zebra );

		$walk = array( $start );
		$id   = $start;
		for ( $i = 0; $i < 20; $i++ ) {
			$id = $this->around( $id )['next'];
			if ( 0 === $id ) {
				break;
			}
			$walk[] = $id;
		}
		$this->assertSame( $expected, $walk );

		$back = array( $zebra );
		$id   = $zebra;
		for ( $i = 0; $i < 20; $i++ ) {
			$id = $this->around( $id )['prev'];
			if ( 0 === $id ) {
				break;
			}
			$back[] = $id;
		}
		$this->assertSame( array_reverse( $expected ), $back );
	}

	/**
	 * A page of another handbook is not a neighbour, also not as a child.
	 *
	 * @return void
	 */
	public function test_the_order_stays_inside_the_handbook(): void {
		$other = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		update_term_meta( $other, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_PUBLIC );

		$one = $this->page( 'One', 0, 1 );
		$this->page( 'Foreign child', $one, 0, $other );
		$this->page( 'Foreign sibling', 0, 2, $other );
		$two = $this->page( 'Two', 0, 3 );

		$this->assertSame( $two, $this->around( $one )['next'] );
		$this->assertSame( $one, $this->around( $two )['prev'] );
	}

	/**
	 * The rendered block: two links, named, with the titles of the neighbours.
	 *
	 * @return void
	 */
	public function test_the_block_links_both_neighbours(): void {
		$first  = $this->page( 'First', 0, 1 );
		$middle = $this->page( 'Middle', 0, 2 );
		$last   = $this->page( 'Last', 0, 3 );

		$this->go_to( (string) get_permalink( $middle ) );
		$this->assertTrue( have_posts() );
		the_post();

		$html = do_blocks( '<!-- wp:living-handbook/page-nav /-->' );

		$this->assertStringContainsString( 'aria-label="Previous and next page"', $html );
		$this->assertMatchesRegularExpression( '#rel="prev".*First#s', $html );
		$this->assertMatchesRegularExpression( '#rel="next".*Last#s', $html );
		$this->assertStringContainsString( esc_url( (string) get_permalink( $first ) ), $html );
		$this->assertStringContainsString( esc_url( (string) get_permalink( $last ) ), $html );
	}

	/**
	 * A handbook of one page has no neighbours, and the block renders nothing.
	 *
	 * @return void
	 */
	public function test_a_single_page_renders_nothing(): void {
		$only = $this->page( 'Only' );

		$this->go_to( (string) get_permalink( $only ) );
		the_post();

		$this->assertSame( '', trim( do_blocks( '<!-- wp:living-handbook/page-nav /-->' ) ) );
	}

	/**
	 * On a lesson the learning path says what comes next, and this block stays
	 * out of its way.
	 *
	 * @return void
	 */
	public function test_nothing_while_the_page_is_read_as_a_lesson(): void {
		update_option( Training::OPTION_ENABLED, '1' );
		( new Training() )->register_post_type();

		$one  = $this->page( 'One', 0, 1 );
		$two  = $this->page( 'Two', 0, 2 );
		$path = (int) self::factory()->post->create(
			array(
				'post_type'   => Training::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Path',
			)
		);
		wp_set_object_terms( $path, array( $this->handbook ), Handbooks::TAXONOMY );
		Lessons::store( $path, array( $two, $one ) );

		$this->go_to( add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $one ) ) );
		the_post();
		$this->assertSame( '', PageNav::render() );

		$this->go_to( (string) get_permalink( $one ) );
		the_post();
		$this->assertStringContainsString( 'Two', PageNav::render() );
	}

	/**
	 * A neighbour the access filter takes away from this reader is not linked.
	 *
	 * @return void
	 */
	public function test_a_neighbour_the_reader_may_not_view_is_not_linked(): void {
		$one = $this->page( 'One', 0, 1 );
		$two = $this->page( 'Two', 0, 2 );

		add_filter(
			'living_handbook_can_view_post',
			static function ( $allowed, $post_id ) use ( $two ) {
				return (int) $post_id === $two ? false : $allowed;
			},
			10,
			2
		);

		$this->go_to( (string) get_permalink( $one ) );
		the_post();

		$this->assertStringNotContainsString( 'Two', PageNav::render() );
	}

	/**
	 * The shipped template carries the block below the text.
	 *
	 * @return void
	 */
	public function test_the_template_carries_the_block(): void {
		$template = get_block_template( 'living-handbook//single-' . Handbook::POST_TYPE );
		$this->assertNotNull( $template );
		$content = (string) $template->content;

		$this->assertSame( 1, substr_count( $content, 'wp:living-handbook/page-nav' ) );
		$this->assertLessThan( strpos( $content, 'wp:living-handbook/page-nav' ), strpos( $content, 'wp:post-content' ) );
		$this->assertLessThan( strpos( $content, 'wp:living-handbook/feedback' ), strpos( $content, 'wp:living-handbook/page-nav' ) );
	}
}
