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

	// A choice among a group of buttons: the one chosen marked, what it does said under them
	document.addEventListener( 'change', function ( event ) {
		var chosen = event.target.closest && event.target.closest( '.w4os-chosen' );
		if ( chosen && event.target.type === 'radio' ) {
			chosen.querySelectorAll( '.w4os-buttons .button' ).forEach( function ( button ) {
				button.classList.toggle( 'active', button.contains( event.target ) );
			} );
			chosen.querySelectorAll( '[data-w4os-choice]' ).forEach( function ( said ) {
				said.hidden = said.dataset.w4osChoice !== event.target.value;
			} );
		}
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

	// The whole address a web address gives, under its field, as its way, its page, its path or its address is chosen
	document.querySelectorAll( '.w4os-web-address' ).forEach( function ( address ) {
		var shown = address.querySelector( '.w4os-final-url' );
		if ( ! shown ) {
			return;
		}
		function update() {
			var way = ( address.querySelector( 'input[type=radio][name$="[way]"]:checked' ) || {} ).value || '';
			var page = address.querySelector( 'select[name$="[page]"]' );
			var path = address.querySelector( 'input[name$="[path]"]' );
			var url = address.querySelector( 'input[name$="[url]"]' );
			var whole = '';
			if ( way === 'helpers' && path ) {
				var base = path.dataset.w4osBase || '';
				whole = base === '' ? '' : base.replace( /\/+$/, '' ) + '/' + ( path.value.trim() || path.dataset.w4osDefault || '' ).replace( /^\/+/, '' );
			} else if ( way === 'page' && page ) {
				whole = page.value;
			} else if ( way === 'url' && url ) {
				whole = url.value.trim();
			}
			// Nothing set: what is used all the same
			whole = whole || shown.dataset.w4osDefault || '';
			shown.textContent = whole;
			shown.hidden = whole === '';
		}
		// Until something is chosen, the address the page came with: what the grid has, not what the way offered would give
		address.addEventListener( 'change', update );
		address.addEventListener( 'input', update );
	} );

	// A page of the site chosen by typing a part of its name, each shown with its address
	document.querySelectorAll( 'select[data-w4os-searchable]' ).forEach( function ( select ) {
		if ( typeof window.TomSelect === 'undefined' || select.tomselect || select.disabled ) {
			return;
		}
		new window.TomSelect( select, {
			maxOptions: null,
			allowEmptyOption: true,
			placeholder: select.dataset.w4osPlaceholder || '',
			searchField: [ 'text', 'value' ],
			render: {
				option: function ( data, escape ) {
					return data.value === '' ? '<div>&nbsp;</div>' : '<div><div>' + escape( data.text ) + '</div><div class="w4os-option-address">' + escape( data.value ) + '</div></div>';
				},
				item: function ( data, escape ) {
					// Nothing chosen: what the menu is for, greyed, in place of an empty line
					return data.value === '' ? '<div class="w4os-placeholder">' + escape( data.text || select.dataset.w4osPlaceholder || '' ) + '</div>' : '<div>' + escape( data.text ) + '</div>';
				}
			}
		} );
	} );

	// A locked setting: its padlock opens it for this edit and says why once
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.w4os-unlock' );
		if ( ! button ) {
			return;
		}
		var locked = button.closest( '.w4os-locked' );
		var reason = locked.nextElementSibling;
		locked.querySelectorAll( 'input, select, textarea' ).forEach( function ( input ) {
			input.disabled = false;
		} );
		button.remove();
		( locked.querySelector( 'input:not([type=hidden]), select, textarea' ) || { focus: function () {} } ).focus();
		if ( reason && reason.classList.contains( 'w4os-locked-reason' ) ) {
			reason.hidden = false;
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
