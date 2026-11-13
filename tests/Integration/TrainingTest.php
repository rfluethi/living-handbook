<?php
/**
 * Learning paths, first stage: the lesson list and what it looks like.
 *
 * The whole feature rests on one claim: a learning path adds an order on top of
 * pages that already exist, and changes nothing about the pages themselves.
 * These tests hold that claim to its consequences. A lesson that was deleted,
 * unpublished, moved to another handbook or hidden from this reader has to drop
 * out of the list, out of the counter and out of the next-lesson link, without
 * anybody having to maintain the path.
 *
 * The access half of the same feature is in TrainingAccessTest.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Frontend\Cards;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Training\Lessons;
use LivingHandbook\Training\PathView;
use LivingHandbook\Training\Training;
use WP_UnitTestCase;

/**
 * Training, Lessons and PathView.
 */
final class TrainingTest extends WP_UnitTestCase {

	/**
	 * The handbook every fixture belongs to.
	 *
	 * @var int
	 */
	private int $handbook = 0;

	/**
	 * Switch the module on for the test and register the type as a real request
	 * would, then start from a public handbook.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( Training::OPTION_ENABLED, 1 );
		( new Training() )->register_post_type();

		$this->handbook = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		update_term_meta( $this->handbook, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_PUBLIC );
	}

	/**
	 * Leave the registration as the rest of the suite expects to find it.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( Training::OPTION_ENABLED );
		( new Training() )->register_post_type();

		parent::tear_down();
	}

	/**
	 * A published handbook page in a handbook.
	 *
	 * @param string $title    Page title.
	 * @param int    $handbook Handbook term id, defaults to the fixture handbook.
	 * @param string $status   Post status.
	 * @return int
	 */
	private function page( string $title, int $handbook = 0, string $status = 'publish' ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_status' => $status,
				'post_title'  => $title,
			)
		);
		wp_set_object_terms( $id, array( $handbook > 0 ? $handbook : $this->handbook ), Handbooks::TAXONOMY );

		return $id;
	}

	/**
	 * A published learning path with the given lessons.
	 *
	 * @param array<int, int> $lessons  Lesson ids in order.
	 * @param int             $handbook Handbook term id, defaults to the fixture handbook.
	 * @return int
	 */
	private function path( array $lessons, int $handbook = 0 ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => Training::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Onboarding',
			)
		);
		wp_set_object_terms( $id, array( $handbook > 0 ? $handbook : $this->handbook ), Handbooks::TAXONOMY );
		Lessons::store( $id, $lessons );

		return $id;
	}

	/**
	 * The switch decides what is shown, never what exists. A path written while
	 * the module was on is still there after it is switched off, and comes back
	 * unchanged: that is the promise the settings page makes.
	 *
	 * @return void
	 */
	public function test_switching_the_module_off_hides_the_type_and_keeps_the_data(): void {
		$lesson = $this->page( 'First' );
		$path   = $this->path( array( $lesson ) );

		update_option( Training::OPTION_ENABLED, 0 );
		( new Training() )->register_post_type();

		$type = get_post_type_object( Training::POST_TYPE );
		$this->assertNotNull( $type, 'The type is unregistered while it is switched off.' );
		$this->assertFalse( $type->show_ui );
		$this->assertFalse( $type->publicly_queryable );
		$this->assertSame( array( $lesson ), Lessons::stored( $path ) );

		update_option( Training::OPTION_ENABLED, 1 );
		( new Training() )->register_post_type();

		$type = get_post_type_object( Training::POST_TYPE );
		$this->assertNotNull( $type );
		$this->assertTrue( $type->show_ui );
		$this->assertSame( array( $lesson ), Lessons::stored( $path ) );
	}

	/**
	 * The stored list is the order somebody put the lessons in, and nothing
	 * else: no duplicates, no zeroes, no strings.
	 *
	 * @return void
	 */
	public function test_the_lesson_list_keeps_its_order_and_drops_nonsense(): void {
		$one   = $this->page( 'One' );
		$two   = $this->page( 'Two' );
		$three = $this->page( 'Three' );

		$path = $this->path( array( $three, $one, $two, $one, 0, 'x' ) );

		$this->assertSame( array( $three, $one, $two ), Lessons::stored( $path ) );
	}

	/**
	 * Four ways a lesson leaves a path without anybody editing the path: it is
	 * deleted, it is unpublished, it is moved to another handbook, or it never
	 * belonged to this one. All four have to shorten the list and the counter
	 * rather than produce a dead entry.
	 *
	 * @return void
	 */
	public function test_a_lesson_that_no_longer_qualifies_drops_out(): void {
		$kept      = $this->page( 'Kept' );
		$deleted   = $this->page( 'Deleted' );
		$draft     = $this->page( 'Draft', 0, 'draft' );
		$other     = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		$elsewhere = $this->page( 'Elsewhere', $other );

		$path = $this->path( array( $kept, $deleted, $draft, $elsewhere ) );
		wp_delete_post( $deleted, true );

		$visible = Lessons::visible( $path, 0 );

		$this->assertSame( array( $kept ), wp_list_pluck( $visible, 'ID' ) );
		$this->assertSame( 1, Lessons::position( $path, $kept, 0 ) );
		$this->assertSame( 0, Lessons::position( $path, $elsewhere, 0 ) );
	}

	/**
	 * A path with no lessons left says so instead of rendering an empty list.
	 *
	 * @return void
	 */
	public function test_an_empty_path_says_so(): void {
		$path = $this->path( array() );
		$this->go_to( (string) get_permalink( $path ) );

		$markup = PathView::render_lessons();

		$this->assertStringContainsString( 'living-handbook-path__empty', $markup );
		$this->assertStringNotContainsString( 'living-handbook-path__list', $markup );
	}

	/**
	 * The lesson list numbers the lessons in the stored order, and every link
	 * carries the path along, because that is the only way the next page knows
	 * which path it is being read in.
	 *
	 * @return void
	 */
	public function test_the_lesson_list_renders_in_order_and_carries_the_path(): void {
		$one = $this->page( 'Alpha' );
		$two = $this->page( 'Beta' );

		$path = $this->path( array( $two, $one ) );
		$this->go_to( (string) get_permalink( $path ) );

		$markup = PathView::render_lessons();

		$this->assertStringContainsString( 'data-total="2"', $markup );
		$this->assertLessThan(
			strpos( $markup, 'Alpha' ),
			strpos( $markup, 'Beta' ),
			'The list does not follow the stored order.'
		);
		$this->assertStringContainsString( PathView::QUERY_ARG . '=' . $path, $markup );
	}

	/**
	 * The progress sentence comes with the markup, in the plural form of the
	 * path's length, and the script only fills in how many have been read. Up
	 * to 0.75.1 it was one fixed string, "%1$d of %2$d lessons read", whatever
	 * the length, so a path of one lesson read "0 of 1 lessons read".
	 *
	 * @return void
	 */
	public function test_the_progress_sentence_follows_the_number_of_lessons(): void {
		$single = $this->path( array( $this->page( 'Only' ) ) );
		$this->go_to( (string) get_permalink( $single ) );
		$this->assertStringContainsString( 'data-progress="%1$d of 1 lesson read"', PathView::render_lessons() );

		$double = $this->path( array( $this->page( 'One' ), $this->page( 'Two' ) ) );
		$this->go_to( (string) get_permalink( $double ) );
		$this->assertStringContainsString( 'data-progress="%1$d of 2 lessons read"', PathView::render_lessons() );

		$script = (string) file_get_contents( LIVING_HANDBOOK_DIR . 'assets/frontend.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a plugin file.
		$this->assertStringContainsString( "getAttribute( 'data-progress' )", $script );
		$this->assertStringNotContainsString( 'pathProgress', $script, 'The script still builds the sentence from a fixed string.' );
		$this->assertStringNotContainsString( 'searchCount', $script, 'The script still builds the search count from a fixed string.' );
	}

	/**
	 * A password on a path protects its lesson list too. Core keeps the path's
	 * own text behind the password form, but the lesson block sits beside the
	 * content, and up to 0.75.1 it listed every lesson, linked, under the form
	 * that asked for the password.
	 *
	 * @return void
	 */
	public function test_a_password_protected_path_does_not_list_its_lessons(): void {
		$path = $this->path( array( $this->page( 'Alpha' ), $this->page( 'Beta' ) ) );
		wp_update_post(
			array(
				'ID'            => $path,
				'post_password' => 'secret',
			)
		);

		$this->go_to( (string) get_permalink( $path ) );

		$this->assertSame( '', PathView::render_lessons() );
	}

	/**
	 * The path bar is the only thing on a lesson that knows about the path, and
	 * it appears exactly when the URL says so. Without the argument a handbook
	 * page is a handbook page.
	 *
	 * @return void
	 */
	public function test_the_path_bar_appears_only_when_the_url_names_the_path(): void {
		$one  = $this->page( 'First' );
		$two  = $this->page( 'Second' );
		$path = $this->path( array( $one, $two ) );

		$this->go_to( (string) get_permalink( $one ) );
		$this->assertSame( '', PathView::render_path_nav() );

		$this->go_to( add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $one ) ) );
		$markup = PathView::render_path_nav();

		$this->assertStringContainsString( 'living-handbook-pathbar', $markup );
		$this->assertStringContainsString( 'Lesson 1 of 2', $markup );
		$this->assertStringContainsString( 'Second', $markup, 'The next lesson is not offered.' );
	}

	/**
	 * The bar stands a second time below the text of a lesson, so the way on is
	 * where the lesson ends, and the two landmarks do not share one name.
	 *
	 * @return void
	 */
	public function test_the_path_bar_stands_below_the_lesson_as_well(): void {
		$one  = $this->page( 'First' );
		$two  = $this->page( 'Second' );
		$path = $this->path( array( $one, $two ) );

		$this->go_to( add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $one ) ) );
		$this->assertTrue( have_posts() );
		the_post();

		$top = do_blocks( '<!-- wp:living-handbook/path-nav /-->' );
		$end = do_blocks( '<!-- wp:living-handbook/path-nav {"position":"bottom"} /-->' );

		$this->assertStringContainsString( 'aria-label="Learning path"', $top );
		$this->assertStringContainsString( 'aria-label="Learning path, continue"', $end );
		$this->assertStringContainsString( 'living-handbook-pathbar--end', $end );
		$this->assertStringContainsString( 'Second', $end, 'The next lesson is offered at the end.' );

		$template = get_block_template( 'living-handbook//single-' . Handbook::POST_TYPE );
		$this->assertNotNull( $template );
		$content = (string) $template->content;
		$this->assertSame( 2, substr_count( $content, 'wp:living-handbook/path-nav' ) );
		$this->assertLessThan(
			strpos( $content, 'wp:living-handbook/path-nav {"position":"bottom"}' ),
			strpos( $content, 'wp:post-content' ),
			'The second bar comes after the text.'
		);
	}

	/**
	 * The editor names a learning path when it confirms an action, and not a
	 * "post".
	 *
	 * @return void
	 */
	public function test_labels_name_the_learning_path(): void {
		$labels = get_post_type_object( Training::POST_TYPE )->labels;

		$this->assertSame( 'Learning path published.', $labels->item_published );
		$this->assertSame( 'Learning paths list', $labels->items_list );
		$this->assertSame( 'Handbook page published.', get_post_type_object( Handbook::POST_TYPE )->labels->item_published );
		$this->assertSame( 'Handbook pages list', get_post_type_object( Handbook::POST_TYPE )->labels->items_list );
	}

	/**
	 * A page that is not in the path renders nothing, even when the URL claims
	 * it is. The argument can be stale, shared or guessed, and none of that is
	 * worth an error message on an otherwise fine page.
	 *
	 * @return void
	 */
	public function test_a_page_outside_the_path_renders_no_bar(): void {
		$inside  = $this->page( 'Inside' );
		$outside = $this->page( 'Outside' );
		$path    = $this->path( array( $inside ) );

		$this->go_to( add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $outside ) ) );

		$this->assertSame( '', PathView::render_path_nav() );
	}

	/**
	 * The last lesson has no next, the first has no previous.
	 *
	 * @return void
	 */
	public function test_the_ends_of_a_path_have_no_step_beyond_them(): void {
		$one  = $this->page( 'First' );
		$two  = $this->page( 'Second' );
		$path = $this->path( array( $one, $two ) );

		$this->go_to( add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $one ) ) );
		$first = PathView::render_path_nav();

		$this->go_to( add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $two ) ) );
		$last = PathView::render_path_nav();

		$this->assertStringNotContainsString( 'pathbar__step--prev', $first );
		$this->assertStringContainsString( 'pathbar__step--next', $first );
		$this->assertStringContainsString( 'pathbar__step--prev', $last );
		$this->assertStringNotContainsString( 'pathbar__step--next', $last );
	}

	/**
	 * The handbook card counts pages. Learning paths live in the same term, so
	 * without a count of its own the card would report twelve pages for ten
	 * pages and two paths, and nothing would ever say why.
	 *
	 * @return void
	 */
	public function test_a_learning_path_does_not_count_as_a_page(): void {
		$this->page( 'One' );
		$this->page( 'Two' );
		$this->path( array() );

		$term = get_term( $this->handbook, Handbooks::TAXONOMY );
		$this->assertInstanceOf( \WP_Term::class, $term );

		$this->assertSame( 2, (int) $term->count );
		$this->assertStringContainsString( '2 pages', Cards::handbook_card( $term ) );
	}

	/**
	 * A path has no archive and stands in no navigation, so the entry page of
	 * its handbook is the one place it can be found. Without that list it would
	 * exist only for whoever was sent the link.
	 *
	 * @return void
	 */
	public function test_the_entry_page_lists_the_paths_of_this_handbook(): void {
		$lesson = $this->page( 'Lesson' );
		$this->path( array( $lesson ) );

		$elsewhere = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		update_term_meta( $elsewhere, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_PUBLIC );
		$other = (int) self::factory()->post->create(
			array(
				'post_type'   => Training::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Somewhere else',
			)
		);
		wp_set_object_terms( $other, array( $elsewhere ), Handbooks::TAXONOMY );

		$this->go_to( (string) get_term_link( $this->handbook, Handbooks::TAXONOMY ) );
		$markup = PathView::render_paths();

		$this->assertStringContainsString( 'Onboarding', $markup );
		$this->assertStringContainsString( '1 lesson', $markup );
		$this->assertStringNotContainsString( 'Somewhere else', $markup, 'The entry page lists a path of another handbook.' );
	}

	/**
	 * Two path lists on one page do not share an id. The id of the heading was
	 * fixed up to 0.75.1, so a second block repeated it and its label pointed
	 * at the first heading.
	 *
	 * @return void
	 */
	public function test_two_path_lists_on_one_page_have_their_own_heading(): void {
		$this->path( array( $this->page( 'Lesson' ) ) );
		$this->go_to( (string) get_term_link( $this->handbook, Handbooks::TAXONOMY ) );

		$first  = PathView::render_paths();
		$second = PathView::render_paths();

		$this->assertSame( 1, preg_match( '/aria-labelledby="([^"]+)"/', $first, $one ) );
		$this->assertSame( 1, preg_match( '/aria-labelledby="([^"]+)"/', $second, $two ) );
		$this->assertNotSame( $one[1], $two[1] );
		$this->assertStringContainsString( 'id="' . $one[1] . '"', $first );
		$this->assertStringContainsString( 'id="' . $two[1] . '"', $second );
	}

	/**
	 * With the module off, none of the three places render anything. A site that
	 * switched learning paths off must not find a leftover of them on a page.
	 *
	 * @return void
	 */
	public function test_nothing_renders_while_the_module_is_off(): void {
		$lesson = $this->page( 'Lesson' );
		$path   = $this->path( array( $lesson ) );

		update_option( Training::OPTION_ENABLED, 0 );
		( new Training() )->register_post_type();

		$this->go_to( add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $lesson ) ) );
		$this->assertSame( '', PathView::render_path_nav() );

		$this->go_to( (string) get_term_link( $this->handbook, Handbooks::TAXONOMY ) );
		$this->assertSame( '', PathView::render_paths() );
	}

	/**
	 * A path belongs to one handbook, the same rule its lessons follow. Ticking
	 * a second one in the editor must not survive the save.
	 *
	 * @return void
	 */
	public function test_a_path_belongs_to_exactly_one_handbook(): void {
		$second = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		$path   = $this->path( array() );

		wp_set_object_terms( $path, array( $this->handbook, $second ), Handbooks::TAXONOMY );

		$terms = wp_get_object_terms( $path, Handbooks::TAXONOMY, array( 'fields' => 'ids' ) );
		$this->assertCount( 1, $terms );
	}

	/**
	 * The first time the switch is used, the option is added rather than
	 * updated. The rewrite rules have to be rebuilt in that case too, or
	 * /learning-path/ answers 404 until somebody saves the permalinks (0.75.0).
	 *
	 * @return void
	 */
	public function test_switching_on_for_the_first_time_schedules_a_rebuild(): void {
		delete_option( Training::OPTION_ENABLED );
		delete_option( Training::OPTION_FLUSH );

		update_option( Training::OPTION_ENABLED, 1 );

		$this->assertNotEmpty( get_option( Training::OPTION_FLUSH, 0 ) );
	}

	/**
	 * The scheduled rebuild runs on wp_loaded, after every plugin has
	 * registered its types, not on init where a later plugin's rules would be
	 * left out of the rebuilt set.
	 *
	 * @return void
	 */
	public function test_the_scheduled_rebuild_waits_for_wp_loaded(): void {
		$training = new Training();
		$training->register();

		$this->assertFalse( has_action( 'init', array( $training, 'maybe_flush_rewrites' ) ), 'Not on init.' );
		$this->assertNotFalse( has_action( 'wp_loaded', array( $training, 'maybe_flush_rewrites' ) ), 'On wp_loaded.' );

		update_option( Training::OPTION_FLUSH, 1 );
		$training->maybe_flush_rewrites();
		$this->assertFalse( get_option( Training::OPTION_FLUSH ), 'The rebuild ran and is no longer pending.' );
	}

	/**
	 * The three learning path blocks are registered in the editor script, so
	 * the Site Editor does not show them as unsupported.
	 *
	 * @return void
	 */
	public function test_the_path_blocks_are_known_to_the_editor(): void {
		$script = (string) file_get_contents( LIVING_HANDBOOK_DIR . 'assets/blocks.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a plugin file.

		foreach ( array( 'lessons', 'paths', 'path-nav' ) as $name ) {
			$this->assertMatchesRegularExpression( "#registerBlockType\\(\\s*'living-handbook/{$name}'|dynamic\\(\\s*'living-handbook/{$name}'#", $script, "living-handbook/{$name} has no editor registration." );
		}
	}

	/**
	 * Whoever builds a path can walk through it before publishing it: the bar
	 * appears on its lessons for people who may edit the path. Readers still
	 * see nothing, whatever the URL says. Up to 0.75.1 the bar needed a
	 * published path, for everyone.
	 *
	 * @return void
	 */
	public function test_a_draft_path_shows_its_bar_to_whoever_may_edit_it(): void {
		$one  = $this->page( 'First' );
		$two  = $this->page( 'Second' );
		$path = $this->path( array( $one, $two ) );
		wp_update_post(
			array(
				'ID'          => $path,
				'post_status' => 'draft',
			)
		);
		$url = add_query_arg( PathView::QUERY_ARG, $path, (string) get_permalink( $one ) );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->go_to( $url );
		$this->assertStringContainsString( 'Lesson 1 of 2', PathView::render_path_nav(), 'The editor walks through the draft.' );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->go_to( $url );
		$this->assertSame( '', PathView::render_path_nav(), 'A reader gets nothing from a draft.' );
	}
	/**
	 * A learning path shows the navigation of its handbook in the left column,
	 * as its template and the template documentation say, and marks no page as
	 * the current one: the path is not one of the pages. Up to 0.75.1 the column
	 * stayed empty, because the block only knew handbook pages and entry pages.
	 *
	 * @return void
	 */
	public function test_a_path_shows_the_navigation_of_its_handbook(): void {
		$lesson = $this->page( 'First lesson' );
		$this->page( 'A page that is no lesson' );
		$elsewhere = (int) self::factory()->term->create( array( 'taxonomy' => Handbooks::TAXONOMY ) );
		update_term_meta( $elsewhere, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_PUBLIC );
		$this->page( 'Page of another handbook', $elsewhere );

		$path = $this->path( array( $lesson ) );
		wp_set_current_user( 0 );
		$this->go_to( (string) get_permalink( $path ) );
		$this->assertTrue( is_singular( Training::POST_TYPE ), 'Precondition: the path is the page being viewed.' );

		$html = do_blocks( '<!-- wp:living-handbook/navigation {"variant":"accordion"} /-->' );

		$this->assertStringContainsString( 'living-handbook-nav', $html, 'The path page has no navigation.' );
		$this->assertStringContainsString( 'First lesson', $html );
		$this->assertStringContainsString( 'A page that is no lesson', $html, 'It is the whole tree of the handbook, not the lesson list.' );
		$this->assertStringNotContainsString( 'Page of another handbook', $html );
		$this->assertStringNotContainsString( 'is-current', $html, 'No page is the current one on a path.' );
		$this->assertStringNotContainsString( 'aria-current', $html );
	}
}
