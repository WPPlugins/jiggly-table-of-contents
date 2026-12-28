( function () {
	'use strict';

	if ( typeof tinymce === 'undefined' ) {
		return;
	}

	tinymce.PluginManager.add( 'jiggly_toc', function ( editor ) {
		var settings = window.jigglyTocClassic || {};
		var label = settings.label || 'Table of Contents';

		editor.addButton( 'jiggly_toc', {
			icon: 'dashicon dashicons-editor-ul',
			text: false,
			title: label,
			onclick: function () {
				editor.insertContent( '[jiggly_toc]' );
			}
		} );
	} );
}() );
