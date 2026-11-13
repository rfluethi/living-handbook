<?php
/**
 * Integration tests for the Site Health checks.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Files\ProtectedFiles;
use LivingHandbook\Files\ServerRules;
use LivingHandbook\Git\SyncSchedule;
use LivingHandbook\Setup\SiteHealth;
use WP_UnitTestCase;

/**
 * Sync, protected files, libraries and the Info section.
 */
final class SiteHealthTest extends WP_UnitTestCase {

	/**
	 * Clean up options and events.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		SyncSchedule::unschedule();
		delete_option( SyncSchedule::OPTION_SCHEDULE );
		delete_option( ServerRules::OPTION_SELFTEST );
		delete_option( ProtectedFiles::OPTION_MOVED );
		parent::tear_down();
	}

	/**
	 * The tests are registered as direct tests.
	 *
	 * @return void
	 */
	public function test_tests_are_registered(): void {
		$tests = ( new SiteHealth() )->add_tests( array( 'direct' => array() ) );
		$this->assertSame( array( 'living_handbook_sync', 'living_handbook_files', 'living_handbook_libraries' ), array_keys( $tests['direct'] ) );
	}

	/**
	 * Off, planned, missing and overdue.
	 *
	 * @return void
	 */
	public function test_sync(): void {
		$health = new SiteHealth();

		update_option( SyncSchedule::OPTION_SCHEDULE, 'off' );
		$this->assertSame( 'good', $health->test_sync()['status'] );

		update_option( SyncSchedule::OPTION_SCHEDULE, 'daily' );
		SyncSchedule::unschedule();
		$this->assertSame( 'recommended', $health->test_sync()['status'] );

		wp_schedule_event( time() + 300, 'daily', SyncSchedule::CRON_HOOK );
		$this->assertSame( 'good', $health->test_sync()['status'] );

		SyncSchedule::unschedule();
		wp_schedule_event( time() - 2 * HOUR_IN_SECONDS, 'daily', SyncSchedule::CRON_HOOK );
		$this->assertSame( 'recommended', $health->test_sync()['status'] );
	}

	/**
	 * The last self-test decides; untested matters only once files are moved.
	 *
	 * @return void
	 */
	public function test_files(): void {
		$health = new SiteHealth();
		$this->assertSame( 'good', $health->test_files()['status'] );

		update_option( ProtectedFiles::OPTION_MOVED, array( 'a' => 'b' ) );
		$this->assertSame( 'recommended', $health->test_files()['status'] );

		update_option( ServerRules::OPTION_SELFTEST, array( 'result' => 'open' ) );
		$this->assertSame( 'critical', $health->test_files()['status'] );

		update_option( ServerRules::OPTION_SELFTEST, array( 'result' => 'protected' ) );
		$this->assertSame( 'good', $health->test_files()['status'] );
	}

	/**
	 * The libraries are there in the test checkout.
	 *
	 * @return void
	 */
	public function test_libraries_and_info(): void {
		$health = new SiteHealth();
		$this->assertSame( 'good', $health->test_libraries()['status'] );

		$info = $health->add_debug_information( array() );
		$this->assertSame( LIVING_HANDBOOK_VERSION, $info['living-handbook']['fields']['version']['value'] );
	}
}
