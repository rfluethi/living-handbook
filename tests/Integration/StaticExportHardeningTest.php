<?php
/**
 * The website export on the paths that only go wrong on somebody else's site.
 *
 * An edited template, a stylesheet that points at more than fonts and images,
 * a render that throws halfway, a request with parameters of the wrong kind:
 * none of them happens with the shipped template and the test theme, and each
 * of them used to leave something behind that the next page or the next
 * request paid for.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Export\StaticSite;
use LivingHandbook\Export\TemplateRender;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use RuntimeException;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;
use ZipArchive;

/**
 * Export\TemplateRender and Export\StaticSite against unusual input.
 */
final class StaticExportHardeningTest extends WP_UnitTestCase {

	/**
	 * Files the tests produced.
	 *
	 * @var array<int, string>
	 */
	private array $files = array();

	/**
	 * A REST server, and a user who is allowed to export.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Remove what the tests produced.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) || is_link( $file ) ) {
				wp_delete_file( $file );
			}
		}
		$this->files = array();

		parent::tear_down();
	}

	/**
	 * A public handbook with one page in it.
	 *
	 * @return int Term id.
	 */
	private function handbook_with_a_page(): int {
		$term = (int) self::factory()->term->create(
			array(
				'taxonomy' => Handbooks::TAXONOMY,
				'name'     => 'Company',
			)
		);
		update_term_meta( $term, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_PUBLIC );

		$page = (int) self::factory()->post->create(
			array(
				'post_type'    => Handbook::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'One',
				'post_content' => 'Text.',
			)
		);
		wp_set_object_terms( $page, array( $term ), Handbooks::TAXONOMY );

		return $term;
	}

