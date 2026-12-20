<?php
/**
 * GitHub sync: pages whose source is GitHub are pulled from a Markdown URL.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Git;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Admin\ListScreen;
use LivingHandbook\Handbook\HandbookVersion;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Import\HtmlSanitizer;
use LivingHandbook\Import\ImageRefs;
use LivingHandbook\Import\MarkdownConverter;
use LivingHandbook\Import\MediaSideload;
use LivingHandbook\Import\Postprocessor;
use LivingHandbook\Meta\Metadata;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Setup\Settings;
use LivingHandbook\Support\Lock;
use LivingHandbook\Support\PostIds;
use LivingHandbook\Support\TimeBudget;
use WP_Error;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps handbook pages in step with Markdown files on GitHub. Each handbook
 * page has a source, WordPress or GitHub. A GitHub page carries a Markdown source URL and
 * is pulled and re-rendered when it is saved, on demand, and on a schedule whose
 * frequency is configurable. On each pull the transport metadata is applied and
 * parents and internal links are resolved, just like the import. Its content
 * editor is removed in the backend so it cannot be edited by hand; the page
 * overview shows the source, and a dedicated block marks the public page. GitHub
 * pages are stored as rendered HTML, not editable blocks, since a cron job has no
 * browser to convert HTML into blocks.
 *
 * The pulled HTML comes from an external repository, so it is run through the
 * shared HtmlSanitizer allowlist before it is stored, which strips scripts,
 * event handlers and unsafe URLs while keeping the Mermaid and details markup.
 * The source URL is restricted to an allowlist of hosts, so an editor cannot
 * point the server at an arbitrary internal address. The scheduled sync works in
 * bounded batches, so a large handbook does not fetch every page in one request.
 *
 * The sync frequency and the uninstall behaviour are configured on the plugin
 * settings page, which lives in the Settings class and uses the Settings API;
 * this class owns the option of the uninstall choice, SyncSchedule the one of
 * the frequency. Sync failures are
 * flagged per page and surfaced as an admin notice.
 *
 * Since 0.83.0 the parts that do not pull pages live beside this class: the
 * schedule in SyncSchedule, the editor and list screens in SourceAdmin, the
 * folder import in FolderImport with its plan in FolderPlan, and the state a
 * folder import shares with the sync in CurrentArchive and RateLimit.
 */
final class GitSync {

	/**
	 * Where a page is maintained, and where its Markdown comes from.
	 *
	 * Protected keys (a leading underscore), like everything the plugin writes
	 * about a page rather than for it. They used to be plain
	 * living_handbook_source and living_handbook_markdown_source, which put them
	 * in the Custom Fields box of every handbook page: switching the source from
	 * GitHub to WordPress there silently stopped the sync, and setting it the
	 * other way round handed a hand-written page to the next sync. They are not
	 * in the REST API, and writing them takes edit_post and upload_files, see
	 * register_meta().
	 */
	public const META_SOURCE = '_living_handbook_source';

	/**
	 * The Markdown source URL of a GitHub page, normalized to its raw form.
	 */
	public const META_URL = '_living_handbook_source_url';

	/**
	 * Source value of a page written and edited in WordPress (the default).
	 */
	public const SOURCE_WORDPRESS = 'wordpress';

	/**
	 * Source value of a page pulled from a Markdown file on GitHub.
	 */
	public const SOURCE_GITHUB = 'github';

	/**
	 * Option that decides whether uninstall removes all handbook content.
	 */
	public const OPTION_UNINSTALL = 'living_handbook_uninstall_content';

	/**
	 * The result of a page's last sync, as the source box shows it.
	 */
	public const META_STATUS = '_living_handbook_sync_status';

	/**
	 * Set to "1" on a page whose last sync failed, so the notice can list it.
	 */
	public const META_ERROR = '_living_handbook_sync_error';

	/**
	 * Marks a page that stands for a repository folder with no Markdown file of
	 * its own, so a second import finds it again instead of creating another.
	 */
	public const META_FOLDER = '_living_handbook_github_folder';

	/**
	 * Marks a page that came from the bundled app handbook. Its editor is locked
	 * like a GitHub page: the content is managed, and a re-load replaces it, so
	 * editing here would only be lost on the next load.
	 */
	public const META_APP = '_living_handbook_app_handbook';

