<?php
/**
 * What the page list is currently showing, asked by the controls above it.
 *
 * WordPress lets a person switch columns off: "Screen Options" at the top right
 * of the list, stored per user, plugin columns included. It has nothing of the
 * kind for the filter dropdowns, so a list stripped down to title and handbook
 * still carried five filters, one of them for a column that is not on screen.
 *
 * Rather than add a second place to configure the same thing, the filters read
 * the choice that already exists. One control, two effects: hide the "Topics"
 * column and its dropdown goes with it.
 *
 * One case must not follow the rule. A dropdown that is currently narrowing the
 * list stays visible even when its column is hidden, because the query var lives
 * in the URL and does not care what is on screen. Dropping the control would
 * leave a list filtered by something with no way to see it or undo it, which is
 * worse than one dropdown too many.
 *
 * @package LivingHandbook
 */

declare( strict_types=1 );

namespace LivingHandbook\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the current admin list screen: which columns a person left visible.
 */
final class ListScreen {

	/**
	 * Determines whether the current screen shows a column.
	 *
	 * Answers true when it cannot tell. The question is asked while rendering a
	 * control, and a missing screen is a reason to show one control too many, not
	 * to silently drop it.
	 *
	 * @param string $column Column key, as used in the `manage_..._posts_columns` array.
	 * @return bool
	 */
	public static function shows_column( string $column ): bool {
		if ( ! function_exists( 'get_current_screen' ) || ! function_exists( 'get_hidden_columns' ) ) {
			return true;
		}

		$screen = get_current_screen();
		if ( null === $screen ) {
			return true;
		}

		return ! in_array( $column, get_hidden_columns( $screen ), true );
	}

	/**
	 * Wraps a filter control so it can follow its column, before and after the
	 * page is loaded.
	 *
	 * The control is always in the document, hidden rather than left out, because
	 * the Screen Options checkboxes take effect without a reload: a control that
	 * was never rendered could be hidden live but never brought back. `hidden`
	 * does the work on its own, so a browser without the script still gets the
	 * right filter bar for the columns it was loaded with.
	 *
	 * The label is for screen readers only, as on core's own list filters
	 * ("Filter by category", "Filter by date"): sighted users read the first
	 * option, a screen reader announces a nameless combo box without it.
	 *
	 * @since 0.83.0 The $label and $control_id parameters.
	 *
	 * @param string $column     Column key this filter belongs to.
	 * @param string $html       The rendered control.
	 * @param bool   $active     Whether this filter is currently narrowing the list.
	 * @param string $label      Accessible name of the control; empty for none.
	 * @param string $control_id The id attribute of the control the label is for.
	 * @return string
	 */
	public static function wrap( string $column, string $html, bool $active, string $label = '', string $control_id = '' ): string {
		if ( '' === $html ) {
			return '';
		}

		$name = '';
		if ( '' !== $label && '' !== $control_id ) {
			$name = '<label class="screen-reader-text" for="' . esc_attr( $control_id ) . '">' . esc_html( $label ) . '</label>';
		}

		return '<span class="living-handbook-list-filter" data-column="' . esc_attr( $column ) . '"'
			. ( $active ? ' data-active="1"' : '' )
			. ( ! $active && ! self::shows_column( $column ) ? ' hidden' : '' )
			. '>' . $name . $html . '</span>';
	}

	/**
	 * Determines whether a taxonomy has any term at all.
	 *
	 * A taxonomy nobody has filled cannot narrow anything: its dropdown offers
	 * exactly one entry, "All topics", and selecting it changes nothing. Counted
	 * including empty terms, because a term without pages is still a term someone
	 * created and will use.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	public static function taxonomy_has_terms( string $taxonomy ): bool {
		$count = wp_count_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $count ) ) {
			return true;
		}

		return (int) $count > 0;
	}
}
