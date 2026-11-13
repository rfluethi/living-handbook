<?php
/**
 * Export a handbook as a self-contained website in a ZIP.
 *
 * The bundle export next door moves a handbook to another WordPress. This one
 * is for the reader who has no WordPress at all: a folder of HTML files that
 * opens by double-clicking index.html, with the pages, the images, a page tree
 * and a search that works with no server behind it.
 *
 * Two decisions shape the whole class.
 *
 * **The pages are rendered here, not fetched over HTTP.** The obvious route,
 * asking the site for each page with wp_remote_get(), arrives as a logged-out
 * visitor: against a fail-closed handbook that exports thirty pages of "no
 * access" and reports success. So the render happens in process, and what may
 * be exported is decided per page against the person who pressed the button.
 *
 * **It runs in passes with a time budget.** A handbook of two thousand pages
 * cannot be rendered in one request, and set_time_limit( 0 ) only moves the
 * failure to the web server. A pass renders what it can, saves its place, and
 * the browser asks for the next one, the same way the folder import works.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Export;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Frontend\RenderedContent;
use LivingHandbook\Handbook\HandbookVersion;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Support\TempFiles;
use LivingHandbook\Support\TimeBudget;
use WP_Error;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_Term;
use ZipArchive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The static website export: planning, rendering, packing and delivery.
 *
 * @phpstan-import-type SiteInfo from SiteRenderer
 * @phpstan-import-type ExportIndex from SiteRenderer
 *
 * @phpstan-type StaticJob array{
 *     job: string,
 *     user: int,
 *     term: int,
 *     root: int,
 *     index: ExportIndex,
 *     queue: array<int, int>,
 *     position: int,
 *     mermaid: bool,
 *     template: string,
 *     supports: array<string, string>,
 *     zip: string,
 *     theme: string,
 *     site: SiteInfo
 * }
 */
final class StaticSite {

	/**
	 * Set while a page is rendered for the export, see is_rendering().
	 *
	 * @var bool
	 */
	private static bool $rendering = false;

	/**
	 * Handle of the export screen's script (assets/js/static-export.js). The
	 * bundle export (Import\HandbookExport) passes its area list to the same
	 * script.
	 */
	public const SCRIPT_HANDLE = 'living-handbook-static-export';

	/**
	 * How many seconds one pass may spend rendering.
	 */
	private const BUDGET = 15;

	/**
	 * Transient prefix for a running export.
	 */
	private const JOB_PREFIX = 'living_handbook_static_';

	/**
	 * How long an unfinished export is kept.
	 */
	private const JOB_TTL = HOUR_IN_SECONDS;

	/**
	 * The admin-post action that hands the finished file to the browser.
	 */
	public const ACTION = 'living_handbook_static_download';

