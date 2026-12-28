/**
 * Parser-compatible heading slug rules for the block editor preview and unit checks.
 */
( function ( root, factory ) {
	'use strict';

	var api = factory();
	if ( 'object' === typeof module && module.exports ) {
		module.exports = api;
	}
	root.jigglyTocSlug = api;
} )( 'undefined' !== typeof globalThis ? globalThis : this, function () {
	'use strict';

	// The characters the server's remove_accents() changes, grouped by replacement. Every other character is kept,
	// so letters such as the Cyrillic short i and io stay as they are written.
	var accentGroups = {
		'': '£',
		'a': 'ªàáâãäåāăąǎɑạảấầẩẫậắằẳẵặ',
		'o': 'ºòóôõöøōŏőơǒọỏốồổỗộớờởỡợ',
		'A': 'ÀÁÂÃÄÅĀĂĄǍẠẢẤẦẨẪẬẮẰẲẴẶ',
		'AE': 'Æ',
		'C': 'ÇĆĈĊČ',
		'E': 'ÈÉÊËĒĔĖĘĚƏẸẺẼẾỀỂỄỆ€',
		'I': 'ÌÍÎÏĨĪĬĮİǏỈỊ',
		'D': 'ÐĎĐ',
		'N': 'ÑŃŅŇŊ',
		'O': 'ÒÓÔÕÖØŌŎŐƠǑỌỎỐỒỔỖỘỚỜỞỠỢ',
		'U': 'ÙÚÛÜŨŪŬŮŰŲƯǓǕǗǙǛỤỦỨỪỬỮỰ',
		'Y': 'ÝŶŸỲỴỶỸ',
		'TH': 'Þ',
		's': 'ßśŝşšſș',
		'ae': 'æ',
		'c': 'çćĉċč',
		'e': 'èéêëēĕėęěǝẹẻẽếềểễệ',
		'i': 'ìíîïĩīĭįıǐỉị',
		'd': 'ðďđ',
		'n': 'ñńņňŉŋ',
		'u': 'ùúûüũūŭůűųưǔǖǘǚǜụủứừửữự',
		'y': 'ýÿŷỳỵỷỹ',
		'th': 'þ',
		'G': 'ĜĞĠĢ',
		'g': 'ĝğġģ',
		'H': 'ĤĦ',
		'h': 'ĥħ',
		'IJ': 'Ĳ',
		'ij': 'ĳ',
		'J': 'Ĵ',
		'j': 'ĵ',
		'K': 'Ķ',
		'k': 'ķĸ',
		'L': 'ĹĻĽĿŁ',
		'l': 'ĺļľŀł',
		'OE': 'Œ',
		'oe': 'œ',
		'R': 'ŔŖŘ',
		'r': 'ŕŗř',
		'S': 'ŚŜŞŠȘ',
		'T': 'ŢŤŦȚ',
		't': 'ţťŧț',
		'W': 'Ŵ',
		'w': 'ŵ',
		'Z': 'ŹŻŽ',
		'z': 'źżž'
	};
	var accentMap = {};
	Object.keys( accentGroups ).forEach( function ( replacement ) {
		Array.from( accentGroups[ replacement ] ).forEach( function ( character ) {
			accentMap[ character ] = replacement;
		} );
	} );

	function removeAccents( text, locale ) {
		var source = String( text );
		// The server composes the text first (NFC), so a letter typed as base plus mark matches the single character.
		if ( source.normalize ) {
			source = source.normalize( 'NFC' );
		}
		if ( 0 === String( locale || '' ).indexOf( 'de' ) ) {
			source = source.replace( /Ä/g, 'Ae' ).replace( /ä/g, 'ae' ).replace( /Ö/g, 'Oe' ).replace( /ö/g, 'oe' )
				.replace( /Ü/g, 'Ue' ).replace( /ü/g, 'ue' ).replace( /ẞ/g, 'SS' ).replace( /ß/g, 'ss' );
		} else if ( 'da_DK' === locale ) {
			source = source.replace( /Æ/g, 'Ae' ).replace( /æ/g, 'ae' ).replace( /Ø/g, 'Oe' ).replace( /ø/g, 'oe' )
				.replace( /Å/g, 'Aa' ).replace( /å/g, 'aa' );
		} else if ( 'ca' === locale ) {
			source = source.replace( /l·l/g, 'll' );
		} else if ( 'sr_RS' === locale || 'bs_BA' === locale ) {
			source = source.replace( /Đ/g, 'DJ' ).replace( /đ/g, 'dj' );
		}
		return Array.from( source ).map( function ( character ) {
			return Object.prototype.hasOwnProperty.call( accentMap, character ) ? accentMap[ character ] : character;
		} ).join( '' );
	}

	function single( text, character ) {
		while ( text.indexOf( character + character ) !== -1 ) {
			text = text.split( character + character ).join( character );
		}
		return text;
	}

	function trimMarks( text ) {
		return text.replace( /^[-_]+|[-_]+$/g, '' );
	}

	// The same steps as Jiggly_Toc_Legacy_Anchors. The preview cannot romanize other scripts the way the server can.
	function easySlug( text, lowercase, locale, hyphenate ) {
		var slug = removeAccents( String( text ).trim(), locale );
		slug = slug.replace( /[&\u00A0]/g, ' ' ).replace( /[\u00AD\u0000-\u001F\u007F]/g, '' )
			.replace( /[*'();@=+$,\/?#\[\]%{}|\\^~`.!\u2019]/g, '' ).replace( /[: ]/g, '_' );
		slug = single( single( slug, '-' ), '_' ).replace( /[-_]+$/, '' );
		slug = Array.from( new TextEncoder().encode( slug ) ).map( function ( byte ) {
			var character = String.fromCharCode( byte );
			return /^[0-9A-Za-z_.!~*'();,\/?:@&=+$#-]$/.test( character ) ? character : '%' + ( byte < 16 ? '0' : '' ) + byte.toString( 16 ).toUpperCase();
		} ).join( '' );
		if ( lowercase ) {
			slug = slug.toLowerCase();
		}
		slug = slug || 'i';
		return hyphenate ? single( slug.replace( /_/g, '-' ), '-' ) : slug;
	}

	function luckySlug( text, lowercase, locale, format ) {
		var slug = String( text );
		if ( 0 === format.indexOf( 'lwp_native' ) ) {
			slug = slug.replace( /'/g, '_039' ).replace( /[&\u00A0#\r\n:]/g, '_' ).replace( /[^\p{L}\p{M}\p{Nd}\-_ ]+/gu, '' );
		} else {
			slug = removeAccents( slug, locale ).replace( /[^0-9A-Za-z\-_ ]+/g, '' );
		}
		slug = trimMarks( single( single( slug, ' ' ).trim().replace( / /g, '_' ), '_' ) );
		if ( lowercase ) {
			slug = slug.toLowerCase();
		}
		if ( '_hyphen' === format.slice( -7 ) ) {
			slug = single( slug.replace( /_/g, '-' ), '-' );
		}
		return slug || 'lwptoc';
	}

	function slugify( text, lowercase, locale, format, number ) {
		var slug;
		var chars;
		var cut;
		var last;
		if ( 'ezt_underscore' === format || 'ezt_hyphen' === format ) {
			return easySlug( text, lowercase, locale, 'ezt_hyphen' === format );
		}
		if ( 'lwp_counter' === format ) {
			return 'lwptoc' + ( number || 1 );
		}
		if ( 0 === String( format || '' ).indexOf( 'lwp_' ) ) {
			return luckySlug( text, lowercase, locale, format );
		}
		slug = removeAccents( text, locale );
		if ( 'latin_only' === format ) {
			slug = slug.toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' );
		} else {
			if ( 'lowercase_dashes' === format ) {
				slug = slug.replace( /_/g, ' ' );
				lowercase = true;
			}
			if ( lowercase ) {
				slug = slug.toLowerCase();
			}
			// Same rule as the parser: combining marks stay with the letter or number they follow.
			slug = slug.replace( /[\uFE00-\uFE0F\u20D0-\u20FF]+/g, '' )
				.replace( /(?:(?<![\p{L}\p{M}\p{N}])\p{M}|[^\p{L}\p{M}\p{N}])+/gu, '-' ).replace( /^-+|-+$/g, '' );
		}
		chars = Array.from( slug );
		if ( chars.length > 64 ) {
			cut = chars.slice( 0, 64 );
			if ( '-' !== chars[ 64 ] ) {
				last = cut.lastIndexOf( '-' );
				if ( last > 0 ) {
					cut = cut.slice( 0, last );
				}
			}
			slug = cut.join( '' ).replace( /^-+|-+$/g, '' );
		}
		return slug;
	}

	return { slugify: slugify };
} );