	/**
	 * Whether pages are currently being created by a multi-page import.
	 *
	 * While that is true, a link whose target does not exist yet is left as it
	 * is instead of being turned into text: the target may be further down the
	 * work list. The closing pass, which runs when every page is there, decides.
	 *
	 * @var bool
	 */
	private static bool $defer_links = false;

	/**
	 * Option that holds the scheduled sync's lock: the holder's token, with the
	 * time it was taken (see Support\Lock).
	 */
	public const OPTION_SYNC_LOCK = 'living_handbook_sync_lock';

	/**
	 * After how many seconds a lock counts as abandoned.
	 *
	 * A run that died without releasing it must not stop the sync for good,
	 * but a run that is only slow must not be joined by a second one. A batch
	 * is CRON_BATCH pages, each one request for the Markdown and one per image,
	 * every request with a 15-second timeout that counts wall time, not PHP's
	 * execution time. Twenty pages with ten images each, every request running
	 * into its timeout, is 20 x 11 x 15 s = 3300 s. Nothing caps the images of
	 * a page, so a run can take longer than that. An hour also costs
	 * little when a run did die: the shortest recurring schedule is hourly, so
	 * the sync loses at most one turn. A slower run than that is joined by the
	 * next one but keeps working, and it no longer releases the newcomer's lock
	 * (see Support\Lock).
	 */
	private const SYNC_LOCK_TTL = HOUR_IN_SECONDS;

	/**
	 * Hosts a Markdown source may be fetched from (guards against SSRF).
	 */
	private const ALLOWED_HOSTS = array( 'raw.githubusercontent.com' );

	/**
	 * Maximum number of GitHub pages the scheduled sync pulls per run.
	 */
	private const CRON_BATCH = 20;

	/**
	 * Guard against recursion while sync_page or a finalize pass writes the post.
	 *
	 * @var bool
	 */
	private static bool $is_syncing = false;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		$admin = new SourceAdmin( $this );
		add_action( 'init', array( $admin, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( $admin, 'add_meta_box' ) );
		add_action( 'save_post_' . Handbook::POST_TYPE, array( $admin, 'save_meta' ) );
		add_action( 'load-post.php', array( $admin, 'maybe_lock_editor' ) );
		add_action( 'admin_notices', array( $admin, 'locked_notice' ) );
		add_action( 'admin_notices', array( $admin, 'sync_error_notice' ) );
		add_action( 'admin_post_living_handbook_git_sync_now', array( $admin, 'sync_now' ) );
		add_action( SyncSchedule::CRON_HOOK, array( $this, 'run_sync' ) );
		// One-off follow-up runs of a large sync use their own hook, so the guard
		// in run_sync() can tell them apart from the recurring event.
		add_action( SyncSchedule::CRON_HOOK . '_continue', array( $this, 'run_sync' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );
		add_filter( 'manage_' . Handbook::POST_TYPE . '_posts_columns', array( $admin, 'add_column' ) );
		add_action( 'manage_' . Handbook::POST_TYPE . '_posts_custom_column', array( $admin, 'render_column' ), 10, 2 );
		// Priority 20, in the order of the list columns: after Maintenance's
		// handbook and taxonomy filters (priority 10) and its review status
		// filter (15).
		add_action( 'restrict_manage_posts', array( $admin, 'source_filter_dropdown' ), 20 );
		// filter_by_source() merges with any existing meta_query instead of
		// overwriting it, so the source filter coexists with other list filters.
		add_action( 'pre_get_posts', array( $admin, 'filter_by_source' ), 20 );
	}

	/**
	 * Sets whether the links of a page that is being written are resolved at
	 * once or left for the end of a folder import.
	 *
	 * A folder import creates its pages one by one; a link to a page that does
	 * not exist yet cannot be resolved while the first one is written. The
	 * import defers the links and resolves them once every page exists.
	 *
	 * @since 0.83.0
	 *
	 * @param bool $defer True while a folder import runs.
	 * @return void
	 */
	public static function defer_links( bool $defer ): void {
		self::$defer_links = $defer;
	}

	/**
	 * Returns whether the plugin itself is writing a synced page right now.
	 *
	 * The save hook of the editor runs for that write too; it must not take it
	 * for an edit by a person and pull the page again.
	 *
	 * @since 0.83.0
	 *
	 * @return bool
	 */
	public static function is_syncing(): bool {
		return self::$is_syncing;
	}

	/**
	 * Marks the start or the end of a write by the plugin itself.
	 *
	 * @since 0.83.0
	 *
	 * @param bool $syncing True before the write, false after it.
	 * @return void
	 */
	public static function set_syncing( bool $syncing ): void {
		self::$is_syncing = $syncing;
	}

	/**
	 * Turns a github.com blob URL into a raw.githubusercontent.com URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		if ( 1 === preg_match( '#^https?://github\.com/([^/]+)/([^/]+)/blob/(.+)$#', $url, $matches ) ) {
			return 'https://raw.githubusercontent.com/' . $matches[1] . '/' . $matches[2] . '/' . $matches[3];
		}
		return $url;
	}

	/**
	 * Whether a (normalized) source URL is safe to fetch: https, and a host on
	 * the allowlist. The scheme is checked so a plain-text http URL cannot be
	 * fetched and tampered with in transit.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_allowed_source( string $url ): bool {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( 'https' !== $scheme ) {
			return false;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) ) {
			return false;
		}

		/**
		 * Filters the hosts a Markdown source may be fetched from.
		 *
		 * @since 0.12.0
		 *
		 * @param string[] $hosts Allowed host names.
		 */
		$allowed = apply_filters( 'living_handbook_sync_allowed_hosts', self::ALLOWED_HOSTS );

		return in_array( strtolower( $host ), array_map( 'strtolower', (array) $allowed ), true );
	}

