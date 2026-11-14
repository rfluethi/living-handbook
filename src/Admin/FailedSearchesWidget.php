<?php
/**
 * The most frequent searches without a hit, on the dashboard.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Admin;

use LivingHandbook\Access\AccessController;
use LivingHandbook\Search\SearchLog;
use LivingHandbook\Setup\Settings;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the editors what readers looked for and did not find.
 *
 * Up to 0.83.0 the count of failed searches could only be read through the
 * ability living-handbook/list-failed-searches, so a site without an AI tool
 * collected it for nobody. This widget shows the same count to the same
 * people (`edit_others_posts`, only handbooks they may read), with two
 * restraints the ability does not need, because a dashboard is looked at in
 * passing and by whoever sits next to the screen:
 *
 * - A term appears only once it was searched at least MIN_HITS times. A name
 *   typed once by one person does not end up on the dashboard.
 * - No dates. The widget says what is missing, not when someone looked for it,
 *   so it cannot be read back to a person who searched at a given time.
 *
 * Nothing is shown while counting is switched off.
 *
 * @since 0.84.0
 */
final class FailedSearchesWidget {

	/**
	 * Widget id.
	 */
	public const ID = 'living_handbook_failed_searches';

	/**
	 * How often a term must have been searched to be listed.
	 */
	public const MIN_HITS = 3;

	/**
	 * How many terms the widget lists.
	 */
	public const LIMIT = 10;

	/**
	 * Period, in days.
	 */
	public const DAYS = 30;

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
	}

	/**
	 * Adds the widget for editors while failed searches are counted.
	 *
	 * @return void
	 */
	public function add_widget(): void {
		if ( ! SearchLog::enabled() || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			self::ID,
			__( 'Handbook: searched but not found', 'living-handbook' ),
			array( $this, 'render' )
		);
	}

	/**
	 * The rows the widget shows for the current person.
	 *
	 * @return array<int, array{term:string, hits:int, handbook:string}>
	 */
	public static function rows(): array {
		$names = array();
		foreach ( AccessController::readable_terms( get_current_user_id() ) as $term ) {
			if ( $term instanceof WP_Term ) {
				$names[ (int) $term->term_id ] = $term->name;
			}
		}
		if ( array() === $names ) {
			return array();
		}

		// More than LIMIT, because the threshold drops some of them.
		$found = SearchLog::most_frequent( array_keys( $names ), self::DAYS, self::LIMIT * 5 );
		$rows  = array();
		foreach ( $found as $row ) {
			if ( $row['hits'] < self::MIN_HITS || ! isset( $names[ $row['handbook_id'] ] ) ) {
				continue;
			}
			$rows[] = array(
				'term'     => $row['term'],
				'hits'     => $row['hits'],
				'handbook' => $names[ $row['handbook_id'] ],
			);
			if ( count( $rows ) >= self::LIMIT ) {
				break;
			}
		}

		return $rows;
	}

	/**
	 * Renders the widget.
	 *
	 * @return void
	 */
	public function render(): void {
		$rows = self::rows();

		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: number of days, 2: minimum number of searches. */
				__( 'Searches of the last %1$d days that found no page, from %2$d searches upwards. Who searched and when is not recorded.', 'living-handbook' ),
				self::DAYS,
				self::MIN_HITS
			)
		) . '</p>';

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'Nothing to report.', 'living-handbook' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Search term', 'living-handbook' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Handbook', 'living-handbook' ) . '</th>'
			. '<th scope="col" class="num">' . esc_html__( 'Searches', 'living-handbook' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td class="num">%3$s</td></tr>',
				esc_html( $row['term'] ),
				esc_html( $row['handbook'] ),
				esc_html( number_format_i18n( $row['hits'] ) )
			);
		}
		echo '</tbody></table>';

		if ( current_user_can( 'manage_options' ) ) {
			printf(
				'<p><a href="%1$s">%2$s</a></p>',
				esc_url( Settings::tab_url( 'feedback' ) ),
				esc_html__( 'Settings of the count', 'living-handbook' )
			);
		}
	}
}