	/**
	 * Save an edited single-handbook template for the current theme.
	 *
	 * @param string $content Block markup.
	 * @return void
	 */
	private function edit_template( string $content ): void {
		$edited = (int) self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_status'  => 'publish',
				'post_name'    => 'single-living_handbook_page',
				'post_title'   => 'Handbook page',
				'post_content' => $content,
			)
		);
		wp_set_object_terms( $edited, get_stylesheet(), 'wp_theme' );
	}

	/**
	 * One pass of the export.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 * @return \WP_REST_Response
	 */
	private function pass( array $params ) {
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/static-export' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * A render that throws leaves no export filter and no swapped query behind.
	 *
	 * Up to 0.75.1 the filters an export page adds for its render, and the
	 * query the template render puts in place of the main one, were taken down
	 * only when the render returned. A block that threw left every later
	 * permission check in the request answering for the export.
	 *
	 * @return void
	 */
	public function test_a_render_that_throws_cleans_up_after_itself(): void {
		$term  = $this->handbook_with_a_page();
		$query = $GLOBALS['wp_query'];

		$throw = static function (): string {
			throw new RuntimeException( 'block failed' );
		};
		add_filter( 'render_block_core/post-content', $throw, 5 );

		// The pass dies before it can say where its archive is: whatever new
		// file appears in the temp folder is this test's to remove.
		$before = (array) glob( sys_get_temp_dir() . '/lh-site*' );
		$thrown = false;
		try {
			$this->pass( array( 'handbook' => $term ) );
		} catch ( RuntimeException $e ) {
			$thrown = true;
		}
		remove_filter( 'render_block_core/post-content', $throw, 5 );
		$this->files = array_merge( $this->files, array_diff( (array) glob( sys_get_temp_dir() . '/lh-site*' ), $before ) );

		$this->assertTrue( $thrown, 'The test needs a render that throws.' );
		$this->assertFalse( has_filter( 'living_handbook_can_view_post' ), 'The export-only access rule is gone.' );
		$this->assertFalse( has_filter( 'render_block_core/post-content' ), 'So is the hook that catches the page text.' );
		$this->assertSame( $query, $GLOBALS['wp_query'], 'And the main query is the one that was there before.' );
	}

	/**
	 * The route says which parameter is wrong before it does anything.
	 *
	 * Up to 0.75.1 it declared no parameters: a handbook id of the wrong kind
	 * was quietly turned into 0 and reported as "choose a handbook", and a job
	 * id with characters no job has was stripped until it named some job.
	 *
	 * @return void
	 */
	public function test_parameters_of_the_wrong_kind_are_refused(): void {
		$wrong_handbook = $this->pass( array( 'handbook' => 'company' ) );
		$this->assertSame( 400, $wrong_handbook->get_status() );
		$this->assertSame( 'rest_invalid_param', $wrong_handbook->as_error()->get_error_code() );

		$wrong_job = $this->pass( array( 'job' => '../abc' ) );
		$this->assertSame( 400, $wrong_job->get_status() );
		$this->assertSame( 'rest_invalid_param', $wrong_job->as_error()->get_error_code() );
	}

	/**
	 * A pass that cannot write its archive fails as a server error, not as a
	 * successful answer with an error inside it, as it did up to 0.75.1.
	 *
	 * @return void
	 */
	public function test_an_archive_that_cannot_be_written_is_a_server_error(): void {
		$term = $this->handbook_with_a_page();
		$second = (int) self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Two',
			)
		);
		wp_set_object_terms( $second, array( $term ), Handbooks::TAXONOMY );

		add_filter( 'living_handbook_static_export_time_budget', '__return_zero' );
		$first = (array) $this->pass( array( 'handbook' => $term ) )->get_data();
		$this->assertArrayHasKey( 'job', $first, 'The test needs an export that pauses.' );

		$key           = 'living_handbook_static_' . (string) $first['job'];
		$state         = get_transient( $key );
		$this->files[] = (string) $state['zip'];
		$this->files[] = (string) $state['zip'] . '-index';
		// A folder where the archive should be: ZipArchive cannot open it.
		$state['zip'] = sys_get_temp_dir();
		set_transient( $key, $state, HOUR_IN_SECONDS );

		$next = $this->pass( array( 'job' => $first['job'] ) );
		remove_filter( 'living_handbook_static_export_time_budget', '__return_zero' );

		$this->assertSame( 500, $next->get_status() );
		$this->assertSame( 'living_handbook_export_unwritable', $next->as_error()->get_error_code() );
	}

	/**
	 * Run an export to the end and open the archive.
	 *
	 * @param int    $term  Handbook.
	 * @param string $theme The look.
	 * @return ZipArchive
	 */
	private function export( int $term, string $theme = '' ): ZipArchive {
		$data  = (array) $this->pass(
			array(
				'handbook' => $term,
				'theme'    => $theme,
			)
		)->get_data();
		$guard = 20;
		while ( empty( $data['done'] ) && isset( $data['job'] ) && $guard-- > 0 ) {
			$data = (array) $this->pass( array( 'job' => $data['job'] ) )->get_data();
		}
		$this->assertTrue( (bool) ( $data['done'] ?? false ), 'The export never finished: ' . wp_json_encode( $data ) );

		$state         = get_transient( 'living_handbook_static_' . (string) $data['job'] );
		$path          = (string) $state['zip'];
		$this->files[] = $path;

		$zip = new ZipArchive();
		$this->assertTrue( $zip->open( $path ) );

		return $zip;
	}

	/**
	 * A block that has to go takes nothing else with it.
	 *
	 * Up to 0.75.1 the blocks were cut with a pattern whose attribute part could
	 * run past the end of its own comment. A comments block with attributes, as
	 * the Site Editor writes it, then swallowed everything up to the next
	 * self-closing block with attributes: here the page title.
	 *
	 * @return void
	 */
	public function test_cutting_a_block_with_attributes_leaves_its_neighbours(): void {
		$this->edit_template(
			'<!-- wp:comments {"className":"wp-block-comments-query-loop"} --><div class="wp-block-comments wp-block-comments-query-loop">'
			. '<!-- wp:comments-title /--><!-- wp:post-comments-form /--></div><!-- /wp:comments -->'
			. '<!-- wp:paragraph --><p>Kept by hand.</p><!-- /wp:paragraph -->'
			. '<!-- wp:post-title {"level":2} /-->'
			. '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:living-handbook/feedback /--><!-- wp:post-content /--></div><!-- /wp:group -->'
		);

		$markup = TemplateRender::markup();

		$this->assertStringNotContainsString( 'wp:comments', $markup, 'The comments block goes, with everything inside it.' );
		$this->assertStringNotContainsString( 'wp:post-comments-form', $markup );
		$this->assertStringNotContainsString( 'living-handbook/feedback', $markup, 'A block to cut inside another block goes too.' );
		$this->assertStringContainsString( 'Kept by hand.', $markup );
		$this->assertStringContainsString( 'wp:post-title {"level":2}', $markup, 'The title after it stays.' );
		$this->assertStringContainsString( 'wp:post-content', $markup, 'And so does the group around the cut block.' );
	}

	/**
	 * Add a look whose stylesheet points at the given addresses.
	 *
	 * @param array<int, string> $urls Absolute URLs.
	 * @return callable The filter, to remove afterwards.
	 */
	private function look_pointing_at( array $urls ): callable {
		$css = '';
		foreach ( $urls as $url ) {
			$css .= '.x { background: url(' . $url . '); }' . "\n";
		}
		$look = static function ( array $themes ) use ( $css ): array {
			$themes['pointing'] = array(
				'label' => 'Pointing',
				'css'   => $css,
			);
			return $themes;
		};
		add_filter( 'living_handbook_static_export_themes', $look );

		return $look;
	}

	/**
	 * A stylesheet takes fonts and images along, and nothing else.
	 *
	 * Up to 0.75.1 any readable file under the WordPress folder that a url() in
	 * the stylesheet named went into the archive, a text file as much as a
	 * font, and a symbolic link in wp-content was followed wherever it led.
	 *
	 * @return void
	 */
	public function test_a_stylesheet_takes_only_fonts_and_images_from_inside_the_site(): void {
		$uploads = wp_upload_dir();
		wp_mkdir_p( $uploads['basedir'] . '/lh-test' );

		$font = $uploads['basedir'] . '/lh-test/kept.woff2';
		file_put_contents( $font, 'not really a font' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- writing a fixture.
		$this->files[] = $font;

		$base          = (string) tempnam( sys_get_temp_dir(), 'lh-outside' );
		$this->files[] = $base;
		$outside       = $base . '.png';
		file_put_contents( $outside, 'outside the site' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- writing a fixture.
		$this->files[] = $outside;
		$link          = $uploads['basedir'] . '/lh-test/escape.png';
		if ( ! @symlink( $outside, $link ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the test says why below when it fails.
			$this->markTestSkipped( 'This file system has no symbolic links.' );
		}
		$this->files[] = $link;

		$text = home_url( '/license.txt' );
		$look = $this->look_pointing_at(
			array(
				$uploads['baseurl'] . '/lh-test/kept.woff2',
				$uploads['baseurl'] . '/lh-test/escape.png',
				$text,
			)
		);

		$zip   = $this->export( $this->handbook_with_a_page(), 'pointing' );
		$style = (string) $zip->getFromName( 'assets/style.css' );
		remove_filter( 'living_handbook_static_export_themes', $look );

		$names = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive's own property.
			$names[] = (string) $zip->getNameIndex( $i );
		}
		$taken = implode( ' ', $names );

		$this->assertStringContainsString( 'kept.woff2', $taken, 'A font inside the site travels.' );
		$this->assertStringNotContainsString( 'license.txt', $taken, 'A text file does not, wherever it lies.' );
		$this->assertStringNotContainsString( 'escape.png', $taken, 'Nor does a file a link leads to outside the site.' );
		$this->assertStringContainsString( $text, $style, 'What is not taken along keeps its address.' );
	}
}
