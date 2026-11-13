<?php
/**
 * The import page: paste a draft, upload a ZIP, or link a GitHub page or folder.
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
use LivingHandbook\Support\Vendored;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_Term;
use ZipArchive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page and REST routes for importing Markdown into handbook pages. Pasted
 * drafts and ZIPs become editable block pages; a ZIP that carries a mkdocs.yml is
 * imported along its nav so the folder structure, titles, and order are kept. A
 * GitHub file URL creates one locked, synced page; a GitHub folder (tree) URL
 * creates one per Markdown file. Postprocessor applies the transport metadata and
 * resolves parents and internal links.
 *
 * A re-import of the same structured source refreshes the matching pages instead
 * of creating duplicates: a page carrying a source path (folder and MkDocs
 * imports) is matched by that path, and a file-based import into a chosen
 * handbook is matched by slug within that handbook. A one-off pasted draft
 * always creates a new page.
 *
 * The endpoints need edit_posts (the ZIP route upload_files instead, the GitHub
 * route both), which a Contributor has, so every write is additionally checked
 * against the concrete post: a re-import only refreshes a
 * page the current user may edit, and the finalize pass only touches handbook
 * pages the user may edit. This stops a Contributor from overwriting another
 * author's published page through a re-import match.
 *
 * The page offers each source (paste, ZIP, GitHub) its own button, so a pasted
 * draft is never silently ignored because a URL is still in the field. Pages
 * that fail to import are listed with their reason, not just counted out. The
 * ZIP is read in bounded steps (entry count, per-file and total size), so a
 * prepared archive cannot exhaust the server's memory.
 */
final class MarkdownImportPage {

	/**
	 * The SVG sanitizer, as its library names it.
	 *
	 * A string rather than an import: a release build moves the library into its
	 * own namespace, so the name is resolved at runtime. See Vendored.
	 */
	private const SVG_SANITIZER = 'enshrined\\svgSanitize\\Sanitizer';

	/**
	 * Slug of the import screen, which the bundle import's notice looks for too.
	 */
	public const MENU_SLUG = 'living-handbook-import';

	/**
	 * The file extensions an import stores as images (see image_file_name()).
	 */
	private const IMAGE_EXTENSIONS = array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg' );

	/**
	 * Attachment meta holding the source file name of an imported file.
	 *
	 * Together with META_IMPORT_HASH it marks a file the plugin imported, so a
	 * re-import reuses only its own uploads and uploads again when the source
	 * changed. The uninstall removes both.
	 */
	public const META_IMPORT_FILE = '_living_handbook_import_file';

	/**
	 * Attachment meta holding the MD5 of an imported file's contents.
	 */
	public const META_IMPORT_HASH = '_living_handbook_import_hash';

	/**
	 * Most entries a Markdown ZIP may have. The bundle import has its own
	 * limits, see HandbookImport::BUNDLE_MAX_ENTRIES.
	 */
	public const ZIP_MAX_ENTRIES = 2000;

	/**
	 * Largest file of a Markdown ZIP that is read, uncompressed. A larger one
	 * is left out and named (see read_zip()).
	 */
	public const ZIP_MAX_FILE_BYTES = 5 * MB_IN_BYTES;

	/**
	 * Most bytes a Markdown ZIP may unpack to, changeable with the
	 * living_handbook_zip_max_bytes filter.
	 */
	public const ZIP_MAX_TOTAL_BYTES = 100 * MB_IN_BYTES;

