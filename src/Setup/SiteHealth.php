<?php
/**
 * The plugin's checks and facts in Tools > Site Health.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Setup;

use LivingHandbook\Files\ProtectedFiles;
use LivingHandbook\Files\ServerRules;
use LivingHandbook\Frontend\Sitemap;
use LivingHandbook\Git\SyncSchedule;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Import\MarkdownConverter;
use LivingHandbook\Import\MkDocsImport;
use LivingHandbook\Plugin;
use LivingHandbook\Training\Training;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three checks and a section of facts for Site Health.
 *
 * Site Health is where an administrator looks when something stopped working,
 * and three parts of the plugin depend on the server rather than on the
 * plugin: the scheduled sync on WP-Cron, the protected files on the web
 * server's rules, and the Markdown import on the bundled libraries. Up to
 * 0.82.0 each said so only on its own screen, if at all.
 *
 * All three are direct tests: they read what is stored and ask nothing over
 * the network. The self-test of the protected files is the exception that
 * proves it: it is run from the settings, and this reports its last answer.
 *
 * @since 0.83.0
 */
final class SiteHealth {

	/**
	 * How late the next sync may be before WP-Cron counts as not running.
	 */
	private const CRON_GRACE = HOUR_IN_SECONDS;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
		add_filter( 'debug_information', array( $this, 'add_debug_information' ) );
	}

	/**
	 * Adds the three direct tests.
	 *
	 * @param array<string, array<string, mixed>>|mixed $tests Registered tests.
	 * @return array<string, array<string, mixed>>|mixed
	 */
	public function add_tests( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}
		$tests['direct']['living_handbook_sync']      = array(
			'label' => __( 'Living Handbook: scheduled GitHub sync', 'living-handbook' ),
			'test'  => array( $this, 'test_sync' ),
		);
		$tests['direct']['living_handbook_files']     = array(
			'label' => __( 'Living Handbook: protected files', 'living-handbook' ),
			'test'  => array( $this, 'test_files' ),
		);
		$tests['direct']['living_handbook_libraries'] = array(
			'label' => __( 'Living Handbook: Markdown import', 'living-handbook' ),
			'test'  => array( $this, 'test_libraries' ),
		);

		return $tests;
	}

	/**
	 * The scheduled sync is planned and WP-Cron runs it.
	 *
	 * @return array<string, mixed>
	 */
	public function test_sync(): array {
		$schedule = SyncSchedule::current_schedule();
		$next     = SyncSchedule::next_scheduled();

		if ( 'off' === $schedule ) {
			return $this->result( 'good', __( 'The scheduled GitHub sync is switched off', 'living-handbook' ), __( 'Pages kept on GitHub are updated when they are saved and with "Sync now".', 'living-handbook' ), 'sync', 'living_handbook_sync' );
		}
		if ( 0 === $next ) {
			return $this->result( 'recommended', __( 'The scheduled GitHub sync is not planned', 'living-handbook' ), __( 'A frequency is set, but no run is scheduled. Saving the sync settings once plans it again.', 'living-handbook' ), 'sync', 'living_handbook_sync' );
		}
		if ( $next < time() - self::CRON_GRACE ) {
			return $this->result( 'recommended', __( 'The scheduled GitHub sync is overdue', 'living-handbook' ), __( 'The next run was due more than an hour ago, so WP-Cron does not seem to run. Pages kept on GitHub stay as they are until it does. If the site disables WP-Cron (DISABLE_WP_CRON), a system cron job has to call wp-cron.php.', 'living-handbook' ), 'sync', 'living_handbook_sync' );
		}

		return $this->result( 'good', __( 'The scheduled GitHub sync is planned', 'living-handbook' ), __( 'WP-Cron runs the sync of pages kept on GitHub at the frequency set.', 'living-handbook' ), 'sync', 'living_handbook_sync' );
	}

	/**
	 * The protected files are behind the plugin, as the last self-test found.
	 *
	 * @return array<string, mixed>
	 */
	public function test_files(): array {
		$last  = ServerRules::last();
		$moved = get_option( ProtectedFiles::OPTION_MOVED, array() );
		$used  = is_array( $moved ) && array() !== $moved;

		switch ( $last['result'] ) {
			case 'open':
				return $this->result( 'critical', __( 'Protected files can be downloaded without signing in', 'living-handbook' ), __( 'The last self-test fetched a file from the protected folder without signing in. The web server does not apply the rule that sends these requests to WordPress. The access settings show the rule for this server.', 'living-handbook' ), 'access', 'living_handbook_files' );
			case 'protected':
			case 'locked':
				return $this->result( 'good', __( 'Protected files are protected', 'living-handbook' ), __( 'The last self-test could not fetch a protected file without signing in.', 'living-handbook' ), 'access', 'living_handbook_files' );
			case 'unknown':
				return $this->result( 'recommended', __( 'The protection of files could not be tested', 'living-handbook' ), __( 'The last self-test got no usable answer, often because the site cannot reach itself. Whether protected files are safe is not known.', 'living-handbook' ), 'access', 'living_handbook_files' );
		}

		if ( $used ) {
			return $this->result( 'recommended', __( 'The protection of files has not been tested', 'living-handbook' ), __( 'Files of restricted handbooks are kept in the protected folder, but the self-test has not run yet. Run it in the access settings.', 'living-handbook' ), 'access', 'living_handbook_files' );
		}

		return $this->result( 'good', __( 'No protected files yet', 'living-handbook' ), __( 'No file of a restricted handbook needs protecting so far.', 'living-handbook' ), 'access', 'living_handbook_files' );
	}

	/**
	 * The Markdown libraries are there.
	 *
	 * @return array<string, mixed>
	 */
	public function test_libraries(): array {
		if ( ! MarkdownConverter::available() ) {
			return $this->result( 'recommended', __( 'The Markdown import is not available', 'living-handbook' ), __( 'The CommonMark library the plugin brings is missing or was replaced by an incompatible copy from another plugin. Importing Markdown and syncing from GitHub do not work until it is there. Reinstalling the plugin restores it.', 'living-handbook' ), '', 'living_handbook_libraries' );
		}
		if ( ! MkDocsImport::available() ) {
			return $this->result( 'recommended', __( 'The MkDocs import is not available', 'living-handbook' ), __( 'Markdown can be imported, but the YAML library for reading mkdocs.yml is missing, so an MkDocs project comes in without its navigation. Reinstalling the plugin restores it.', 'living-handbook' ), '', 'living_handbook_libraries' );
		}

		return $this->result( 'good', __( 'The Markdown import is available', 'living-handbook' ), __( 'The libraries for Markdown and MkDocs are in place.', 'living-handbook' ), '', 'living_handbook_libraries' );
	}

	/**
	 * Adds a section of facts to the Info tab, for support requests.
	 *
	 * @param array<string, array<string, mixed>>|mixed $info Debug sections.
	 * @return array<string, array<string, mixed>>|mixed
	 */
	public function add_debug_information( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$next      = SyncSchedule::next_scheduled();
		$last      = ServerRules::last();
		$handbooks = wp_count_terms( array( 'taxonomy' => Handbooks::TAXONOMY ) );

		$info['living-handbook'] = array(
			'label'  => __( 'Living Handbook', 'living-handbook' ),
			'fields' => array(
				'version'   => array(
					'label' => __( 'Version', 'living-handbook' ),
					'value' => LIVING_HANDBOOK_VERSION,
				),
				'data'      => array(
					'label' => __( 'Data version', 'living-handbook' ),
					'value' => (string) get_option( Plugin::DB_VERSION_OPTION, '' ),
				),
				'handbooks' => array(
					'label' => __( 'Handbooks', 'living-handbook' ),
					'value' => is_numeric( $handbooks ) ? (int) $handbooks : 0,
				),
				'sync'      => array(
					'label' => __( 'Scheduled sync', 'living-handbook' ),
					'value' => SyncSchedule::current_schedule() . ( $next > 0 ? ', ' . gmdate( 'Y-m-d H:i', $next ) . ' UTC' : '' ),
				),
				'files'     => array(
					'label' => __( 'Protected files, last self-test', 'living-handbook' ),
					'value' => '' === $last['result'] ? __( 'not run', 'living-handbook' ) : $last['result'] . ' (' . $last['server'] . ')',
				),
				'markdown'  => array(
					'label' => __( 'Markdown import', 'living-handbook' ),
					'value' => MarkdownConverter::available() ? __( 'available', 'living-handbook' ) : __( 'not available', 'living-handbook' ),
				),
				'mkdocs'    => array(
					'label' => __( 'MkDocs import', 'living-handbook' ),
					'value' => MkDocsImport::available() ? __( 'available', 'living-handbook' ) : __( 'not available', 'living-handbook' ),
				),
				'training'  => array(
					'label' => __( 'Learning paths', 'living-handbook' ),
					'value' => Training::is_enabled() ? __( 'on', 'living-handbook' ) : __( 'off', 'living-handbook' ),
				),
				'sitemap'   => array(
					'label' => __( 'Public handbooks in the sitemap', 'living-handbook' ),
					'value' => Sitemap::enabled() ? __( 'on', 'living-handbook' ) : __( 'off', 'living-handbook' ),
				),
			),
		);

		return $info;
	}

	/**
	 * One test result in the shape Site Health expects.
	 *
	 * @param string $status      good, recommended or critical.
	 * @param string $label       Headline.
	 * @param string $description What it means.
	 * @param string $tab         Settings tab the action links to, '' for none.
	 * @param string $test        Id of the test.
	 * @return array<string, mixed>
	 */
	private function result( string $status, string $label, string $description, string $tab, string $test ): array {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Living Handbook', 'living-handbook' ),
				'color' => 'critical' === $status ? 'red' : 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => '' === $tab ? '' : sprintf(
				'<p><a href="%1$s">%2$s</a></p>',
				esc_url( Settings::tab_url( $tab ) ),
				esc_html__( 'Open the settings', 'living-handbook' )
			),
			'test'        => $test,
		);
	}
}
