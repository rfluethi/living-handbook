<?php
/**
 * Content stored under the names of 0.82.0 arrives under the current ones.
 *
 * Since 0.83.0 the post types, taxonomies, meta keys and request parameters
 * carry the prefix living_handbook_. A site updated from an older version
 * must find all of its content, its edited templates, its menus and its
 * screen options again, and links people sent must keep working.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\NameMigration;
use LivingHandbook\Support\LegacyArgs;
use LivingHandbook\Taxonomy\Taxonomies;
use LivingHandbook\Training\Training;
use WP_UnitTestCase;

/**
 * NameMigration and LegacyArgs.
 */
final class NameMigrationTest extends WP_UnitTestCase {

	/**
	 * The request as it was before the test.
	 *
	 * @var array<string, mixed>
	 */
	private array $server = array();

	/**
	 * Remembers the request.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->server = $_SERVER;
	}

	/**
	 * Restores the request.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$_GET     = array();
		$_REQUEST = array();
		$_SERVER  = $this->server;
		parent::tear_down();
	}

	/**
	 * A term in a taxonomy of the old name, written the way 0.82.0 wrote it.
	 *
	 * @param string $taxonomy Old taxonomy name.
	 * @param string $name     Term name.
	 * @return int Term id.
	 */
	private function old_term( string $taxonomy, string $name ): int {
		register_taxonomy( $taxonomy, 'handbook' );
		$term = wp_insert_term( $name, $taxonomy );
		unregister_taxonomy( $taxonomy );
		$this->assertIsArray( $term );

		return (int) $term['term_id'];
	}

