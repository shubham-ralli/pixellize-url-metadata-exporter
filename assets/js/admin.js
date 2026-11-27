( function () {
	'use strict';

	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function debounce( fn, ms ) {
		var t;
		return function () {
			var ctx  = this;
			var args = arguments;
			clearTimeout( t );
			t = setTimeout( function () { fn.apply( ctx, args ); }, ms );
		};
	}

	function formatNumber( n ) {
		try {
			return Number( n ).toLocaleString();
		} catch ( e ) {
			return String( n );
		}
	}

	function collectFormState( form ) {
		var state = {
			post_type:      '__all__',
			statuses:       [],
			date_from:      '',
			date_to:        '',
			modified_from:  '',
			modified_to:    '',
			authors:        [],
			title_contains: '',
			featured_image: '',
			tax_taxonomy:   '',
			tax_terms:      []
		};

		var postType = form.querySelector( 'input[name="post_type"]:checked' );
		if ( postType ) {
			state.post_type = postType.value;
		}

		form.querySelectorAll( 'input[name="statuses[]"]:checked' ).forEach( function ( cb ) {
			state.statuses.push( cb.value );
		} );

		var inputVal = function ( name ) {
			var el = form.querySelector( '[name="' + name + '"]' );
			return el ? el.value : '';
		};

		state.date_from      = inputVal( 'date_from' );
		state.date_to        = inputVal( 'date_to' );
		state.modified_from  = inputVal( 'modified_from' );
		state.modified_to    = inputVal( 'modified_to' );
		state.title_contains = inputVal( 'title_contains' );

		var fi = form.querySelector( 'input[name="featured_image"]:checked' );
		if ( fi ) {
			state.featured_image = fi.value;
		}

		state.tax_taxonomy = inputVal( 'tax_taxonomy' );

		form.querySelectorAll( 'input[name="tax_terms[]"]:checked' ).forEach( function ( cb ) {
			state.tax_terms.push( parseInt( cb.value, 10 ) );
		} );

		form.querySelectorAll( 'input[name="authors[]"]:checked' ).forEach( function ( cb ) {
			state.authors.push( parseInt( cb.value, 10 ) );
		} );

		return state;
	}

	ready( function () {
		var form  = document.getElementById( 'pixellize-url-exporter-form' );
		var data  = window.pixellizeUrlExporter || null;
		var i18n  = ( data && data.i18n ) || {};

		// Show / Hide link toggles
		document.querySelectorAll( '.pixellize-url-exporter-link-toggle' ).forEach( function ( link ) {
			var target = document.getElementById( link.getAttribute( 'data-target' ) );
			// Sync initial label with current state.
			if ( target ) {
				link.textContent = target.hasAttribute( 'hidden' ) ? link.getAttribute( 'data-show' ) : link.getAttribute( 'data-hide' );
			}
			link.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( ! target ) {
					return;
				}
				var hidden = target.hasAttribute( 'hidden' );
				if ( hidden ) {
					target.removeAttribute( 'hidden' );
					link.textContent = link.getAttribute( 'data-hide' );
				} else {
					target.setAttribute( 'hidden', '' );
					link.textContent = link.getAttribute( 'data-show' );
				}
			} );
		} );

		// Status "All" master checkbox
		var allBox    = document.querySelector( '[data-status-all]' );
		var itemBoxes = document.querySelectorAll( '[data-status-item]' );

		if ( allBox && itemBoxes.length ) {
			allBox.addEventListener( 'change', function () {
				if ( allBox.checked ) {
					itemBoxes.forEach( function ( cb ) { cb.checked = false; } );
				}
			} );

			itemBoxes.forEach( function ( cb ) {
				cb.addEventListener( 'change', function () {
					if ( cb.checked ) {
						allBox.checked = false;
					}
				} );
			} );
		}

		// Author search
		var search   = document.getElementById( 'pixellize-url-exporter-author-search' );
		var list     = document.querySelector( '.pixellize-url-exporter-author-list' );
		var emptyMsg = document.querySelector( '.pixellize-url-exporter-empty--search' );

		if ( search && list ) {
			var items = list.querySelectorAll( '.pixellize-url-exporter-author-item' );

			search.addEventListener( 'input', function () {
				var q = search.value.trim().toLowerCase();
				var visible = 0;

				items.forEach( function ( item ) {
					var name = item.getAttribute( 'data-name' ) || '';
					if ( q === '' || name.indexOf( q ) !== -1 ) {
						item.classList.remove( 'is-hidden' );
						visible++;
					} else {
						item.classList.add( 'is-hidden' );
					}
				} );

				if ( emptyMsg ) {
					emptyMsg.hidden = ! ( visible === 0 && q !== '' );
				}
			} );
		}

		// Taxonomy term loader (lazy via REST)
		var taxSelect = document.getElementById( 'pixellize-url-exporter-tax-taxonomy' );
		var taxWrap   = document.getElementById( 'pixellize-url-exporter-tax-wrap' );
		var taxList   = document.getElementById( 'pixellize-url-exporter-tax-list' );
		var taxSearch = document.getElementById( 'pixellize-url-exporter-tax-search' );

		var loadTermsForTaxonomy = function ( tax, savedTerms, afterLoad ) {
			if ( ! taxList || ! data || ! data.restTerms ) {
				return;
			}
			// Clear list (keep placeholder messages).
			taxList.querySelectorAll( '.pixellize-url-exporter-tax-item' ).forEach( function ( el ) { el.remove(); } );

			var loadingEl = taxList.querySelector( '.pixellize-url-exporter-tax-loading' );
			var emptyEl   = taxList.querySelector( '.pixellize-url-exporter-tax-empty' );
			if ( loadingEl ) { loadingEl.hidden = false; }
			if ( emptyEl )   { emptyEl.hidden   = true; }

			if ( ! tax ) {
				if ( loadingEl ) { loadingEl.hidden = true; }
				return;
			}

			var url = data.restTerms + ( data.restTerms.indexOf( '?' ) !== -1 ? '&' : '?' ) + 'taxonomy=' + encodeURIComponent( tax );
			fetch( url, {
				method:      'GET',
				credentials: 'same-origin',
				headers:     { 'X-WP-Nonce': data.restNonce }
			} )
				.then( function ( res ) { return res.ok ? res.json() : []; } )
				.then( function ( items ) {
					if ( loadingEl ) { loadingEl.hidden = true; }

					if ( ! Array.isArray( items ) || 0 === items.length ) {
						if ( emptyEl ) { emptyEl.hidden = false; }
						return;
					}

					var savedSet = Array.isArray( savedTerms ) ? savedTerms : [];
					items.forEach( function ( t ) {
						var label = document.createElement( 'label' );
						label.className = 'pixellize-url-exporter-tax-item';
						label.setAttribute( 'data-name', String( t.name ).toLowerCase() );

						var cb = document.createElement( 'input' );
						cb.type  = 'checkbox';
						cb.name  = 'tax_terms[]';
						cb.value = String( t.id );
						if ( savedSet.indexOf( t.id ) !== -1 ) {
							cb.checked = true;
						}

						label.appendChild( cb );
						label.appendChild( document.createTextNode( ' ' + t.name ) );
						taxList.appendChild( label );
					} );

					if ( typeof afterLoad === 'function' ) {
						afterLoad();
					}
				} )
				.catch( function () {
					if ( loadingEl ) { loadingEl.hidden = true; }
					if ( emptyEl )   { emptyEl.hidden   = false; }
				} );
		};

		if ( taxSelect && taxWrap && taxList ) {
			// Load saved terms on first render if a taxonomy is preselected.
			var savedTermsAttr = taxList.getAttribute( 'data-saved-terms' );
			var savedTerms     = [];
			try {
				savedTerms = JSON.parse( savedTermsAttr || '[]' );
			} catch ( e ) {
				savedTerms = [];
			}
			if ( taxSelect.value ) {
				loadTermsForTaxonomy( taxSelect.value, savedTerms );
			}

			taxSelect.addEventListener( 'change', function () {
				var tax = taxSelect.value;
				if ( tax ) {
					taxWrap.removeAttribute( 'hidden' );
					loadTermsForTaxonomy( tax, [] );
				} else {
					taxWrap.setAttribute( 'hidden', '' );
					taxList.querySelectorAll( '.pixellize-url-exporter-tax-item' ).forEach( function ( el ) { el.remove(); } );
				}
			} );
		}

		if ( taxSearch && taxList ) {
			taxSearch.addEventListener( 'input', function () {
				var q = taxSearch.value.trim().toLowerCase();
				taxList.querySelectorAll( '.pixellize-url-exporter-tax-item' ).forEach( function ( item ) {
					var name = item.getAttribute( 'data-name' ) || '';
					if ( '' === q || name.indexOf( q ) !== -1 ) {
						item.classList.remove( 'is-hidden' );
					} else {
						item.classList.add( 'is-hidden' );
					}
				} );
			} );
		}

		// Live row count
		var counter = document.getElementById( 'pixellize-url-exporter-rowcount' );
		var limitEl = document.getElementById( 'pixellize-url-exporter-limit' );
		var exportBtn = form ? form.querySelector( '.pixellize-url-exporter-export-btn' ) : null;

		var setExportEnabled = function ( enabled ) {
			if ( ! exportBtn ) {
				return;
			}
			exportBtn.disabled = ! enabled;
			if ( enabled ) {
				exportBtn.classList.remove( 'is-disabled' );
			} else {
				exportBtn.classList.add( 'is-disabled' );
			}
		};

		if ( form && counter && data && data.restUrl ) {

			var fetchCount = function () {
				counter.textContent = i18n.calculating || 'Calculating…';
				counter.classList.add( 'is-loading' );
				counter.classList.remove( 'is-empty', 'is-error' );

				var state = collectFormState( form );

				fetch( data.restUrl, {
					method:  'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce':   data.restNonce
					},
					body: JSON.stringify( state )
				} )
					.then( function ( res ) {
						if ( ! res.ok ) {
							throw new Error( 'HTTP ' + res.status );
						}
						return res.json();
					} )
					.then( function ( json ) {
						counter.classList.remove( 'is-loading' );
						var found = parseInt( json.count, 10 ) || 0;
						var limit = limitEl ? parseInt( limitEl.value, 10 ) : -1;

						if ( 0 === found ) {
							counter.textContent = i18n.noMatch || 'No matching rows';
							counter.classList.add( 'is-empty' );
							setExportEnabled( false );
							return;
						}

						counter.classList.remove( 'is-empty' );
						setExportEnabled( true );

						if ( limit > 0 && limit < found ) {
							var tmpl = i18n.willExportLimited || 'Will export %1$s of %2$s rows';
							counter.textContent = tmpl
								.replace( '%1$s', formatNumber( limit ) )
								.replace( '%2$s', formatNumber( found ) );
						} else {
							var single = i18n.willExport || 'Will export %s rows';
							counter.textContent = single.replace( '%s', formatNumber( found ) );
						}
					} )
					.catch( function () {
						counter.classList.remove( 'is-loading' );
						counter.classList.add( 'is-error' );
						counter.textContent = i18n.failed || 'Could not get count';
						// Keep button enabled on count failure so submit can still try.
						setExportEnabled( true );
					} );
			};

			var debouncedFetch = debounce( fetchCount, 350 );

			// Trigger on any form change (checkboxes, radios, dates, etc.)
			form.addEventListener( 'change', function ( e ) {
				if ( e.target && e.target.name && e.target.name !== 'pixellize_url_exporter_action' ) {
					debouncedFetch();
				}
			} );
			form.addEventListener( 'input', function ( e ) {
				if ( ! e.target ) {
					return;
				}
				var n = e.target.name;
				if (
					'limit' === n || 'date_from' === n || 'date_to' === n
					|| 'modified_from' === n || 'modified_to' === n
					|| 'title_contains' === n
				) {
					debouncedFetch();
				}
			} );

			// Initial fetch on load
			fetchCount();
		}
	} );
}() );
