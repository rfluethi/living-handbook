<?php
/**
 * REST routes of the Markdown import.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Import;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Git\FolderImport;
use LivingHandbook\Git\GitSync;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Support\PostIds;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The REST routes of the Markdown import: convert a pasted draft, import a
 * ZIP or a GitHub URL, create or refresh one page, and the finalize pass.
 *
 * The endpoints need edit_posts (the ZIP route upload_files instead, the GitHub
 * route both), which a Contributor has, so every write is additionally checked
 * against the concrete post: a re-import only refreshes a page the current
 * user may edit, and the finalize pass only touches handbook pages the user
 * may edit. This stops a Contributor from overwriting another author's
 * published page through a re-import match.
 *
 * A re-import of the same structured source refreshes the matching pages instead
 * of creating duplicates: a page carrying a source path (folder and MkDocs
 * imports) is matched by that path, and a file-based import into a chosen
 * handbook is matched by slug within that handbook. A one-off pasted draft
 * always creates a new page.
 *
 * Moved out of MarkdownImportPage in 0.84.0, unchanged.
 *
 * @since 0.84.0
 */
final class ImportRoutes {

	/**
	 * Registers the REST routes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'living-handbook/v1',
			'/convert',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'convert_callback' ),
				'permission_callback' => array( MarkdownImportPage::class, 'can_import' ),
				'args'                => array(
					'markdown' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'living-handbook/v1',
			'/import-zip',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'import_zip_callback' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'upload_files' );
				},
				// The archive arrives as the file field "zip", which the REST
				// argument schema does not describe; the callback checks it.
				'args'                => array(),
			)
		);
		register_rest_route(
			'living-handbook/v1',
			'/import-github',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'import_github_callback' ),
				// upload_files as well, like the ZIP route: a GitHub import puts
				// every image the pages reference into the media library, and a
				// user who may not upload should not be able to do it this way.
				'permission_callback' => static function (): bool {
					return MarkdownImportPage::can_import() && current_user_can( 'upload_files' );
				},
				// Since 0.83.0 every route says what it takes. The callbacks
				// still clean each value themselves: the schema turns a value of
				// the wrong type into a 400 before they run, it does not replace
				// their checks.
				'args'                => array(
					'url'          => array(
						'description' => __( 'Address of a repository folder or a Markdown file on GitHub.', 'living-handbook' ),
						'type'        => 'string',
					),
					'title'        => array(
						'description' => __( 'Title of the page a single file becomes.', 'living-handbook' ),
						'type'        => 'string',
					),
					'handbook'     => array(
						'description' => __( 'Handbook to import into (term id), 0 for none.', 'living-handbook' ),
						'type'        => 'integer',
						'minimum'     => 0,
					),
					'job'          => array(
						'description' => __( 'Id of a folder import that is being continued.', 'living-handbook' ),
						'type'        => 'string',
					),
					'app_handbook' => array(
						'description' => __( 'Load the user manual of the plugin.', 'living-handbook' ),
						'type'        => array( 'boolean', 'integer' ),
					),
					'app_entry'    => array(
						'description' => __( 'Which part of the user manual to load.', 'living-handbook' ),
						'type'        => 'string',
					),
					'keep_source'  => array(
						'description' => __( 'Keep the pages tied to their GitHub source.', 'living-handbook' ),
						'type'        => array( 'boolean', 'integer' ),
					),
				),
			)
		);
		register_rest_route(
			'living-handbook/v1',
			'/create',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_callback' ),
				'permission_callback' => array( MarkdownImportPage::class, 'can_import' ),
				'args'                => array(
					'title'      => array(
						'description' => __( 'Page title.', 'living-handbook' ),
						'type'        => 'string',
					),
					'content'    => array(
						'description' => __( 'Page content, block markup.', 'living-handbook' ),
						'type'        => 'string',
					),
					'slug'       => array(
						'description' => __( 'Slug, empty to derive it from the title.', 'living-handbook' ),
						'type'        => 'string',
					),
					'handbook'   => array(
						'description' => __( 'Handbook (term id), 0 for none.', 'living-handbook' ),
						'type'        => 'integer',
						'minimum'     => 0,
					),
					'transport'  => array(
						'description' => __( 'Fields read from the transport block and the front matter.', 'living-handbook' ),
						'type'        => 'object',
					),
					'parent'     => array(
						'description' => __( 'Parent page id, 0 for the top level.', 'living-handbook' ),
						'type'        => 'integer',
						'minimum'     => 0,
					),
					'sourcePath' => array(
						'description' => __( 'Path of the source file within the import.', 'living-handbook' ),
						'type'        => 'string',
					),
					'order'      => array(
						'description' => __( 'Position among the pages of the same parent.', 'living-handbook' ),
						'type'        => 'integer',
					),
				),
			)
		);
		register_rest_route(
			'living-handbook/v1',
			'/finalize',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'finalize_callback' ),
				'permission_callback' => array( MarkdownImportPage::class, 'can_import' ),
				'args'                => array(
					'ids' => array(
						'description' => __( 'Ids of the pages just created, whose internal links are to be resolved.', 'living-handbook' ),
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
					),
				),
			)
		);
	}

	/**
	 * An operation-level import error as a WP_Error, which the REST server turns
	 * into a 4xx/5xx response and apiFetch turns into a rejected promise. Used for
	 * failures that abort a whole import (not per-page failures, which stay a data
	 * field so a batch can list them and continue).
	 *
	 * @param string $message Human-readable message.
	 * @param int    $status  HTTP status code.
	 * @return WP_Error
	 */
	private static function import_error( string $message, int $status = 400 ): WP_Error {
		return new WP_Error( 'living_handbook_import', $message, array( 'status' => $status ) );
	}

