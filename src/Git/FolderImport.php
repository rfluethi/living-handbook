<?php
/**
 * Importing a whole folder, from GitHub or from the plugin's own files.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Git;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Import\ImageRefs;
use LivingHandbook\Import\MediaSideload;
use LivingHandbook\Import\Postprocessor;
use LivingHandbook\PostType\Handbook;
use LivingHandbook\Support\PostIds;
use LivingHandbook\Support\TimeBudget;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports a folder of Markdown files as a tree of handbook pages.
 *
 * Two sources: a folder of a GitHub repository, which runs as a job in passes
 * with a time budget each so no request runs into a timeout, and a local folder
 * on the server, which is how the shipped app handbook is loaded. Both plan the
 * tree with FolderPlan, create a page per file and per folder, place each page
 * under its parent and resolve the links once every page exists.
 *
 * Each GitHub page is created and pulled through GitSync, which this holds.
 * Split out of GitSync in 0.83.0, unchanged in behaviour.
 *
 * The job keeps its place between passes in a state of the shape below.
 * final and archive are optional because a state saved by an earlier version
 * may lack them; job is set once the job has paused.
 *
 * @since 0.83.0
 *
 * @phpstan-type ImportItem array{kind: 'folder', path: string, index: string}|array{kind: 'file', path: string, folder: string}
 * @phpstan-type ImportJob array{
 *     parsed: array{owner: string, repo: string, branch: string, path: string},
 *     handbook: int,
 *     publish: bool,
 *     queue: array<int, ImportItem>,
 *     position: int,
 *     final?: int,
 *     folder_id: array<string, int>,
 *     ids: array<int, int>,
 *     auto: int,
 *     notes: array<int, string>,
 *     archive?: string,
 *     user: int,
 *     job?: string
 * }
 */
final class FolderImport {

	/**
	 * The sync the pages are created and pulled through.
	 *
	 * @var GitSync
	 */
	private GitSync $sync;

	/**
	 * Takes the sync the pages are created and pulled through.
	 *
	 * @param GitSync|null $sync The sync; a new one when none is given.
	 */
	public function __construct( ?GitSync $sync = null ) {
		$this->sync = $sync ?? new GitSync();
	}

	/**
	 * How many left-over pages a load names one by one before it counts the
	 * rest. A result screen with a hundred lines is not read.
	 */
	private const MAX_NOTED_PAGES = 20;

	/**
	 * Local pages a load found by their source path but left alone, because
	 * they were loaded without the connection to the shipped copy. Collected
	 * by create_local_page() for the run of import_local_folder() in progress.
	 *
	 * @var array<int, int>
	 */
	private array $kept_local = array();

	/**
	 * How many files one folder import may create. A guard against pointing the
	 * import at a repository root and waiting for a thousand pages.
	 */
	private const MAX_FOLDER_FILES = 200;

	/**
	 * How long one pass of a folder import may take, in seconds.
	 *
	 * A folder import creates pages one by one, and a few hundred pages take
	 * longer than PHP is allowed to run. Rather than racing the limit, the import
	 * stops on its own after this many seconds, saves what is left and asks the
	 * browser to come back for the rest.
	 */
	private const IMPORT_BUDGET = 20;

	/**
	 * Prefix of the transient a paused import is kept in.
	 */
	private const JOB_PREFIX = 'living_handbook_import_';

	/**
	 * How long a paused import waits to be continued, in seconds.
	 */
	private const JOB_TTL = HOUR_IN_SECONDS;

	/**
	 * Imports every Markdown file under a GitHub folder (a tree URL) as a locked
	 * page, keeping the folder structure as page hierarchy.
	 *
	 * Subfolders are descended into. The whole repository tree is read in a
	 * single request to the Git trees API, not one contents request per folder:
	 * unauthenticated GitHub allows 60 requests an hour, so a walk that spends
	 * one on every folder runs out on a documentation repository of any size.
	 *
	 * A folder becomes a page, so the structure survives the import. Which page
	 * depends on what is in it: an index.md or README.md becomes the folder's own
	 * page and its siblings hang under it; a folder with neither gets a page made
	 * from its name, holding the area entries block, because a level that exists
	 * in the repository but not in the handbook would break the navigation.
	 *
	 * A large import does not finish in one request, so it does not try to: after
	 * IMPORT_BUDGET seconds it stops at a whole page, saves what is left and comes
	 * back with a job id. Call it again with that id to carry on. See run_job().
	 *
	 * @param string $tree_url    A github.com tree URL to a folder.
	 * @param int    $handbook_id Optional handbook term id.
	 * @param bool   $publish     Whether newly created pages are published rather than drafted.
	 * @param string $resume      Job id of a paused import to carry on with.
	 * @return array<string, mixed>|WP_Error The pages on success, a WP_Error on failure.
	 */
	public function import_folder( string $tree_url, int $handbook_id = 0, bool $publish = false, string $resume = '' ) {
		if ( '' !== $resume ) {
			$state = self::load_job( $resume );
			if ( null === $state ) {
				return new WP_Error(
					'living_handbook_import',
					__( 'This import cannot be continued: it was paused too long ago and its state is gone. Start it again, already imported pages are found and updated rather than duplicated.', 'living-handbook' ),
					array( 'status' => 410 )
				);
			}
			return $this->run_job( $state );
		}

		$state = $this->plan_job( $tree_url, $handbook_id, $publish );
		if ( is_wp_error( $state ) ) {
			return $state;
		}

		return $this->run_job( $state );
	}

