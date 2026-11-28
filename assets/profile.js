/* The tabs of a profile: one section shown at a time, the one of the address first. */
( function () {
	'use strict';

	document.querySelectorAll( '.w4os-block-profile' ).forEach( function ( block ) {
		var nav = block.querySelector( '.profile-tabs' );
		var sections = block.querySelectorAll( '.profile-section[id]' );
		if ( ! nav || ! sections.length ) {
			return;
		}
		block.classList.add( 'w4os-tabbed' );
		function open( id ) {
			var found = block.querySelector( '.profile-section[id="' + id + '"]' ) ? id : sections[ 0 ].id;
			sections.forEach( function ( section ) {
				section.hidden = section.id !== found;
			} );
			nav.querySelectorAll( '.tab__link' ).forEach( function ( link ) {
				link.getAttribute( 'href' ) === '#' + found ? link.setAttribute( 'aria-current', 'true' ) : link.removeAttribute( 'aria-current' );
			} );
		}
		nav.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '.tab__link' );
			if ( link ) {
				event.preventDefault();
				history.replaceState( null, '', link.getAttribute( 'href' ) );
				open( link.getAttribute( 'href' ).slice( 1 ) );
			}
		} );
		open( location.hash.slice( 1 ) || nav.dataset.open || sections[ 0 ].id );
	} );
}() );
