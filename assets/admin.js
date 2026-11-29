/* The forms of the engine in the admin: fields shown by the values of others, defaults kept, a question before an action. */
( function () {
	'use strict';

	function valueOf( form, name ) {
		var scoped = name.indexOf( ':' ) > 0 ? name.split( ':' ) : [ '', name ];
		// A part of a field (`address.way`) is the input of that part
		var posted = 'w4os' + ( scoped[ 0 ] ? '_' + scoped[ 0 ] : '' ) + '[' + scoped[ 1 ].split( '.' ).join( '][' ) + ']';
		var inputs = form.querySelectorAll( '[name="' + posted + '"], [name="' + posted + '[]"]' );
		var values = [];
		inputs.forEach( function ( input ) {
			if ( input.type === 'hidden' && inputs.length > 1 ) {
				return;
			}
			if ( input.type === 'checkbox' ) {
				if ( input.name.slice( -2 ) === '[]' ) {
					input.checked && values.push( input.value );
				} else {
					values.push( input.checked );
				}
			} else if ( input.type !== 'radio' || input.checked ) {
				values.push( input.value );
			}
		} );
		return values;
	}

	function met( form, condition ) {
		return Object.keys( condition ).every( function ( name ) {
			var values = valueOf( form, name );
			return condition[ name ].some( function ( expected ) {
				return values.some( function ( value ) {
					return typeof expected === 'boolean' ? ( value === true || value === '1' ) === expected : String( value ) === String( expected );
				} );
			} );
		} );
	}

	document.querySelectorAll( 'form[data-w4os-conditions]' ).forEach( function ( form ) {
		var conditions = JSON.parse( form.dataset.w4osConditions || '{}' );
		function apply() {
			Object.keys( conditions ).forEach( function ( field ) {
				var row = form.querySelector( '[data-w4os-field="' + field + '"]' );
				row && ( row.hidden = ! met( form, conditions[ field ] ) );
			} );
		}
		form.addEventListener( 'change', apply );
		apply();
	} );

	document.addEventListener( 'change', function ( event ) {
		var name = event.target.dataset && event.target.dataset.w4osDefault;
		if ( name ) {
			document.querySelectorAll( '[data-w4os-fallback-of="' + name + '"]' ).forEach( function ( part ) {
				part.hidden = event.target.checked;
			} );
		}
	} );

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
				link.classList.toggle( 'current', link.dataset.w4osGroupLink === found );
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
		open( location.hash.replace( '#w4os-group-', '' ) );
	} );

	// The address of a page: what the way chosen takes is shown, the rest hidden
	document.addEventListener( 'change', function ( event ) {
		var address = event.target.closest && event.target.closest( '.w4os-web-address' );
		if ( address && event.target.type === 'radio' ) {
			address.querySelectorAll( '[data-w4os-way]' ).forEach( function ( part ) {
				part.hidden = part.dataset.w4osWay !== event.target.value;
			} );
			address.querySelectorAll( '.w4os-ways .button' ).forEach( function ( button ) {
				button.classList.toggle( 'active', button.contains( event.target ) );
			} );
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '[data-w4os-ask]' );
		link && ! window.confirm( link.dataset.w4osAsk ) && event.preventDefault();
	} );

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-w4os-reveal]' );
		var input = button && document.getElementById( button.dataset.w4osReveal );
		if ( input ) {
			input.type = input.type === 'password' ? 'text' : 'password';
			button.textContent = input.type === 'password' ? button.dataset.show : button.dataset.hide;
		}
	} );

}() );