	/**
	 * Imports a whole folder in one call, as far as GitHub lets it.
	 *
	 * The chunked import exists for the browser, which can come back for the rest.
	 * A caller inside PHP cannot, so this one loops over the passes until the
	 * import is done. Only use it where the run is known to be small, for
	 * example the app handbook loaded from a GitHub override.
	 *
	 * The loop stops when GitHub's request limit is used up, and the result
	 * then carries the job id, retry_after and the note that says when to try
	 * again. Up to 0.75.1 it went on with the next pass: every pass asked for
	 * one more file, was refused and lost that page.
	 *
	 * @param string $tree_url    A github.com tree URL to a folder.
	 * @param int    $handbook_id Optional handbook term id.
	 * @param bool   $publish     Whether newly created pages are published rather than drafted.
	 * @return array<string, mixed>|WP_Error
	 */
	public function import_folder_complete( string $tree_url, int $handbook_id = 0, bool $publish = false ) {
		$result = $this->import_folder( $tree_url, $handbook_id, $publish );

		while ( is_array( $result ) && isset( $result['job'] ) && ! isset( $result['retry_after'] ) ) {
			$next = $this->import_folder( '', 0, false, (string) $result['job'] );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$result['pages'] = array_merge( $result['pages'], $next['pages'] );
			$result['notes'] = array_merge( $result['notes'] ?? array(), $next['notes'] ?? array() );
			unset( $result['job'], $result['phase'], $result['remaining'], $result['total'] );
			// What the last pass says about carrying on is what counts.
			foreach ( array( 'job', 'phase', 'remaining', 'total', 'retry_after' ) as $key ) {
				if ( isset( $next[ $key ] ) ) {
					$result[ $key ] = $next[ $key ];
				}
			}
		}

		if ( is_array( $result ) && array() === ( $result['notes'] ?? array() ) ) {
			unset( $result['notes'] );
		}
		return $result;
	}

	/**
	 * Read the repository tree and turn it into a work list.
	 *
	 * @param string $tree_url    A github.com tree URL to a folder.
	 * @param int    $handbook_id Optional handbook term id.
	 * @param bool   $publish     Whether newly created pages are published.
	 * @return array<string, mixed>|WP_Error The job state, ready to run.
	 * @phpstan-return ImportJob|WP_Error
	 */
	private function plan_job( string $tree_url, int $handbook_id, bool $publish ) {
		// The scheduled sync collects archives of abandoned imports, but a site
		// with the sync switched off has no scheduled run. Starting a new import
		// is the other moment it is safe to do: a paused import older than its
		// job's lifetime can no longer be continued.
		ArchiveSource::cleanup_stale( 2 * self::JOB_TTL );

		$candidates = FolderPlan::tree_url_candidates( $tree_url );
		if ( array() === $candidates ) {
			return new WP_Error( 'living_handbook_import', __( 'Not a GitHub folder URL.', 'living-handbook' ), array( 'status' => 400 ) );
		}

		// A branch may contain slashes, and the URL does not say where the branch
		// ends and the folder begins: "tree/feature/x/docs" is branch "feature"
		// with folder "x/docs", or branch "feature/x" with folder "docs". GitHub
		// itself decides by looking at its refs. Here every reading is tried,
		// shortest branch first, and the first the tree API knows wins; a branch
		// without a slash, the usual case, costs no extra request.
		$parsed = $candidates[0];
		$tree   = new WP_Error( 'living_handbook_import', __( 'Not a GitHub folder URL.', 'living-handbook' ), array( 'status' => 400 ) );
		foreach ( $candidates as $candidate ) {
			$parsed = $candidate;
			$tree   = $this->fetch_tree( $parsed );
			$data   = is_wp_error( $tree ) ? (array) $tree->get_error_data() : array();
			if ( ! is_wp_error( $tree ) || 404 !== (int) ( $data['github_status'] ?? 0 ) ) {
				break;
			}
		}
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}

		$files = FolderPlan::markdown_under( $tree['entries'], $parsed['path'] );
		if ( array() === $files ) {
			return new WP_Error( 'living_handbook_import', __( 'No Markdown files found in that folder.', 'living-handbook' ), array( 'status' => 404 ) );
		}

		$notes = array();
		if ( true === $tree['truncated'] ) {
			$notes[] = __( 'The repository is too large for GitHub to return its tree in one piece, so this import may be incomplete.', 'living-handbook' );
		}
		if ( count( $files ) > self::MAX_FOLDER_FILES ) {
			$files   = array_slice( $files, 0, self::MAX_FOLDER_FILES );
			$notes[] = sprintf(
				/* translators: %d: maximum number of files imported from one folder. */
				_n(
					'Only the first %d file was imported. Import the remaining subfolders separately.',
					'Only the first %d files were imported. Import the remaining subfolders separately.',
					self::MAX_FOLDER_FILES,
					'living-handbook'
				),
				self::MAX_FOLDER_FILES
			);
		}

		$base = rtrim( $parsed['path'], '/' );
		$plan = FolderPlan::plan_folder_import( $files, $base );

		// Folders first, shallow before deep, so a parent page always exists
		// before the pages that hang under it. Both kinds go in one list, because
		// an import that pauses has to remember one position, not two.
		$queue = array();
		foreach ( $plan['folders'] as $folder ) {
			$queue[] = array(
				'kind'  => 'folder',
				'path'  => $folder['path'],
				'index' => $folder['index'],
			);
		}
		foreach ( $plan['files'] as $file ) {
			$queue[] = array(
				'kind'   => 'file',
				'path'   => $file['path'],
				'folder' => $file['folder'],
			);
		}