	/**
	 * The error for an import into a handbook the user may not read: whoever
	 * may not read it may not write into it either.
	 *
	 * @return WP_Error
	 */
	private static function handbook_refused(): WP_Error {
		return self::import_error( __( 'You are not allowed to import into this handbook.', 'living-handbook' ), 403 );
	}

	/**
	 * The "CommonMark is missing" operation error, shared by the callbacks.
	 *
	 * @return WP_Error
	 */
	private static function no_commonmark(): WP_Error {
		return self::import_error( __( 'CommonMark is not installed. Run: composer require league/commonmark', 'living-handbook' ), 501 );
	}

	/**
	 * Converts one pasted Markdown draft (REST callback).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	public function convert_callback( WP_REST_Request $request ) {
		if ( ! MarkdownConverter::available() ) {
			return self::no_commonmark();
		}
		try {
			return ( new MarkdownConverter() )->convert( (string) $request->get_param( 'markdown' ) );
		} catch ( \Throwable $e ) {
			return self::import_error( __( 'The Markdown could not be converted.', 'living-handbook' ), 422 );
		}
	}

	/**
	 * Unpacks a ZIP (REST callback). With a mkdocs.yml it returns the nav-ordered
	 * page specs; otherwise it returns each Markdown file as a flat page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	public function import_zip_callback( WP_REST_Request $request ) {
		if ( ! MarkdownConverter::available() ) {
			return self::no_commonmark();
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::import_error( __( 'ZipArchive is not available on the server.', 'living-handbook' ), 501 );
		}

		$params = $request->get_file_params();
		$tmp    = ( isset( $params['zip']['tmp_name'] ) && is_string( $params['zip']['tmp_name'] ) ) ? $params['zip']['tmp_name'] : '';
		// is_uploaded_file(): the same guard the bundle import uses, so a path
		// that did not come from a real upload cannot be read here.
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return self::import_error( __( 'No ZIP file received.', 'living-handbook' ) );
		}

		$read = ZipReader::read_zip( $tmp );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$markdown_files = $read['markdown'];
		$image_files    = $read['images'];
		$mkdocs_yaml    = $read['mkdocs'];

		$notes = array();
		if ( array() !== $read['skipped'] ) {
			$notes[] = sprintf(
				/* translators: 1: size limit in whole megabytes, 2: list of file paths in the ZIP. */
				_n(
					'This file in the ZIP is larger than %1$d MB and was left out: %2$s.',
					'These files in the ZIP are larger than %1$d MB each and were left out: %2$s.',
					count( $read['skipped'] ),
					'living-handbook'
				),
				(int) round( ZipReader::ZIP_MAX_FILE_BYTES / MB_IN_BYTES ),
				wp_sprintf( '%l', $read['skipped'] )
			);
		}
		if ( empty( $markdown_files ) ) {
			// A ZIP whose only Markdown was too large says so, not just "none".
			return self::import_error( implode( ' ', array_merge( array( __( 'No .md files found in the ZIP.', 'living-handbook' ) ), $notes ) ) );
		}

		$image_map = array();
		foreach ( $image_files as $file_name => $data ) {
			$url = MediaSideload::sideload_image( $file_name, $data );
			if ( '' !== $url ) {
				$image_map[ $file_name ] = $url;
			}
		}

		if ( '' !== $mkdocs_yaml && MkDocsImport::available() ) {
			try {
				$specs = MkDocsImport::build_specs( $mkdocs_yaml, $markdown_files, $image_map, new MarkdownConverter(), $notes );
			} catch ( \Throwable $e ) {
				// A page the library refuses: fall back to the plain import below,
				// which leaves that one file out and says so.
				$specs   = array();
				$notes[] = __( 'The structure of the mkdocs.yml could not be applied, because one of its pages could not be converted. The pages were imported without it.', 'living-handbook' );
			}
			if ( ! empty( $specs ) ) {
				return array(
					'mode'   => 'mkdocs',
					'pages'  => $specs,
					'images' => count( $image_map ),
					'notes'  => $notes,
				);
			}
		} elseif ( '' !== $mkdocs_yaml ) {
			$notes[] = __( 'The ZIP carries a mkdocs.yml, but this server has no YAML reader, so its structure could not be applied. Each page takes its first heading as its title, or its file name when it has none.', 'living-handbook' );
		}

		$converter = new MarkdownConverter();
		$out       = array();
		foreach ( $markdown_files as $path => $markdown ) {
			$file_name = basename( $path );
			try {
				$result = $converter->convert( $markdown, $image_map );
			} catch ( \Throwable $e ) {
				// One file the library refuses must not cost the whole archive.
				/* translators: %s: file name. */
				$notes[] = sprintf( __( '%s could not be converted and was left out.', 'living-handbook' ), $file_name );
				continue;
			}
			$transport = (array) $result['transport'];
			$slug      = ( isset( $transport['slug'] ) && '' !== (string) $transport['slug'] )
				? sanitize_title( (string) $transport['slug'] )
				: sanitize_title( pathinfo( $file_name, PATHINFO_FILENAME ) );
			$out[]     = array(
				'name'      => $file_name,
				'slug'      => $slug,
				'title'     => '' !== $result['title'] ? $result['title'] : $slug,
				'html'      => $result['html'],
				'transport' => $result['transport'],
			);
		}

		return array(
			'files'  => $out,
			'images' => count( $image_map ),
			'notes'  => $notes,
		);
	}

	/**
	 * Creates locked GitHub pages from a file URL or a folder URL (REST callback).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	public function import_github_callback( WP_REST_Request $request ) {
		if ( ! MarkdownConverter::available() ) {
			return self::no_commonmark();
		}
		$handbook_id = absint( $request->get_param( 'handbook' ) );
		if ( $handbook_id > 0 && ! AccessController::may_use_handbook( $handbook_id ) ) {
			return self::handbook_refused();
		}

		// The app handbook loads from the bundled folder (or a GitHub override, via
		// the filter), published straight away, through its own path. It needs no
		// URL from the browser.
		if ( (bool) $request->get_param( 'app_handbook' ) ) {
			// This path publishes its pages straight away, so it needs more than
			// the route's edit_posts: a contributor may not publish. Gated like
			// the bundle import and export, which also write a whole handbook.
			if ( ! current_user_can( 'edit_others_posts' ) ) {
				return new WP_Error(
					'living_handbook_forbidden',
					__( 'You are not allowed to load the app handbook.', 'living-handbook' ),
					array( 'status' => 403 )
				);
			}
			$key = sanitize_key( (string) $request->get_param( 'app_entry' ) );
			// "keep_source" is the checkbox, so its absence means the old
			// behaviour: tied to the shipped copy, refreshed by a later load.
			$keep = null === $request->get_param( 'keep_source' ) || (bool) $request->get_param( 'keep_source' );

			return AppHandbook::load( $handbook_id, $key, $keep );
		}

		$git    = new GitSync();
		$folder = new FolderImport( $git );

		// A folder import that ran out of time comes back with a job id, and is
		// carried on here. The saved job knows its own URL and target, so nothing
		// else is read from the request: an import cannot be redirected somewhere
		// else halfway through.
		$job = (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $request->get_param( 'job' ) );
		if ( '' !== $job ) {
			return $folder->import_folder( '', 0, false, $job );
		}

		$url = trim( (string) $request->get_param( 'url' ) );
		if ( '' === $url ) {
			return self::import_error( __( 'No GitHub URL given.', 'living-handbook' ) );
		}
		$title = sanitize_text_field( (string) $request->get_param( 'title' ) );

		// A manual GitHub import stays a draft for review.
		if ( false !== strpos( $url, '/tree/' ) ) {
			return $folder->import_folder( $url, $handbook_id, false );
		}

		$post_id = $git->create_github_page( $url, $handbook_id, $title, false );
		if ( 0 === $post_id ) {
			return self::import_error( __( 'Could not create the page. Check the URL.', 'living-handbook' ) );
		}
		Postprocessor::finalize( array( $post_id ) );
		return array(
			'pages' => array(
				array(
					'id'      => $post_id,
					'title'   => get_the_title( $post_id ),
					'editUrl' => add_query_arg(
						array(
							'post'   => $post_id,
							'action' => 'edit',
						),
						admin_url( 'post.php' )
					),
				),
			),
		);
	}

	/**
	 * Creates one handbook draft from converted block content, or refreshes the
	 * matching page on a re-import (REST callback).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function create_callback( WP_REST_Request $request ): array {
		$title = sanitize_text_field( (string) $request->get_param( 'title' ) );
		// The browser converted the HTML to blocks and posts it back here, so this
		// is the write path and it sanitizes for itself: a caller can skip /convert
		// and post arbitrary markup straight to this endpoint.
		$content     = HtmlSanitizer::clean_blocks( (string) $request->get_param( 'content' ) );
		$handbook_id = absint( $request->get_param( 'handbook' ) );
		if ( $handbook_id > 0 && ! AccessController::may_use_handbook( $handbook_id ) ) {
			return array( 'error' => self::handbook_refused()->get_error_message() );
		}
		$transport     = (array) $request->get_param( 'transport' );
		$parent        = self::allowed_parent( absint( $request->get_param( 'parent' ) ) );
		$source_path   = sanitize_text_field( (string) $request->get_param( 'sourcePath' ) );
		$explicit_slug = sanitize_title( (string) $request->get_param( 'slug' ) );
		$slug          = $explicit_slug;

		// A "Slug:" line in the transport block is authoritative, so an area
		// start page keeps its intended URL.
		if ( isset( $transport['slug'] ) && '' !== (string) $transport['slug'] ) {
			$slug = sanitize_title( (string) $transport['slug'] );
		}

		if ( '' === $slug && '' !== $source_path ) {
			$path = (string) preg_replace( '/\.md$/i', '', $source_path );
			// Section start pages are index.md or README.md; take the folder
			// name, not the file name, so the slug is not "...-index".
			$path = (string) preg_replace( '#(^|/)(index|readme)$#i', '', $path );
			$slug = sanitize_title( str_replace( '/', '-', $path ) );
		}
		if ( '' === $title ) {
			$title = '' !== $slug ? $slug : __( 'Imported page', 'living-handbook' );
		}
		if ( '' === $slug ) {
			$slug = sanitize_title( $title );
		}

		// Drop a leading heading or paragraph that only repeats the page title,
		// so the page does not show its title twice.
		$content = self::strip_leading_title_repeat( $content, $title );

		// Re-import protection: refresh the matching page instead of creating a
		// duplicate. A stored source path (folder and MkDocs imports) is matched
		// by path; a file-based import (an explicit slug) into a chosen handbook
		// is matched by slug within that handbook. A pasted draft, which carries
		// neither, always creates a new page.
		// The lookup is scoped to the handbook the page will end up in, which is
		// the one the transport block names when it names one: that is what
		// apply_transport() assigns below. Scoped to the screen's choice instead,
		// a file that moves itself into another handbook was looked for in the
		// wrong one, and two sources sharing a path like "index.md" met.
		$target_handbook  = Postprocessor::transport_handbook( $transport, $handbook_id );
		$allow_slug_match = '' !== $explicit_slug && $target_handbook > 0;
		$existing_id      = self::find_existing_page( $slug, $source_path, $target_handbook, $allow_slug_match );

		// Never let a re-import overwrite a page the current user may not edit.
		// The endpoints only require edit_posts, which a Contributor has, so a
		// match on someone else's published page must not become an update.
		// Fall back to creating a fresh page for this user instead.
		if ( $existing_id > 0 && ! current_user_can( 'edit_post', $existing_id ) ) {
			$existing_id = 0;
		}

		// wp_insert_post expects slashed data and unslashes it; slash the block
		// markup so escape sequences like \n and > survive.
		$data = array(
			'post_type'    => Handbook::POST_TYPE,
			'post_title'   => $title,
			'post_parent'  => $parent,
			'post_content' => (string) wp_slash( $content ),
		);

		if ( $existing_id > 0 ) {
			// Keep the existing slug and publication status so URLs and
			// visibility stay stable across re-imports.
			$data['ID'] = $existing_id;
			$result     = wp_update_post( $data, true );
		} else {
			$data['post_status'] = 'draft';
			$data['post_name']   = $slug;
			$result              = wp_insert_post( $data, true );
		}
		if ( is_wp_error( $result ) ) {
			return array( 'error' => $result->get_error_message() );
		}
		$post_id = (int) $result;

		Postprocessor::apply_transport( $post_id, $transport, $handbook_id );

		if ( '' !== $source_path ) {
			update_post_meta( $post_id, Postprocessor::META_SOURCE_PATH, $source_path );
		}
		if ( null !== $request->get_param( 'order' ) ) {
			wp_update_post(
				array(
					'ID'         => $post_id,
					'menu_order' => absint( $request->get_param( 'order' ) ),
				)
			);
		}

		return array(
			'id'         => $post_id,
			'sourcePath' => $source_path,
			'updated'    => $existing_id > 0,
			'editUrl'    => add_query_arg(
				array(
					'post'   => $post_id,
					'action' => 'edit',
				),
				admin_url( 'post.php' )
			),
		);
	}

	/**
	 * The parent a new or refreshed page may be put under, or 0.
	 *
	 * The route needs only edit_posts, and the parent came straight from the
	 * request: a contributor could hang a page under any post on the site, a
	 * private page or another author's, and so into a handbook or a place in the
	 * navigation they have no say over. Only a handbook page the user may edit
	 * is accepted now; anything else makes the page a top-level one, which is
	 * what the import does when it has no parent to give.
	 *
	 * The parent can also come from the file itself, as an "Eltern-Seite" line
	 * in its transport block, which the finalize pass resolves by title. That
	 * way holds to the same rule, see Postprocessor::resolve_parent().
	 *
	 * @param int $parent_id Requested parent id.
	 * @return int
	 */
	private static function allowed_parent( int $parent_id ): int {
		if ( $parent_id <= 0 || Handbook::POST_TYPE !== get_post_type( $parent_id ) || ! current_user_can( 'edit_post', $parent_id ) ) {
			return 0;
		}
		return $parent_id;
	}

	/**
	 * Find an existing handbook page to refresh on a re-import.
	 *
	 * Matches first by the stored source path (the precise key for folder and
	 * MkDocs imports), then, if allowed, by slug within the chosen handbook.
	 * Returns 0 when nothing matches, so the caller creates a new page.
	 *
	 * @param string $slug             Intended slug.
	 * @param string $source_path      Source path from the import, if any.
	 * @param int    $handbook_id      Target handbook term ID (0 for none).
	 * @param bool   $allow_slug_match Whether a slug match is permitted.
	 * @return int Existing post ID, or 0.
	 */
	private static function find_existing_page( string $slug, string $source_path, int $handbook_id, bool $allow_slug_match ): int {
		$base = array(
			'post_type'      => Handbook::POST_TYPE,
			'post_status'    => HandbookImport::STATUSES,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);
		// The re-import guard has to find pages in every handbook, also the
		// internal ones, or a re-import creates duplicates instead of updating.
		$base = AccessController::internal( $base );
		if ( $handbook_id > 0 ) {
			// include_children off, like every other handbook query. A handbook's
			// pages are its own, not those of the handbooks below it; with the
			// default, an import into a parent handbook found and overwrote the
			// page of the same path in a child handbook.
			$base['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One lookup per imported page, scoped to its handbook.
				array(
					'taxonomy'         => Handbooks::TAXONOMY,
					'field'            => 'term_id',
					'terms'            => $handbook_id,
					'include_children' => false,
				),
			);
		}

		if ( '' !== $source_path ) {
			$by_path = get_posts(
				array_merge(
					$base,
					array(
						'meta_key'   => Postprocessor::META_SOURCE_PATH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The source path lives only in post meta.
						'meta_value' => $source_path, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See the meta key.
					)
				)
			);
			if ( ! empty( $by_path ) ) {
				return PostIds::first( $by_path );
			}
		}

		if ( $allow_slug_match && '' !== $slug ) {
			// post_name__in, not name: a "name" query is treated as a singular
			// lookup, and the handbook restriction in $base would then not apply,
			// so a page of the same slug in another handbook would match.
			$by_slug = get_posts( array_merge( $base, array( 'post_name__in' => array( $slug ) ) ) );
			if ( ! empty( $by_slug ) ) {
				return PostIds::first( $by_slug );
			}
		}

		return 0;
	}

	/**
	 * Strip a leading heading or paragraph whose text only repeats the page
	 * title, so the imported page does not show its title twice (once as the
	 * post title, once as the first line of the content). A leading numbering
	 * such as "01 " is ignored when comparing, so a nav title "01 Was ist ein
	 * Projekt?" matches a body line "Was ist ein Projekt?". Only the very first
	 * block is considered, and only when its whole text equals the title, so a
	 * real first heading or lead paragraph is left untouched.
	 *
	 * @param string $content Block markup content.
	 * @param string $title   Page title.
	 * @return string
	 */
	private static function strip_leading_title_repeat( string $content, string $title ): string {
		if ( '' === trim( $title ) ) {
			return $content;
		}
		if ( 1 !== preg_match( '/^\s*<!--\s*wp:(heading|paragraph)\b[^>]*-->\s*<(h[1-6]|p)[^>]*>(.*?)<\/\2>\s*<!--\s*\/wp:\1\s*-->\s*/is', $content, $found ) ) {
			return $content;
		}
		$first = self::normalize_heading( wp_strip_all_tags( $found[3] ) );
		if ( '' === $first || self::normalize_heading( $title ) !== $first ) {
			return $content;
		}
		return (string) substr( $content, strlen( $found[0] ) );
	}

	/**
	 * Normalise a heading or title for comparison: lower-case, drop a leading
	 * numbering prefix, strip punctuation, and collapse whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function normalize_heading( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = (string) mb_strtolower( trim( $text ) );
		$text = (string) preg_replace( '/^\d+[.\)]?\s+/', '', $text );
		$text = (string) preg_replace( '/[^\p{L}\p{N} ]+/u', '', $text );
		$text = (string) preg_replace( '/\s+/', ' ', $text );
		return trim( $text );
	}

	/**
	 * Resolves parents and converts internal .md links (REST callback).
	 *
	 * The ids are restricted to handbook pages the current user may edit, so a
	 * caller cannot use this to rewrite arbitrary posts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function finalize_callback( WP_REST_Request $request ): array {
		$ids = array();
		foreach ( array_map( 'absint', (array) $request->get_param( 'ids' ) ) as $id ) {
			if ( $id > 0 && Handbook::POST_TYPE === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
				$ids[] = $id;
			}
		}
		return array( 'converted' => Postprocessor::finalize( $ids ) );
	}
}
