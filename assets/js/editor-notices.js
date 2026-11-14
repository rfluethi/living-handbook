/**
 * Shows the warnings the server computed for the open page.
 *
 * Each check (Admin\EditorNotices on the server) comes with the page as a
 * read-only REST field. The fields are read when the editor opens and after
 * every save, because what they check can change in between: the parent, the
 * handbook, the files in the content.
 */

( function () {
	'use strict';

	const { data } = window.wp;
	const settings = window.livingHandbookEditorNotices || {};
	const fields = Array.isArray( settings.fields ) ? settings.fields : [];

	const shown = {};
	let started = false;
	let wasSaving = false;

	/**
	 * The notice id of a field.
	 *
	 * @param {string} field REST field name.
	 * @return {string} Notice id.
	 */
	function noticeId( field ) {
		return 'living-handbook-' + field.replace( /_/g, '-' );
	}

	/**
	 * Shows, replaces or removes each notice to match the saved page.
	 *
	 * @return {void}
	 */
	function sync() {
		const post = data.select( 'core/editor' ).getCurrentPost();
		const notices = data.dispatch( 'core/notices' );
		fields.forEach( function ( field ) {
			const text = ( post && post[ field ] ) || '';
			if ( text === shown[ field ] ) {
				return;
			}
			shown[ field ] = text;
			notices.removeNotice( noticeId( field ) );
			if ( text ) {
				notices.createWarningNotice( text, {
					id: noticeId( field ),
					isDismissible: true,
				} );
			}
		} );
	}

	if ( 0 === fields.length ) {
		return;
	}

	data.subscribe( function () {
		const editor = data.select( 'core/editor' );
		if ( ! editor || ! editor.getCurrentPostId() ) {
			return;
		}
		const saving = editor.isSavingPost() && ! editor.isAutosavingPost();
		if ( ! started || ( wasSaving && ! saving ) ) {
			started = true;
			sync();
		}
		wasSaving = saving;
	} );
} )();
