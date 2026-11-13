/**
 * Shows the warning about a parent page in a stricter handbook.
 *
 * The check runs on the server (ParentNotice::message()) and comes with the
 * page as a read-only REST field. It is read when the editor opens and after
 * every save, because both the parent and the handbook can change in between.
 */

( function () {
	'use strict';

	const { data } = window.wp;
	const settings = window.livingHandbookParentNotice || {};
	const field = settings.field || 'living_handbook_parent_notice';
	const NOTICE_ID = 'living-handbook-parent-notice';

	let shown = null;
	let wasSaving = false;

	/**
	 * Shows, replaces or removes the notice to match the saved page.
	 *
	 * @return {void}
	 */
	function sync() {
		const post = data.select( 'core/editor' ).getCurrentPost();
		const text = ( post && post[ field ] ) || '';
		if ( text === shown ) {
			return;
		}
		shown = text;
		const notices = data.dispatch( 'core/notices' );
		notices.removeNotice( NOTICE_ID );
		if ( text ) {
			notices.createWarningNotice( text, {
				id: NOTICE_ID,
				isDismissible: true,
			} );
		}
	}

	data.subscribe( function () {
		const editor = data.select( 'core/editor' );
		if ( ! editor || ! editor.getCurrentPostId() ) {
			return;
		}
		const saving = editor.isSavingPost() && ! editor.isAutosavingPost();
		if ( null === shown || ( wasSaving && ! saving ) ) {
			sync();
		}
		wasSaving = saving;
	} );
} )();