	/**
	 * File types a stylesheet may take into the export: fonts and images.
	 *
	 * A theme's @font-face rules and its background images are what an export
	 * needs to look like the site. Anything else a url() names stays where it
	 * is, whatever the stylesheet says.
	 *
	 * @var array<int, string>
	 */
	private const STYLESHEET_ASSETS = array( 'woff2', 'woff', 'ttf', 'otf', 'eot', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico' );

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'download' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the current user may export at all.
	 *
	 * The same rule as the bundle export: a static copy carries every page the
	 * user can read in a handbook out of the site's access rules, so it is not
	 * a thing an author of their own pages gets to do. Which handbook and which
	 * of its pages are decided per export, by can_view_term() and
	 * can_view_post().
	 *
	 * @return bool
	 */
	public static function can_export(): bool {
		return current_user_can( 'edit_others_posts' );
	}

	/**
	 * Registers the REST route the screen drives the export with.
	 *
	 * A new export names the handbook, optionally a top-level page as the area,
	 * and the look; every later pass names only the job.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'living-handbook/v1',
			'/static-export',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_callback' ),
				'permission_callback' => array( __CLASS__, 'can_export' ),
				'args'                => array(
					// Handbook term ID and top-level page of a new export, 0 for
					// the whole handbook; an unknown look falls back to the default.
					'handbook' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'area'     => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'theme'    => array(
						'type'    => 'string',
						'default' => '',
					),
					// The export to continue, as the previous pass returned it.
					'job'      => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z0-9]*$',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Loads the export screen's script on the export page only.
	 *
	 * The script drives both forms of the screen: it fills their area lists
	 * and runs the passes of the static export. Its configuration is printed
	 * as data before it, with wp_add_inline_script(); wp_localize_script() is
	 * meant for translated strings and turns every value into a string.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook ): void {
		if ( false === strpos( $hook, 'living-handbook-export' ) ) {
			return;
		}

		wp_register_script(
			self::SCRIPT_HANDLE,
			LIVING_HANDBOOK_URL . 'assets/js/static-export.js',
			array( 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ),
			LIVING_HANDBOOK_VERSION,
			true
		);
		wp_enqueue_script( self::SCRIPT_HANDLE );
		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'var lhStaticExport = ' . wp_json_encode( array( 'path' => '/living-handbook/v1/static-export' ) ) . ';',
			'before'
		);
		wp_set_script_translations( self::SCRIPT_HANDLE, 'living-handbook', LIVING_HANDBOOK_DIR . 'languages' );
	}

	/**
	 * Runs one pass of an export: starts a new one, or continues the one named.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function run_callback( WP_REST_Request $request ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error(
				'living_handbook_no_zip',
				__( 'This server has no ZIP support (the PHP zip extension), so an export cannot be packed.', 'living-handbook' ),
				array( 'status' => 500 )
			);
		}

		$job = TimeBudget::job_id( (string) $request->get_param( 'job' ) );
		if ( '' !== $job ) {
			$state = self::load_job( $job );
			if ( null === $state ) {
				return new WP_Error(
					'living_handbook_export_lost',
					__( 'This export has expired or belongs to somebody else. Start it again.', 'living-handbook' ),
					array( 'status' => 404 )
				);
			}
		} else {
			$term_id = absint( $request->get_param( 'handbook' ) );
			$root_id = absint( $request->get_param( 'area' ) );
			$term    = get_term( $term_id, Handbooks::TAXONOMY );

			if ( ! $term instanceof WP_Term ) {
				return new WP_Error(
					'living_handbook_no_handbook',
					__( 'Choose a handbook to export.', 'living-handbook' ),
					array( 'status' => 400 )
				);
			}
			if ( ! AccessController::can_view_term( $term_id, get_current_user_id() ) ) {
				return new WP_Error(
					'living_handbook_no_access',
					__( 'You cannot read this handbook, so you cannot export it either.', 'living-handbook' ),
					array( 'status' => 403 )
				);
			}

			// An export whose download never happened leaves its file behind. A
			// new export is the moment to collect those, so a site needs no
			// scheduled event for it. Twice the job's lifetime: by then the job is
			// gone and the file belongs to nobody.
			TempFiles::sweep( 'lh-site', 2 * self::JOB_TTL );

			$state = self::plan( $term, $root_id, (string) $request->get_param( 'theme' ) );
			// An area that leaves nothing is an area this user may not export:
			// not in the handbook, not readable to them, or left out like a
			// password-protected page. Saying the handbook is empty would be
			// wrong, so the answer names the area, as the bundle export does.
			if ( $root_id > 0 && array() === $state['queue'] ) {
				return new WP_Error(
					'living_handbook_area_refused',
					__( 'That area cannot be exported.', 'living-handbook' ),
					array( 'status' => 403 )
				);
			}
			if ( array() === $state['queue'] ) {
				return new WP_Error(
					'living_handbook_export_empty',
					__( 'There is nothing to export: this handbook has no pages you can read.', 'living-handbook' ),
					array( 'status' => 400 )
				);
			}
		}

		$result = self::run( $state );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result );
	}

	/**
	 * Work out what belongs in the export, and in which order.
	 *
	 * @param WP_Term $term    The handbook.
	 * @param int     $root_id Top-level page to export on its own, 0 for all.
	 * @param string  $theme   The look the export gets.
	 * @return array<string, mixed>
	 * @phpstan-return StaticJob
	 */
	private static function plan( WP_Term $term, int $root_id, string $theme ): array {
		$user_id = get_current_user_id();

		$query = new WP_Query(
			AccessController::internal(
				array(
					'post_type'      => Handbook::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
					'no_found_rows'  => true,
					// include_children off, like every handbook query: a handbook's
					// pages are its own, not those of the handbooks below it.
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- every export reads one handbook, by its term.
						array(
							'taxonomy'         => Handbooks::TAXONOMY,
							'field'            => 'term_id',
							'terms'            => (int) $term->term_id,
							'include_children' => false,
						),
					),
				)
			)
		);

		// The query is marked internal so the access layer does not narrow it to
		// the current visitor's handbooks, and then every page is checked against
		// the person who pressed the button. That is the whole point of rendering
		// in process: the export sees exactly what its author may see, no more.
		$index = array();
		$posts = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			if ( ! AccessController::can_view_post( (int) $post->ID, $user_id ) ) {
				continue;
			}
			// A password-protected page stays out like a page the filter hides.
			// Rendered, it became the password form, which posts to this site's
			// wp-login.php and does nothing in a folder on somebody's disk; and
			// its text, put in the file behind the form, would be readable by
			// whoever opens the file without any password. Links to it stay
			// absolute, as links to every page that was not exported do.
			if ( '' !== (string) $post->post_password ) {
				continue;
			}
			$posts[ (int) $post->ID ] = $post;
		}

		if ( $root_id > 0 ) {
			$posts = self::subtree( $root_id, $posts );
		}

		foreach ( $posts as $id => $post ) {
			$parent             = (int) $post->post_parent;
			$index[ (int) $id ] = array(
				'title'  => (string) get_the_title( $post ),
				'slug'   => '' !== (string) $post->post_name ? (string) $post->post_name : 'page-' . (int) $id,
				'parent' => isset( $posts[ $parent ] ) ? $parent : 0,
				'order'  => (int) $post->menu_order,
			);
		}

		$name = $term->name;
		if ( $root_id > 0 && isset( $index[ $root_id ] ) ) {
			$name = (string) $index[ $root_id ]['title'];
		}