		return array(
			'parsed'    => $parsed,
			'handbook'  => $handbook_id,
			'publish'   => $publish,
			'queue'     => $queue,
			'position'  => 0,
			'final'     => 0,
			'folder_id' => array( $base => 0 ),
			'ids'       => array(),
			'auto'      => 0,
			'notes'     => $notes,
			'archive'   => '',
			'user'      => get_current_user_id(),
		);
	}

	/**
	 * Work through the queue until it is empty or the time budget is spent.
	 *
	 * @param array<string, mixed> $state Job state from plan_job() or a transient.
	 * @phpstan-param ImportJob $state
	 * @return array<string, mixed> Pages created in this pass, plus a job id when
	 *                              there is more to do.
	 */
	private function run_job( array $state ): array {
		// What GitHub said about the quota in an earlier pass is stale by now, and
		// the answers of this pass are what count.
		RateLimit::clear();

		$parsed   = $state['parsed'];
		$queue    = $state['queue'];
		$total    = count( $queue );
		$deadline = microtime( true ) + self::time_budget();
		$pages    = array();

		if ( $state['position'] < $total ) {
			$archive_note = $this->open_archive_for_job( $state, $total - $state['position'] );
			if ( '' !== $archive_note ) {
				$state['notes'][] = $archive_note;
			}

			GitSync::defer_links( true );

			try {
				while ( $state['position'] < $total ) {
					$item    = $queue[ $state['position'] ];
					$post_id = $this->import_one( $item, $state );

					++$state['position'];

					if ( $post_id > 0 ) {
						$state['ids'][] = $post_id;
						$pages[]        = self::page_result( $post_id );
					}

					// GitHub refusing further requests is not a reason to carry on and
					// write an error onto every remaining page. Stop here, keep what
					// exists, and say when the import can be continued.
					if ( RateLimit::active() ) {
						$state['notes'][] = RateLimit::message( $state['position'], $total );
						return $this->pause_job( $state, $pages, $total, 'pages', RateLimit::reset_time() );
					}

					// Stop on a whole page, never in the middle of one: the position is
					// only ever saved between two pages, so continuing cannot half-import
					// anything.
					if ( microtime( true ) >= $deadline ) {
						return $this->pause_job( $state, $pages, $total );
					}
				}
			} finally {
				GitSync::defer_links( false );
				if ( $state['position'] >= $total ) {
					CurrentArchive::close();
				}
			}
		}

		if ( ! $this->finalize_job( $state, $deadline ) ) {
			return $this->pause_job( $state, $pages, count( $state['ids'] ), 'links' );
		}

		self::forget_job( $state );

		$result = array( 'pages' => $pages );
		if ( array() !== $state['notes'] ) {
			$result['notes'] = $state['notes'];
		}
		return $result;
	}

	/**
	 * Resolve parents and internal links for the pages of this import.
	 *
	 * This runs after the last page exists, because a link can only be resolved
	 * once its target is there. It is the second phase of the same job, not a
	 * closing flourish: on a handbook of a couple of thousand pages it is tens of
	 * seconds of work, and it used to run in the same request that had just spent
	 * the whole import budget. That request was the one that had to finish, or
	 * the links stayed raw. So it pauses between two pages exactly like the
	 * import does, and the browser comes back for the rest.
	 *
	 * Parents are set here from the folder structure, which is more reliable than
	 * the transport block for a repository that carries none. A link with no page
	 * is turned into text, so nothing is left to 404; the leftovers are reported
	 * so a typo or a missing page is a line in the report, not a click away.
	 *
	 * @param array<string, mixed> $state    Job state, updated in place.
	 * @param float                $deadline When this pass has to stop.
	 * @phpstan-param ImportJob $state
	 * @return bool True when every page is done, false when it paused.
	 */
	private function finalize_job( array &$state, float $deadline ): bool {
		$ids            = array_values( array_map( 'intval', (array) $state['ids'] ) );
		$count          = count( $ids );
		$state['final'] = (int) ( $state['final'] ?? 0 );

		if ( $state['final'] >= $count ) {
			return true;
		}

		Postprocessor::begin_run( array_slice( $ids, $state['final'] ) );

		try {
			while ( $state['final'] < $count ) {
				$report = Postprocessor::finalize_one( $ids[ $state['final'] ] );
				++$state['final'];

				foreach ( $report['unresolved'] as $link ) {
					$state['notes'][] = self::unresolved_note( $link );
				}

				if ( $state['final'] < $count && microtime( true ) >= $deadline ) {
					return false;
				}
			}
		} finally {
			Postprocessor::end_run();
		}

		return true;
	}

	/**
	 * The report line for an internal link that points at no page.
	 *
	 * @param array{source: string, target: string} $link Page title the link is on, and the link target.
	 * @return string
	 */
	private static function unresolved_note( array $link ): string {
		return sprintf(
			/* translators: 1: page title the link is on, 2: link target file name. */
			__( 'On "%1$s": the link to %2$s points at no page, so it was shown as plain text. Add that page, or fix the link.', 'living-handbook' ),
			$link['source'],
			$link['target']
		);
	}

	/**
	 * Create the page for one entry of the work list.
	 *
	 * @param array<string, string> $item  Queue entry.
	 * @param array<string, mixed>  $state Job state, updated in place.
	 * @phpstan-param ImportItem $item
	 * @phpstan-param ImportJob $state
	 * @return int Post id, or 0 when nothing was created.
	 */
	private function import_one( array $item, array &$state ): int {
		$parsed = $state['parsed'];

		if ( 'folder' === $item['kind'] ) {
			if ( '' !== $item['index'] ) {
				// The index file's own name (index/README) is a poor slug, so the
				// folder name is used instead.
				$post_id = $this->sync->create_github_page( FolderPlan::raw_url( $parsed, $item['index'] ), $state['handbook'], '', $state['publish'], basename( $item['path'] ) );
			} else {
				$post_id = $this->create_folder_page( $parsed, $item['path'], $state['handbook'], $state['publish'] );
			}
			if ( 0 === $post_id ) {
				return 0;
			}

			$state['folder_id'][ $item['path'] ] = $post_id;
			$state['auto']                      += 10;
			$this->place( $post_id, self::parent_id_for( $state['folder_id'], FolderPlan::dirname_of( $item['path'] ) ), $state['auto'] );
			// The repository path lets internal links resolve exactly by path,
			// regardless of the page's slug (a README's page takes the folder's).
			if ( '' !== $item['index'] ) {
				update_post_meta( $post_id, Postprocessor::META_SOURCE_PATH, $item['index'] );
			}
			return $post_id;
		}

		$post_id = $this->sync->create_github_page( FolderPlan::raw_url( $parsed, $item['path'] ), $state['handbook'], '', $state['publish'] );
		if ( 0 === $post_id ) {
			return 0;
		}

		$state['auto'] += 10;
		$this->place( $post_id, self::parent_id_for( $state['folder_id'], $item['folder'] ), $state['auto'] );
		update_post_meta( $post_id, Postprocessor::META_SOURCE_PATH, $item['path'] );
		return $post_id;
	}

	/**
	 * Save what is left of an import and report back what was done so far.
	 *
	 * The downloaded archive is kept, not deleted: the next pass reopens the same
	 * file instead of downloading the repository again.
	 *
	 * @param array<string, mixed>             $state    Job state.
	 * @param array<int, array<string, mixed>> $pages    Pages created in this pass.
	 * @param int                              $total    Length of the work list of this phase.
	 * @param string                           $phase    'pages' while importing, 'links' while resolving.
	 * @param int                              $retry_at Unix time before which it makes no sense to continue, or 0.
	 * @phpstan-param ImportJob $state
	 * @return array<string, mixed>
	 */
	private function pause_job( array $state, array $pages, int $total, string $phase = 'pages', int $retry_at = 0 ): array {
		$state['archive'] = CurrentArchive::detach();

		$job          = isset( $state['job'] ) ? (string) $state['job'] : wp_generate_password( 24, false );
		$state['job'] = $job;
		set_transient( self::JOB_PREFIX . $job, $state, self::JOB_TTL );

		$remaining = 'links' === $phase
			? $total - (int) ( $state['final'] ?? 0 )
			: $total - (int) $state['position'];

		$result = array(
			'pages'     => $pages,
			'job'       => $job,
			'phase'     => $phase,
			'remaining' => max( 0, $remaining ),
			'total'     => $total,
		);
		// Asking again before this has passed only spends another refusal, so the
		// browser is told to stop rather than to keep knocking.
		if ( $retry_at > time() ) {
			$result['retry_after'] = $retry_at - time();
		}
		if ( array() !== $state['notes'] ) {
			$result['notes'] = $state['notes'];
			// Notes travel with the first pass that produced them; the next pass
			// starts with a clean list so the browser does not show them twice.
			$state['notes'] = array();
			set_transient( self::JOB_PREFIX . $job, $state, self::JOB_TTL );
		}
		return $result;
	}

	/**
	 * Read a paused import back, if it is this user's and still there.
	 *
	 * @param string $job Job id from the browser.
	 * @return array<string, mixed>|null
	 * @phpstan-return ImportJob|null
	 */
	private static function load_job( string $job ) {
		$job = TimeBudget::job_id( $job );
		if ( '' === $job ) {
			return null;
		}

		$state = get_transient( self::JOB_PREFIX . $job );
		if ( ! is_array( $state ) || ! isset( $state['queue'], $state['position'], $state['parsed'] ) ) {
			return null;
		}

		// An import belongs to whoever started it. Someone else guessing the id
		// must not be able to write pages under it.
		if ( (int) ( $state['user'] ?? 0 ) !== get_current_user_id() ) {
			return null;
		}

		return self::job_shape( $state );
	}

	/**
	 * A stored job in the shape the import works with. A transient comes back
	 * as whatever was stored, and a plugin or an object cache can change it on
	 * the way, so every field is read and typed again; a queue entry that is
	 * neither a folder nor a file is left out.
	 *
	 * @since 0.84.0
	 *
	 * @param array<mixed> $state Stored job.
	 * @return array<string, mixed>|null
	 * @phpstan-return ImportJob|null
	 */
	private static function job_shape( array $state ) {
		$parsed = $state['parsed'];
		if ( ! is_array( $parsed ) || ! is_array( $state['queue'] ) ) {
			return null;
		}

		$queue = array();
		foreach ( $state['queue'] as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['kind'], $item['path'] ) ) {
				continue;
			}
			if ( 'folder' === $item['kind'] ) {
				$queue[] = array(
					'kind'  => 'folder',
					'path'  => (string) $item['path'],
					'index' => (string) ( $item['index'] ?? '' ),
				);
			} elseif ( 'file' === $item['kind'] ) {
				$queue[] = array(
					'kind'   => 'file',
					'path'   => (string) $item['path'],
					'folder' => (string) ( $item['folder'] ?? '' ),
				);
			}
		}

		$job = array(
			'parsed'    => array(
				'owner'  => (string) ( $parsed['owner'] ?? '' ),
				'repo'   => (string) ( $parsed['repo'] ?? '' ),
				'branch' => (string) ( $parsed['branch'] ?? '' ),
				'path'   => (string) ( $parsed['path'] ?? '' ),
			),
			'handbook'  => (int) ( $state['handbook'] ?? 0 ),
			'publish'   => (bool) ( $state['publish'] ?? false ),
			'queue'     => $queue,
			'position'  => (int) $state['position'],
			'final'     => (int) ( $state['final'] ?? 0 ),
			'folder_id' => array_map( 'intval', is_array( $state['folder_id'] ?? null ) ? $state['folder_id'] : array() ),
			'ids'       => array_map( 'intval', is_array( $state['ids'] ?? null ) ? $state['ids'] : array() ),
			'auto'      => (int) ( $state['auto'] ?? 0 ),
			'notes'     => array_map( 'strval', is_array( $state['notes'] ?? null ) ? $state['notes'] : array() ),
			'archive'   => (string) ( $state['archive'] ?? '' ),
			'user'      => (int) ( $state['user'] ?? 0 ),
		);
		if ( isset( $state['job'] ) ) {
			$job['job'] = (string) $state['job'];
		}

		return $job;
	}

	/**
	 * Drop a finished import's saved state.
	 *
	 * @param array<string, mixed> $state Job state.
	 * @phpstan-param ImportJob $state
	 * @return void
	 */
	private static function forget_job( array $state ): void {
		if ( isset( $state['job'] ) && '' !== (string) $state['job'] ) {
			delete_transient( self::JOB_PREFIX . (string) $state['job'] );
		}
	}

	/**
	 * How many seconds one pass of an import may take.
	 *
	 * Stays well inside PHP's own limit where there is one, because the pass has
	 * to finish its current page and answer the browser after the budget is up.
	 *
	 * @return float
	 */
	private static function time_budget(): float {
		$budget = TimeBudget::seconds( (float) self::IMPORT_BUDGET );

		/**
		 * Filters how long one pass of a folder import may take, in seconds.
		 *
		 * @since 0.55.0
		 *
		 * @param float $budget Seconds. Default 20, less where PHP's own limit is tight.
		 */
		return (float) apply_filters( 'living_handbook_import_time_budget', $budget );
	}

	/**
	 * Open the repository archive for this pass of the import.
	 *
	 * A paused import carries the path of the archive it already downloaded, so
	 * continuing costs no request at all. Without one, the archive is downloaded
	 * when enough work is left to make it worth it.
	 *
	 * @param array<string, mixed> $state     Job state, updated in place.
	 * @param int                  $remaining Pages still to import.
	 * @phpstan-param ImportJob $state
	 * @return string A note for the import report, or an empty string.
	 */
	private function open_archive_for_job( array &$state, int $remaining ): string {
		$parsed = $state['parsed'];
		$kept   = (string) ( $state['archive'] ?? '' );

		if ( '' !== $kept ) {
			$archive = new ArchiveSource();
			if ( true === $archive->open_file( $kept ) ) {
				CurrentArchive::adopt( $archive, $parsed );
				return '';
			}
			$state['archive'] = '';
		}

		$note             = CurrentArchive::open_if_worthwhile( $parsed, $remaining );
		$state['archive'] = CurrentArchive::path();
		return $note;
	}

	/**
	 * Imports a local folder of Markdown as handbook pages, the same way the
	 * GitHub folder import does, but reading the files from disk.
	 *
	 * This is how the app handbook that ships inside the plugin is loaded, so it
	 * needs no network and always matches the installed version. Images
	 * referenced by a relative path are sideloaded from the folder, and internal
	 * links are resolved once every page of the import exists. The pages are
	 * found again by their stored source path, so a re-load refreshes them
	 * instead of duplicating.
	 *
	 * With $managed (the default) the pages are marked as part of the shipped
	 * copy: their editor is locked and a later load replaces their content.
	 * Without it, new pages are ordinary pages, free to edit and never touched
	 * by a later load. A page that already carries the mark from an earlier
	 * managed load keeps it, and with it the lock.
	 *
	 * @param string $dir         Absolute path to the folder.
	 * @param int    $handbook_id Optional handbook term id.
	 * @param bool   $publish     Whether new pages are published rather than drafted.
	 * @param bool   $managed     Whether the pages stay tied to the shipped copy: locked in the editor
	 *                            and refreshed by a later load.
	 * @return array<string, mixed>|WP_Error The pages on success, a WP_Error on failure.
	 */
	public function import_local_folder( string $dir, int $handbook_id = 0, bool $publish = false, bool $managed = true ) {
		$dir = rtrim( $dir, '/' );
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return new WP_Error( 'living_handbook_import', __( 'The app handbook folder was not found in the plugin.', 'living-handbook' ), array( 'status' => 404 ) );
		}

		$files = FolderPlan::local_markdown_paths( $dir );
		if ( array() === $files ) {
			return new WP_Error( 'living_handbook_import', __( 'No Markdown files were found in the app handbook folder.', 'living-handbook' ), array( 'status' => 404 ) );
		}

		$notes = array();
		if ( count( $files ) > self::MAX_FOLDER_FILES ) {
			$files   = array_slice( $files, 0, self::MAX_FOLDER_FILES );
			$notes[] = sprintf(
				/* translators: %d: maximum number of files imported from one folder. */
				_n( 'Only the first %d file was imported.', 'Only the first %d files were imported.', self::MAX_FOLDER_FILES, 'living-handbook' ),
				self::MAX_FOLDER_FILES
			);
		}

		$plan             = FolderPlan::plan_folder_import( $files, '' );
		$pages            = array();
		$ids              = array();
		$folder_id        = array( '' => 0 );
		$auto             = 0;
		$this->kept_local = array();

		// Pages are created here and their links resolved below, once every page
		// of the handbook exists. See GitSync::defer_links().
		GitSync::defer_links( true );

		foreach ( $plan['folders'] as $folder ) {
			if ( '' !== $folder['index'] ) {
				$post_id = $this->create_local_page( $dir, $folder['index'], $handbook_id, $publish, basename( $folder['path'] ), $managed );
			} else {
				$post_id = $this->create_local_folder_page( $folder['path'], $handbook_id, $publish, $managed );
			}
			if ( 0 === $post_id ) {
				continue;
			}
			$folder_id[ $folder['path'] ] = $post_id;
			$auto                        += 10;
			if ( in_array( $post_id, $this->kept_local, true ) ) {
				// Left where its owner put it, see create_local_page().
				continue;
			}
			$this->place( $post_id, self::parent_id_for( $folder_id, FolderPlan::dirname_of( $folder['path'] ) ), $auto );
			if ( '' !== $folder['index'] ) {
				update_post_meta( $post_id, Postprocessor::META_SOURCE_PATH, $folder['index'] );
			}
			$ids[]   = $post_id;
			$pages[] = self::page_result( $post_id );
		}

		foreach ( $plan['files'] as $file ) {
			$post_id = $this->create_local_page( $dir, $file['path'], $handbook_id, $publish, '', $managed );
			if ( 0 === $post_id ) {
				continue;
			}
			$auto += 10;
			if ( in_array( $post_id, $this->kept_local, true ) ) {
				continue;
			}
			$this->place( $post_id, self::parent_id_for( $folder_id, $file['folder'] ), $auto );
			update_post_meta( $post_id, Postprocessor::META_SOURCE_PATH, $file['path'] );
			$ids[]   = $post_id;
			$pages[] = self::page_result( $post_id );
		}

		GitSync::defer_links( false );

		$report = Postprocessor::finalize_report( $ids );
		foreach ( $report['unresolved'] as $link ) {
			$notes[] = self::unresolved_note( $link );
		}

		$notes = array_merge( $notes, $this->reload_notes( $handbook_id, $ids ) );

		$result = array( 'pages' => $pages );
		if ( array() !== $notes ) {
			$result['notes'] = $notes;
		}
		return $result;
	}

	/**
	 * What a load of the shipped handbook left alone, in words.
	 *
	 * Two kinds of page. Those loaded without the connection to the source,
	 * which create_local_page() no longer overwrites. And those still tied to
	 * the shipped copy that this load did not touch: their file was removed or
	 * renamed in this version. Up to 0.75.1 they stayed published, locked and in
	 * the navigation without anybody being told (decided on 2026-10-27: name
	 * them, delete nothing). They are found in the target handbook only; one
	 * handbook holds one shipped entry, because the source paths of two entries
	 * would collide in it anyway.
	 *
	 * @param int        $handbook_id Target handbook, 0 for none.
	 * @param array<int> $touched     Pages written by this load.
	 * @return array<int, string>
	 */
	private function reload_notes( int $handbook_id, array $touched ): array {
		$notes = array();

		foreach ( array_unique( $this->kept_local ) as $post_id ) {
			$notes[] = sprintf(
				/* translators: %s: page title. */
				__( '"%s" was loaded without the connection to the source and may have been edited since, so it was left as it is. To get the current version, move it to the trash and load the handbook again.', 'living-handbook' ),
				get_the_title( $post_id )
			);
		}
		$this->kept_local = array();

		if ( $handbook_id <= 0 ) {
			return $notes;
		}

		$tied  = get_posts(
			AccessController::internal(
				array(
					'post_type'      => Handbook::POST_TYPE,
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => GitSync::META_APP, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once per load of the shipped handbook, on a key only its pages carry.
					'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see meta_key.
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- narrows the lookup to the target handbook.
						array(
							'taxonomy'         => Handbooks::TAXONOMY,
							'field'            => 'term_id',
							'terms'            => $handbook_id,
							'include_children' => false,
						),
					),
				)
			)
		);
		$stale = array_values( array_diff( PostIds::of( $tied ), array_map( 'intval', $touched ) ) );

		$shown = array_slice( $stale, 0, self::MAX_NOTED_PAGES );
		foreach ( $shown as $post_id ) {
			$notes[] = sprintf(
				/* translators: %s: page title. */
				__( '"%s" is no longer part of the shipped handbook. It was left as it is; delete it if you no longer need it.', 'living-handbook' ),
				get_the_title( $post_id )
			);
		}
		if ( count( $stale ) > count( $shown ) ) {
			$notes[] = sprintf(
				/* translators: %d: number of further pages not listed. */
				_n( '… and %d more page that is no longer part of the shipped handbook.', '… and %d more pages that are no longer part of the shipped handbook.', count( $stale ) - count( $shown ), 'living-handbook' ),
				count( $stale ) - count( $shown )
			);
		}

		return $notes;
	}

	/**
	 * Read the repository tree in one request.
	 *
	 * @param array{owner:string, repo:string, branch:string, path:string} $parsed Parsed tree URL.
	 * @return array{entries: array<int, array<string, mixed>>, truncated: bool}|WP_Error
	 */
	private function fetch_tree( array $parsed ) {
		$api = 'https://api.github.com/repos/' . rawurlencode( $parsed['owner'] ) . '/' . rawurlencode( $parsed['repo'] )
			. '/git/trees/' . rawurlencode( $parsed['branch'] ) . '?recursive=1';

		$response = wp_safe_remote_get(
			$api,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 5 * MB_IN_BYTES,
				'headers'             => array(
					'User-Agent' => 'LivingHandbook',
					'Accept'     => 'application/vnd.github+json',
				),
			)
		);
		RateLimit::note( $response );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'living_handbook_import', $response->get_error_message(), array( 'status' => 502 ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			if ( RateLimit::active() && in_array( $code, array( 403, 429 ), true ) ) {
				return new WP_Error(
					'living_handbook_import',
					sprintf(
						/* translators: %s: local time the GitHub request limit resets. */
						__( 'GitHub\'s hourly request limit is used up. It allows 60 requests an hour without a login, and comes back at %s.', 'living-handbook' ),
						wp_date( (string) get_option( 'time_format', 'H:i' ), RateLimit::reset_time() )
					),
					array( 'status' => 429 )
				);
			}
			return new WP_Error(
				'living_handbook_import',
				/* translators: %d: HTTP status code returned by the GitHub API. */
				sprintf( __( 'GitHub API HTTP %d', 'living-handbook' ), $code ),
				array(
					'status'        => 502,
					'github_status' => $code,
				)
			);
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! isset( $body['tree'] ) || ! is_array( $body['tree'] ) ) {
			return new WP_Error( 'living_handbook_import', __( 'Unexpected GitHub API response.', 'living-handbook' ), array( 'status' => 502 ) );
		}

		return array(
			'entries'   => $body['tree'],
			'truncated' => ! empty( $body['truncated'] ),
		);
	}

	/**
	 * The page a folder's contents hang under, falling back to the nearest
	 * ancestor that has one.
	 *
	 * @param array<string, int> $folder_id Folder path to post ID.
	 * @param string             $folder    Folder path.
	 * @return int Post ID, or 0 for a top-level page.
	 */
	private static function parent_id_for( array $folder_id, string $folder ): int {
		while ( '' !== $folder ) {
			if ( isset( $folder_id[ $folder ] ) ) {
				return $folder_id[ $folder ];
			}
			$folder = FolderPlan::dirname_of( $folder );
		}
		return isset( $folder_id[''] ) ? $folder_id[''] : 0;
	}

	/**
	 * Creates, or finds again, the page that stands for a repository folder
	 * without its own Markdown file. See folder_page().
	 *
	 * @param array{owner:string, repo:string, branch:string, path:string} $parsed      Parsed tree URL.
	 * @param string                                                       $folder      Folder path.
	 * @param int                                                          $handbook_id Optional handbook term id.
	 * @param bool                                                         $publish     Whether the page is published rather than drafted.
	 * @return int Post ID, or 0.
	 */
	private function create_folder_page( array $parsed, string $folder, int $handbook_id = 0, bool $publish = false ): int {
		$marker = $parsed['owner'] . '/' . $parsed['repo'] . '@' . $parsed['branch'] . ':' . $folder;

		return $this->folder_page( $marker, $folder, $handbook_id, $publish, false );
	}

	/**
	 * Finds again, or creates, the page for a folder without its own Markdown
	 * file, by the marker that names the folder and where it came from.
	 *
	 * The page is not synced, because there is no file behind it, and it
	 * carries the area entries block so it lists what is inside it instead of
	 * being blank.
	 *
	 * @param string $marker      Where the folder came from: repository, branch and path, or "local:" and the path.
	 * @param string $folder      Folder path.
	 * @param int    $handbook_id Optional handbook term id.
	 * @param bool   $publish     Whether a new page is published rather than drafted.
	 * @param bool   $managed     Whether a new page is marked as part of the shipped app handbook.
	 * @return int Post ID, or 0.
	 */
	private function folder_page( string $marker, string $folder, int $handbook_id, bool $publish, bool $managed ): int {
		$existing = get_posts(
			AccessController::internal(
				array(
					'post_type'      => Handbook::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => GitSync::META_FOLDER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup per folder of an import, on a key only folder pages carry.
					'meta_value'     => $marker, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see meta_key.
				)
			)
		);
		if ( ! empty( $existing ) ) {
			return PostIds::first( $existing );
		}

		$name  = basename( $folder );
		$title = ucfirst( trim( (string) preg_replace( '/[-_]+/', ' ', $name ) ) );

		$inserted = wp_insert_post(
			array(
				'post_type'    => Handbook::POST_TYPE,
				'post_status'  => $publish ? 'publish' : 'draft',
				'post_title'   => '' !== $title ? $title : $name,
				'post_name'    => sanitize_title( $name ),
				'post_content' => '<!-- wp:living-handbook/entry {"display":"cards"} /-->',
			),
			true
		);
		if ( is_wp_error( $inserted ) ) {
			return 0;
		}

		$post_id = (int) $inserted;
		update_post_meta( $post_id, GitSync::META_FOLDER, $marker );
		update_post_meta( $post_id, GitSync::META_SOURCE, GitSync::SOURCE_WORDPRESS );
		if ( $managed ) {
			update_post_meta( $post_id, GitSync::META_APP, '1' );
		}
		if ( 0 < $handbook_id ) {
			wp_set_object_terms( $post_id, array( $handbook_id ), Handbooks::TAXONOMY );
		}
		return $post_id;
	}

	/**
	 * Creates, or refreshes on a re-load, a handbook page from a local Markdown
	 * file.
	 *
	 * Its source path is stored so a re-load finds it again instead of
	 * duplicating. With $managed the page is marked as part of the shipped copy
	 * (locked editor, refreshed on reload); without it a new page is an ordinary
	 * page. The mark is only ever set here, never removed: a page marked by an
	 * earlier load stays marked.
	 *
	 * @param string $base_dir      Absolute folder the import points at.
	 * @param string $rel_path      File path relative to that folder.
	 * @param int    $handbook_id   Optional handbook term id.
	 * @param bool   $publish       Whether a new page is published rather than drafted.
	 * @param string $slug_override Slug to use instead of the one from the file name.
	 * @param bool   $managed       Whether the page stays tied to the shipped source (locked editor, refreshed on reload).
	 * @return int Post id, or 0 on failure.
	 */
	private function create_local_page( string $base_dir, string $rel_path, int $handbook_id, bool $publish, string $slug_override = '', bool $managed = true ): int {
		$abs = rtrim( $base_dir, '/' ) . '/' . ltrim( $rel_path, '/' );
		if ( ! is_file( $abs ) || ! is_readable( $abs ) ) {
			return 0;
		}
		$slug = '' !== $slug_override
			? sanitize_title( $slug_override )
			: sanitize_title( pathinfo( $rel_path, PATHINFO_FILENAME ) );

		$post_id = GitSync::find_by_meta( Postprocessor::META_SOURCE_PATH, $rel_path, $handbook_id );
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			$post_id = 0;
		}
		$created_new = ( 0 === $post_id );
		// A page loaded without the connection to the source carries no marker:
		// it was handed over as an ordinary page, and somebody may have edited it
		// since. Up to 0.75.1 a later load found it by its path all the same and
		// wrote the shipped text over those edits. Decided on 2026-10-27: such a
		// page is left alone, and the load says so. It is still returned, so the
		// pages below it keep their parent and links to it still resolve.
		if ( $post_id > 0 && '1' !== (string) get_post_meta( $post_id, GitSync::META_APP, true ) ) {
			$this->kept_local[] = $post_id;
			return $post_id;
		}
		if ( 0 === $post_id ) {
			$inserted = wp_insert_post(
				array(
					'post_type'   => Handbook::POST_TYPE,
					'post_status' => $publish ? 'publish' : 'draft',
					'post_title'  => __( 'App handbook page', 'living-handbook' ),
					'post_name'   => $slug,
				),
				true
			);
			if ( is_wp_error( $inserted ) ) {
				return 0;
			}
			$post_id = (int) $inserted;
		}

		update_post_meta( $post_id, GitSync::META_SOURCE, GitSync::SOURCE_WORDPRESS );
		// The marker is what ties the page to the shipped copy: it locks the
		// editor and lets a later load refresh the page. Without it the page is an
		// ordinary handbook page, free to edit and on its own from then on. A
		// load without $managed does not remove a marker an earlier load set.
		if ( $managed ) {
			update_post_meta( $post_id, GitSync::META_APP, '1' );
		}
		if ( 0 < $handbook_id ) {
			wp_set_object_terms( $post_id, array( $handbook_id ), Handbooks::TAXONOMY );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a bundled plugin file from disk, not a remote resource.
		$markdown  = (string) file_get_contents( $abs );
		$image_map = $this->local_image_map( $markdown, $abs, $base_dir, $post_id );
		if ( ! $this->sync->render_markdown_into_post( $post_id, $markdown, $image_map ) && $created_new ) {
			// Nothing was written into it: do not leave a published page behind
			// that consists of a placeholder title. An existing page keeps the
			// text it had.
			wp_delete_post( $post_id, true );
			return 0;
		}

		return $post_id;
	}

	/**
	 * Creates, or finds again, the page that stands for a local folder without
	 * its own Markdown file. See folder_page().
	 *
	 * @param string $folder      Folder path relative to the import base.
	 * @param int    $handbook_id Optional handbook term id.
	 * @param bool   $publish     Whether the page is published rather than drafted.
	 * @param bool   $managed     Whether the page stays tied to the shipped source.
	 * @return int Post id, or 0.
	 */
	private function create_local_folder_page( string $folder, int $handbook_id = 0, bool $publish = false, bool $managed = true ): int {
		return $this->folder_page( 'local:' . $folder, $folder, $handbook_id, $publish, $managed );
	}

	/**
	 * Build the image map for a local page: for each image the Markdown references
	 * by a relative path, resolve it against the file's folder, read it from disk
	 * and sideload it. Kept inside the import base, so a crafted "../" reference
	 * cannot read a file outside the bundled folder.
	 *
	 * @param string $markdown Markdown source.
	 * @param string $abs_file Absolute path of the Markdown file.
	 * @param string $base_dir Absolute import base folder.
	 * @param int    $post_id  The page, so its images attach to it.
	 * @return array<string, string> File name to media URL.
	 */
	private function local_image_map( string $markdown, string $abs_file, string $base_dir, int $post_id ): array {
		$map      = array();
		$base_dir = rtrim( $base_dir, '/' );
		$file_dir = dirname( $abs_file );
		foreach ( ImageRefs::extract( $markdown ) as $ref ) {
			$clean = (string) preg_replace( '/[?#].*$/', '', $ref );
			$name  = basename( $clean );
			if ( '' === $name || isset( $map[ $name ] ) ) {
				continue;
			}
			// The reference may be percent-encoded (a space as %20); the file on
			// disk is not, so decode before building the path.
			$decoded = rawurldecode( $clean );
			$path    = FolderPlan::normalize_path( $file_dir . '/' . ltrim( $decoded, '/' ) );
			if ( 0 !== strpos( $path . '/', $base_dir . '/' ) || ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a bundled plugin file from disk, not a remote resource.
			$data = (string) file_get_contents( $path );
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
	 * Places a page under its parent, and gives it a menu order only when its
	 * own content did not already carry one.
	 *
	 * A page whose transport block has an order field ("Reihenfolge") has had
	 * its menu order set by the sync, and that wins: the repository states the
	 * order explicitly.
	 * Everything else falls back to the import position, so a folder without
	 * transport metadata is still ordered sensibly rather than all at zero.
	 *
	 * @param int $post_id   Page ID.
	 * @param int $parent_id Parent page ID, or 0.
	 * @param int $fallback  Menu order to use when the page carries none.
	 * @return void
	 */
	private function place( int $post_id, int $parent_id, int $fallback ): void {
		// Asked of the transport block, not of the current value: since a sync
		// no longer resets a page without an order field to 0, a value above 0
		// may be the position an earlier import gave it, and that one has to
		// move with the repository like the rest of the structure.
		$this->set_parent( $post_id, $parent_id, Postprocessor::order_from_transport( $post_id ) ? 0 : $fallback );
	}

	/**
	 * Put a page under its parent.
	 *
	 * On a re-import this overwrites a parent set by hand, deliberately: for a
	 * folder import the repository is the source of truth for the structure, the
	 * same way it is for the content of a synced page.
	 *
	 * @param int $post_id   Page ID.
	 * @param int $parent_id Parent page ID, or 0.
	 * @param int $order     Menu order, or 0 to leave it alone.
	 * @return void
	 */
	private function set_parent( int $post_id, int $parent_id, int $order = 0 ): void {
		if ( $post_id === $parent_id ) {
			return;
		}
		$data = array(
			'ID'          => $post_id,
			'post_parent' => $parent_id,
		);
		if ( $order > 0 ) {
			$data['menu_order'] = $order;
		}
		wp_update_post( $data );
	}

	/**
	 * One entry of the import result.
	 *
	 * @param int $post_id Page ID.
	 * @return array<string, mixed>
	 */
	private static function page_result( int $post_id ): array {
		return array(
			'id'      => $post_id,
			'title'   => get_the_title( $post_id ),
			'editUrl' => add_query_arg(
				array(
					'post'   => $post_id,
					'action' => 'edit',
				),
				admin_url( 'post.php' )
			),
		);
	}
}
