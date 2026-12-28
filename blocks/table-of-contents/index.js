/**
 * Jiggly Table of Contents block editor script.
 * Plain JS using wp.* globals, with no build step.
 */
( function ( wp, settings, slugTools ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useRef = wp.element.useRef;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var Button = wp.components.Button;
	var useSelect = wp.data.useSelect;
	var TD = 'jiggly-table-of-contents';

	function cleanText( html, keepEdgeSpace ) {
		var box = document.createElement( 'div' );
		box.innerHTML = String( html || '' );
		Array.prototype.forEach.call( box.querySelectorAll( 'br' ), function ( node ) {
			node.replaceWith( document.createTextNode( ' ' ) );
		} );
		var text = ( box.textContent || '' ).replace( /[\t\n\r\u00a0 ]+/g, ' ' );
		return keepEdgeSpace ? text : text.trim();
	}

	function classIsSkipped( className ) {
		var classes = String( className || '' ).split( /\s+/ );
		return settings.skipClasses.some( function ( name ) {
			return classes.indexOf( name ) !== -1;
		} );
	}

	function collectBlocks( blocks, state, parentSkipped ) {
		blocks.forEach( function ( block ) {
			var attrs = block.attributes || {};
			var skipped = parentSkipped || classIsSkipped( attrs.className )
				|| ( !! attrs.anchor && ( settings.skipIds || [] ).indexOf( String( attrs.anchor ) ) !== -1 );
			if ( attrs.anchor ) {
				state.used[ String( attrs.anchor ) ] = true;
			}
			if ( 'core/heading' === block.name && ! skipped ) {
				state.raw.push( {
					level: Number( attrs.level || 2 ),
					text: cleanText( attrs.content ),
					id: attrs.anchor ? String( attrs.anchor ) : ''
				} );
			}
			if ( block.innerBlocks && block.innerBlocks.length ) {
				collectBlocks( block.innerBlocks, state, skipped );
			}
		} );
	}

	function attributeLevels( value ) {
		var found = [];
		String( value || '' ).replace( /[hH ]/g, '' ).split( ',' ).forEach( function ( item ) {
			var level = Number( item );
			if ( /^[1-6]$/.test( item ) && found.indexOf( level ) === -1 ) {
				found.push( level );
			}
		} );
		return found.length ? found : settings.levels;
	}

	function headingsFromBlocks( blocks, levels ) {
		var state = { raw: [], used: {} };
		var number = 0;
		var lucky = 0 === String( settings.anchorFormat || '' ).indexOf( 'lwp_' );
		var seen = {};
		var count = 0;
		var format = String( settings.anchorFormat || '' );
		// The prefix is never put in front of another plugin's link format.
		var prefix = lucky || 0 === format.indexOf( 'ezt_' ) ? '' : String( settings.anchorPrefix || '' );
		function unique( base, used ) {
			var id = base;
			var suffix = lucky ? 1 : 2;
			while ( used[ id ] ) {
				id = base + ( lucky ? '' : '-' ) + suffix;
				suffix += 1;
			}
			used[ id ] = true;
			return id;
		}
		collectBlocks( blocks, state, false );
		// LuckyWP numbers every heading that has text, including the ones left out of the list.
		if ( lucky ) {
			state.raw.forEach( function ( heading ) {
				if ( heading.text ) {
					count += 1;
					heading.legacy = unique( slugTools.slugify( heading.text, settings.lowercase, settings.locale, settings.anchorFormat, count ), seen );
				}
			} );
		}
		return state.raw.filter( function ( heading ) {
			return heading.text && levels.indexOf( heading.level ) !== -1;
		} ).map( function ( heading ) {
			var base;
			var id;
			number += 1;
			if ( heading.id ) {
				return heading;
			}
			base = heading.legacy || slugTools.slugify( heading.text, settings.lowercase, settings.locale, settings.anchorFormat ) || 'toc-heading-' + number;
			id = unique( prefix + base, state.used );
			return { level: heading.level, text: heading.text, id: id, older: id.slice( prefix.length ) };
		} );
	}

	// The keys a saved choice for this heading can have: its id, and the id from before a prefix was set.
	function savedKeys( heading, headings ) {
		var older = heading.older;
		if ( ! older || older === heading.id || headings.some( function ( other ) {
			return other.id === older;
		} ) ) {
			return [ heading.id ];
		}
		return [ heading.id, older ];
	}

	function isHidden( keys, hidden ) {
		return keys.some( function ( key ) {
			return hidden.indexOf( key ) !== -1;
		} );
	}

	function savedName( keys, renamed ) {
		var found = keys.filter( function ( key ) {
			return Object.prototype.hasOwnProperty.call( renamed, key );
		} );
		return found.length ? renamed[ found[ 0 ] ] : '';
	}

	function tree( headings ) {
		var roots = [];
		var stack = [];
		headings.forEach( function ( heading ) {
			var node = { level: heading.level, text: heading.text, id: heading.id, children: [] };
			while ( stack.length && stack[ stack.length - 1 ].level >= node.level ) {
				stack.pop();
			}
			if ( stack.length ) {
				stack[ stack.length - 1 ].children.push( node );
			} else {
				roots.push( node );
			}
			stack.push( node );
		} );
		return roots;
	}

	function list( nodes, numbered ) {
		var tag = numbered ? 'ol' : 'ul';
		return el(
			tag,
			{ className: 'jiggly-toc__list' },
			nodes.map( function ( node ) {
				return el(
					'li',
					{ className: 'jiggly-toc__item', key: node.id },
					el( 'a', {
						className: 'jiggly-toc__link',
						href: '#' + node.id,
						onClick: function ( event ) {
							event.preventDefault();
						}
					}, node.text ),
					node.children.length ? list( node.children, numbered ) : null
				);
			} )
		);
	}

	wp.blocks.registerBlockType( 'jiggly-toc/table-of-contents', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var pendingEdits = useRef( { anchors: {}, renames: {} } );
			var levels = attributeLevels( a.levels );
			var headings = useSelect( function ( select ) {
				return headingsFromBlocks( select( 'core/block-editor' ).getBlocks(), levels );
			}, [ a.levels ] );
			var preset = settings.presets.indexOf( a.preset ) !== -1 ? a.preset : settings.preset;
			var title = a.title || settings.title;
			var open = '' === ( a.open || '' ) ? settings.open : '1' === a.open;
			var numbered = undefined === a.numbering ? settings.numbered : !! a.numbering;
			var autoDark = !! a.autoDark;
			var sticky = undefined === a.sticky ? settings.sticky : !! a.sticky;
			var scrollSpy = undefined === a.scrollSpy ? settings.scrollSpy : !! a.scrollSpy;
			var colorTheme = settings.colorTheme || 'none';
			var customColors = !! settings.customColors;
			var width = [ 'auto', 'full', 'custom' ].indexOf( a.tocWidth ) !== -1 ? a.tocWidth : settings.width;
			var align = [ 'left', 'center', 'right' ].indexOf( a.tocAlign ) !== -1 ? a.tocAlign : settings.align;
			var fontSize = [ 'small', 'normal', 'large' ].indexOf( a.fontSize ) !== -1 ? a.fontSize : settings.fontSize;
			var flat = undefined === a.listFlat ? settings.flat : !! a.listFlat;
			var hiddenHeadings = Array.isArray( a.hiddenHeadings ) ? a.hiddenHeadings : [];
			var renamedHeadings = a.renamedHeadings && 'object' === typeof a.renamedHeadings ? a.renamedHeadings : {};
			var customAnchors = a.customAnchors && 'object' === typeof a.customAnchors ? a.customAnchors : {};
			var visibleHeadings = headings.filter( function ( heading ) {
				return ! isHidden( savedKeys( heading, headings ), hiddenHeadings );
			} ).map( function ( heading ) {
				return {
					level: flat ? 1 : heading.level,
					text: savedName( savedKeys( heading, headings ), renamedHeadings ) || heading.text,
					id: customAnchors[ heading.id ] || heading.id
				};
			} );
			var blockProps = useBlockProps();

			function update( key ) {
				return function ( value ) {
					var next = {};
					next[ key ] = value;
					set( next );
				};
			}

			function toggleHidden( heading ) {
				var keys = savedKeys( heading, headings );
				var next = hiddenHeadings.filter( function ( key ) {
					return keys.indexOf( key ) === -1;
				} );
				if ( ! isHidden( keys, hiddenHeadings ) ) {
					next.push( heading.id );
				}
				set( { hiddenHeadings: next } );
			}

			function renameHeading( heading, value, finish ) {
				var next = Object.assign( {}, renamedHeadings );
				var original = String( value || '' );
				if ( finish ) {
					if ( ! pendingEdits.current.renames[ heading.id ] && original === savedName( savedKeys( heading, headings ), renamedHeadings ) ) {
						return;
					}
					delete pendingEdits.current.renames[ heading.id ];
				} else {
					pendingEdits.current.renames[ heading.id ] = true;
				}
				value = Array.from( cleanText( value, ! finish ) ).slice( 0, 120 ).join( '' );
				savedKeys( heading, headings ).forEach( function ( key ) {
					delete next[ key ];
				} );
				if ( value ) {
					next[ heading.id ] = value;
				}
				set( { renamedHeadings: next } );
			}

			function changeAnchor( heading, value, finish ) {
				var next = Object.assign( {}, customAnchors );
				var original = String( value || '' );
				var saved = Object.prototype.hasOwnProperty.call( customAnchors, heading.id );
				if ( finish ) {
					if ( ! pendingEdits.current.anchors[ heading.id ] && original === ( saved ? customAnchors[ heading.id ] : heading.id ) ) {
						return;
					}
					delete pendingEdits.current.anchors[ heading.id ];
				} else {
					pendingEdits.current.anchors[ heading.id ] = true;
				}
				value = original.toLowerCase().replace( /[^a-z0-9_-]+/g, '-' );
				if ( finish ) {
					value = value.replace( /^[-_]+|[-_]+$/g, '' );
				}
				value = value.slice( 0, 190 );
				delete next[ heading.id ];
				if ( ! finish || ( value && value !== heading.id ) ) {
					next[ heading.id ] = value;
				}
				set( { customAnchors: next } );
			}

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Table of contents', TD ), initialOpen: true },
						el( TextControl, {
							label: __( 'Title', TD ),
							help: __( 'Leave empty to use the site setting.', TD ),
							value: a.title || '',
							onChange: update( 'title' ),
							__nextHasNoMarginBottom: true
						} ),
						el( TextControl, {
							label: __( 'Heading levels', TD ),
							help: __( 'For example 2,3,4. Leave empty to use the site setting.', TD ),
							value: a.levels || '',
							onChange: update( 'levels' ),
							__nextHasNoMarginBottom: true
						} ),
						el( SelectControl, {
							label: __( 'Style', TD ),
							value: a.preset || '',
							options: [
								{ label: __( 'Use the site setting', TD ), value: '' },
								{ label: __( 'Minimal', TD ), value: 'minimal' },
								{ label: __( 'Card', TD ), value: 'card' },
								{ label: __( 'Boxed', TD ), value: 'boxed' },
								{ label: __( 'Dark', TD ), value: 'dark' },
								{ label: __( 'Transparent', TD ), value: 'transparent' }
							],
							onChange: update( 'preset' ),
							__nextHasNoMarginBottom: true
						} ),
						el( SelectControl, {
							label: __( 'Width', TD ),
							value: a.tocWidth || '',
							options: [
								{ label: __( 'Use the site setting', TD ), value: '' },
								{ label: __( 'Automatic', TD ), value: 'auto' },
								{ label: __( 'Full width', TD ), value: 'full' },
								{ label: __( 'Custom', TD ), value: 'custom' }
							],
							onChange: update( 'tocWidth' ),
							__nextHasNoMarginBottom: true
						} ),
						el( SelectControl, {
							label: __( 'Alignment', TD ),
							value: a.tocAlign || '',
							options: [
								{ label: __( 'Use the site setting', TD ), value: '' },
								{ label: __( 'Left', TD ), value: 'left' },
								{ label: __( 'Center', TD ), value: 'center' },
								{ label: __( 'Right', TD ), value: 'right' }
							],
							onChange: update( 'tocAlign' ),
							__nextHasNoMarginBottom: true
						} ),
						el( SelectControl, {
							label: __( 'Font size', TD ),
							value: a.fontSize || '',
							options: [
								{ label: __( 'Use the site setting', TD ), value: '' },
								{ label: __( 'Small', TD ), value: 'small' },
								{ label: __( 'Normal', TD ), value: 'normal' },
								{ label: __( 'Large', TD ), value: 'large' }
							],
							onChange: update( 'fontSize' ),
							__nextHasNoMarginBottom: true
						} ),
						el( ToggleControl, {
							label: __( 'Flat list', TD ),
							help: __( 'Shows every heading at one level without nesting.', TD ),
							checked: flat,
							onChange: update( 'listFlat' ),
							__nextHasNoMarginBottom: true
						} ),
						el( SelectControl, {
							label: __( 'Open by default', TD ),
							value: a.open || '',
							options: [
								{ label: __( 'Use the site setting', TD ), value: '' },
								{ label: __( 'Open', TD ), value: '1' },
								{ label: __( 'Closed', TD ), value: '0' }
							],
							onChange: update( 'open' ),
							__nextHasNoMarginBottom: true
						} ),
						el( ToggleControl, {
							label: __( 'Follow dark mode', TD ),
							help: __( "Switches the light styles to dark colors when the visitor's device or your theme uses dark mode.", TD ),
							checked: autoDark,
							onChange: update( 'autoDark' ),
							__nextHasNoMarginBottom: true
						} ),
						el( ToggleControl, {
							label: __( 'Sticky table of contents', TD ),
							help: __( 'Keep the table of contents at the top on larger screens.', TD ),
							checked: sticky,
							onChange: update( 'sticky' ),
							__nextHasNoMarginBottom: true
						} ),
						el( ToggleControl, {
							label: __( 'Highlight the current heading', TD ),
							checked: scrollSpy,
							onChange: update( 'scrollSpy' ),
							__nextHasNoMarginBottom: true
						} ),
						el( ToggleControl, {
							label: __( 'Numbered list', TD ),
							checked: numbered,
							onChange: update( 'numbering' ),
							__nextHasNoMarginBottom: true
						} )
					)
				),
				el(
					'div',
					blockProps,
						headings.length ? el(
						Fragment,
						null,
						el(
							'nav',
							{
								className: 'jiggly-toc jiggly-toc--' + preset + ' ' + ( numbered ? 'jiggly-toc--numbered' : 'jiggly-toc--bullets' ) + ( numbered && 'per_level' === settings.numberingStyle && ( ! settings.numberFormat || 'default' === settings.numberFormat ) ? ' jiggly-toc--numbering-per-level' : '' ) + ( numbered && 'top_only' === settings.numberingStyle ? ' jiggly-toc--numbering-top-only' : '' ) + ' jiggly-toc--width-' + width + ' jiggly-toc--align-' + align + ' jiggly-toc--font-' + fontSize + ( flat ? ' jiggly-toc--flat' : '' ) + ( autoDark && 'none' === colorTheme ? ' jiggly-toc--auto-dark' : '' ) + ( 'none' !== colorTheme ? ' jiggly-toc--color-' + colorTheme : '' ) + ( customColors ? ' jiggly-toc--custom-colors' : '' ) + ( sticky ? ' jiggly-toc--sticky' : '' ) + ( settings.numberFormat && 'default' !== settings.numberFormat ? ' jiggly-toc--digits-' + settings.numberFormat : '' ) + ( settings.typeStyles || [] ).map( function ( name ) {
									return ' jiggly-toc--has-' + name;
								} ).join( '' ),
								'aria-label': title
							},
							el(
								'details',
								{ className: 'jiggly-toc__details', open: open },
								el( 'summary', { className: 'jiggly-toc__summary' }, el( settings.titleTag || 'span', { className: 'jiggly-toc__title' }, title ) ),
								visibleHeadings.length ? list( tree( visibleHeadings ), numbered ) : el( 'p', null, __( 'Every heading is hidden from this block.', TD ) )
							)
						),
						el(
							'div',
							{ className: 'jiggly-toc-editor-headings' },
							headings.map( function ( heading ) {
								var keys = savedKeys( heading, headings );
								var hidden = isHidden( keys, hiddenHeadings );
								var name = savedName( keys, renamedHeadings );
								return el(
									'div',
									{ className: 'jiggly-toc-editor-heading', key: heading.id },
									el( 'span', null, name || heading.text ),
									el( Button, { variant: 'secondary', onClick: function () { toggleHidden( heading ); } }, hidden ? __( 'Show', TD ) : __( 'Hide', TD ) ),
									el( TextControl, {
										label: __( 'Rename', TD ),
										value: name,
										onChange: function ( value ) { renameHeading( heading, value, false ); },
										onBlur: function ( event ) { renameHeading( heading, event.target.value, true ); },
										__nextHasNoMarginBottom: true
									} ),
									el( TextControl, {
										label: __( 'Anchor', TD ),
										value: Object.prototype.hasOwnProperty.call( customAnchors, heading.id ) ? customAnchors[ heading.id ] : heading.id,
										onChange: function ( value ) { changeAnchor( heading, value, false ); },
										onBlur: function ( event ) { changeAnchor( heading, event.target.value, true ); },
										__nextHasNoMarginBottom: true
									} )
								);
							} )
						),
						headings.length < settings.minHeadings ? el( 'p', null, settings.minimumMessage ) : null
					) : el( 'p', null, settings.emptyMessage )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp, window.jigglyTocEditor, window.jigglyTocSlug );
