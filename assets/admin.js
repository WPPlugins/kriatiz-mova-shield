( function () {
	'use strict';
	var rows = document.querySelector( '[data-mova-rows]' );
	var add = document.querySelector( '[data-mova-add]' );
	if ( rows && add ) {
		var next = rows.querySelectorAll( 'tr' ).length + 100;
		add.addEventListener( 'click', function () {
			var tpl = rows.querySelector( 'tr:last-child' );
			var tr = tpl.cloneNode( true );
			var i = next++;
			tr.classList.remove( 'mova-shield-new' );
			tr.querySelectorAll( 'input' ).forEach( function ( input ) {
				if ( input.type === 'checkbox' ) {
					input.value = i;
					input.checked = true;
				} else {
					input.value = '';
					input.name = input.name.replace( /\[\d+\]/, '[' + i + ']' );
					input.removeAttribute( 'autofocus' );
				}
			} );
			rows.appendChild( tr );
			tr.querySelector( 'input' ).focus();
		} );
		rows.addEventListener( 'click', function ( e ) {
			if ( e.target.hasAttribute( 'data-mova-remove' ) ) {
				var tr = e.target.closest( 'tr' );
				if ( rows.querySelectorAll( 'tr' ).length > 1 ) {
					tr.remove();
				} else {
					tr.querySelectorAll( 'input[type=text]' ).forEach( function ( input ) { input.value = ''; } );
				}
			}
		} );
	}
	var print = document.querySelector( '[data-mova-print]' );
	if ( print ) {
		print.addEventListener( 'click', function () {
			document.querySelectorAll( '.mova-shield-finding' ).forEach( function ( d ) { d.open = true; } );
			window.print();
		} );
	}
}() );