	/**
	 * Creates a locked GitHub page from a source URL and pulls it once, or refreshes
	 * the existing page for that URL on a re-import.
	 *
	 * The slug is taken from the source file name so that internal .md links,
	 * which reference other pages by file name, resolve to these pages. A folder
	 * import overrides it for an index or README file, where the file name is not
	 * a useful slug, with the folder name.
	 *
	 * @param string $url           Markdown source URL (raw or blob).
	 * @param int    $handbook_id   Optional handbook term id.
	 * @param string $title         Optional fallback title (used until a heading is found).
	 * @param bool   $publish       Whether a newly created page is published rather than drafted.
	 * @param string $slug_override Slug to use instead of the one from the file name.
	 * @return int Post id, or 0 on failure.
	 */
	public function create_github_page( string $url, int $handbook_id = 0, string $title = '', bool $publish = false, string $slug_override = '' ): int {
		$url = self::normalize_url( $url );
		if ( '' === $url || ! self::is_allowed_source( $url ) ) {
			return 0;
		}
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$slug = '' !== $slug_override
			? sanitize_title( $slug_override )
			: sanitize_title( pathinfo( is_string( $path ) ? $path : $url, PATHINFO_FILENAME ) );

		// Re-import protection: if a page already tracks this source URL, refresh
		// it instead of creating a duplicate. But never refresh a page the
		// current user may not edit (the import asks for edit_posts and
		// upload_files, not edit_others_posts); create a
		// fresh page for this user instead.
		$post_id = self::find_by_meta( self::META_URL, $url, $handbook_id );
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			$post_id = 0;
		}
		$created_new = ( 0 === $post_id );
		if ( $created_new ) {
			$inserted = wp_insert_post(
				array(
					'post_type'   => Handbook::POST_TYPE,
					'post_status' => $publish ? 'publish' : 'draft',
					'post_title'  => '' !== $title ? $title : __( 'GitHub page', 'living-handbook' ),
					'post_name'   => $slug,
				),
				true
			);
			if ( is_wp_error( $inserted ) ) {
				return 0;
			}
			$post_id = (int) $inserted;
		}

		update_post_meta( $post_id, self::META_SOURCE, self::SOURCE_GITHUB );
		update_post_meta( $post_id, self::META_URL, $url );
		if ( 0 < $handbook_id ) {
			wp_set_object_terms( $post_id, array( $handbook_id ), Handbooks::TAXONOMY );
		}

		$this->sync_page( $post_id );

		// A wrong URL (a valid host but a missing file) only fails when the page
		// is fetched. For a page we just created, do not leave an empty draft
		// behind: delete it and report the failure to the import screen. An
		// existing page keeps its previous content on a failed refresh.
		if ( $created_new && '' !== (string) get_post_meta( $post_id, self::META_ERROR, true ) ) {
			wp_delete_post( $post_id, true );
			return 0;
		}