	/**
	 * Registers the import screen, its script and its REST routes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Adds the import screen under the handbook menu.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . Handbook::POST_TYPE,
			__( 'Markdown import', 'living-handbook' ),
			__( 'Import', 'living-handbook' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
		if ( is_string( $hook ) && '' !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'register_help' ) );
		}
	}

	/**
	 * Adds the explanation as a contextual Help tab (top right of the screen),
	 * the standard WordPress place for it, instead of an inline block.
	 *
	 * @return void
	 */
	public function register_help(): void {
		$screen = get_current_screen();
		if ( null === $screen ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'living_handbook_import_help',
				'title'   => __( 'How the import works', 'living-handbook' ),
				'content' => '<p>' . esc_html__( 'Import Markdown into handbook pages. Paste a single draft or upload a ZIP of .md files: these become editable pages. If the ZIP contains a mkdocs.yml, its navigation defines the page structure, titles, and order (the ZIP must also hold the referenced files). Or give a GitHub URL: a file URL becomes one locked page, a folder (tree) URL imports every .md file in the folder as locked pages pulled from the repository. Front matter is dropped, transport metadata and the parent and order are applied, Mermaid diagrams and collapsible details become blocks, images in the ZIP are added to the media library, and internal .md links are pointed at the imported pages.', 'living-handbook' ) . '</p>',
			)
		);
	}

	/**
	 * Returns whether the user may import: the shared permission callback, edit_posts.
	 *
	 * @return bool
	 */
	public static function can_import(): bool {
		return current_user_can( 'edit_posts' );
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
				'permission_callback' => array( __CLASS__, 'can_import' ),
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
					return self::can_import() && current_user_can( 'upload_files' );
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
				'permission_callback' => array( __CLASS__, 'can_import' ),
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
				'permission_callback' => array( __CLASS__, 'can_import' ),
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
	 * Reads the importable entries out of a ZIP, within bounds.
	 *
	 * Public and static so the bounds can be tested on their own. The callback
	 * around it starts with is_uploaded_file(), which by design only says yes to
	 * a real HTTP upload, so the reading would otherwise be unreachable from a
	 * test, and the bounds are the part worth pinning: they are what stands
	 * between a prepared archive and the server's memory.
	 *
	 * An entry above ZIP_MAX_FILE_BYTES is left out rather than refusing the
	 * whole archive, and if it is one the import would have used, a Markdown
	 * file, an image or the mkdocs.yml, its path is returned under "skipped",
	 * so the screen can name it. Up to 0.75.1 it was left out without a word.
	 *
	 * @param string $path Path of the ZIP on disk.
	 * @return array{markdown: array<string, string>, images: array<string, string>, mkdocs: string, skipped: array<int, string>}|WP_Error
	 */
	public static function read_zip( string $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::import_error( __( 'ZipArchive is not available on the server.', 'living-handbook' ), 501 );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return self::import_error( __( 'Could not open the ZIP file.', 'living-handbook' ) );
		}

		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive::$numFiles is a PHP core property.
		$file_count = $zip->numFiles;
		if ( $file_count > self::ZIP_MAX_ENTRIES ) {
			$zip->close();
			/* translators: %d: maximum number of entries in a ZIP. */
			return self::import_error( sprintf( __( 'The ZIP has too many entries (maximum is %d).', 'living-handbook' ), self::ZIP_MAX_ENTRIES ) );
		}

		$markdown_files = array();
		$image_files    = array();
		$mkdocs_yaml    = '';
		$skipped        = array();
		$total_bytes    = 0;

		/**
		 * Filters the most bytes an imported ZIP may unpack to. This is a safety
		 * limit against memory exhaustion; the real ceiling is the server's PHP
		 * config (upload_max_filesize, post_max_size, memory_limit). Raise it in
		 * code only if the server can handle it.
		 *
		 * @since 0.21.0
		 *
		 * @param int $bytes Default limit in bytes.
		 */
		$max_total = (int) apply_filters( 'living_handbook_zip_max_bytes', self::ZIP_MAX_TOTAL_BYTES );

		for ( $i = 0; $i < $file_count; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			$base = basename( $name );
			if ( '' === $base || 0 === strpos( $base, '.' ) || false !== strpos( $name, '__MACOSX' ) ) {
				continue;
			}

			$ext       = strtolower( pathinfo( $base, PATHINFO_EXTENSION ) );
			$is_mkdocs = in_array( strtolower( $base ), array( 'mkdocs.yml', 'mkdocs.yaml' ), true );
			$wanted    = 'md' === $ext || in_array( $ext, self::IMAGE_EXTENSIONS, true ) || $is_mkdocs;

			// Guard against a prepared archive: skip a single oversized entry,
			// and stop before the uncompressed total exhausts memory.
			$stat = $zip->statIndex( $i );
			$size = is_array( $stat ) ? (int) $stat['size'] : 0;
			if ( $size > self::ZIP_MAX_FILE_BYTES ) {
				if ( $wanted ) {
					$skipped[] = $name;
				}
				continue;
			}
			$total_bytes += $size;
			if ( $total_bytes > $max_total ) {
				$zip->close();
				/* translators: %d: maximum uncompressed size in whole megabytes. */
				return self::import_error( sprintf( __( 'The ZIP is too large: the uncompressed contents exceed %d MB.', 'living-handbook' ), (int) round( $max_total / MB_IN_BYTES ) ) );
			}

			$content = $zip->getFromIndex( $i );
			if ( false === $content ) {
				continue;
			}
			if ( 'md' === $ext ) {
				$markdown_files[ $name ] = $content;
			} elseif ( in_array( $ext, self::IMAGE_EXTENSIONS, true ) ) {
				$image_files[ $base ] = $content;
			} elseif ( '' === $mkdocs_yaml && $is_mkdocs ) {
				$mkdocs_yaml = $content;
			}
		}
		$zip->close();

		return array(
			'markdown' => $markdown_files,
			'images'   => $image_files,
			'mkdocs'   => $mkdocs_yaml,
			'skipped'  => $skipped,
		);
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

		$read = self::read_zip( $tmp );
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
				(int) round( self::ZIP_MAX_FILE_BYTES / MB_IN_BYTES ),
				wp_sprintf( '%l', $read['skipped'] )
			);
		}
		if ( empty( $markdown_files ) ) {
			// A ZIP whose only Markdown was too large says so, not just "none".
			return self::import_error( implode( ' ', array_merge( array( __( 'No .md files found in the ZIP.', 'living-handbook' ) ), $notes ) ) );
		}

		$image_map = array();
		foreach ( $image_files as $file_name => $data ) {
			$url = self::sideload_image( $file_name, $data );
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
				return (int) $by_path[0];
			}
		}

		if ( $allow_slug_match && '' !== $slug ) {
			// post_name__in, not name: a "name" query is treated as a singular
			// lookup, and the handbook restriction in $base would then not apply,
			// so a page of the same slug in another handbook would match.
			$by_slug = get_posts( array_merge( $base, array( 'post_name__in' => array( $slug ) ) ) );
			if ( ! empty( $by_slug ) ) {
				return (int) $by_slug[0];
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

	/**
	 * Sideloads one image into the media library. A re-import reuses only a
	 * previously imported attachment for the same file whose contents are
	 * unchanged, so a foreign upload that happens to share the file name is never
	 * picked up, and a changed source image is re-imported rather than reused.
	 *
	 * @param string $file_name Image file name.
	 * @param string $data      Binary data.
	 * @param int    $parent_id Page to attach the image to, so the media library
	 *                          shows it as "uploaded to" that page. 0 leaves it
	 *                          unattached. A shared image keeps the first page it
	 *                          was attached to.
	 * @return string Media URL, or an empty string on failure.
	 */
	public static function sideload_image( string $file_name, string $data, int $parent_id = 0 ): string {
		// Decide what the file is before anything else, and decide it on the name
		// it will be stored under. Up to 0.75.1 this took any name it was handed:
		// the ZIP import only ever passes images, but the GitHub sync passes
		// whatever a page in a foreign repository references, so "![x](evil.html)"
		// went through wp_upload_bits(), which accepts .html for anyone holding
		// unfiltered_html. That was stored XSS in the media library, from someone
		// else's repository. And the SVG check looked at the raw name while the
		// file was stored under sanitize_file_name(), which trims trailing dots:
		// "logo.svg." was not an SVG to the check and was one on disk, so it
		// skipped the cleaning.
		$stored_name = self::image_file_name( $file_name, $data );
		if ( '' === $stored_name ) {
			return '';
		}
		return self::store( $file_name, $stored_name, $data, $parent_id );
	}

	/**
	 * Sideloads one file from a bundle: an image, or a document the bundle's pages
	 * link to.
	 *
	 * A bundle carries every upload its pages reference, a PDF as much as a
	 * screenshot, and it used to hand all of them to sideload_image(). Now that
	 * that takes images only, the other files come through here, against a list
	 * of their own: documents, spreadsheets, presentations, audio, video, archives
	 * and plain text, and only when the content matches the extension. HTML,
	 * scripts and stylesheets are never on it, whoever runs the import.
	 *
	 * @param string $file_name File name from the bundle.
	 * @param string $data      File contents.
	 * @return string Media URL, or an empty string when the file was refused.
	 */
	public static function sideload_media( string $file_name, string $data ): string {
		if ( '' !== self::image_file_name( $file_name, $data ) ) {
			return self::sideload_image( $file_name, $data );
		}
		$stored_name = self::document_file_name( $file_name, $data );
		if ( '' === $stored_name ) {
			return '';
		}
		return self::store( $file_name, $stored_name, $data, 0 );
	}

	/**
	 * Store a file that passed its check, or reuse the earlier import of it.
	 *
	 * @param string $file_name   Name the source used, the key for reuse.
	 * @param string $stored_name Checked name it is stored under.
	 * @param string $data        File contents.
	 * @param int    $parent_id   Page to attach it to, or 0.
	 * @return string Media URL, or an empty string on failure.
	 */
	private static function store( string $file_name, string $stored_name, string $data, int $parent_id ): string {
		$is_svg = 'svg' === strtolower( (string) pathinfo( $stored_name, PATHINFO_EXTENSION ) );

		$hash     = md5( $data );
		$existing = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup per imported file; name and hash live only in attachment meta.
					'relation' => 'AND',
					array(
						'key'   => self::META_IMPORT_FILE,
						'value' => $file_name,
					),
					array(
						'key'   => self::META_IMPORT_HASH,
						'value' => $hash,
					),
				),
			)
		);
		$found    = isset( $existing[0] ) ? (int) $existing[0] : 0;
		if ( $found > 0 ) {
			// Attach a reused image that is still unattached, so it stops showing
			// as "unattached" once it lands on a page. A shared image keeps its
			// first page.
			if ( $parent_id > 0 && 0 === (int) wp_get_post_parent_id( $found ) ) {
				wp_update_post(
					array(
						'ID'          => $found,
						'post_parent' => $parent_id,
					)
				);
			}
			$url = wp_get_attachment_url( $found );
			return is_string( $url ) ? $url : '';
		}

		// An SVG can carry script, so a hostile SVG from an imported ZIP would be
		// stored XSS in the media library. Sanitize it before storing; if it
		// cannot be sanitized (library missing or invalid SVG), skip it rather
		// than store an unchecked file.
		if ( $is_svg ) {
			$data = self::sanitize_svg( $data );
			if ( '' === $data ) {
				return '';
			}
		}

		// WordPress does not allow the SVG mime type by default, so wp_upload_bits
		// would refuse the file. Permit it only for the moment of this write, and
		// only for the already-sanitized SVG, so the site's own upload rules for
		// users are not changed.
		$allow_svg = static function ( array $mimes ): array {
			$mimes['svg'] = 'image/svg+xml';
			return $mimes;
		};
		if ( $is_svg ) {
			add_filter( 'upload_mimes', $allow_svg );
		}
		$upload = wp_upload_bits( $stored_name, null, $data );
		if ( $is_svg ) {
			remove_filter( 'upload_mimes', $allow_svg );
		}
		if ( ! empty( $upload['error'] ) ) {
			return '';
		}

		$type          = wp_check_filetype( (string) $upload['file'] );
		$mime          = ( is_string( $type['type'] ) && '' !== $type['type'] )
			? $type['type']
			: ( $is_svg ? 'image/svg+xml' : '' );
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => pathinfo( $file_name, PATHINFO_FILENAME ),
				'post_status'    => 'inherit',
				'post_parent'    => $parent_id,
			),
			(string) $upload['file'],
			$parent_id
		);
		if ( 0 === $attachment_id ) {
			return '';
		}

		// Mark this as an imported file so a re-import can find and reuse it, and
		// store a content hash so a changed source image is re-uploaded, not reused.
		update_post_meta( $attachment_id, self::META_IMPORT_FILE, $file_name );
		update_post_meta( $attachment_id, self::META_IMPORT_HASH, $hash );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, (string) $upload['file'] ) );

		$url = wp_get_attachment_url( $attachment_id );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Returns the name an imported image is stored under, or '' when it is no image.
	 *
	 * Two checks, both needed. The name, after sanitize_file_name() and so
	 * exactly as it will lie on disk, has to end in one of IMAGE_EXTENSIONS; the
	 * site's general upload rules are not enough, because they allow HTML for
	 * administrators and editors, and an import can run as one of them. And the
	 * content has to be what the name says: a raster image is read by
	 * getimagesizefromstring() and must report the type its extension claims,
	 * so an HTML file called "x.png" is refused rather than stored and served
	 * with whatever type the server guesses. An SVG cannot be read that way; it
	 * has to contain an svg element, and is cleaned by the caller after that.
	 * Nor can an AVIF everywhere: PHP 8.1, the oldest the plugin runs on, reads
	 * it as 0x0 at best, depending on the build, so its file signature is
	 * checked instead (see is_avif()).
	 *
	 * Public and static so the decision can be tested on its own.
	 *
	 * @param string $file_name Name the source used.
	 * @param string $data      File contents.
	 * @return string
	 */
	public static function image_file_name( string $file_name, string $data ): string {
		$name = sanitize_file_name( basename( str_replace( '\\', '/', $file_name ) ) );
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $name || ! in_array( $ext, self::IMAGE_EXTENSIONS, true ) || '' === $data ) {
			return '';
		}

		if ( 'svg' === $ext ) {
			return false !== stripos( $data, '<svg' ) ? $name : '';
		}
		if ( 'avif' === $ext ) {
			return self::is_avif( $data ) ? $name : '';
		}

		$size = @getimagesizefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Not an image is an answer here, not a warning.
		$mime = is_array( $size ) ? (string) $size['mime'] : '';
		$want = array(
			'png'  => 'image/png',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
		);

		return $want[ $ext ] === $mime ? $name : '';
	}

	/**
	 * Whether the data starts like an AVIF file.
	 *
	 * AVIF is an ISO base media file: it opens with an "ftyp" box whose major
	 * brand, or one of whose compatible brands, is "avif" (a still image) or
	 * "avis" (an image sequence). An HTML file named "x.avif" has none of that.
	 * This is the same reading WordPress's own wp_get_avif_info() starts with,
	 * without depending on the PHP version.
	 *
	 * @param string $data File contents.
	 * @return bool
	 */
	private static function is_avif( string $data ): bool {
		if ( strlen( $data ) < 16 || 'ftyp' !== substr( $data, 4, 4 ) ) {
			return false;
		}
		$box = unpack( 'N', substr( $data, 0, 4 ) );
		$end = min( is_array( $box ) ? (int) $box[1] : 0, strlen( $data ) );

		// Major brand at 8, minor version at 12, compatible brands from 16.
		$brands = array( substr( $data, 8, 4 ) );
		for ( $at = 16; $at + 4 <= $end; $at += 4 ) {
			$brands[] = substr( $data, $at, 4 );
		}
		return array() !== array_intersect( array( 'avif', 'avis' ), $brands );
	}

	/**
	 * Returns the name a bundle document is stored under, or '' when it is refused.
	 *
	 * The extension has to belong to one of the harmless file kinds WordPress
	 * knows (wp_get_ext_types(), without "code" and without flash), and the
	 * content has to agree with it: wp_check_filetype_and_ext() reads the file
	 * and drops a type whose real content says otherwise, the same check
	 * WordPress runs on an ordinary upload.
	 *
	 * @param string $file_name Name the source used.
	 * @param string $data      File contents.
	 * @return string
	 */
	public static function document_file_name( string $file_name, string $data ): string {
		$name = sanitize_file_name( basename( str_replace( '\\', '/', $file_name ) ) );
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $name || '' === $ext || '' === $data ) {
			return '';
		}

		$kinds   = array( 'document', 'spreadsheet', 'interactive', 'audio', 'video', 'archive', 'text' );
		$allowed = array();
		foreach ( wp_get_ext_types() as $kind => $extensions ) {
			if ( in_array( $kind, $kinds, true ) ) {
				$allowed = array_merge( $allowed, (array) $extensions );
			}
		}
		$allowed = array_diff( $allowed, array( 'swf' ) );
		if ( ! in_array( $ext, $allowed, true ) ) {
			return '';
		}

		$tmp = wp_tempnam( $name );
		if ( '' === $tmp ) {
			return '';
		}
		file_put_contents( $tmp, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temporary copy to read the real type from.
		$checked = wp_check_filetype_and_ext( $tmp, $name );
		wp_delete_file( $tmp );

		return ( is_string( $checked['ext'] ) && '' !== $checked['ext'] ) ? $name : '';
	}

	/**
	 * Sanitize raw SVG markup with enshrined/svg-sanitize before it is stored.
	 * The library is loaded from vendor/ on demand, like the Markdown converter.
	 *
	 * @param string $data Raw SVG file contents.
	 * @return string Sanitized SVG, or an empty string when it cannot be sanitized.
	 */
	private static function sanitize_svg( string $data ): string {
		if ( ! Vendored::exists( self::SVG_SANITIZER ) ) {
			Vendored::load();
		}
		if ( ! Vendored::exists( self::SVG_SANITIZER ) ) {
			return '';
		}

		$class = Vendored::name( self::SVG_SANITIZER );

		/**
		 * The library class, under whichever name this installation has it.
		 *
		 * @var \enshrined\svgSanitize\Sanitizer $sanitizer
		 */
		$sanitizer = new $class();
		$clean     = $sanitizer->sanitize( $data );
		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * Enqueues the import app on this admin page only, and loads its JavaScript
	 * translations with wp_set_script_translations().
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( string $hook ): void {
		if ( false === strpos( $hook, self::MENU_SLUG ) ) {
			return;
		}

		wp_register_script(
			'living-handbook-markdown-import',
			LIVING_HANDBOOK_URL . 'assets/js/markdown-import.js',
			array( 'wp-blocks', 'wp-block-library', 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ),
			LIVING_HANDBOOK_VERSION,
			true
		);
		wp_enqueue_script( 'living-handbook-markdown-import' );
		// Configuration, not translations: printed as data before the script.
		// wp_localize_script() is meant for strings and casts every value to one.
		wp_add_inline_script(
			'living-handbook-markdown-import',
			'var lhImport = ' . wp_json_encode(
				array(
					'convertPath'  => '/living-handbook/v1/convert',
					'zipPath'      => '/living-handbook/v1/import-zip',
					'githubPath'   => '/living-handbook/v1/import-github',
					'createPath'   => '/living-handbook/v1/create',
					'finalizePath' => '/living-handbook/v1/finalize',
				)
			) . ';',
			'before'
		);

		wp_set_script_translations( 'living-handbook-markdown-import', 'living-handbook', LIVING_HANDBOOK_DIR . 'languages' );
	}

	/**
	 * Render the options the three Markdown sources share, inside the panel of one
	 * of them. Each panel carries its own copy with its own ids; the script reads
	 * them from the panel that is open, so a source always shows the options that
	 * belong to it and nothing else.
	 *
	 * @param array<int, mixed> $handbooks  The handbook terms.
	 * @param string            $suffix     Panel suffix, to keep the ids unique.
	 * @param bool              $with_title Whether the page title field applies.
	 * @return void
	 */
	private function render_markdown_options( array $handbooks, string $suffix, bool $with_title ): void {
		$handbook_id = 'lh-import-handbook-' . $suffix;
		$title_id    = 'lh-import-title-' . $suffix;
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $handbook_id ); ?>"><?php esc_html_e( 'Target handbook', 'living-handbook' ); ?></label></th>
				<td>
					<select id="<?php echo esc_attr( $handbook_id ); ?>" class="lh-import-handbook">
						<option value="0"><?php esc_html_e( '— select a handbook —', 'living-handbook' ); ?></option>
						<?php foreach ( $handbooks as $term ) : ?>
							<?php if ( $term instanceof WP_Term ) : ?>
								<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Applied to the imported page(s). A "Handbook" line in the transport block overrides it.', 'living-handbook' ); ?></p>
					<?php if ( empty( $handbooks ) ) : ?>
						<p class="description"><?php esc_html_e( 'No handbooks yet. Create one first under Handbook, Handbooks.', 'living-handbook' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( $with_title ) : ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $title_id ); ?>"><?php esc_html_e( 'Page title (optional)', 'living-handbook' ); ?></label></th>
					<td>
						<input type="text" id="<?php echo esc_attr( $title_id ); ?>" class="regular-text lh-import-title">
						<p class="description"><?php esc_html_e( 'If empty, the first heading of the document is used.', 'living-handbook' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Renders the import page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! MarkdownConverter::available() ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Import', 'living-handbook' ) . '</h1>';
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The Markdown library is missing. Run in the plugin folder: composer require league/commonmark', 'living-handbook' ) . '</p></div></div>';
			return;
		}
		$handbooks = get_terms(
			array(
				'taxonomy'   => Handbooks::TAXONOMY,
				'hide_empty' => false,
			)
		);
		$handbooks = AccessController::usable_handbooks( is_array( $handbooks ) ? $handbooks : array() );
		$bundle    = HandbookImport::can_import();
		$app       = AppHandbook::can_load();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import', 'living-handbook' ); ?></h1>
			<style>
				.living-handbook-import__step{margin:1.5rem 0 .25rem}
				.living-handbook-import__tablist{display:flex;flex-wrap:wrap;gap:.25rem;border-bottom:1px solid #c3c4c7;margin:.5rem 0 0}
				.living-handbook-import__tab{appearance:none;background:transparent;border:1px solid transparent;border-bottom:none;padding:.5rem .9rem;margin-bottom:-1px;cursor:pointer;font-size:13px;line-height:1.6;border-radius:4px 4px 0 0;color:#1d2327}
				.living-handbook-import__tab .dashicons{font-size:16px;width:16px;height:16px;vertical-align:text-bottom;margin-inline-end:.25rem}
				.living-handbook-import__tab[aria-selected="true"]{background:#fff;border-color:#c3c4c7;font-weight:600}
				.living-handbook-import__tab:focus-visible{outline:2px solid #2271b1;outline-offset:-2px}
				.living-handbook-import__panel{max-width:820px;border:1px solid #c3c4c7;border-top:none;padding:1rem;background:#fff}
			</style>
			<p class="description"><?php esc_html_e( 'Pick a source. Everything that source needs sits in its own tab.', 'living-handbook' ); ?></p>
			<div class="living-handbook-import__tabs">
				<div class="living-handbook-import__tablist" role="tablist" aria-label="<?php esc_attr_e( 'Import source', 'living-handbook' ); ?>">
					<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-paste" aria-controls="lh-panel-paste" aria-selected="true"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e( 'Paste text', 'living-handbook' ); ?></button>
					<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-zip" aria-controls="lh-panel-zip" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-media-archive" aria-hidden="true"></span><?php esc_html_e( 'ZIP file', 'living-handbook' ); ?></button>
					<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-github" aria-controls="lh-panel-github" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><?php esc_html_e( 'GitHub', 'living-handbook' ); ?></button>
					<?php if ( $bundle ) : ?>
						<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-bundle" aria-controls="lh-panel-bundle" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-database-import" aria-hidden="true"></span><?php esc_html_e( 'Bundle', 'living-handbook' ); ?></button>
					<?php endif; ?>
					<?php if ( $app ) : ?>
						<button type="button" class="living-handbook-import__tab" role="tab" id="lh-tab-app" aria-controls="lh-panel-app" aria-selected="false" tabindex="-1"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><?php esc_html_e( 'App handbook', 'living-handbook' ); ?></button>
					<?php endif; ?>
				</div>

				<div class="living-handbook-import__panel" id="lh-panel-paste" role="tabpanel" aria-labelledby="lh-tab-paste">
					<label class="screen-reader-text" for="lh-import-md"><?php esc_html_e( 'Paste Markdown', 'living-handbook' ); ?></label>
					<textarea id="lh-import-md" rows="14" class="large-text code" placeholder="<?php esc_attr_e( 'Paste a Markdown draft here', 'living-handbook' ); ?>"></textarea>
					<?php $this->render_markdown_options( $handbooks, 'paste', true ); ?>
					<p><button type="button" class="button button-primary lh-import-run" id="lh-import-run-paste"><?php esc_html_e( 'Import Markdown', 'living-handbook' ); ?></button></p>
				</div>

				<div class="living-handbook-import__panel" id="lh-panel-zip" role="tabpanel" aria-labelledby="lh-tab-zip" hidden>
					<label class="screen-reader-text" for="lh-import-zip"><?php esc_html_e( 'ZIP file', 'living-handbook' ); ?></label>
					<input type="file" id="lh-import-zip" accept=".zip">
					<p class="description"><?php esc_html_e( 'Flat set of .md files, or a repository export with a mkdocs.yml for a structured import.', 'living-handbook' ); ?></p>
					<?php $this->render_markdown_options( $handbooks, 'zip', false ); ?>
					<p><button type="button" class="button button-primary lh-import-run" id="lh-import-run-zip"><?php esc_html_e( 'Import ZIP', 'living-handbook' ); ?></button></p>
				</div>

				<div class="living-handbook-import__panel" id="lh-panel-github" role="tabpanel" aria-labelledby="lh-tab-github" hidden>
					<label class="screen-reader-text" for="lh-import-github"><?php esc_html_e( 'GitHub URL', 'living-handbook' ); ?></label>
					<input type="url" id="lh-import-github" class="large-text code" placeholder="https://github.com/.../file.md or .../tree/main/folder">
					<p class="description"><?php esc_html_e( 'Creates locked pages pulled from a public GitHub repository.', 'living-handbook' ); ?></p>
					<?php $this->render_markdown_options( $handbooks, 'github', true ); ?>
					<p><button type="button" class="button button-primary lh-import-run" id="lh-import-run-github"><?php esc_html_e( 'Import from GitHub', 'living-handbook' ); ?></button></p>
				</div>

				<?php if ( $bundle ) : ?>
					<div class="living-handbook-import__panel" id="lh-panel-bundle" role="tabpanel" aria-labelledby="lh-tab-bundle" hidden>
						<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( HandbookImport::ACTION ); ?>">
							<?php wp_nonce_field( HandbookImport::ACTION ); ?>
							<label class="screen-reader-text" for="lh-bundle-file"><?php esc_html_e( 'Bundle file', 'living-handbook' ); ?></label>
							<input type="file" id="lh-bundle-file" name="bundle" accept=".zip">
							<p class="description"><?php esc_html_e( 'A bundle exported from another site running the plugin. Nothing is ever deleted, and a page marked as protected is never overwritten.', 'living-handbook' ); ?></p>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="lh-bundle-handbook"><?php esc_html_e( 'Import into', 'living-handbook' ); ?></label></th>
									<td>
										<select id="lh-bundle-handbook" name="handbook">
											<option value="0"><?php esc_html_e( '— the handbook named in the bundle —', 'living-handbook' ); ?></option>
											<?php foreach ( $handbooks as $term ) : ?>
												<?php if ( $term instanceof WP_Term ) : ?>
													<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
												<?php endif; ?>
											<?php endforeach; ?>
										</select>
										<p class="description"><?php esc_html_e( 'By default the bundle goes into its own handbook, which is created here if it does not exist yet. Pick an existing handbook to put the pages there instead; its access configuration stays as it is.', 'living-handbook' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'If a page already exists', 'living-handbook' ); ?></th>
									<td>
										<fieldset>
											<legend class="screen-reader-text"><?php esc_html_e( 'If a page already exists', 'living-handbook' ); ?></legend>
											<?php $first = true; ?>
											<?php foreach ( HandbookImport::rules() as $value => $label ) : ?>
												<label style="display:block;margin-bottom:.25rem">
													<input type="radio" name="rule" value="<?php echo esc_attr( $value ); ?>" <?php checked( $first ); ?>>
													<?php echo esc_html( $label ); ?>
												</label>
												<?php $first = false; ?>
											<?php endforeach; ?>
										</fieldset>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'What to create', 'living-handbook' ); ?></th>
									<td>
										<label>
											<input type="checkbox" name="as_pages" value="1">
											<?php esc_html_e( 'Ordinary WordPress pages instead of handbook pages', 'living-handbook' ); ?>
										</label>
										<p class="description"><?php esc_html_e( 'The text, the images, the diagrams and the page structure come along. Everything the handbook adds around a page does not: no handbook, and therefore no access rule, no navigation, no table of contents, no badges and no review data. The pages are created as drafts, whatever the bundle says, so nothing from an internal handbook is published by importing it.', 'living-handbook' ); ?></p>
									</td>
								</tr>
							</table>
							<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Import bundle', 'living-handbook' ); ?></button></p>
						</form>
					</div>
				<?php endif; ?>
				<?php if ( $app ) : ?>
					<div class="living-handbook-import__panel" id="lh-panel-app" role="tabpanel" aria-labelledby="lh-tab-app" hidden>
						<p><?php esc_html_e( 'The plugin brings its own handbooks: the documentation of the app, written as a Living Handbook. They ship with the plugin, so this loads them from the installed version, with their pages, structure and images.', 'living-handbook' ); ?></p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="lh-app-entry"><?php esc_html_e( 'Which handbook', 'living-handbook' ); ?></label></th>
								<td>
									<select id="lh-app-entry" class="lh-app-entry" name="app_entry">
										<?php foreach ( AppHandbook::entries() as $key => $entry ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $key, AppHandbook::default_key() ); ?>><?php echo esc_html( $entry['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'The user handbook is for the people who write and read the handbook. The technical documentation is for whoever installs, styles or extends the plugin. Load one, or load several into handbooks of their own.', 'living-handbook' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="lh-app-handbook"><?php esc_html_e( 'Load into', 'living-handbook' ); ?></label></th>
								<td>
									<select id="lh-app-handbook" class="lh-import-handbook" name="handbook">
										<option value="0"><?php esc_html_e( '— no handbook (assign later) —', 'living-handbook' ); ?></option>
										<?php foreach ( $handbooks as $term ) : ?>
											<?php if ( $term instanceof WP_Term ) : ?>
												<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
											<?php endif; ?>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Pick the handbook the pages should belong to. Create one first (for example "App handbook") if you want them in their own, and set who may read it there. The pages are published into it; whether anyone sees them is that handbook\'s access rule, not this button.', 'living-handbook' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Connection to the source', 'living-handbook' ); ?></th>
								<td>
									<label>
										<input type="checkbox" id="lh-app-keep" checked>
										<?php esc_html_e( 'Keep the pages tied to the shipped copy', 'living-handbook' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Tied, the pages are locked in the editor and a later load refreshes them, so they follow the plugin. Untied, they arrive as ordinary handbook pages you can edit freely, which is what you want when you use them as a template for your own; the price is that they stay as they are, a plugin update does not touch them again.', 'living-handbook' ); ?></p>
								</td>
							</tr>
						</table>
						<p><button type="button" id="lh-app-btn" class="button button-primary"><?php esc_html_e( 'Load handbook', 'living-handbook' ); ?></button></p>
					</div>
				<?php endif; ?>
			</div>
			<p><span id="lh-import-status" aria-live="polite"></span></p>
			<div id="lh-import-notes"></div>
			<ul id="lh-import-results" style="list-style:disc;margin-left:1.5em;"></ul>

		</div>
		<?php
	}
}
