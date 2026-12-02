/**
 * Amplify Site Check: filters on the Tools → Site Check screen, and a
 * progress note while a scan runs. No requests are made from this file.
 */
( function () {
	'use strict';

	var root = document.querySelector( '.amplify-sc' );
	if ( ! root ) {
		return;
	}

	var progress = root.querySelector( '.amplify-sc__progress' );
	root.querySelectorAll( '.amplify-sc__scan-form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			var button = form.querySelector( 'button[type="submit"]' );
			if ( button ) {
				button.disabled = true;
			}
			if ( progress ) {
				progress.hidden = false;
			}
		} );
	} );

	var issues = Array.prototype.slice.call( root.querySelectorAll( '.amplify-sc__issue' ) );
	if ( ! issues.length ) {
		return;
	}
	var pills = Array.prototype.slice.call( root.querySelectorAll( '.amplify-sc__pill' ) );
	var category = root.querySelector( 'select[data-filter="category"]' );
	var page = root.querySelector( 'select[data-filter="page"]' );
	var none = root.querySelector( '.amplify-sc__none' );
	var state = { severity: '', category: '', page: '' };

	function pagesOf( item ) {
		try {
			return JSON.parse( item.getAttribute( 'data-pages' ) || '[]' );
		} catch ( e ) {
			return [];
		}
	}

	function apply() {
		var shown = 0;
		issues.forEach( function ( item ) {
			var match =
				( ! state.severity || item.getAttribute( 'data-severity' ) === state.severity ) &&
				( ! state.category || item.getAttribute( 'data-category' ) === state.category ) &&
				( ! state.page || pagesOf( item ).indexOf( state.page ) !== -1 );
			item.hidden = ! match;
			if ( match ) {
				shown++;
			}
		} );
		if ( none ) {
			none.hidden = shown !== 0;
		}
	}

	pills.forEach( function ( pill ) {
		pill.addEventListener( 'click', function () {
			state.severity = pill.getAttribute( 'data-severity' ) || '';
			pills.forEach( function ( other ) {
				var active = other === pill;
				other.classList.toggle( 'is-active', active );
				other.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
			} );
			apply();
		} );
	} );
	if ( category ) {
		category.addEventListener( 'change', function () {
			state.category = category.value;
			apply();
		} );
	}
	if ( page ) {
		page.addEventListener( 'change', function () {
			state.page = page.value;
			apply();
		} );
	}
}() );