		return $post_id;
	}

	/**
	 * Finds an existing page by a meta value that ties it to its source, so a
	 * re-import refreshes it instead of creating a duplicate.
	 *
	 * Scoped to the target handbook when one is given: the same file loaded
	 * into two handbooks is two pages.
	 *
	 * @param string $meta_key    The key that ties the page to its source: the source URL
	 *                            of a GitHub page, the source path of a local one.
	 * @param string $value       The value to look for.
	 * @param int    $handbook_id Target handbook term id (0 for none).
	 * @return int Existing post id, or 0.
	 */
	public static function find_by_meta( string $meta_key, string $value, int $handbook_id ): int {
		$args = array(
			'post_type'      => Handbook::POST_TYPE,
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup per imported page, on a key only imported pages carry.
			'meta_value'     => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see meta_key.
		);
		if ( $handbook_id > 0 ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- narrows the lookup to one handbook.
				array(
					'taxonomy'         => Handbooks::TAXONOMY,
					'field'            => 'term_id',
					'terms'            => $handbook_id,
					'include_children' => false,
				),
			);
		}
		$found = get_posts( AccessController::internal( $args ) );
		return PostIds::first( $found );
	}

	/**
	 * Syncs GitHub-sourced pages in bounded batches, as the scheduled event.
	 *
	 * Each run pulls at most CRON_BATCH pages, advancing a stored offset so that,
	 * over several runs, every page is covered without one run fetching them all.
	 * When a batch leaves pages unsynced, a one-off follow-up event is scheduled
	 * a minute later, so a full pass does not wait for the next recurring tick.
	 *
	 * @return void
	 */
	public function run_sync(): void {
		// One run at a time. The recurring event, the follow-up event and a
		// request that triggers WP-Cron while another is still busy can all land
		// here together; up to 0.75.0 they ran side by side, read the same
		// offset, synced the same batch twice and sideloaded its images twice.
		$token = Lock::acquire( self::OPTION_SYNC_LOCK, self::SYNC_LOCK_TTL );
		if ( '' === $token ) {
			return;
		}

		try {
			$this->run_sync_locked();
		} finally {
			Lock::release( self::OPTION_SYNC_LOCK, $token );
		}
	}

	/**
	 * The body of a scheduled run, while it holds the lock.
	 *
	 * @return void
	 */
	private function run_sync_locked(): void {
		// An import that was started and then abandoned leaves its downloaded
		// archive behind: nothing tells the plugin the browser has gone away. The
		// scheduled run is where those are collected.
		ArchiveSource::cleanup_stale();

		$ids = get_posts(
			AccessController::internal(
				array(
					'post_type'      => Handbook::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_key'       => self::META_SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the scheduled sync lists its pages once per run.
					'meta_value'     => self::SOURCE_GITHUB, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see meta_key.
				)
			)
		);

		$total = count( $ids );
		if ( 0 === $total ) {
			delete_option( SyncSchedule::OPTION_CRON_OFFSET );
			return;
		}

		$offset = (int) get_option( SyncSchedule::OPTION_CRON_OFFSET, 0 );
		if ( $offset >= $total ) {
			$offset = 0;
		}

		$batch = array_slice( $ids, $offset, self::CRON_BATCH );
		$done  = array();
		foreach ( PostIds::of( $batch ) as $id ) {
			$this->sync_page( $id );
			$done[] = $id;
		}
		Postprocessor::finalize( $done );

		$next = $offset + self::CRON_BATCH;
		if ( $next < $total ) {
			update_option( SyncSchedule::OPTION_CRON_OFFSET, $next );
			if ( false === wp_next_scheduled( SyncSchedule::CRON_HOOK . '_continue' ) ) {
				wp_schedule_single_event( time() + 60, SyncSchedule::CRON_HOOK . '_continue' );
			}
		} else {
			update_option( SyncSchedule::OPTION_CRON_OFFSET, 0 );
			// The pass is complete: the handbooks whose version follows a GitHub
			// tag look for a new one, once per pass and after the pages, so the
			// content of a new tag starts its edition at 0.
			HandbookVersion::refresh_tags();
		}
	}

	/**
	 * Pull one page from its Markdown source, store the HTML, and apply transport.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public function sync_page( int $post_id ): void {
		if ( $post_id <= 0 ) {
			return;
		}
		if ( self::$is_syncing ) {
			return;
		}
		if ( ! MarkdownConverter::available() ) {
			$this->set_sync_error( $post_id, __( 'Error: CommonMark is not installed.', 'living-handbook' ) );
			return;
		}
		$url = (string) get_post_meta( $post_id, self::META_URL, true );
		if ( '' === $url ) {
			return;
		}
		if ( ! self::is_allowed_source( $url ) ) {
			$this->set_sync_error( $post_id, __( 'Error: source host not allowed.', 'living-handbook' ) );
			return;
		}

		// During a folder import the whole repository is already downloaded, so
		// the file is read from the archive instead of fetched again. The host
		// check above still applies: the archive only answers for the repository
		// the import is running on.
		$markdown = CurrentArchive::contents( $url );

		if ( null === $markdown ) {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 15,
					'redirection'         => 0,
					'limit_response_size' => 5 * MB_IN_BYTES,
				)
			);
			RateLimit::note( $response );

			if ( is_wp_error( $response ) ) {
				/* translators: %s: error message from the HTTP request. */
				$this->set_sync_error( $post_id, sprintf( __( 'Error: %s', 'living-handbook' ), $response->get_error_message() ) );
				return;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				/* translators: %d: HTTP status code. */
				$this->set_sync_error( $post_id, sprintf( __( 'Error: HTTP %d', 'living-handbook' ), $code ) );
				return;
			}
			$markdown = (string) wp_remote_retrieve_body( $response );
		}

		// Bring the images the page references along: fetch each one from the
		// repository and sideload it, so a relative link like ../assets/x.svg
		// points at the media library instead of a path that 404s on the site.
		$image_map = $this->github_image_map( $markdown, $url, $post_id );

		if ( ! $this->render_markdown_into_post( $post_id, $markdown, $image_map ) ) {
			$this->set_sync_error( $post_id, __( 'Error: the Markdown could not be converted.', 'living-handbook' ) );
			return;
		}

		update_post_meta( $post_id, Metadata::UPDATED, current_time( 'Y-m-d' ) );
		delete_post_meta( $post_id, self::META_ERROR );
		$this->set_status(
			$post_id,
			sprintf(
				/* translators: %s: date and time of the successful sync. */
				__( 'OK %s', 'living-handbook' ),
				current_time( 'Y-m-d H:i' )
			)
		);
	}

	/**
	 * Convert a Markdown string and store it as the page's content, title,
	 * transport metadata and resolved internal links. Shared by the GitHub sync
	 * (Markdown fetched over HTTP) and the bundled app-handbook import (Markdown
	 * read from disk), so both render a page the same way. The image map maps a
	 * file name to a media URL, so the converter can point relative image
	 * references at the sideloaded copies.
	 *
	 * @param int                   $post_id   Post id.
	 * @param string                $markdown  Markdown source.
	 * @param array<string, string> $image_map File name to media URL.
	 * @return bool False when the Markdown could not be converted; the page is
	 *              left as it was.
	 */
	public function render_markdown_into_post( int $post_id, string $markdown, array $image_map = array() ): bool {
		// The converter is a library, and a library can throw: on input it does
		// not accept, or because it is missing altogether. Up to 0.82.0 nothing
		// caught that. A page created a moment earlier stayed behind, published
		// and empty, under its placeholder title, and a scheduled sync ended at
		// the first such page.
		try {
			$result = ( new MarkdownConverter() )->convert( $markdown, $image_map );
		} catch ( \Throwable $e ) {
			return false;
		}
		$html = $this->mermaid_to_html( (string) $result['html'] );
		// The HTML came from outside the editor; strip anything unsafe before it
		// is stored.
		$html = HtmlSanitizer::clean( $html );

		$update = array(
			'ID'           => $post_id,
			'post_content' => (string) wp_slash( $html ),
		);
		$title  = (string) $result['title'];
		if ( '' !== $title ) {
			$update['post_title'] = $title;
		}

		// The guard comes down however the write ends. Up to 0.75.1 a write that
		// threw left it up, and every later save and sync in the request
		// returned without doing anything.
		self::$is_syncing = true;
		try {
			wp_update_post( $update );
			Postprocessor::apply_transport( $post_id, (array) $result['transport'] );
			// Re-rendering brings the internal .md links back raw, so resolve them
			// to their pages again. While an import is still creating pages, a link
			// with no target is left alone rather than turned into text: its page
			// may be two entries further down the work list, and the closing pass
			// is what decides. See Postprocessor::convert_md_links().
			Postprocessor::convert_md_links( $post_id, ! self::$defer_links );
		} finally {
			self::$is_syncing = false;
		}

		return true;
	}

	/**
	 * Build the image map for a GitHub page: for each image the Markdown
	 * references by a relative path, resolve it against the page's source URL,
	 * fetch it from the repository and sideload it into the media library. The map
	 * is keyed by file name, which is how the converter rewrites the image
	 * sources. Sideloading dedupes by file name and content, so a shared image is
	 * stored once and a later sync reuses it instead of piling up copies. An image
	 * that cannot be fetched is skipped, and its reference is left untouched.
	 *
	 * @param string $markdown   The page Markdown.
	 * @param string $source_url The page's raw Markdown source URL.
	 * @param int    $post_id    The page, so its images attach to it.
	 * @return array<string, string> File name to media URL.
	 */
	private function github_image_map( string $markdown, string $source_url, int $post_id ): array {
		$map = array();
		foreach ( ImageRefs::extract( $markdown ) as $ref ) {
			$name = basename( (string) preg_replace( '/[?#].*$/', '', $ref ) );
			if ( '' === $name || isset( $map[ $name ] ) ) {
				continue;
			}
			$image_url = FolderPlan::resolve_relative_url( $source_url, $ref );
			if ( '' === $image_url || ! self::is_allowed_source( $image_url ) ) {
				continue;
			}
			// From the archive during a folder import, over HTTP otherwise. Images
			// are the larger half of the request count: a page with ten images is
			// eleven requests, and the archive turns all of them into none.
			$data = CurrentArchive::contents( $image_url );

			if ( null === $data ) {
				$response = wp_safe_remote_get(
					$image_url,
					array(
						'timeout'             => 15,
						'redirection'         => 0,
						'limit_response_size' => 5 * MB_IN_BYTES,
					)
				);
				RateLimit::note( $response );
				if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
					continue;
				}
				$data = (string) wp_remote_retrieve_body( $response );
			}

			if ( '' === $data ) {
				continue;
			}
			$url = MediaSideload::sideload_image( $name, $data, $post_id );
			if ( '' !== $url ) {
				$map[ $name ] = $url;
			}
		}
		return $map;
	}

	/**
	 * Record the last sync result for display in the meta box.
	 *
	 * @param int    $post_id Post id.
	 * @param string $message Message.
	 * @return void
	 */
	private function set_status( int $post_id, string $message ): void {
		update_post_meta( $post_id, self::META_STATUS, $message );
	}

	/**
	 * Record a sync error: store the message and flag the page so the admin
	 * notice can list it.
	 *
	 * @param int    $post_id Post id.
	 * @param string $message Error message.
	 * @return void
	 */
	public function set_sync_error( int $post_id, string $message ): void {
		$this->set_status( $post_id, $message );
		update_post_meta( $post_id, self::META_ERROR, '1' );
	}

	/**
	 * Turn Mermaid code fences into mermaid.js containers.
	 *
	 * Mermaid's own accessibility directives travel into the two attributes the
	 * block and the viewer already read. Without them the accessible label falls
	 * back to the raw diagram source, which describes nothing: a screen reader
	 * gets "graph TD; A-->B" instead of what the picture says.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function mermaid_to_html( string $html ): string {
		return (string) preg_replace_callback(
			'#<pre><code class="language-mermaid">(.*?)</code></pre>#s',
			static function ( array $matches ): string {
				$code = (string) $matches[1];
				$pre  = '<pre class="mermaid"';

				$directives = array(
					'accTitle' => 'data-title',
					'accDescr' => 'data-description',
				);
				foreach ( $directives as $directive => $attribute ) {
					if ( ! preg_match( '/^\s*' . $directive . '\s*:\s*(.+)$/mi', $code, $found ) ) {
						continue;
					}
					$value = trim( html_entity_decode( $found[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					if ( '' !== $value ) {
						$pre .= ' ' . $attribute . '="' . esc_attr( $value ) . '"';
					}
				}

				return $pre . '>' . $code . '</pre>';
			},
			$html
		);
	}

	/**
	 * Loads mermaid.js on the frontend for a handbook page whose stored HTML
	 * contains a Mermaid diagram. This covers any page rendered from Markdown to
	 * HTML, a GitHub-synced page as well as one from the bundled app handbook; the
	 * plugin's Mermaid block loads the library itself, so it is not handled here.
	 *
	 * @return void
	 */
	public function enqueue_frontend(): void {
		if ( ! is_singular( Handbook::POST_TYPE ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( false === strpos( (string) $post->post_content, 'class="mermaid"' ) ) {
			return;
		}
		wp_enqueue_script( 'living-handbook-mermaid-view' );
	}
}
