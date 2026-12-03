/* The groups of a form of the admin shown one at a time, by their links: without this script every group shows under its
   title. */
( function () {
	'use strict';

	// The groups of an item: one shown at a time, the one of the address first
	document.querySelectorAll( '.w4os-groups' ).forEach( function ( nav ) {
		var form = nav.closest( 'form' ) || document;
		var groups = form.querySelectorAll( '[data-w4os-group]' );
		form.classList && form.classList.add( 'w4os-tabbed' );
		function open( name ) {
			var found = form.querySelector( '[data-w4os-group="' + name + '"]' ) ? name : groups[ 0 ].dataset.w4osGroup;
			groups.forEach( function ( group ) {
				group.hidden = group.dataset.w4osGroup !== found;
			} );
			nav.querySelectorAll( '[data-w4os-group-link]' ).forEach( function ( link ) {
				link.classList.toggle( link.classList.contains( 'nav-tab' ) ? 'nav-tab-active' : 'current', link.dataset.w4osGroupLink === found );
				link.dataset.w4osGroupLink === found ? link.setAttribute( 'aria-current', 'page' ) : link.removeAttribute( 'aria-current' );
			} );
		}
		nav.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '[data-w4os-group-link]' );
			if ( link ) {
				event.preventDefault();
				history.replaceState( null, '', link.getAttribute( 'href' ) );
				open( link.dataset.w4osGroupLink );
			}
		} );
		// The address names a section, or a field: the section that field is in, then the field in view
		var asked = location.hash.replace( '#w4os-group-', '' );
		var field = location.hash.indexOf( '#w4os-field-' ) === 0 ? ( document.getElementById( location.hash.slice( 1 ) ) || form.querySelector( '[data-w4os-field="' + decodeURIComponent( location.hash.slice( 12 ) ) + '"]' ) ) : null;
		var section = field && field.closest( '[data-w4os-group]' );
		open( section ? section.dataset.w4osGroup : asked );
		section && field.scrollIntoView && field.scrollIntoView( { block: 'center' } );
	} );
}() );
