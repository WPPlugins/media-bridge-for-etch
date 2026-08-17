( function ( wp, config ) {
	'use strict';

	if ( ! wp?.data || ! wp?.commands?.store || ! wp?.domReady || ! Array.isArray( config?.commands ) ) {
		return;
	}

	wp.domReady( function () {
		window.setTimeout( function () {
			const { registerCommand } = wp.data.dispatch( wp.commands.store );

			config.commands.forEach( function ( command ) {
				registerCommand( {
					name: command.name,
					label: command.label,
					searchLabel: command.searchLabel,
					keywords: command.keywords,
					category: 'view',
					callback: function ( { close } ) {
						close();
						window.location.assign( command.url );
					},
				} );
			} );
		}, 0 );
	} );
}( window.wp, window.uplinkMbeCommandPalette ) );
