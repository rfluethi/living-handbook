<?php
/**
 * REST permission integration tests.
 *
 * The import, feedback and filter endpoints only require edit_posts (or, for
 * the ZIP upload, upload_files), which a Contributor has, so the security rests
 * on the per-object checks inside the callbacks. These tests dispatch the routes
 * as a Contributor and assert that a low-privilege user cannot reach or misuse
 * them. The original Prio 1 finding (a Contributor overwriting another author's
 * published page through a re-import) is covered here so it cannot regress.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Feedback\Feedback;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\Settings;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * Permission and per-object guards on the plugin's REST endpoints.
 */
final class RestPermissionsTest extends WP_UnitTestCase {

	/**
	 * The REST server used to dispatch requests.
	 *
	 * @var WP_REST_Server
	 */
	private WP_REST_Server $server;

	/**
	 * Spin up a fresh REST server and register the routes.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	/**
	 * Tear down the REST server.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	/**
	 * Create a handbook (grouping term).
	 *
	 * @return int Term ID.
	 */
	private function make_handbook(): int {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => Handbooks::TAXONOMY,
				'name'     => 'Handbook ' . wp_generate_password( 6, false ),
			)
		);
		update_term_meta( $term_id, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_MEMBERS );
		return (int) $term_id;
	}

	/**
	 * Create a published handbook page owned by a given user, assigned to a
	 * handbook, with a known slug and content.
	 *
	 * @param int    $author  Author user ID.
	 * @param int    $term_id Handbook term ID.
	 * @param string $slug    Post slug.
	 * @param string $content Post content.
	 * @return int Post ID.
	 */
	private function make_page( int $author, int $term_id, string $slug, string $content ): int {
		$post_id = self::factory()->post->create(
			array(
				'post_type'    => Handbook::POST_TYPE,
				'post_status'  => 'publish',
				'post_author'  => $author,
				'post_name'    => $slug,
				'post_title'   => $slug,
				'post_content' => $content,
			)
		);
		wp_set_object_terms( $post_id, array( $term_id ), Handbooks::TAXONOMY );
		return (int) $post_id;
	}

	/**
	 * The ZIP import requires upload_files, which a Contributor does not have.
	 *
	 * @return void
	 */
	public function test_import_zip_denies_contributor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$request  = new WP_REST_Request( 'POST', '/living-handbook/v1/import-zip' );
		$response = $this->server->dispatch( $request );
		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * An editor may reach the ZIP import (it fails on the missing file, not on
	 * permission), so the guard is not simply denying everyone.
	 *
	 * @return void
	 */
	public function test_import_zip_allows_editor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request  = new WP_REST_Request( 'POST', '/living-handbook/v1/import-zip' );
		$response = $this->server->dispatch( $request );
		$this->assertNotSame( 403, $response->get_status() );
	}

	/**
	 * The create, finalize and GitHub import endpoints require edit_posts, so a
	 * Subscriber is denied. (These routes carry no required parameters, so the
	 * permission check is what the request hits first.)
	 *
	 * @return void
	 */
	public function test_write_endpoints_deny_subscriber(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( array( '/create', '/finalize', '/import-github' ) as $route ) {
			$request  = new WP_REST_Request( 'POST', '/living-handbook/v1' . $route );
			$response = $this->server->dispatch( $request );
			$this->assertSame( 403, $response->get_status(), $route . ' should be forbidden for a subscriber' );
		}
	}

	/**
	 * A Contributor re-importing a slug that matches another author's published
	 * page must not overwrite it: the callback falls back to creating a new
	 * draft for the Contributor instead. This is the original Prio 1 case.
	 *
	 * @return void
	 */
	public function test_create_does_not_overwrite_foreign_published_page(): void {
		$editor      = self::factory()->user->create( array( 'role' => 'editor' ) );
		$handbook_id = $this->make_handbook();
		$victim      = $this->make_page( $editor, $handbook_id, 'shared', 'ORIGINAL' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/create' );
		$request->set_body_params(
			array(
				'title'    => 'Injected',
				'content'  => 'NEW CONTENT',
				'handbook' => $handbook_id,
				'slug'     => 'shared',
			)
		);
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $data['updated'], 'A foreign page must not be reported as updated.' );
		$this->assertNotSame( $victim, (int) $data['id'], 'A new page must be created, not the victim.' );

		$after = get_post( $victim );
		$this->assertSame( 'ORIGINAL', $after->post_content, 'The victim content must be unchanged.' );
		$this->assertSame( 'publish', $after->post_status, 'The victim must stay published.' );
	}

	/**
	 * A Contributor cannot use the finalize pass to rewrite a foreign published
	 * page: its id is filtered out, so nothing is converted and its content is
	 * left untouched.
	 *
	 * @return void
	 */
	public function test_finalize_skips_foreign_page(): void {
		$editor      = self::factory()->user->create( array( 'role' => 'editor' ) );
		$handbook_id = $this->make_handbook();
		$this->make_page( $editor, $handbook_id, 'target', 'TARGET' );
		$foreign = $this->make_page( $editor, $handbook_id, 'foreign', '<p><a href="target.md">target.md</a></p>' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/finalize' );
		$request->set_body_params( array( 'ids' => array( $foreign ) ) );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 0, (int) $data['converted'], 'A foreign page must not be finalized.' );
		$this->assertStringContainsString( 'target.md', get_post( $foreign )->post_content, 'The foreign link must be left as-is.' );
	}

	/**
	 * The same finalize call by an editor, who may edit the page, does rewrite
	 * the internal link, so the guard above is the reason for the difference,
	 * not a broken finalize.
	 *
	 * @return void
	 */
	public function test_finalize_runs_for_editable_page(): void {
		$editor      = self::factory()->user->create( array( 'role' => 'editor' ) );
		$handbook_id = $this->make_handbook();
		$this->make_page( $editor, $handbook_id, 'target', 'TARGET' );
		$own = $this->make_page( $editor, $handbook_id, 'own', '<p><a href="target.md">target.md</a></p>' );

		wp_set_current_user( $editor );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/finalize' );
		$request->set_body_params( array( 'ids' => array( $own ) ) );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 1, (int) $data['converted'], 'The internal link should be converted for an editable page.' );
		$this->assertStringNotContainsString( 'href="target.md"', get_post( $own )->post_content );
	}

	/**
	 * By default (public feedback off) the feedback endpoint rejects a logged-out
	 * request.
	 *
	 * @return void
	 */
	public function test_feedback_denies_guest_by_default(): void {
		delete_option( Settings::OPTION_PUBLIC_FEEDBACK );
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/feedback' );
		$request->set_body_params(
			array(
				'post_id' => 1,
				'value'   => 'yes',
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * With public feedback switched on, a logged-out visitor may vote on a public
	 * page, and the vote is counted without storing anything about the voter.
	 *
	 * @return void
	 */
	public function test_feedback_allows_guest_when_public_enabled(): void {
		update_option( Settings::OPTION_PUBLIC_FEEDBACK, 1 );
		$editor      = self::factory()->user->create( array( 'role' => 'editor' ) );
		$handbook_id = $this->make_handbook();
		update_term_meta( $handbook_id, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_PUBLIC );
		$page = $this->make_page( $editor, $handbook_id, 'open', 'OPEN' );

		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/feedback' );
		$request->set_body_params(
			array(
				'post_id' => $page,
				'value'   => 'yes',
			)
		);
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, (int) get_post_meta( $page, Feedback::YES, true ) );
		$this->assertSame( '', get_post_meta( $page, Feedback::VOTERS, true ), 'A guest vote must store no voter identifier.' );

		delete_option( Settings::OPTION_PUBLIC_FEEDBACK );
	}

	/**
	 * The feedback endpoint refuses a vote on a page the member may not view,
	 * so voting follows the same per-handbook access rules as reading.
	 *
	 * @return void
	 */
	public function test_feedback_denies_vote_on_hidden_page(): void {
		$editor      = self::factory()->user->create( array( 'role' => 'editor' ) );
		$handbook_id = $this->make_handbook();
		update_term_meta( $handbook_id, Handbooks::META_VISIBILITY, Handbooks::VISIBILITY_RESTRICTED );
		update_term_meta( $handbook_id, Handbooks::META_ROLES, array( 'administrator' ) );
		$page = $this->make_page( $editor, $handbook_id, 'secret', 'SECRET' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/feedback' );
		$request->set_body_params(
			array(
				'post_id' => $page,
				'value'   => 'yes',
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * The filter endpoint returns an empty body for a handbook the current user
	 * may not view, so it cannot be used to read a hidden handbook's pages.
	 *
	 * @return void
	 */
	public function test_filter_returns_empty_for_hidden_handbook(): void {
		$handbook_id = $this->make_handbook();

		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'GET', '/living-handbook/v1/filter' );
		$request->set_param( 'term_id', $handbook_id );
		$response = $this->server->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', $data['html'] );
	}

	/**
	 * The GitHub import puts images into the media library, so it needs
	 * upload_files like the ZIP import. A contributor has edit_posts but not
	 * upload_files, and reached it all the same.
	 *
	 * @return void
	 */
	public function test_import_github_denies_contributor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$request  = new WP_REST_Request( 'POST', '/living-handbook/v1/import-github' );
		$response = $this->server->dispatch( $request );
		$this->assertSame( 403, $response->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$response = $this->server->dispatch( new WP_REST_Request( 'POST', '/living-handbook/v1/import-github' ) );
		$this->assertNotSame( 403, $response->get_status(), 'An author may upload and so may import.' );
	}

	/**
	 * The parent of an imported page has to be a handbook page the user may
	 * edit. It came straight from the request, so a contributor could hang a
	 * page under anything on the site.
	 *
	 * @return void
	 */
	public function test_create_ignores_a_parent_the_user_may_not_edit(): void {
		$editor   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$term_id  = $this->make_handbook();
		$foreign  = $this->make_page( $editor, $term_id, 'foreign-parent', 'Theirs' );
		$ordinary = self::factory()->post->create( array( 'post_author' => $editor ) );

		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor );
		$own = self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_status' => 'draft',
				'post_author' => $contributor,
			)
		);

		foreach ( array( $foreign, $ordinary ) as $parent ) {
			$request = new WP_REST_Request( 'POST', '/living-handbook/v1/create' );
			$request->set_param( 'title', 'Hung somewhere ' . $parent );
			$request->set_param( 'parent', $parent );
			$data = $this->server->dispatch( $request )->get_data();
			$this->assertSame( 0, (int) get_post_field( 'post_parent', (int) $data['id'] ), 'Post ' . $parent . ' is not this user\'s to put pages under.' );
		}

		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/create' );
		$request->set_param( 'title', 'Under my own' );
		$request->set_param( 'parent', $own );
		$data = $this->server->dispatch( $request )->get_data();
		$this->assertSame( $own, (int) get_post_field( 'post_parent', (int) $data['id'] ), 'Under a page of their own it works as before.' );
	}

	/**
	 * A transport block cannot make a contributor create terms. The page gets
	 * the terms that exist, and nothing new appears in the taxonomy.
	 *
	 * @return void
	 */
	public function test_a_contributor_cannot_create_terms_through_the_transport_block(): void {
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => 'living_handbook_type',
				'name'     => 'Anleitung',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/create' );
		$request->set_param( 'title', 'Terms' );
		$request->set_param(
			'transport',
			array(
				'page_type' => 'Anleitung',
				'topic'     => 'Invented topic',
				'audiences' => array( 'Invented audience' ),
			)
		);
		$data = $this->server->dispatch( $request )->get_data();

		$this->assertFalse( (bool) term_exists( 'Invented topic', 'living_handbook_topic' ), 'No new topic.' );
		$this->assertFalse( (bool) term_exists( 'Invented audience', 'living_handbook_audience' ), 'No new audience.' );
		$this->assertSame( array( $existing ), wp_get_object_terms( (int) $data['id'], 'living_handbook_type', array( 'fields' => 'ids' ) ), 'An existing term is still assigned.' );
	}

	/**
	 * An editor, who may manage the terms, still creates them through an
	 * import, and so does the scheduled sync, which runs without a user, for a
	 * page an editor wrote.
	 *
	 * @return void
	 */
	public function test_an_editor_and_the_sync_still_create_terms(): void {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$request = new WP_REST_Request( 'POST', '/living-handbook/v1/create' );
		$request->set_param( 'title', 'Terms' );
		$request->set_param( 'transport', array( 'topic' => 'Editor topic' ) );
		$this->server->dispatch( $request );
		$this->assertTrue( (bool) term_exists( 'Editor topic', 'living_handbook_topic' ) );

		wp_set_current_user( 0 );
		$page = self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_author' => $editor,
			)
		);
		\LivingHandbook\Import\Postprocessor::apply_transport( $page, array( 'topic' => 'Cron topic' ) );
		$this->assertTrue( (bool) term_exists( 'Cron topic', 'living_handbook_topic' ), 'Without a user, as in cron, the editor\'s page still creates its terms.' );
	}

	/**
	 * Without a user the page's author decides. Up to 0.76.0 the scheduled
	 * sync created every term a file named, so a contributor who set GitHub as
	 * the source of their own draft had the next sync create the terms they may
	 * not create themselves.
	 *
	 * @return void
	 */
	public function test_the_sync_does_not_create_terms_for_a_contributors_page(): void {
		$existing    = self::factory()->term->create(
			array(
				'taxonomy' => 'living_handbook_type',
				'name'     => 'Anleitung',
			)
		);
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$page        = self::factory()->post->create(
			array(
				'post_type'   => Handbook::POST_TYPE,
				'post_status' => 'draft',
				'post_author' => $contributor,
			)
		);

		wp_set_current_user( 0 );
		\LivingHandbook\Import\Postprocessor::apply_transport(
			$page,
			array(
				'page_type' => 'Anleitung',
				'topic'     => 'Smuggled topic',
			)
		);

		$this->assertFalse( (bool) term_exists( 'Smuggled topic', 'living_handbook_topic' ), 'No new topic through the sync.' );
		$this->assertSame( array( $existing ), wp_get_object_terms( $page, 'living_handbook_type', array( 'fields' => 'ids' ) ), 'An existing term is still assigned.' );
	}
}
