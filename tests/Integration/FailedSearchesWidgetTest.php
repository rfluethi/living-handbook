<?php
/**
 * Integration tests for the dashboard widget of failed searches.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Tests\Integration;

use LivingHandbook\Admin\FailedSearchesWidget;
use LivingHandbook\Handbook\Handbooks;
use LivingHandbook\Search\SearchLog;
use WP_UnitTestCase;

/**
 * Threshold, readable handbooks only, no dates, nothing while switched off.
 */
final class FailedSearchesWidgetTest extends WP_UnitTestCase {

	/**
	 * Empty table, counting on.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . SearchLog::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the test's own table state.
		update_option( SearchLog::OPTION_ENABLED, '1' );
	}

	/**
	 * A handbook with a visibility.
	 *
	 * @param string $visibility Visibility.
	 * @return int
	 */
	private function handbook( string $visibility ): int {
		$term = (int) self::factory()->term->create(
			array(
				'taxonomy' => Handbooks::TAXONOMY,
				'name'     => 'HB ' . $visibility . ' ' . wp_generate_password( 4, false ),
			)
		);
		update_term_meta( $term, Handbooks::META_VISIBILITY, $visibility );

		return $term;
	}

	/**
	 * Records a search a number of times.
	 *
	 * @param int    $term   Handbook.
	 * @param string $search Term.
	 * @param int    $times  How often.
	 * @return void
	 */
	private function search( int $term, string $search, int $times ): void {
		for ( $i = 0; $i < $times; $i++ ) {
			SearchLog::record( $term, $search, SearchLog::SOURCE_SITE );
		}
	}

	/**
	 * Below the threshold stays out; a handbook the editor may not read stays out.
	 *
	 * @return void
	 */
	public function test_rows_respect_threshold_and_access(): void {
		$public     = $this->handbook( Handbooks::VISIBILITY_PUBLIC );
		$restricted = $this->handbook( Handbooks::VISIBILITY_RESTRICTED );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->search( $public, 'zugangscode', FailedSearchesWidget::MIN_HITS );
		$this->search( $public, 'hans muster', FailedSearchesWidget::MIN_HITS - 1 );
		$this->search( $restricted, 'fusion', FailedSearchesWidget::MIN_HITS + 2 );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$rows = FailedSearchesWidget::rows();

		$this->assertSame( array( 'zugangscode' ), array_column( $rows, 'term' ) );
		$this->assertSame( FailedSearchesWidget::MIN_HITS, $rows[0]['hits'] );
		$this->assertSame( array( 'term', 'hits', 'handbook' ), array_keys( $rows[0] ), 'No week, no date.' );
	}

	/**
	 * Registered only for editors while counting is on.
	 *
	 * @return void
	 */
	public function test_widget_only_when_counting_and_for_editors(): void {
		global $wp_meta_boxes;
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		set_current_screen( 'dashboard' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$wp_meta_boxes = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reset between checks.
		( new FailedSearchesWidget() )->add_widget();
		$this->assertArrayHasKey( FailedSearchesWidget::ID, $wp_meta_boxes['dashboard']['normal']['core'] ?? array() );

		update_option( SearchLog::OPTION_ENABLED, '0' );
		$wp_meta_boxes = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reset between checks.
		( new FailedSearchesWidget() )->add_widget();
		$this->assertArrayNotHasKey( FailedSearchesWidget::ID, $wp_meta_boxes['dashboard']['normal']['core'] ?? array() );

		update_option( SearchLog::OPTION_ENABLED, '1' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$wp_meta_boxes = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reset between checks.
		( new FailedSearchesWidget() )->add_widget();
		$this->assertArrayNotHasKey( FailedSearchesWidget::ID, $wp_meta_boxes['dashboard']['normal']['core'] ?? array() );
		set_current_screen( 'front' );
	}
}