		return array(
			'job'      => wp_generate_password( 12, false ),
			'user'     => $user_id,
			'term'     => (int) $term->term_id,
			'root'     => $root_id,
			'index'    => $index,
			'queue'    => array_keys( $index ),
			'position' => 0,
			'mermaid'  => false,
			'template' => TemplateRender::markup(),
			'supports' => array(),
			'zip'      => '',
			'theme'    => SiteThemes::normalize( $theme ),
			'site'     => array(
				'title'       => $name,
				'description' => (string) $term->description,
				'language'    => str_replace( '_', '-', (string) get_locale() ),
				'generated'   => (string) wp_date( (string) get_option( 'date_format' ) ),
				'source'      => (string) home_url( '/' ),
				'slug'        => (string) $term->slug,
				// The version at the start of the export: every page of it carries
				// the same one, even when the handbook changes while it runs.
				'version'     => HandbookVersion::get( (int) $term->term_id ),
			),
		);
	}

	/**
	 * Reduce the pages to one top-level page and everything below it.
	 *
	 * @param int                 $root_id Top-level page id.
	 * @param array<int, WP_Post> $posts   All readable pages, keyed by id.
	 * @return array<int, WP_Post>
	 */
	private static function subtree( int $root_id, array $posts ): array {
		if ( ! isset( $posts[ $root_id ] ) ) {
			return array();
		}

		$keep    = array( $root_id => $posts[ $root_id ] );
		$parents = array( $root_id );

		// Breadth first, and bounded by the number of pages, so a parent loop in
		// the data cannot turn into a loop here.
		$guard = count( $posts ) + 1;
		while ( array() !== $parents && $guard-- > 0 ) {
			$next = array();
			foreach ( $posts as $id => $post ) {
				if ( in_array( (int) $post->post_parent, $parents, true ) && ! isset( $keep[ $id ] ) ) {
					$keep[ $id ] = $post;
					$next[]      = (int) $id;
				}
			}
			$parents = $next;
		}

		return $keep;
	}

	/**
	 * Render pages until the budget is up, then either finish or pause.
	 *
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param StaticJob $state
	 * @return array<string, mixed>|WP_Error The answer for the browser, or the
	 *                                       reason the archive cannot be written.
	 */
	private static function run( array $state ) {
		$deadline = microtime( true ) + self::time_budget();
		$queue    = (array) $state['queue'];
		$total    = count( $queue );

		$zip = self::open_zip( $state );
		if ( ! $zip instanceof ZipArchive ) {
			// A server error rather than an answer with an error inside it, as up
			// to 0.75.1: the request did fail, and a client that only looks at
			// the status has to see that.
			return new WP_Error(
				'living_handbook_export_unwritable',
				__( 'The export file could not be written on this server.', 'living-handbook' ),
				array( 'status' => 500 )
			);
		}

		// Once per pass, not once per page. Every page rewrites its links against
		// the addresses of all exported pages, and up to 0.75.0 that table was
		// rebuilt for each of them: a permalink per page per page, four million
		// on a handbook of two thousand pages.
		$links = self::link_targets( $state );

		while ( (int) $state['position'] < $total ) {
			$post_id = (int) $queue[ (int) $state['position'] ];
			$post    = get_post( $post_id );

			if ( $post instanceof WP_Post ) {
				self::add_page( $zip, $post, $state, $links );
			}

			++$state['position'];

			if ( microtime( true ) >= $deadline && (int) $state['position'] < $total ) {
				$zip->close();
				set_transient( self::JOB_PREFIX . (string) $state['job'], $state, self::JOB_TTL );

				return array(
					'job'       => (string) $state['job'],
					'done'      => false,
					'total'     => $total,
					'remaining' => $total - (int) $state['position'],
				);
			}
		}

		self::add_site_files( $zip, $state );
		$zip->close();
		wp_delete_file( self::entries_file( $state ) );

		set_transient( self::JOB_PREFIX . (string) $state['job'], $state, self::JOB_TTL );

		return array(
			'job'   => (string) $state['job'],
			'done'  => true,
			'total' => $total,
			// The nonce is added by hand rather than with wp_nonce_url(), which
			// runs its result through esc_html(): right for an href written into
			// HTML, wrong for a URL that travels as JSON and is assigned to
			// link.href in the browser. The "&" would arrive as "&#038;", the
			// browser would read everything from the "#" on as the fragment, and
			// the job and the nonce would never reach admin-post.php. The screen
			// then shows "the link you followed has expired", which is true and
			// says nothing about the actual cause.
			'url'   => add_query_arg(
				array(
					'action'   => self::ACTION,
					'job'      => (string) $state['job'],
					'_wpnonce' => wp_create_nonce( self::ACTION ),
				),
				admin_url( 'admin-post.php' )
			),
			'name'  => self::file_name( $state ),
			'size'  => size_format( self::zip_size( $state ) ),
		);
	}

	/**
	 * Open the export's ZIP, creating it on the first pass.
	 *
	 * The file is written to the system temp directory rather than the uploads
	 * folder, for the same reason the bundle export does it: everything under
	 * uploads is reachable over HTTP, and this file holds every page of a
	 * handbook that may well be internal.
	 *
	 * @param array<string, mixed> $state Job state, updated in place.
	 * @phpstan-param StaticJob $state
	 * @return ZipArchive|null
	 */
	private static function open_zip( array &$state ): ?ZipArchive {
		$zip  = new ZipArchive();
		$path = (string) $state['zip'];

		if ( '' === $path ) {
			$path = (string) tempnam( sys_get_temp_dir(), 'lh-site' );
			if ( '' === $path ) {
				return null;
			}
			$state['zip'] = $path;
			$flags        = ZipArchive::CREATE | ZipArchive::OVERWRITE;
		} else {
			$flags = ZipArchive::CREATE;
		}

		return true === $zip->open( $path, $flags ) ? $zip : null;
	}

	/**
	 * Whether a page is being rendered for the export right now.
	 *
	 * The export renders as the person who runs it. Parts of a page that are
	 * only for that person, such as the review button (ReviewConfirm), ask
	 * here and stay out of the file.
	 *
	 * @return bool
	 */
	public static function is_rendering(): bool {
		return self::$rendering;
	}

	/**
	 * Render one page into the archive.
	 *
	 * @param ZipArchive            $zip   The open archive.
	 * @param WP_Post               $post  The page.
	 * @param array<string, mixed>  $state Job state, updated in place.
	 * @param array<string, string> $links Exported addresses to their file, from link_targets().
	 * @phpstan-param StaticJob $state
	 * @return void
	 */
	private static function add_page( ZipArchive $zip, WP_Post $post, array &$state, array $links ): void {
		self::$rendering = true;
		try {
			self::add_page_now( $zip, $post, $state, $links );
		} finally {
			self::$rendering = false;
		}
	}

	/**
	 * The work of add_page().
	 *
	 * @param ZipArchive            $zip   The open archive.
	 * @param WP_Post               $post  The page.
	 * @param array<string, mixed>  $state Job state, updated in place.
	 * @param array<string, string> $links Exported addresses to their file, from link_targets().
	 * @phpstan-param StaticJob $state
	 * @return void
	 */
	private static function add_page_now( ZipArchive $zip, WP_Post $post, array &$state, array $links ): void {
		$index = (array) $state['index'];
		$path  = SiteRenderer::path_for( (int) $post->ID, $index );

		$rendered      = self::render_page( $post, $index, (string) $state['template'] );
		$content       = $rendered['content'];
		$body          = $rendered['body'];
		$from_template = $rendered['from_template'];

		$content = self::rewrite( $zip, $content, $path, $links );

		$html = $from_template
			? SiteRenderer::page_from_template( $post, $content, $index, (array) $state['site'] )
			: SiteRenderer::page( $post, $content, $index, (array) $state['site'] );

		// What the style engine gathered while rendering: the flex rules behind a
		// columns block and the like, which live in no stylesheet and would
		// otherwise stack every column on top of the next.
		$supports = (array) $state['supports'];
		$rules    = TemplateRender::block_support_css();
		if ( '' !== $rules ) {
			$supports[ md5( $rules ) ] = $rules;
		}
		$state['supports'] = $supports;

		/**
		 * Filters the HTML of one page of a static export.
		 *
		 * @since 0.72.0
		 *
		 * @param string  $html The complete document.
		 * @param WP_Post $post The page it was built from.
		 * @param string  $path Its path inside the export.
		 */
		$html = (string) apply_filters( 'living_handbook_static_export_page', $html, $post, $path );

		if ( SiteRenderer::has_diagram( $content ) && empty( $state['mermaid'] ) ) {
			// 3.5 MB, so it travels only with an export that has something to
			// draw, and only once however many diagrams follow.
			self::add_plugin_file( $zip, 'assets/js/mermaid.min.js', 'assets/mermaid.js' );
			self::add_plugin_file( $zip, 'assets/js/mermaid-view.js', 'assets/mermaid-view.js' );
			$state['mermaid'] = true;
		}

		$zip->addFromString( $path, $html );

		// The search entry goes to a file beside the archive, not into the job
		// state. Up to 0.75.0 every page's text piled up in the transient, up to
		// four thousand characters a page, and a handbook of two thousand pages
		// made the state larger than the database would take: the next pass found
		// nothing and reported the export as expired.
		$entry = wp_json_encode( SiteRenderer::index_entry( (string) get_the_title( $post ), $path, $body ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( is_string( $entry ) ) {
			file_put_contents( self::entries_file( $state ), $entry . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a working file beside the export archive, in the temp folder.
		}
	}

	/**
	 * Renders one page, through the template where there is one.
	 *
	 * The template first: it puts the blocks where this site put them. The
	 * hand-built page stays as the fallback for an installation whose templates
	 * cannot be read, so an export is never empty for want of one.
	 *
	 * The search index wants the page's own text, not the whole template: up to
	 * 0.75.1 it indexed the rendered template, navigation included, so a word
	 * from the menu found every page. The post content block is caught on its
	 * way through the render instead of rendering the page a second time; the
	 * last one wins, because a post content block nested in the content
	 * finishes before the one around it.
	 *
	 * Whatever the render lists, the navigation above all, lists only the pages
	 * that are in the export. plan() leaves out pages the reader may see on the
	 * site but that do not work without it, a password-protected one for
	 * instance; up to 0.75.1 the navigation of every exported page still named
	 * such a page and linked it to the live site.
	 *
	 * Both filters come off again however the render ends. Up to 0.75.1 a
	 * block that threw left them on, and every later permission check in the
	 * request answered for the export.
	 *
	 * @param WP_Post                          $post     The page.
	 * @param array<int, array<string, mixed>> $index    The export index.
	 * @param string                           $template The prepared template markup.
	 * @phpstan-param ExportIndex $index
	 * @return array{content: string, body: string, from_template: bool}
	 */
	private static function render_page( WP_Post $post, array $index, string $template ): array {
		$body    = '';
		$capture = static function ( $html ) use ( &$body ) {
			$body = (string) $html;
			return $html;
		};

		$only_exported = static function ( $allowed, $post_id ) use ( $index ) {
			if ( $allowed && ! isset( $index[ (int) $post_id ] ) && Handbook::POST_TYPE === get_post_type( (int) $post_id ) ) {
				return false;
			}
			return $allowed;
		};

		add_filter( 'living_handbook_can_view_post', $only_exported, PHP_INT_MAX, 2 );
		try {
			add_filter( 'render_block_core/post-content', $capture );
			try {
				$content = TemplateRender::render( $post, $template );
			} finally {
				remove_filter( 'render_block_core/post-content', $capture );
			}

			$from_template = '' !== trim( $content );
			if ( ! $from_template ) {
				$content = self::render_content( $post );
				$body    = $content;
			} elseif ( '' === trim( $body ) ) {
				// An edited template without a post content block.
				$body = self::render_content( $post );
			}
		} finally {
			remove_filter( 'living_handbook_can_view_post', $only_exported, PHP_INT_MAX );
		}

		return array(
			'content'       => $content,
			'body'          => $body,
			'from_template' => $from_template,
		);
	}

	/**
	 * The file the search entries of a job are collected in, beside its archive.
	 *
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param StaticJob $state
	 * @return string
	 */
	private static function entries_file( array $state ): string {
		return (string) $state['zip'] . '-index';
	}

	/**
	 * Read the collected search entries back.
	 *
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param StaticJob $state
	 * @return array<int, array<string, string>>
	 */
	private static function read_entries( array $state ): array {
		$file = self::entries_file( $state );
		if ( ! is_readable( $file ) ) {
			return array();
		}
		$entries = array();
		foreach ( (array) file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			$entry = json_decode( (string) $line, true );
			if ( is_array( $entry ) ) {
				$entries[] = $entry;
			}
		}
		return $entries;
	}

	/**
	 * Every exported page's address, mapped to its file in the export.
	 *
	 * The handbook's own address is in it as well, as the start page: the
	 * navigation links to it as its top entry, and in the export that place is
	 * index.html rather than a site the reader may not be able to open.
	 *
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param StaticJob $state
	 * @return array<string, string> Address without trailing slash to file path from the export root.
	 */
	private static function link_targets( array $state ): array {
		$index = (array) $state['index'];
		$links = array();
		foreach ( array_keys( $index ) as $id ) {
			$permalink = get_permalink( (int) $id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$links[ untrailingslashit( $permalink ) ] = SiteRenderer::path_for( (int) $id, $index );
			}
		}

		$term_link = get_term_link( (int) $state['term'], Handbooks::TAXONOMY );
		if ( is_string( $term_link ) && '' !== $term_link ) {
			$links[ untrailingslashit( $term_link ) ] = 'index.html';
		}

		return $links;
	}

	/**
	 * Returns the rendered content of a page, as the front end would show it.
	 * See RenderedContent, which the get-page ability shares.
	 *
	 * @param WP_Post $post The page.
	 * @return string
	 */
	private static function render_content( WP_Post $post ): string {
		return RenderedContent::of( $post );
	}

	/**
	 * Point every link and image at something that exists inside the ZIP.
	 *
	 * Three kinds of address are treated differently. A link to another exported
	 * page becomes a relative path to its file. An upload becomes a copy under
	 * assets/media, so the export works offline. Everything else is left exactly
	 * as it is: an outside link still belongs on the internet, and a link to a
	 * page that was not exported stays absolute rather than pointing at a file
	 * that is not there.
	 *
	 * @param ZipArchive            $zip     The open archive.
	 * @param string                $content Rendered content.
	 * @param string                $path    Path of the page being written.
	 * @param array<string, string> $links   Exported addresses to their file, from link_targets().
	 * @return string
	 */
	private static function rewrite( ZipArchive $zip, string $content, string $path, array $links ): string {
		$uploads = wp_get_upload_dir();
		$baseurl = (string) $uploads['baseurl'];
		$basedir = (string) $uploads['basedir'];
		$prefix  = SiteRenderer::root_prefix( $path );

		$content = (string) preg_replace_callback(
			'#(href|src)="([^"]+)"#i',
			static function ( array $found ) use ( $links, $baseurl, $basedir, $prefix, $zip, $path ): string {
				$url   = $found[2];
				$parts = explode( '#', $url, 2 );
				$bare  = untrailingslashit( $parts[0] );
				$hash  = isset( $parts[1] ) ? '#' . $parts[1] : '';

				if ( isset( $links[ $bare ] ) ) {
					return $found[1] . '="' . esc_attr( SiteRenderer::relative( $path, $links[ $bare ] ) . $hash ) . '"';
				}

				if ( '' !== $baseurl && str_starts_with( $url, $baseurl ) ) {
					$relative = ltrim( substr( $url, strlen( $baseurl ) ), '/' );
					$entry    = self::upload_entry( $relative, $basedir );
					if ( '' !== $entry && self::add_media( $zip, $basedir, $entry ) ) {
						return $found[1] . '="' . esc_attr( $prefix . 'assets/media/' . $relative ) . '"';
					}
				}

				return $found[0];
			},
			$content
		);

		// srcset carries the same uploads in a comma-separated list, and a browser
		// reading the export from a folder would go looking for them on the site
		// it came from. Every size referenced there is copied too, so a screen
		// that wants the sharper one gets it out of the ZIP.
		$content = (string) preg_replace_callback(
			'#srcset="([^"]+)"#i',
			static function ( array $found ) use ( $baseurl, $basedir, $prefix, $zip ): string {
				$parts = array_map( 'trim', explode( ',', $found[1] ) );
				$out   = array();
				foreach ( $parts as $part ) {
					$bits = preg_split( '/\s+/', $part );
					if ( ! is_array( $bits ) || array() === $bits ) {
						continue;
					}
					$url = (string) array_shift( $bits );
					if ( '' !== $baseurl && str_starts_with( $url, $baseurl ) ) {
						$relative = ltrim( substr( $url, strlen( $baseurl ) ), '/' );
						$entry    = self::upload_entry( $relative, $basedir );
						if ( '' !== $entry && self::add_media( $zip, $basedir, $entry ) ) {
							$url = $prefix . 'assets/media/' . $relative;
						}
					}
					$out[] = trim( $url . ' ' . implode( ' ', $bits ) );
				}

				return 'srcset="' . esc_attr( implode( ', ', $out ) ) . '"';
			},
			$content
		);

		return $content;
	}

	/**
	 * Put an upload into the archive once, and say whether it is there.
	 *
	 * The archive itself is the record of what it already holds, so the job state
	 * does not carry a list of every file across the passes. And the file goes in
	 * with addFile(), which reads it when the archive is written: up to 0.75.0
	 * every image of a pass was read into memory and held until the archive was
	 * closed.
	 *
	 * @param ZipArchive $zip     The open archive.
	 * @param string     $basedir The uploads folder.
	 * @param string     $entry   Checked path inside it, from upload_entry().
	 * @return bool
	 */
	private static function add_media( ZipArchive $zip, string $basedir, string $entry ): bool {
		$name = 'assets/media/' . $entry;
		if ( false !== $zip->locateName( $name ) ) {
			return true;
		}
		return $zip->addFile( $basedir . '/' . $entry, $name );
	}

	/**
	 * The path, relative to the uploads folder, of a file a page links to, or ''
	 * when that link must not be followed into the archive.
	 *
	 * The part after the uploads URL comes from page content, which any author
	 * writes. Appended to the uploads folder unchecked, "../../wp-config.php"
	 * put the site's database password into the ZIP (0.75.0). So the path is
	 * decoded, may not climb out with "..", must resolve to a regular file that
	 * really lies inside the uploads folder (which also catches a symlink
	 * pointing out of it), and must have a file type this site accepts as an
	 * upload: whatever a page may link to there, only media is copied.
	 *
	 * The decoded form is what is returned, so a file named "a b.png", linked
	 * as "a%20b.png", is found on disk and lands in the archive under the name
	 * the browser will ask for.
	 *
	 * @param string $relative The link with the uploads URL removed.
	 * @param string $basedir  The uploads folder.
	 * @return string
	 */
	private static function upload_entry( string $relative, string $basedir ): string {
		$relative = (string) preg_replace( '/[?#].*$/', '', $relative );
		$decoded  = rawurldecode( $relative );
		if ( '' === $decoded || str_contains( $decoded, "\0" ) || str_contains( $decoded, '\\' ) ) {
			return '';
		}
		foreach ( explode( '/', $decoded ) as $segment ) {
			if ( '..' === $segment || '.' === $segment ) {
				return '';
			}
		}

		$root = realpath( $basedir );
		$file = realpath( $basedir . '/' . $decoded );
		if ( false === $root || false === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			return '';
		}
		if ( ! str_starts_with( $file, rtrim( $root, '/' ) . '/' ) ) {
			return '';
		}

		$type = wp_check_filetype( $file, get_allowed_mime_types() );
		if ( empty( $type['ext'] ) ) {
			return '';
		}

		return $decoded;
	}

	/**
	 * Everything the pages share: the start page, the stylesheet, the script,
	 * the search index and the note in the root of the ZIP.
	 *
	 * @param ZipArchive           $zip   The open archive.
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param StaticJob $state
	 * @return void
	 */
	private static function add_site_files( ZipArchive $zip, array $state ): void {
		$index = (array) $state['index'];
		$site  = (array) $state['site'];

		$zip->addFromString( 'index.html', SiteRenderer::start_page( $index, $site ) );

		$style = SiteRenderer::stylesheet( (string) $state['theme'], implode( "\n", (array) $state['supports'] ) );
		$zip->addFromString( 'assets/style.css', self::localise_css( $zip, $style ) );
		$zip->addFromString( 'assets/site-strings.js', SiteRenderer::script_strings() );
		self::add_plugin_file( $zip, 'assets/js/static-site.js', 'assets/site.js' );
		// The plugin's own frontend script, for one thing it does that an export
		// wants: images and diagrams that enlarge on a click, with the focus
		// handling that goes with it. Its search, filter and feedback parts look
		// for elements this export does not have and quietly do nothing.
		self::add_plugin_file( $zip, 'assets/frontend.js', 'assets/frontend.js' );
		$zip->addFromString( 'assets/search-index.js', SiteRenderer::search_index( self::read_entries( $state ) ) );
		$zip->addFromString( 'README.txt', SiteRenderer::readme( $site ) );
	}

	/**
	 * The size of the finished archive, in bytes.
	 *
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param StaticJob $state
	 * @return int Zero when the file is gone, which the caller shows as "0 B".
	 */
	private static function zip_size( array $state ): int {
		$path = (string) $state['zip'];
		if ( '' === $path || ! is_readable( $path ) ) {
			return 0;
		}
		$size = filesize( $path );

		return is_int( $size ) ? $size : 0;
	}

	/**
	 * Copy everything a stylesheet points at into the archive, and point at the
	 * copies instead.
	 *
	 * Fonts above all: a theme's typography is half its look, and a `@font-face`
	 * whose file stayed on the server turns into a fallback font on the reader's
	 * machine, silently. Background images from theme.json travel the same way.
	 * Anything that does not resolve to a readable file under this installation
	 * is left alone, so a font from a CDN keeps pointing at the CDN.
	 *
	 * @param ZipArchive $zip The open archive.
	 * @param string     $css The stylesheet.
	 * @return string
	 */
	private static function localise_css( ZipArchive $zip, string $css ): string {
		$copied = array();

		return (string) preg_replace_callback(
			'#url\(\s*([\'"]?)(https?://[^\'")]+)\1\s*\)#i',
			static function ( array $found ) use ( $zip, &$copied ): string {
				$url  = (string) $found[2];
				$file = self::local_path_for( $url );
				if ( '' === $file ) {
					return $found[0];
				}

				$name = 'assets/site/' . ltrim( self::asset_name( $url ), '/' );
				if ( ! isset( $copied[ $name ] ) ) {
					$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file, not a request.
					if ( ! is_string( $data ) ) {
						return $found[0];
					}
					$zip->addFromString( $name, $data );
					$copied[ $name ] = true;
				}

				// The stylesheet sits in assets/, so the path is relative to that.
				// Only the leading folder goes: up to 0.75.1 every "assets/" in the
				// path was removed, and a theme font under
				// themes/twentytwentyfive/assets/fonts/ was pointed at a file that
				// is not in the archive.
				return 'url("' . substr( $name, strlen( 'assets/' ) ) . '")';
			},
			$css
		);
	}

	/**
	 * Returns the font or image on disk that an absolute URL of this
	 * installation points at.
	 *
	 * Only fonts and images, and only files that really lie inside the folder
	 * the URL maps to: the path is resolved with realpath(), which also catches
	 * a symbolic link pointing out of it. Up to 0.75.1 any readable file under
	 * the WordPress folder that a url() in the stylesheet named went into the
	 * archive, and ".." was merely deleted from the path.
	 *
	 * @param string $url Absolute URL.
	 * @return string Empty when it is not one of ours, not a font or an image, or not readable.
	 */
	private static function local_path_for( string $url ): string {
		$bare = (string) strtok( $url, '?#' );
		if ( ! self::is_stylesheet_asset( (string) wp_parse_url( $bare, PHP_URL_PATH ) ) ) {
			return '';
		}

		$roots = array(
			content_url()   => WP_CONTENT_DIR,
			includes_url()  => ABSPATH . WPINC,
			site_url( '/' ) => ABSPATH,
		);

		foreach ( $roots as $base_url => $base_dir ) {
			$base_url = untrailingslashit( (string) $base_url );
			if ( '' === $base_url || ! str_starts_with( $bare, $base_url ) ) {
				continue;
			}
			$relative = rawurldecode( substr( $bare, strlen( $base_url ) ) );
			if ( str_contains( $relative, "\0" ) ) {
				continue;
			}

			$root = realpath( (string) $base_dir );
			$file = realpath( untrailingslashit( (string) $base_dir ) . '/' . ltrim( $relative, '/' ) );
			if ( false === $root || false === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
				continue;
			}
			// The resolved file decides, not the name in the URL: a link called
			// font.woff2 may lead to anything.
			if ( str_starts_with( $file, rtrim( $root, '/' ) . '/' ) && self::is_stylesheet_asset( $file ) ) {
				return $file;
			}
		}

		return '';
	}

	/**
	 * Whether a path names a file a stylesheet may take into the export.
	 *
	 * @param string $path File path or URL path.
	 * @return bool
	 */
	private static function is_stylesheet_asset( string $path ): bool {
		return in_array( strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) ), self::STYLESHEET_ASSETS, true );
	}

	/**
	 * A path inside the export for an asset URL, keeping the folders it came in.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	private static function asset_name( string $url ): string {
		$path  = (string) wp_parse_url( (string) strtok( $url, '?#' ), PHP_URL_PATH );
		$parts = array_filter( explode( '/', $path ) );
		$safe  = array();
		foreach ( $parts as $part ) {
			$safe[] = sanitize_file_name( $part );
		}

		return implode( '/', $safe );
	}

	/**
	 * Copy a file shipped with the plugin into the archive.
	 *
	 * @param ZipArchive $zip    The open archive.
	 * @param string     $source Path inside the plugin.
	 * @param string     $target Path inside the archive.
	 * @return bool Whether it was there to copy.
	 */
	private static function add_plugin_file( ZipArchive $zip, string $source, string $target ): bool {
		$path = LIVING_HANDBOOK_DIR . $source;
		if ( ! is_readable( $path ) ) {
			return false;
		}
		$data = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file shipped with this plugin, not a request.
		if ( ! is_string( $data ) ) {
			return false;
		}

		return $zip->addFromString( $target, $data );
	}

	/**
	 * The name the browser saves the file under.
	 *
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param StaticJob $state
	 * @return string
	 */
	private static function file_name( array $state ): string {
		$site = (array) $state['site'];
		$slug = sanitize_title( (string) $site['title'] );
		if ( '' === $slug ) {
			$slug = 'handbook';
		}

		return 'living-handbook-' . $slug . '-site-' . gmdate( 'Y-m-d' ) . '.zip';
	}

	/**
	 * Sends the finished file to the browser and deletes it.
	 *
	 * @return void
	 */
	public function download(): void {
		if ( ! self::can_export() ) {
			wp_die( esc_html__( 'You are not allowed to export handbooks.', 'living-handbook' ), 403 );
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer above.
		$raw   = isset( $_GET['job'] ) ? wp_unslash( $_GET['job'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- TimeBudget::job_id() below is the sanitization, and it keeps case on purpose.
		$state = self::load_job( TimeBudget::job_id( is_string( $raw ) ? $raw : '' ) );
		if ( null === $state || '' === (string) $state['zip'] || ! is_readable( (string) $state['zip'] ) ) {
			// The likeliest reason by far is that it was already fetched: the file
			// is deleted as it is handed over. Saying so beats "no longer
			// available", which reads like something broke.
			wp_die( esc_html__( 'This file has already been downloaded, or the export has expired. Build the website again if you need another copy.', 'living-handbook' ), 404 );
		}

		$path = (string) $state['zip'];

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . self::file_name( $state ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a generated file to the browser.
		readfile( $path );

		wp_delete_file( $path );
		delete_transient( self::JOB_PREFIX . (string) $state['job'] );
		exit;
	}

	/**
	 * Load a job, and only for the person it belongs to.
	 *
	 * @param string $job Job id.
	 * @return array<string, mixed>|null
	 * @phpstan-return StaticJob|null
	 */
	private static function load_job( string $job ): ?array {
		if ( '' === $job ) {
			return null;
		}

		$state = get_transient( self::JOB_PREFIX . $job );
		if ( ! is_array( $state ) || ! isset( $state['user'], $state['queue'] ) ) {
			return null;
		}
		if ( get_current_user_id() !== (int) $state['user'] ) {
			return null;
		}

		/**
		 * Written by plan() and run(), so in their shape.
		 *
		 * @var StaticJob $state
		 */
		return $state;
	}

	/**
	 * How long one pass may take.
	 *
	 * @return float
	 */
	private static function time_budget(): float {
		$budget = TimeBudget::seconds( (float) self::BUDGET );

		/**
		 * Filters how long one pass of a static export may take, in seconds.
		 *
		 * @since 0.72.0
		 *
		 * @param float $budget Seconds. Default 15, less where PHP's own limit is tight.
		 */
		return (float) apply_filters( 'living_handbook_static_export_time_budget', $budget );
	}

	/**
	 * Prints the second half of the export screen: the form for a static website.
	 *
	 * @param array<int, WP_Term> $handbooks The handbooks to offer.
	 * @return void
	 */
	public static function render_form( array $handbooks ): void {
		if ( ! self::can_export() || array() === $handbooks ) {
			return;
		}
		?>
		<hr style="margin:2.5rem 0">
		<h2><?php esc_html_e( 'Export as a website', 'living-handbook' ); ?></h2>
		<p class="description" style="max-width:820px"><?php esc_html_e( 'A ZIP of plain HTML files: the pages, their images, a page list and a search. It opens by double-clicking index.html, with no server and no internet connection. For readers who have no access to this site at all.', 'living-handbook' ); ?></p>
		<div class="notice notice-warning inline" style="max-width:820px"><p>
			<?php esc_html_e( 'A static copy has no access rules. It contains every page you can read in the handbook you choose, and whoever holds the file can read all of it. It also stops being current the moment it is made.', 'living-handbook' ); ?>
		</p></div>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="lh-site-handbook"><?php esc_html_e( 'Handbook', 'living-handbook' ); ?></label></th>
				<td>
					<select id="lh-site-handbook">
						<option value="0"><?php esc_html_e( '— select a handbook —', 'living-handbook' ); ?></option>
						<?php foreach ( $handbooks as $term ) : ?>
							<?php if ( $term instanceof WP_Term ) : ?>
								<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lh-site-area"><?php esc_html_e( 'What to export', 'living-handbook' ); ?></label></th>
				<td>
					<select id="lh-site-area" data-whole="<?php esc_attr_e( '— the whole handbook —', 'living-handbook' ); ?>">
						<option value="0"><?php esc_html_e( '— the whole handbook —', 'living-handbook' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lh-site-theme"><?php esc_html_e( 'Look', 'living-handbook' ); ?></label></th>
				<td>
					<select id="lh-site-theme">
						<?php foreach ( SiteThemes::all() as $key => $theme ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $theme['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( '"Like this site" takes your theme along: its palette, its fonts, its spacing, plus what you set under Appearance. The other looks leave all of that behind and bring their own, which is often the better choice for a copy that goes outside the team.', 'living-handbook' ); ?></p>
				</td>
			</tr>
		</table>
		<p>
			<button type="button" class="button button-primary" id="lh-site-start"><?php esc_html_e( 'Build the website', 'living-handbook' ); ?></button>
			<span id="lh-site-status" role="status" style="margin-inline-start:0.75rem"></span>
		</p>
		<?php
	}
}