	/**
	 * Posts, terms, their relationship and meta keys move over.
	 *
	 * @return void
	 */
	public function test_posts_terms_and_meta_move_to_the_new_names(): void {
		global $wpdb;

		$page = (int) wp_insert_post(
			array(
				'post_type'   => 'handbook',
				'post_status' => 'publish',
				'post_title'  => 'Old page',
			)
		);
		$path = (int) wp_insert_post(
			array(
				'post_type'   => 'lh_training',
				'post_status' => 'publish',
				'post_title'  => 'Old path',
			)
		);
		$set   = $this->old_term( 'handbook_set', 'Old handbook' );
		$topic = $this->old_term( 'handbook_topic', 'Old topic' );

		// The relationship as WordPress stores it: by term_taxonomy_id.
		foreach ( array( $set, $topic ) as $term_id ) {
			$tt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $term_id ) );
			$wpdb->insert(
				$wpdb->term_relationships,
				array(
					'object_id'        => $page,
					'term_taxonomy_id' => $tt,
				)
			);
		}

		update_post_meta( $page, '_lh_source_path', 'docs/start.md' );
		update_post_meta( $page, '_lh_other_plugin', 'not ours' );
		update_post_meta( $path, '_lh_training_lessons', array( $page ) );
		update_term_meta( $set, '_lh_github_folder', 'docs' );

		NameMigration::run();
		NameMigration::run();

		$this->assertSame( Handbook::POST_TYPE, get_post_type( $page ) );
		$this->assertSame( Training::POST_TYPE, get_post_type( $path ) );
		$this->assertSame( Handbooks::TAXONOMY, get_term( $set )->taxonomy );
		$this->assertSame( Taxonomies::TOPIC, get_term( $topic )->taxonomy );
		$this->assertSame( array( $set ), wp_get_object_terms( $page, Handbooks::TAXONOMY, array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $topic ), wp_get_object_terms( $page, Taxonomies::TOPIC, array( 'fields' => 'ids' ) ) );

		$this->assertSame( array( 'docs/start.md' ), get_post_meta( $page, '_living_handbook_source_path' ), 'Exactly one row after two runs.' );
		$this->assertSame( '', get_post_meta( $page, '_lh_source_path', true ) );
		$this->assertSame( 'not ours', get_post_meta( $page, '_lh_other_plugin', true ), 'A key the plugin never wrote is left alone.' );
		$this->assertSame( array( $page ), get_post_meta( $path, '_living_handbook_training_lessons', true ) );
		$this->assertSame( 'docs', get_term_meta( $set, '_living_handbook_github_folder', true ) );
	}

	/**
	 * An edited template keeps being the one the site uses, and the block
	 * attributes in it point at the new names. Text is not touched.
	 *
	 * @return void
	 */
	public function test_edited_templates_and_block_attributes_follow(): void {
		$content = '<!-- wp:query {"query":{"postType":"handbook","taxQuery":{"handbook_set":[3]}}} --><div class="wp-block-query"></div><!-- /wp:query -->'
			. '<!-- wp:navigation-link {"label":"Start","type":"handbook","id":5,"kind":"post-type"} /-->'
			. '<!-- wp:navigation-link {"label":"Other","type":"handbook","kind":"custom"} /-->'
			. '<!-- wp:paragraph --><p>Our "handbook" and handbook_set in text.</p><!-- /wp:paragraph -->';

		$template = (int) wp_insert_post(
			array(
				'post_type'    => 'wp_template',
				'post_status'  => 'publish',
				'post_name'    => 'single-handbook',
				'post_content' => $content,
			)
		);
		$custom   = (int) wp_insert_post(
			array(
				'post_type'   => 'wp_template',
				'post_status' => 'publish',
				'post_name'    => 'single-handbook-welcome',
				'post_content' => '<!-- wp:post-content /-->',
			)
		);
		$foreign  = (int) wp_insert_post(
			array(
				'post_type'   => 'wp_template',
				'post_status' => 'publish',
				'post_name'    => 'single-handbooks',
				'post_content' => '<!-- wp:post-content /-->',
			)
		);

		NameMigration::run();

		$this->assertSame( 'single-living_handbook_page', get_post_field( 'post_name', $template ) );
		$this->assertSame( 'single-living_handbook_page-welcome', get_post_field( 'post_name', $custom ) );
		$this->assertSame( 'single-handbooks', get_post_field( 'post_name', $foreign ), 'Another type that only starts the same way.' );

		$after = (string) get_post_field( 'post_content', $template );
		$this->assertStringContainsString( '"postType":"living_handbook_page"', $after );
		$this->assertStringContainsString( '"taxQuery":{"living_handbook_set":[3]}', $after );
		$this->assertStringContainsString( '"type":"living_handbook_page","id":5,"kind":"post-type"', $after );
		$this->assertStringContainsString( '"label":"Other","type":"handbook","kind":"custom"', $after, 'A custom link is not a post type.' );
		$this->assertStringContainsString( '<p>Our "handbook" and handbook_set in text.</p>', $after );
	}

	/**
	 * Menus, screen options and the taxonomy switches move over.
	 *
	 * @return void
	 */
	public function test_menus_screen_options_and_switches_follow(): void {
		$item = (int) wp_insert_post(
			array(
				'post_type'   => 'nav_menu_item',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $item, '_menu_item_object', 'handbook_set' );

		$user = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $user, 'manageedit-handbookcolumnshidden', array( 'author', 'taxonomy-handbook_type', 'lh_source' ) );
		update_user_meta( $user, 'edit_handbook_per_page', 50 );

		update_option( Taxonomies::OPTION_ENABLED, array( 'handbook_topic' => 0, 'handbook_type' => 1 ) );
		set_transient( 'lh_areas_1_2', 'cached' );

		NameMigration::run();

		$this->assertSame( Handbooks::TAXONOMY, get_post_meta( $item, '_menu_item_object', true ) );
		$this->assertSame(
			array( 'author', 'taxonomy-' . Taxonomies::PAGE_TYPE, 'living_handbook_source_filter' ),
			get_user_meta( $user, 'manageedit-' . Handbook::POST_TYPE . 'columnshidden', true )
		);
		$this->assertSame( '50', (string) get_user_meta( $user, 'edit_' . Handbook::POST_TYPE . '_per_page', true ) );
		$this->assertSame( '', get_user_meta( $user, 'edit_handbook_per_page', true ) );
		$this->assertFalse( Taxonomies::is_enabled( Taxonomies::TOPIC ) );
		$this->assertTrue( Taxonomies::is_enabled( Taxonomies::PAGE_TYPE ) );
		$this->assertFalse( get_transient( 'lh_areas_1_2' ) );
	}

	/**
	 * An update runs the migration before anything reads the content.
	 *
	 * @return void
	 */
	public function test_an_update_runs_it(): void {
		$page = (int) wp_insert_post(
			array(
				'post_type'   => 'handbook',
				'post_status' => 'publish',
				'post_title'  => 'Old page',
			)
		);

		update_option( \LivingHandbook\Plugin::DB_VERSION_OPTION, '0.82.0' );
		\LivingHandbook\Plugin::instance()->maybe_upgrade();

		$this->assertSame( Handbook::POST_TYPE, get_post_type( $page ) );
	}

	/**
	 * An old parameter reaches the code under its new name, and a front-end
	 * request is sent on to the address with the new names.
	 *
	 * @return void
	 */
	public function test_old_parameters_keep_working(): void {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/handbooks/?lh_s=import&lh_type=guide&keep=1';
		$_GET                      = array(
			'lh_s'    => 'import',
			'lh_type' => 'guide',
			'keep'    => '1',
		);

		LegacyArgs::adopt();

		$this->assertSame( 'import', $_GET['living_handbook_search'] );
		$this->assertSame( 'guide', $_GET['living_handbook_filter_type'] );

		$target = (string) LegacyArgs::current_url();
		$this->assertStringContainsString( 'living_handbook_search=import', $target );
		$this->assertStringContainsString( 'living_handbook_filter_type=guide', $target );
		$this->assertStringContainsString( 'keep=1', $target );
		$this->assertStringNotContainsString( 'lh_s=', $target );
	}

	/**
	 * The file parameter of a hand-made nginx rule is copied, not redirected,
	 * and nothing is redirected when there is no old parameter.
	 *
	 * @return void
	 */
	public function test_the_file_parameter_is_copied_not_redirected(): void {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/?lh_file=2026/11/a.pdf';
		$_GET                      = array( 'lh_file' => '2026/11/a.pdf' );

		LegacyArgs::adopt();

		$this->assertSame( '2026/11/a.pdf', $_GET['living_handbook_file'] );
		$this->assertNull( LegacyArgs::current_url() );

		$_GET = array( 'living_handbook_search' => 'x' );
		$this->assertNull( LegacyArgs::current_url() );
	}

	/**
	 * A plain-permalink link with the old post type name finds its page.
	 *
	 * @return void
	 */
	public function test_a_plain_link_with_the_old_type_finds_the_page(): void {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET                      = array( 'handbook' => 'start' );

		LegacyArgs::adopt();

		$this->assertSame( 'start', $_GET['living_handbook_page'] );
	}
}
