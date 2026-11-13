<?php
/**
 * Learning paths since 0.83.0: sections, reading time, progress with the account.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Frontend\Filters;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Privacy\Privacy;
use LivingHandbook\Training\Lessons;
use LivingHandbook\Training\PathView;
use LivingHandbook\Training\Progress;
use LivingHandbook\Training\ReadingTime;
use LivingHandbook\Training\Training;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Sections, ReadingTime and Progress.
 */
final class TrainingProgressTest extends WP_UnitTestCase {

	/**
	 * The handbook every fixture belongs to.
	 *
	 * @var int
	 */
	private int $handbook = 0;

	/**
	 * Module on, a public handbook.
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
	 * Module off again.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( Training::OPTION_ENABLED );
		( new Training() )->register_post_type();
		parent::tear_down();
	}

	/**
	 * A page with a number of words.
	 *
	 * @param string $title Title.
	 * @param int    $words Words of text.
	 * @return int
	 */
	private function page( string $title, int $words = 10 ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'    => Handbook::POST_TYPE,
				'post_title'   => $title,
				'post_content' => '<!-- wp:paragraph --><p>' . trim( str_repeat( 'wort ', $words ) ) . '</p><!-- /wp:paragraph -->',
			)
		);
		wp_set_object_terms( $id, array( $this->handbook ), Handbooks::TAXONOMY );

		return $id;
	}

	/**
	 * A path with lessons.
	 *
	 * @param array<int, int> $lessons Lesson ids.
	 * @return int
	 */
	private function path( array $lessons ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'  => Training::POST_TYPE,
				'post_title' => 'Onboarding',
			)
		);
		wp_set_object_terms( $id, array( $this->handbook ), Handbooks::TAXONOMY );
		Lessons::store( $id, $lessons );

		return $id;
	}

	/**
	 * Words are counted on save; prose counts, code does not; minutes add up
	 * the words first.
	 *
	 * @return void
	 */
	public function test_reading_time(): void {
		$long  = $this->page( 'Long', 390 );
		$short = $this->page( 'Short', 20 );
		$this->assertSame( '390', get_post_meta( $long, ReadingTime::META_WORDS, true ) );
		$this->assertSame( 2, ReadingTime::minutes( array( $long ) ) );
		$this->assertSame( 3, ReadingTime::minutes( array( $long, $short ) ) );
		$this->assertSame( 1, ReadingTime::minutes( array( $short ) ) );
		$this->assertSame( 0, ReadingTime::minutes( array() ) );

		$code = (int) self::factory()->post->create(
			array(
				'post_type'    => Handbook::POST_TYPE,
				'post_content' => '<p>Zwei Wörter</p><pre><code>a b c d e f</code></pre>',
			)
		);
		$this->assertSame( 2, ReadingTime::words( $code ) );

		$this->assertSame( '', ReadingTime::label( 0 ) );
		$this->assertSame( 'about 3 minutes', ReadingTime::label( 3 ) );
	}

	/**
	 * Headings split the list into numbered groups, move with their lesson,
	 * and move on when their lesson is hidden.
	 *
	 * @return void
	 */
	public function test_sections_group_the_lessons(): void {
		$one   = $this->page( 'Eins' );
		$two   = $this->page( 'Zwei' );
		$three = $this->page( 'Drei' );
		$path  = $this->path( array( $one, $two, $three ) );
		Lessons::store_sections(
			$path,
			array(
				$one   => 'Grundlagen',
				$three => 'Vertiefung',
				999    => 'Not a lesson',
			)
		);
		$this->assertSame(
			array(
				$one   => 'Grundlagen',
				$three => 'Vertiefung',
			),
			Lessons::sections( $path )
		);

		$this->go_to( (string) get_permalink( $path ) );
		$markup = PathView::render_lessons();
		$this->assertSame( 2, substr_count( $markup, 'living-handbook-path__section' ) );
		$this->assertStringContainsString( '<ol class="living-handbook-path__list" start="3">', $markup );
		$this->assertLessThan( strpos( $markup, 'Drei' ), strpos( $markup, 'Vertiefung' ) );

		// The lesson that opens "Vertiefung" goes; the heading has no lesson
		// left after it and disappears with it, the first stays.
		wp_update_post(
			array(
				'ID'          => $three,
				'post_status' => 'draft',
			)
		);
		$this->go_to( (string) get_permalink( $path ) );
		$this->assertStringNotContainsString( 'Vertiefung', PathView::render_lessons() );

		// The lesson that opens "Grundlagen" goes: the heading moves to the next.
		wp_update_post(
			array(
				'ID'          => $one,
				'post_status' => 'draft',
			)
		);
		$this->go_to( (string) get_permalink( $path ) );
		$markup = PathView::render_lessons();
		$this->assertLessThan( strpos( $markup, 'Zwei' ), strpos( $markup, 'Grundlagen' ) );
	}

	/**
	 * The REST route records only lessons of the path this reader sees, and the
	 * list shows them as read.
	 *
	 * @return void
	 */
	public function test_progress_is_kept_with_the_account(): void {
		$one   = $this->page( 'Eins' );
		$two   = $this->page( 'Zwei' );
		$other = $this->page( 'Fremd' );
		$path  = $this->path( array( $one, $two ) );

		$request = new WP_REST_Request( 'POST', '/' . Filters::REST_NAMESPACE . Progress::REST_ROUTE );
		$request->set_param( 'path', $path );
		$request->set_param( 'lesson', $one );
		$this->assertSame( 401, rest_do_request( $request )->get_status(), 'A guest keeps progress in the browser only.' );

		$user = (int) self::factory()->user->create();
		wp_set_current_user( $user );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $one ), $response->get_data()['read'] );

		$request->set_param( 'lesson', $other );
		$this->assertSame( 404, rest_do_request( $request )->get_status() );

		$this->go_to( (string) get_permalink( $path ) );
		$markup = PathView::render_lessons();
		$this->assertStringContainsString( 'data-read="[' . $one . ']"', $markup );
		$this->assertStringContainsString( 'living-handbook-path__item is-read" data-lesson="' . $one . '"', $markup );
		$this->assertStringContainsString( 'saved with your account', $markup );
	}

	/**
	 * Exported and erased through the WordPress privacy tools.
	 *
	 * @return void
	 */
	public function test_progress_is_exported_and_erased(): void {
		$one  = $this->page( 'Eins' );
		$path = $this->path( array( $one ) );
		$user = (int) self::factory()->user->create( array( 'user_email' => 'reader@example.org' ) );
		Progress::mark( $user, $path, $one );

		$export = ( new Privacy() )->export_progress( 'reader@example.org' );
		$this->assertCount( 1, $export['data'] );
		$this->assertStringContainsString( 'Eins', $export['data'][0]['data'][1]['value'] );

		$erased = ( new Privacy() )->erase( 'reader@example.org' );
		$this->assertTrue( $erased['items_removed'] );
		$this->assertSame( array(), Progress::all( $user ) );
	}
}
