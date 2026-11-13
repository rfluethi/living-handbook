<?php
/**
 * The schedule of the GitHub sync.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Git;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedules the recurring GitHub sync.
 *
 * Owns the option with the chosen frequency, the cron hook and the offset a
 * large sync keeps between its batches. GitSync::run_sync() is what the hook
 * runs. Split out of GitSync in 0.83.0, unchanged in behaviour.
 *
 * @since 0.83.0
 */
final class SyncSchedule {

	/**
	 * Option holding the configured background sync frequency.
	 */
	public const OPTION_SCHEDULE = 'living_handbook_sync_schedule';

	/**
	 * The recurring scheduled sync. Follow-up runs use the same name with
	 * "_continue" appended.
	 */
	public const CRON_HOOK = 'living_handbook_git_sync';

	/**
	 * Option holding where in the list of GitHub pages the next scheduled batch
	 * starts.
	 */
	public const OPTION_CRON_OFFSET = 'living_handbook_sync_offset';

	/**
	 * Valid values of OPTION_SCHEDULE. Keep in step with schedule_choices().
	 *
	 * @var array<int, string>
	 */
	private const SCHEDULES = array( 'off', 'hourly', 'twicedaily', 'daily', 'weekly' );

	/**
	 * Returns the selectable sync frequencies, as a value to label map. Used by the
	 * settings page and to validate the stored option.
	 *
	 * @return array<string, string>
	 */
	public static function schedule_choices(): array {
		return array(
			'off'        => __( 'Off (only on save and Sync now)', 'living-handbook' ),
			'hourly'     => __( 'Hourly', 'living-handbook' ),
			'twicedaily' => __( 'Twice daily', 'living-handbook' ),
			'daily'      => __( 'Daily', 'living-handbook' ),
			'weekly'     => __( 'Weekly', 'living-handbook' ),
		);
	}

	/**
	 * Returns the timestamp of the next scheduled background sync, or 0 when none is
	 * scheduled. Exposed so the settings page can show it without knowing the
	 * cron hook name.
	 *
	 * @return int
	 */
	public static function next_scheduled(): int {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		return false !== $timestamp ? (int) $timestamp : 0;
	}

	/**
	 * Schedules the recurring sync from the configured frequency.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		$recurrence = self::current_schedule();
		if ( 'off' === $recurrence ) {
			return;
		}
		if ( false === wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, $recurrence, self::CRON_HOOK );
		}
	}

	/**
	 * Clears the scheduled sync: every event for the hook, including any
	 * one-off follow-up runs, so no straggler is left behind.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::CRON_HOOK . '_continue' );
	}

	/**
	 * Re-applies the schedule after the frequency changes.
	 *
	 * @return void
	 */
	public static function reschedule(): void {
		self::unschedule();
		self::schedule();
	}

	/**
	 * The configured sync frequency, validated.
	 *
	 * @return string
	 */
	public static function current_schedule(): string {
		$value = (string) get_option( self::OPTION_SCHEDULE, 'weekly' );
		return in_array( $value, self::SCHEDULES, true ) ? $value : 'weekly';
	}
}
