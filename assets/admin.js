/**
 * Tadrik Checkout Rules: the Rules table, the add/edit drawer and the Test a cart form.
 * Plain JavaScript, no build step. Every string comes from PHP (window.tadrikCR.ui.strings).
 * All text is put in with textContent, never innerHTML.
 */
( function () {
	'use strict';

	var CFG = window.tadrikCR;
	if ( ! CFG || ! CFG.ui ) {
		return;
	}
	var UI = CFG.ui;
	var S = UI.strings || {};
	var SUM = UI.summary || {};
	var $ = window.jQuery;

	var state = { rules: [], statuses: {}, missing: {}, products: {}, version: 0 };
	var uidCount = 0;

	/* ---------- small helpers ---------- */

	function uid( prefix ) {
		uidCount += 1;
		return ( prefix || 'tcr' ) + '-' + uidCount;
	}

	// In the launch build every feature is a normal one: no "(Pro)" label.
	function proSuffix() {
		return UI.pro.launch ? '' : ' (' + S.pro_tag + ')';
	}

	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		var k;
		var v;
		if ( attrs ) {
			for ( k in attrs ) {
				if ( ! Object.prototype.hasOwnProperty.call( attrs, k ) ) {
					continue;
				}
				v = attrs[ k ];
				if ( null === v || undefined === v || false === v ) {
					continue;
				}
				if ( 'class' === k ) {
					n.className = v;
				} else if ( 'text' === k ) {
					n.textContent = v;
				} else if ( 'value' === k || 'checked' === k || 'disabled' === k || 'selected' === k || 'multiple' === k || 'hidden' === k ) {
					n[ k ] = v;
				} else if ( 'on' === k.slice( 0, 2 ) ) {
					n.addEventListener( k.slice( 2 ), v );
				} else {
					n.setAttribute( k, true === v ? '' : String( v ) );
				}
			}
		}
		append( n, kids );
		return n;
	}

	function append( parent, kids ) {
		if ( null === kids || undefined === kids || false === kids ) {
			return;
		}
		if ( Array.isArray( kids ) ) {
			kids.forEach( function ( c ) {
				append( parent, c );
			} );
		} else if ( 'string' === typeof kids || 'number' === typeof kids ) {
			parent.appendChild( document.createTextNode( String( kids ) ) );
		} else {
			parent.appendChild( kids );
		}
	}

	function clear( node ) {
		while ( node.firstChild ) {
			node.removeChild( node.firstChild );
		}
	}

	function textOf( node ) {
		return node ? node.textContent : '';
	}

	function api( method, path, data ) {
		var o = { path: '/' + CFG.restNamespace + path, method: method };
		if ( undefined !== data ) {
			o.data = data;
		}
		return window.wp.apiFetch( o );
	}

	function errMessage( e ) {
		return e && e.message ? e.message : S.load_failed;
	}

	function clone( x ) {
		return JSON.parse( JSON.stringify( x ) );
	}

	function adopt( p ) {
		state.rules = p.rules || [];
		state.statuses = p.statuses || {};
		state.missing = p.missing || {};
		var prod = p.products || {};
		Object.keys( prod ).forEach( function ( id ) {
			state.products[ id ] = prod[ id ];
		} );
		state.version = p.version || 0;
	}

	/* ---------- names, money, sentences ---------- */

	var labelCache = {};
	function sourceMap( name ) {
		if ( ! labelCache[ name ] ) {
			var m = {};
			( ( UI.sources && UI.sources[ name ] ) || [] ).forEach( function ( o ) {
				m[ String( o.value ) ] = o.label;
			} );
			labelCache[ name ] = m;
		}
		return labelCache[ name ];
	}

	var DELETABLE = { gateways: 1, shipping_methods: 1, categories: 1, shipping_classes: 1 };

	function labelFor( source, value ) {
		var v = String( value );
		if ( 'products' === source ) {
			return state.products[ v ] || '#' + v + ' ' + SUM.deleted;
		}
		var map = sourceMap( source );
		if ( 'roles' === source && 'guest' === v ) {
			return SUM.guest;
		}
		if ( Object.prototype.hasOwnProperty.call( map, v ) ) {
			return map[ v ];
		}
		if ( 'shipping_methods' === source ) {
			var parts = v.split( ':' );
			while ( parts.length > 1 ) {
				parts.pop();
				if ( Object.prototype.hasOwnProperty.call( map, parts.join( ':' ) ) ) {
					return map[ parts.join( ':' ) ];
				}
			}
		}
		return DELETABLE[ source ] ? v + ' ' + SUM.deleted : v;
	}

	function group( n, sep ) {
		var parts = String( n ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, sep );
		return parts;
	}

	/** An amount in the store's currency. trim: no decimals when the amount is whole. */
	function fmtMoney( x, trim ) {
		var M = UI.money || { symbol: '', decimals: 2, position: 'left', dec_sep: '.', thou_sep: ',' };
		if ( '' === x || null === x || undefined === x || isNaN( Number( x ) ) ) {
			return '' === x || null === x || undefined === x ? '…' : String( x );
		}
		var n = Number( x );
		var d = M.decimals;
		if ( trim && Math.round( n ) === n ) {
			d = 0;
		}
		var parts = group( n.toFixed( d ), M.thou_sep );
		var num = parts[ 0 ] + ( parts[ 1 ] ? M.dec_sep + parts[ 1 ] : '' );
		switch ( M.position ) {
			case 'right':
				return num + M.symbol;
			case 'left_space':
				return M.symbol + ' ' + num;
			case 'right_space':
				return num + ' ' + M.symbol;
			default:
				return M.symbol + num;
		}
	}

	function fmtNumber( x, unit ) {
		if ( '' === x || null === x || undefined === x ) {
			return '…';
		}
		return String( x ) + ( 'weight' === unit ? ' ' + UI.weight_unit : '' );
	}

	function joinList( items, conj ) {
		if ( ! items.length ) {
			return '…';
		}
		if ( 1 === items.length ) {
			return items[ 0 ];
		}
		var last = items[ items.length - 1 ];
		return items.slice( 0, -1 ).join( ', ' ) + ( 'and' === conj ? SUM.list_and : SUM.list_or ) + last;
	}

	function listOf( v ) {
		if ( Array.isArray( v ) ) {
			return v;
		}
		return null === v || undefined === v || '' === v ? [] : [ v ];
	}

	/** The value part of a condition sentence, as text. */
	function valueText( def, c ) {
		var f = def.field || {};
		var v = c.value;
		var one;
		if ( f.none_ops && f.none_ops.indexOf( c.op ) >= 0 ) {
			return '';
		}
		if ( 'money' === f.kind || 'number' === f.kind || 'int' === f.kind ) {
			one = function ( x ) {
				return 'money' === f.kind ? fmtMoney( x, true ) : fmtNumber( x, f.unit );
			};
			if ( 'between' === c.op ) {
				var pair = Array.isArray( v ) ? v : [ '', '' ];
				return one( pair[ 0 ] ) + ' ' + SUM.between_to + ' ' + one( pair[ 1 ] );
			}
			return one( Array.isArray( v ) ? v[ 0 ] : v );
		}
		if ( 'codes' === f.kind ) {
			var codes = Array.isArray( v ) ? v : String( v || '' ).split( ',' ).map( function ( x ) {
				return x.trim();
			} ).filter( Boolean );
			return joinList( codes, 'all' === c.op ? 'and' : 'or' );
		}
		var source = 'products' === f.kind ? 'products' : f.source;
		return joinList( listOf( v ).map( function ( x ) {
			return labelFor( source, x );
		} ), 'all' === c.op ? 'and' : 'or' );
	}

	/** Template with {placeholders} to a fragment; filled parts are bold. */
	function fill( tpl, map ) {
		var frag = document.createDocumentFragment();
		String( tpl ).split( /(\{\w+\})/ ).forEach( function ( part, i ) {
			if ( i % 2 ) {
				var key = part.slice( 1, -1 );
				var val = Object.prototype.hasOwnProperty.call( map, key ) ? map[ key ] : '…';
				if ( '' !== val ) {
					frag.appendChild( el( 'strong', { text: val } ) );
				}
			} else if ( part ) {
				frag.appendChild( document.createTextNode( part ) );
			}
		} );
		return frag;
	}

	function condFrag( c ) {
		var def = UI.conditions[ c.type ];
		if ( ! def ) {
			return document.createTextNode( ( c.type || '…' ) + proSuffix() );
		}
		var tpl = def.sentence[ c.op ];
		if ( ! tpl ) {
			tpl = def.sentence[ Object.keys( def.sentence )[ 0 ] ];
		}
		return fill( tpl, { value: valueText( def, c ) } );
	}

	/**
	 * Placeholders are only filled in at checkout; the admin summary shows a plain phrase instead of the raw token.
	 * Display only: the stored message keeps {threshold} and friends.
	 */
	function adminMessage( msg ) {
		var words = ( S.placeholder_words || {} );
		var map = {
			cart_total: words.cart_total || 'the cart total',
			threshold: words.threshold || 'the minimum',
			missing: words.missing || 'the missing amount'
		};
		return msg.replace( /\{(cart_total|threshold|missing)\}/g, function ( m, k ) {
			return map[ k ];
		} );
	}

	function actionFrag( a ) {
		var def = a && UI.actions[ a.type ];
		if ( ! a || ! a.type ) {
			return document.createTextNode( '…' );
		}
		if ( ! def ) {
			return document.createTextNode( a.type + proSuffix() );
		}
		var map = {};
		( def.fields || [] ).forEach( function ( f ) {
			var v = a[ f.key ];
			if ( 'multiselect' === f.kind ) {
				map[ f.key ] = joinList( listOf( v ).map( function ( x ) {
					return labelFor( f.source, x );
				} ), 'and' );
			} else if ( 'message' === f.key && 'string' === typeof v && '' !== v ) {
				map[ f.key ] = adminMessage( v );
			} else {
				map[ f.key ] = null === v || undefined === v || '' === v ? '…' : String( v );
			}
		} );
		return fill( def.sentence, map );
	}

	function whenFrag( rule ) {
		var frag = document.createDocumentFragment();
		var conds = rule.conditions || [];
		if ( ! conds.length ) {
			frag.appendChild( document.createTextNode( SUM.always ) );
			return frag;
		}
		conds.forEach( function ( c, i ) {
			if ( i ) {
				frag.appendChild( document.createTextNode( ' ' + ( 'any' === rule.match ? SUM.or : SUM.and ) + ' ' ) );
			}
			frag.appendChild( condFrag( c ) );
		} );
		return frag;
	}

	/** "Hide Cash on delivery when the cart total is at least €300." */
	function sentenceFrag( rule ) {
		var frag = document.createDocumentFragment();
		frag.appendChild( actionFrag( rule.action ) );
		if ( ( rule.conditions || [] ).length ) {
			frag.appendChild( document.createTextNode( ' ' + SUM.when + ' ' ) );
			frag.appendChild( whenFrag( rule ) );
			frag.appendChild( document.createTextNode( '.' ) );
		} else {
			frag.appendChild( document.createTextNode( ', ' + SUM.always + '.' ) );
		}
		return frag;
	}

	function autoName( rule ) {
		var t = textOf( sentenceFrag( rule ) ).replace( /\s+/g, ' ' ).replace( /\.$/, '' );
		return t.length > 120 ? t.slice( 0, 119 ) + '…' : t;
	}

	function statusOf( rule ) {
		var st = state.statuses[ rule.id ] || ( rule.enabled ? 'on' : 'off' );
		if ( ( 'on' === st || 'off' === st ) && state.missing[ rule.id ] && state.missing[ rule.id ].length ) {
			return 'check';
		}
		return 'invalid' === st ? 'check' : st;
	}

	function pill( status ) {
		var map = { on: S.pill_on, off: S.pill_off, needs_pro: S.pill_needs_pro, check: S.pill_check };
		return el( 'span', { class: 'tcr-pill tcr-pill-' + status, text: map[ status ] || status } );
	}

	/* ---------- notices ---------- */

	function makeNotices( host ) {
		var timer = null;
		return function ( msg, type ) {
			clear( host );
			if ( ! msg ) {
				return;
			}
			host.appendChild( el( 'div', { class: 'notice notice-' + ( type || 'success' ) + ' inline tcr-notice' }, el( 'p', { text: msg } ) ) );
			window.clearTimeout( timer );
			if ( 'error' !== type ) {
				timer = window.setTimeout( function () {
					clear( host );
				}, 5000 );
			}
		};
	}

	/* ---------- selectWoo / jQuery wiring ---------- */

	function onChange( node, fn ) {
		if ( $ ) {
			$( node ).on( 'change', fn );
		} else {
			node.addEventListener( 'change', fn );
		}
	}

	function selectedValues( sel ) {
		return Array.prototype.slice.call( sel.options ).filter( function ( o ) {
			return o.selected;
		} ).map( function ( o ) {
			return o.value;
		} );
	}

	function enhance( sel, parent, opts ) {
		if ( ! $ || ! $.fn || ! $.fn.selectWoo ) {
			return;
		}
		var o = $.extend( { width: '100%', dropdownParent: $( parent ) }, opts || {} );
		$( sel ).selectWoo( o );
	}

	function productAjax() {
		return {
			minimumInputLength: 2,
			placeholder: S.search_products,
			ajax: {
				url: CFG.search.url,
				dataType: 'json',
				delay: 250,
				data: function ( p ) {
					return { term: p.term, action: CFG.search.action, security: CFG.search.nonce };
				},
				processResults: function ( data ) {
					return {
						results: Object.keys( data || {} ).map( function ( id ) {
							return { id: id, text: data[ id ] };
						} ),
					};
				},
				cache: true,
			},
		};
	}

	function rememberProducts( sel ) {
		if ( ! $ ) {
			return;
		}
		$( sel ).on( 'select2:select', function ( e ) {
			if ( e.params && e.params.data ) {
				state.products[ String( e.params.data.id ) ] = e.params.data.text;
			}
		} );
	}

	/* ---------- value fields (shared by the drawer and Test a cart) ---------- */

	function sourceOptions( name, selected ) {
		var sel = {};
		listOf( selected ).forEach( function ( v ) {
			sel[ String( v ) ] = true;
		} );
		var opts = ( ( UI.sources && UI.sources[ name ] ) || [] ).map( function ( o ) {
			return el( 'option', { value: o.value, selected: !! sel[ String( o.value ) ], text: o.label } );
		} );
		// Keep values that are no longer in the list, so saving doesn't drop them silently.
		var known = sourceMap( name );
		Object.keys( sel ).forEach( function ( v ) {
			if ( ! Object.prototype.hasOwnProperty.call( known, v ) ) {
				opts.push( el( 'option', { value: v, selected: true, text: labelFor( name, v ) } ) );
			}
		} );
		return opts;
	}

	function productOptions( selected ) {
		return listOf( selected ).map( function ( id ) {
			return el( 'option', { value: String( id ), selected: true, text: labelFor( 'products', id ) } );
		} );
	}

	/** Money / number input with the currency symbol or unit beside it. */
	function numberInput( value, label, onInput, kind, unit ) {
		var input = el( 'input', {
			type: 'text',
			inputmode: 'int' === kind ? 'numeric' : 'decimal',
			class: 'tcr-input',
			value: null === value || undefined === value ? '' : String( value ),
			'aria-label': label,
			autocomplete: 'off',
		} );
		input.addEventListener( 'input', function () {
			onInput( input.value );
		} );
		var wrap = el( 'span', { class: 'tcr-numwrap' } );
		var M = UI.money || {};
		if ( 'money' === kind ) {
			var left = 'left' === M.position || 'left_space' === M.position;
			var sym = el( 'span', { class: 'tcr-affix', 'aria-hidden': 'true', text: M.symbol } );
			append( wrap, left ? [ sym, input ] : [ input, sym ] );
		} else if ( 'weight' === unit ) {
			append( wrap, [ input, el( 'span', { class: 'tcr-affix', 'aria-hidden': 'true', text: UI.weight_unit } ) ] );
		} else {
			wrap.appendChild( input );
		}
		return wrap;
	}

	function numValue( s ) {
		if ( 'string' !== typeof s ) {
			return s;
		}
		var t = s.trim();
		if ( '' === t ) {
			return '';
		}
		if ( /^-?\d+,\d+$/.test( t ) ) {
			t = t.replace( ',', '.' );
		}
		return /^-?\d+(\.\d+)?$/.test( t ) ? Number( t ) : s;
	}

	/* ---------- the drawer ---------- */

	var drawerOpen = false;

	function defaultValue( def, op ) {
		var f = def.field || {};
		if ( 'money' === f.kind || 'number' === f.kind || 'int' === f.kind ) {
			return 'between' === op ? [ '', '' ] : '';
		}
		if ( 'codes' === f.kind ) {
			return '';
		}
		return [];
	}

	function draftFrom( rule, touched ) {
		var d = {
			id: rule.id || '',
			name: rule.name || '',
			touched: touched,
			enabled: false !== rule.enabled,
			match: 'any' === rule.match ? 'any' : 'all',
			conditions: ( rule.conditions || [] ).map( function ( c ) {
				var cc = clone( c );
				var def = UI.conditions[ cc.type ];
				if ( def && def.field && 'codes' === def.field.kind && Array.isArray( cc.value ) ) {
					cc.value = cc.value.join( ', ' );
				}
				if ( def && def.field && ( 'money' === def.field.kind || 'number' === def.field.kind || 'int' === def.field.kind ) ) {
					cc.value = Array.isArray( cc.value ) ? cc.value.map( String ) : ( null === cc.value || undefined === cc.value ? '' : String( cc.value ) );
				} else if ( Array.isArray( cc.value ) ) {
					cc.value = cc.value.map( String );
				}
				return cc;
			} ),
			action: clone( rule.action || { type: '' } ),
			_priority: rule.priority,
		};
		return d;
	}

	function cleanValue( def, c ) {
		var f = def.field || {};
		var v = c.value;
		if ( f.none_ops && f.none_ops.indexOf( c.op ) >= 0 ) {
			return [];
		}
		if ( 'money' === f.kind || 'number' === f.kind || 'int' === f.kind ) {
			return 'between' === c.op ? listOf( v ).map( numValue ) : numValue( v );
		}
		if ( 'codes' === f.kind ) {
			return String( v || '' ).split( ',' ).map( function ( x ) {
				return x.trim();
			} ).filter( Boolean );
		}
		var numeric = 'products' === f.kind || 'categories' === f.source || 'shipping_classes' === f.source;
		return listOf( v ).map( function ( x ) {
			return numeric ? Number( x ) : String( x );
		} );
	}

	function payloadFrom( d ) {
		var rule = {
			name: d.name,
			enabled: d.enabled,
			match: d.match,
			conditions: d.conditions.map( function ( c ) {
				var def = UI.conditions[ c.type ];
				return { type: c.type, op: c.op, value: def ? cleanValue( def, c ) : c.value };
			} ),
			action: clone( d.action ),
		};
		if ( d.id ) {
			rule.id = d.id;
		}
		if ( undefined !== d._priority && d.id ) {
			rule.priority = d._priority;
		}
		return rule;
	}

	function currentTarget( d ) {
		var a = UI.actions[ d.action.type ];
		return a ? a.target : '';
	}

	function focusables( root ) {
		return Array.prototype.slice.call( root.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])' ) ).filter( function ( n ) {
			return n.offsetWidth || n.offsetHeight || n.getClientRects().length;
		} );
	}

	/**
	 * Open the drawer.
	 * opts: { rule, touched, opener, onSaved(message) }  (no rule = a blank new rule)
	 */
	function openDrawer( opts ) {
		if ( drawerOpen ) {
			return;
		}
		drawerOpen = true;

		var editing = !! ( opts.rule && opts.rule.id );
		var draft = draftFrom( opts.rule || { enabled: true, conditions: [], action: { type: '' } }, undefined === opts.touched ? editing : opts.touched );
		var snapshot = JSON.stringify( draft );
		var errors = []; // { code, path, message }
		var opener = opts.opener || document.activeElement;
		var titleId = uid( 'tcr-title' );

		var scrim = el( 'div', { class: 'tcr-scrim' } );
		var drawer = el( 'div', {
			class: 'tcr-drawer',
			role: 'dialog',
			'aria-modal': 'true',
			'aria-labelledby': titleId,
		} );
		var sentenceBox = el( 'p', { class: 'tcr-sentence', 'aria-live': 'polite' } );
		var body = el( 'div', { class: 'tcr-drawer-body' } );
		var alertBox = el( 'div', { class: 'tcr-alert', role: 'alert' } );
		var actionHost = el( 'div' );
		var condHost = el( 'div' );
		var saveBtn = el( 'button', { type: 'button', class: 'button button-primary', text: S.save_rule } );
		var nameInput;
		var enabledBox;

		function errFor( prefix, exact ) {
			return errors.filter( function ( e ) {
				return exact ? e.path === prefix : e.path === prefix || 0 === e.path.indexOf( prefix + '.' );
			} );
		}

		function errNode( list, id ) {
			if ( ! list.length ) {
				return null;
			}
			return el( 'p', { class: 'tcr-error', id: id }, list.map( function ( e ) {
				return e.message;
			} ).join( ' ' ) );
		}

		function updateSentence( keepName ) {
			clear( sentenceBox );
			sentenceBox.appendChild( sentenceFrag( draft ) );
			if ( ! keepName && ! draft.touched && nameInput && draft.action.type ) {
				draft.name = autoName( draft );
				nameInput.value = draft.name;
			}
		}

		/* ----- action section ----- */
		function renderAction() {
			clear( actionHost );
			var selId = uid( 'tcr-action' );
			var sel = el( 'select', { id: selId, class: 'tcr-input' } );
			var aErr = errFor( 'action', true ).concat( errFor( 'action.type', true ) );
			sel.appendChild( el( 'option', { value: '', text: S.choose_action } ) );
			var known = false;
			Object.keys( UI.actions ).forEach( function ( type ) {
				var o = el( 'option', { value: type, selected: draft.action.type === type, text: UI.actions[ type ].label } );
				known = known || draft.action.type === type;
				sel.appendChild( o );
			} );
			if ( draft.action.type && ! known ) {
				sel.appendChild( el( 'option', { value: draft.action.type, selected: true, text: draft.action.type + proSuffix() } ) );
			}
			if ( aErr.length ) {
				sel.setAttribute( 'aria-invalid', 'true' );
				sel.setAttribute( 'aria-describedby', selId + '-err' );
			}
			sel.addEventListener( 'change', function () {
				draft.action = { type: sel.value };
				errors = errors.filter( function ( e ) {
					return 0 !== e.path.indexOf( 'action' );
				} );
				var def = UI.actions[ sel.value ];
				if ( def ) {
					( def.fields || [] ).forEach( function ( f ) {
						draft.action[ f.key ] = 'multiselect' === f.kind ? [] : '';
					} );
					if ( 'checkout_block' === sel.value ) {
						draft.action.message = '';
					}
				}
				renderAction();
				renderConditions();
				updateSentence();
			} );
			append( actionHost, [ el( 'label', { for: selId, class: 'tcr-label', text: S.sec_what } ), sel, errNode( aErr, selId + '-err' ) ] );

			var def = UI.actions[ draft.action.type ];
			( ( def && def.fields ) || [] ).forEach( function ( f ) {
				var fid = uid( 'tcr-af' );
				var fErr = errFor( 'action.' + f.key );
				var wrap = el( 'div', { class: 'tcr-field' } );
				var node;
				if ( 'multiselect' === f.kind ) {
					node = el( 'select', { id: fid, multiple: true, class: 'tcr-multi', 'data-placeholder': S.pick_items }, sourceOptions( f.source, draft.action[ f.key ] ) );
					onChange( node, function () {
						draft.action[ f.key ] = selectedValues( node );
						updateSentence();
					} );
				} else {
					node = el( 'textarea', { id: fid, rows: 3, class: 'tcr-input tcr-textarea', maxlength: 600 } );
					node.value = draft.action[ f.key ] || '';
					node.addEventListener( 'input', function () {
						draft.action[ f.key ] = node.value;
						updateSentence();
					} );
				}
				if ( fErr.length ) {
					node.setAttribute( 'aria-invalid', 'true' );
					node.setAttribute( 'aria-describedby', fid + '-err' );
				}
				append( wrap, [ el( 'label', { for: fid, class: 'tcr-label', text: f.label || '' } ), node ] );
				if ( 'textarea' === f.kind && 'message' === f.key ) {
					wrap.appendChild( el( 'p', { class: 'description', text: S.message_help } ) );
				}
				append( wrap, errNode( fErr, fid + "-err" ) );
				actionHost.appendChild( wrap );
				if ( 'multiselect' === f.kind ) {
					enhance( node, drawer, { placeholder: S.pick_items } );
				}
			} );
		}

		/* ----- conditions section ----- */
		function conditionTypes() {
			var target = currentTarget( draft );
			var groups = {};
			Object.keys( UI.conditions ).forEach( function ( type ) {
				var def = UI.conditions[ type ];
				if ( target && def.targets.indexOf( target ) < 0 ) {
					return;
				}
				( groups[ def.group ] = groups[ def.group ] || [] ).push( type );
			} );
			return groups;
		}

		function valueField( c, i, rowId ) {
			var def = UI.conditions[ c.type ];
			var f = def.field || {};
			var vErr = errFor( 'conditions.' + i + '.value', true );
			var holder = el( 'div', { class: 'tcr-value' } );
			var node;
			if ( f.none_ops && f.none_ops.indexOf( c.op ) >= 0 ) {
				return null;
			}
			if ( 'money' === f.kind || 'number' === f.kind || 'int' === f.kind ) {
				if ( 'between' === c.op ) {
					var pair = Array.isArray( c.value ) ? c.value : [ '', '' ];
					c.value = pair;
					holder.appendChild( numberInput( pair[ 0 ], S.value + ' 1', function ( v ) {
						c.value[ 0 ] = v;
						updateSentence();
					}, f.kind, f.unit ) );
					holder.appendChild( el( 'span', { class: 'tcr-and', text: S.and_word } ) );
					holder.appendChild( numberInput( pair[ 1 ], S.value + ' 2', function ( v ) {
						c.value[ 1 ] = v;
						updateSentence();
					}, f.kind, f.unit ) );
				} else {
					node = numberInput( Array.isArray( c.value ) ? '' : c.value, S.value, function ( v ) {
						c.value = v;
						updateSentence();
					}, f.kind, f.unit );
					holder.appendChild( node );
				}
			} else if ( 'codes' === f.kind ) {
				var inp = el( 'input', { type: 'text', class: 'tcr-input', 'aria-label': S.value, value: c.value || '', placeholder: 'SPRING10, VIP' } );
				inp.addEventListener( 'input', function () {
					c.value = inp.value;
					updateSentence();
				} );
				holder.appendChild( inp );
			} else {
				var isProducts = 'products' === f.kind;
				node = el( 'select', { multiple: true, class: 'tcr-multi', 'aria-label': S.value, 'data-placeholder': S.pick_items },
					isProducts ? productOptions( c.value ) : sourceOptions( f.source, c.value ) );
				onChange( node, function () {
					c.value = selectedValues( node );
					updateSentence();
				} );
				holder.appendChild( node );
				enhance( node, drawer, isProducts ? productAjax() : { placeholder: S.pick_items } );
				if ( isProducts ) {
					rememberProducts( node );
				}
			}
			if ( vErr.length ) {
				append( holder, errNode( vErr, rowId + "-verr" ) );
			}
			return holder;
		}

		function conditionRow( c, i ) {
			var rowId = uid( 'tcr-cond' );
			var def = UI.conditions[ c.type ];
			var row = el( 'div', { class: 'tcr-cond', role: 'group', 'aria-label': S.condition_n + ' ' + ( i + 1 ) } );
			var tErr = errFor( 'conditions.' + i + '.type', true );
			var opErr = errFor( 'conditions.' + i + '.op', true );
			var target = currentTarget( draft );
			var rm = el( 'button', { type: 'button', class: 'button-link tcr-remove', 'aria-label': S.remove + ' ' + S.condition_n + ' ' + ( i + 1 ), title: S.remove }, el( 'span', { class: 'dashicons dashicons-no-alt', 'aria-hidden': 'true' } ) );
			rm.addEventListener( 'click', function () {
				draft.conditions.splice( i, 1 );
				errors = errors.filter( function ( e ) {
					return 0 !== e.path.indexOf( 'conditions' );
				} );
				renderConditions();
				updateSentence();
			} );

			if ( ! def ) {
				// A condition this build doesn't know (a Pro condition without Pro): show it, let the owner remove it.
				var msg = UI.errors.unknown_type;
				append( row, [
					el( 'div', { class: 'tcr-cond-unknown' }, [ el( 'strong', { text: ( c.type || '?' ) + proSuffix() } ), el( 'p', { class: 'tcr-error', text: msg } ) ] ),
					rm,
				] );
				return row;
			}

			var typeSel = el( 'select', { class: 'tcr-input tcr-type', 'aria-label': S.condition_n } );
			typeSel.appendChild( el( 'option', { value: '', text: S.choose_cond } ) );
			var groups = conditionTypes();
			if ( ! groups[ def.group ] || groups[ def.group ].indexOf( c.type ) < 0 ) {
				( groups[ def.group ] = groups[ def.group ] || [] ).push( c.type );
			}
			Object.keys( groups ).forEach( function ( g ) {
				var og = el( 'optgroup', { label: g } );
				groups[ g ].forEach( function ( t ) {
					og.appendChild( el( 'option', { value: t, selected: t === c.type, text: UI.conditions[ t ].label } ) );
				} );
				typeSel.appendChild( og );
			} );
			typeSel.addEventListener( 'change', function () {
				var nd = UI.conditions[ typeSel.value ];
				if ( ! nd ) {
					return;
				}
				c.type = typeSel.value;
				c.op = Object.keys( nd.ops )[ 0 ];
				c.value = defaultValue( nd, c.op );
				errors = errors.filter( function ( e ) {
					return 0 !== e.path.indexOf( 'conditions.' + i );
				} );
				renderConditions();
				updateSentence();
			} );

			var opSel = el( 'select', { class: 'tcr-input tcr-op', 'aria-label': S.compare } );
			Object.keys( def.ops ).forEach( function ( op ) {
				opSel.appendChild( el( 'option', { value: op, selected: op === c.op, text: def.ops[ op ] } ) );
			} );
			opSel.addEventListener( 'change', function () {
				var was = c.op;
				c.op = opSel.value;
				if ( 'between' === c.op && 'between' !== was ) {
					c.value = [ Array.isArray( c.value ) ? '' : c.value, '' ];
				} else if ( 'between' !== c.op && 'between' === was ) {
					c.value = Array.isArray( c.value ) ? c.value[ 0 ] : c.value;
				}
				errors = errors.filter( function ( e ) {
					return 0 !== e.path.indexOf( 'conditions.' + i );
				} );
				renderConditions();
				updateSentence();
			} );

			var notForTarget = target && def.targets.indexOf( target ) < 0;
			if ( tErr.length || opErr.length || notForTarget ) {
				typeSel.setAttribute( 'aria-invalid', 'true' );
			}
			var head = el( 'div', { class: 'tcr-cond-head' }, [ typeSel, opSel, rm ] );
			append( row, [
				head,
				valueField( c, i, rowId ),
				errNode( tErr.concat( opErr ), rowId + '-terr' ),
				notForTarget && ! tErr.length ? el( 'p', { class: 'tcr-error', text: UI.errors.condition_not_for_target } ) : null,
			] );
			return row;
		}

		function renderConditions() {
			// selectWoo widgets hold references; destroy them before the rows go away.
			if ( $ && $.fn && $.fn.selectWoo ) {
				$( condHost ).find( 'select.tcr-multi' ).each( function () {
					try {
						$( this ).selectWoo( 'destroy' );
					} catch ( e ) {
						// Not initialised; nothing to do.
					}
				} );
			}
			clear( condHost );
			var cErr = errFor( 'conditions', true );
			append( condHost, [ el( 'h3', { class: 'tcr-section', text: S.sec_when } ) ] );

			if ( draft.conditions.length > 1 ) {
				var mid = uid( 'tcr-match' );
				var ms = el( 'select', { id: mid, class: 'tcr-input tcr-match', 'aria-label': S.sec_when }, [
					el( 'option', { value: 'all', selected: 'all' === draft.match, text: S.match_all } ),
					el( 'option', { value: 'any', selected: 'any' === draft.match, text: S.match_any } ),
				] );
				ms.addEventListener( 'change', function () {
					draft.match = ms.value;
					updateSentence();
				} );
				condHost.appendChild( ms );
			}
			if ( ! draft.conditions.length ) {
				condHost.appendChild( el( 'p', { class: 'tcr-empty-cond', text: S.no_conditions } ) );
			}
			draft.conditions.forEach( function ( c, i ) {
				condHost.appendChild( conditionRow( c, i ) );
			} );
			append( condHost, errNode( cErr, uid( "tcr-cerr" ) ) );

			var add = el( 'button', { type: 'button', class: 'button tcr-add-cond', text: S.add_condition } );
			add.addEventListener( 'click', function () {
				var groups = conditionTypes();
				var first = Object.keys( groups )[ 0 ];
				if ( ! first ) {
					return;
				}
				var type = groups[ first ][ 0 ];
				var def = UI.conditions[ type ];
				var op = Object.keys( def.ops )[ 0 ];
				draft.conditions.push( { type: type, op: op, value: defaultValue( def, op ) } );
				renderConditions();
				updateSentence();
				var rows = condHost.querySelectorAll( '.tcr-cond .tcr-type' );
				if ( rows.length ) {
					rows[ rows.length - 1 ].focus();
				}
			} );
			condHost.appendChild( add );

			if ( ! UI.pro.active && ! UI.pro.launch ) {
				var line = el( 'p', { class: 'tcr-proline' }, S.pro_line + ' ' );
				if ( UI.pro.upgrade_url ) {
					line.appendChild( el( 'a', { href: UI.pro.upgrade_url, target: '_blank', rel: 'noopener noreferrer', text: S.see_pro } ) );
				}
				condHost.appendChild( line );
			}
		}

		/* ----- name, enabled, footer ----- */
		var nameId = uid( 'tcr-name' );
		var nameErr = function () {
			return errNode( errFor( 'name', true ), nameId + '-err' );
		};
		nameInput = el( 'input', { type: 'text', id: nameId, class: 'tcr-input', value: draft.name, autocomplete: 'off' } );
		nameInput.addEventListener( 'input', function () {
			draft.name = nameInput.value;
			draft.touched = true;
		} );
		var nameWrap = el( 'div', { class: 'tcr-field' } );
		function renderName() {
			clear( nameWrap );
			var ne = nameErr();
			if ( ne ) {
				nameInput.setAttribute( 'aria-invalid', 'true' );
				nameInput.setAttribute( 'aria-describedby', nameId + '-err' );
			} else {
				nameInput.removeAttribute( 'aria-invalid' );
				nameInput.setAttribute( 'aria-describedby', nameId + '-help' );
			}
			append( nameWrap, [
				el( 'label', { for: nameId, class: 'tcr-label', text: S.name_label } ),
				nameInput,
				el( 'p', { class: 'description', id: nameId + '-help', text: S.name_help } ),
				ne,
			] );
		}

		enabledBox = el( 'input', { type: 'checkbox', checked: draft.enabled } );
		enabledBox.addEventListener( 'change', function () {
			draft.enabled = enabledBox.checked;
		} );
		var enabledWrap = el( 'label', { class: 'tcr-enabled' }, [ enabledBox, ' ' + S.enable ] );

		var closeBtn = el( 'button', { type: 'button', class: 'tcr-close', 'aria-label': S.close }, el( 'span', { class: 'dashicons dashicons-no-alt', 'aria-hidden': 'true' } ) );
		var cancelBtn = el( 'button', { type: 'button', class: 'button', text: S.cancel } );
		var delBtn = editing ? el( 'button', { type: 'button', class: 'button-link button-link-delete tcr-delete', text: S.delete_rule } ) : null;

		var header = el( 'header', { class: 'tcr-drawer-head' }, [
			el( 'h2', { id: titleId, text: editing ? S.drawer_edit : S.drawer_new } ),
			closeBtn,
		] );
		var footer = el( 'footer', { class: 'tcr-drawer-foot' }, [ saveBtn, cancelBtn, delBtn ] );

		append( body, [
			el( 'div', { class: 'tcr-sentence-wrap' }, [ el( 'span', { class: 'tcr-eyebrow', text: S.live_sentence } ), sentenceBox ] ),
			alertBox,
			el( 'section', { class: 'tcr-section-block' }, [ actionHost ] ),
			el( 'section', { class: 'tcr-section-block' }, [ condHost ] ),
			el( 'section', { class: 'tcr-section-block' }, [ nameWrap, enabledWrap ] ),
		] );
		append( drawer, [ header, body, footer ] );

		/* ----- open / close ----- */
		function isDirty() {
			return JSON.stringify( draft ) !== snapshot;
		}

		function destroy() {
			document.removeEventListener( 'keydown', onKey, true );
			drawer.classList.remove( 'is-open' );
			scrim.classList.remove( 'is-open' );
			window.setTimeout( function () {
				if ( $ && $.fn && $.fn.selectWoo ) {
					$( drawer ).find( 'select.tcr-multi' ).each( function () {
						try {
							$( this ).selectWoo( 'destroy' );
						} catch ( e ) {
							// Nothing to destroy.
						}
					} );
				}
				if ( drawer.parentNode ) {
					drawer.parentNode.removeChild( drawer );
				}
				if ( scrim.parentNode ) {
					scrim.parentNode.removeChild( scrim );
				}
			}, 220 );
			document.body.classList.remove( 'tcr-noscroll' );
			drawerOpen = false;
			if ( opener && opener.focus && document.body.contains( opener ) ) {
				opener.focus();
			}
		}

		function requestClose() {
			if ( isDirty() && ! window.confirm( S.discard_confirm ) ) {
				return;
			}
			destroy();
		}

		function onKey( e ) {
			if ( 'Escape' === e.key || 27 === e.keyCode ) {
				if ( document.querySelector( '.select2-container--open' ) ) {
					return; // Let the open list close first.
				}
				e.preventDefault();
				e.stopPropagation();
				requestClose();
				return;
			}
			if ( 'Tab' === e.key ) {
				var items = focusables( drawer );
				if ( ! items.length ) {
					return;
				}
				var first = items[ 0 ];
				var last = items[ items.length - 1 ];
				if ( ! drawer.contains( document.activeElement ) ) {
					e.preventDefault();
					first.focus();
				} else if ( e.shiftKey && document.activeElement === first ) {
					e.preventDefault();
					last.focus();
				} else if ( ! e.shiftKey && document.activeElement === last ) {
					e.preventDefault();
					first.focus();
				}
			}
		}

		function showErrors( list, headline ) {
			errors = list;
			clear( alertBox );
			if ( headline ) {
				alertBox.appendChild( el( 'div', { class: 'notice notice-error inline' }, el( 'p', { text: S.save_failed.replace( '%s', headline ) } ) ) );
			}
			renderAction();
			renderConditions();
			renderName();
		}

		function save() {
			saveBtn.disabled = true;
			saveBtn.textContent = S.saving;
			var rule = payloadFrom( draft );
			var req = editing ? api( 'PUT', '/rules/' + draft.id, rule ) : api( 'POST', '/rules', rule );
			req.then( function ( res ) {
				adopt( res );
				var msg = editing && ! draft.enabled ? S.turned_off : S.saved;
				snapshot = JSON.stringify( draft );
				destroy();
				if ( opts.onSaved ) {
					opts.onSaved( msg );
				}
			} ).catch( function ( e ) {
				saveBtn.disabled = false;
				saveBtn.textContent = S.save_rule;
				var list = ( e && e.errors ) || ( e && e.code ? [ { code: e.code, path: e.path || '', message: e.message } ] : [] );
				showErrors( list, errMessage( e ) );
				var firstInvalid = drawer.querySelector( '[aria-invalid="true"]' );
				if ( firstInvalid ) {
					firstInvalid.focus();
				}
			} );
		}

		saveBtn.addEventListener( 'click', save );
		cancelBtn.addEventListener( 'click', requestClose );
		closeBtn.addEventListener( 'click', requestClose );
		scrim.addEventListener( 'click', requestClose );
		if ( delBtn ) {
			delBtn.addEventListener( 'click', function () {
				if ( ! window.confirm( S.delete_confirm ) ) {
					return;
				}
				api( 'DELETE', '/rules/' + draft.id ).then( function ( res ) {
					adopt( res );
					snapshot = JSON.stringify( draft );
					destroy();
					if ( opts.onSaved ) {
						opts.onSaved( S.deleted );
					}
				} ).catch( function ( e ) {
					showErrors( [], errMessage( e ) );
				} );
			} );
		}
		body.addEventListener( 'keydown', function ( e ) {
			// Enter in a text input saves, like a form; never inside a textarea or a list.
			if ( 'Enter' === e.key && 'INPUT' === e.target.tagName && 'text' === e.target.type ) {
				e.preventDefault();
				save();
			}
		} );

		document.body.appendChild( scrim );
		document.body.appendChild( drawer );
		document.body.classList.add( 'tcr-noscroll' );
		renderAction();
		renderConditions();
		renderName();
		updateSentence( true );
		snapshot = JSON.stringify( draft );

		document.addEventListener( 'keydown', onKey, true );
		window.requestAnimationFrame( function () {
			scrim.classList.add( 'is-open' );
			drawer.classList.add( 'is-open' );
			var firstField = drawer.querySelector( '#' + actionHost.querySelector( 'select' ).id );
			( firstField || drawer ).focus();
		} );
	}

	/* ---------- the Rules tab ---------- */

	function RulesApp( root ) {
		var noticeHost = el( 'div', { class: 'tcr-notices', role: 'status', 'aria-live': 'polite' } );
		var toolbar = el( 'div', { class: 'tcr-toolbar' } );
		var bodyHost = el( 'div', { class: 'tcr-body' } );
		var notify = makeNotices( noticeHost );
		var pendingFocus = null;
		clear( root );
		append( root, [ noticeHost, toolbar, bodyHost ] );

		function addRule( rule, touched, opener ) {
			openDrawer( {
				rule: rule,
				touched: touched,
				opener: opener,
				onSaved: function ( msg ) {
					notify( msg, 'success' );
					render();
				},
			} );
		}

		function renderToolbar() {
			clear( toolbar );
			if ( ! state.rules.length ) {
				return;
			}
			var btn = el( 'button', { type: 'button', class: 'button button-primary tcr-add', text: S.add_rule } );
			btn.addEventListener( 'click', function () {
				addRule( null, false, btn );
			} );
			toolbar.appendChild( btn );
		}

		function recipeButton( r ) {
			var locked = r.pro && ! UI.pro.active && ! UI.pro.launch;
			if ( locked ) {
				if ( ! UI.pro.upgrade_url ) {
					return null;
				}
				return el( 'a', { class: 'tcr-recipe tcr-recipe-pro', href: UI.pro.upgrade_url, target: '_blank', rel: 'noopener noreferrer' }, [
					el( 'span', { text: r.title } ),
					el( 'span', { class: 'tcr-protag', text: S.pro_tag } ),
				] );
			}
			var b = el( 'button', { type: 'button', class: 'tcr-recipe' }, [ el( 'span', { text: r.title } ), r.pro && ! UI.pro.launch ? el( 'span', { class: 'tcr-protag', text: S.pro_tag } ) : null ] );
			b.addEventListener( 'click', function () {
				addRule( r.rule, false, b );
			} );
			return b;
		}

		function renderEmpty() {
			var list = el( 'div', { class: 'tcr-recipes' } );
			( UI.recipes || [] ).forEach( function ( r ) {
				list.appendChild( recipeButton( r ) );
			} );
			var own = el( 'button', { type: 'button', class: 'button button-primary tcr-own', text: S.write_own } );
			own.addEventListener( 'click', function () {
				addRule( null, false, own );
			} );
			return el( 'div', { class: 'tcr-emptystate' }, [ el( 'p', { class: 'tcr-empty-line', text: S.empty } ), list, own ] );
		}

		function toggle( rule, box ) {
			var next = box.checked;
			var payload = clone( rule );
			payload.enabled = next;
			api( 'PUT', '/rules/' + rule.id, payload ).then( function ( res ) {
				adopt( res );
				notify( next ? S.saved : S.turned_off, 'success' );
				render();
			} ).catch( function ( e ) {
				box.checked = ! next;
				notify( S.save_failed.replace( '%s', errMessage( e ) ), 'error' );
			} );
		}

		function move( id, dir ) {
			var ids = state.rules.map( function ( r ) {
				return r.id;
			} );
			var i = ids.indexOf( id );
			var j = i + dir;
			if ( i < 0 || j < 0 || j >= ids.length ) {
				return;
			}
			ids.splice( j, 0, ids.splice( i, 1 )[ 0 ] );
			pendingFocus = { id: id, act: dir < 0 ? 'up' : 'down' };
			saveOrder( ids );
		}

		function saveOrder( ids ) {
			api( 'POST', '/rules/order', { ids: ids } ).then( function ( res ) {
				adopt( res );
				render();
			} ).catch( function ( e ) {
				notify( S.save_failed.replace( '%s', errMessage( e ) ), 'error' );
				render();
			} );
		}

		function duplicate( rule ) {
			var copy = clone( rule );
			delete copy.id;
			delete copy.priority;
			delete copy.created_at;
			delete copy.updated_at;
			copy.name = ( copy.name ? copy.name + ' ' : '' ) + S.copy_suffix;
			api( 'POST', '/rules', copy ).then( function ( res ) {
				adopt( res );
				notify( S.saved, 'success' );
				render();
			} ).catch( function ( e ) {
				notify( S.save_failed.replace( '%s', errMessage( e ) ), 'error' );
			} );
		}

		function remove( rule ) {
			if ( ! window.confirm( S.delete_confirm ) ) {
				return;
			}
			api( 'DELETE', '/rules/' + rule.id ).then( function ( res ) {
				adopt( res );
				notify( S.deleted, 'success' );
				render();
			} ).catch( function ( e ) {
				notify( S.save_failed.replace( '%s', errMessage( e ) ), 'error' );
			} );
		}

		function actionBtn( act, label, handler, disabled ) {
			var b = el( 'button', { type: 'button', class: 'button-link tcr-act' + ( 'delete' === act ? ' button-link-delete' : '' ), 'data-act': act, text: label, disabled: disabled } );
			b.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				handler( b );
			} );
			return b;
		}

		function ruleRow( rule, index, total ) {
			var status = statusOf( rule );
			var name = rule.name || autoName( rule );
			var tr = el( 'tr', { class: 'tcr-row tcr-row-' + status, 'data-id': rule.id } );

			var handle = el( 'button', { type: 'button', class: 'tcr-handle', 'aria-label': S.drag + ': ' + name, title: S.drag, tabindex: '-1' }, el( 'span', { class: 'dashicons dashicons-menu', 'aria-hidden': 'true' } ) );
			handle.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
			} );

			var box = el( 'input', { type: 'checkbox', role: 'switch', checked: !! rule.enabled, 'aria-label': S.col_on + ': ' + name } );
			var sw = el( 'label', { class: 'tcr-switch' }, [ box, el( 'span', { class: 'tcr-switch-track', 'aria-hidden': 'true' } ) ] );
			sw.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
			} );
			box.addEventListener( 'change', function () {
				toggle( rule, box );
			} );

			var nameBtn = el( 'button', { type: 'button', class: 'tcr-name button-link', text: name } );
			nameBtn.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				addRule( rule, true, nameBtn );
			} );

			var actions = el( 'div', { class: 'tcr-actions' }, [
				actionBtn( 'edit', S.edit, function ( b ) {
					addRule( rule, true, b );
				} ),
				actionBtn( 'duplicate', S.duplicate, function () {
					duplicate( rule );
				} ),
				actionBtn( 'up', S.move_up, function () {
					move( rule.id, -1 );
				}, 0 === index ),
				actionBtn( 'down', S.move_down, function () {
					move( rule.id, 1 );
				}, index === total - 1 ),
				actionBtn( 'delete', S.delete, function () {
					remove( rule );
				} ),
			] );
			actions.setAttribute( 'role', 'group' );
			actions.setAttribute( 'aria-label', name );

			append( tr, [
				el( 'td', { class: 'tcr-c-handle' }, handle ),
				el( 'td', { class: 'tcr-c-on', 'data-label': S.col_on }, sw ),
				el( 'td', { class: 'tcr-c-rule', 'data-label': S.col_rule }, nameBtn ),
				el( 'td', { class: 'tcr-c-when', 'data-label': S.col_when }, whenFrag( rule ) ),
				el( 'td', { class: 'tcr-c-then', 'data-label': S.col_then }, actionFrag( rule.action ) ),
				el( 'td', { class: 'tcr-c-status', 'data-label': S.col_status }, pill( status ) ),
				el( 'td', { class: 'tcr-c-actions' }, actions ),
			] );
			tr.addEventListener( 'click', function ( e ) {
				if ( window.getSelection && '' !== String( window.getSelection() ) ) {
					return;
				}
				if ( e.target.closest( 'button, a, input, label' ) ) {
					return;
				}
				addRule( rule, true, nameBtn );
			} );
			return tr;
		}

		function renderTable() {
			var tbody = el( 'tbody', { class: 'tcr-tbody' } );
			state.rules.forEach( function ( r, i ) {
				tbody.appendChild( ruleRow( r, i, state.rules.length ) );
			} );
			var table = el( 'table', { class: 'wp-list-table widefat fixed tcr-table' }, [
				el( 'thead', null, el( 'tr', null, [
					el( 'th', { class: 'tcr-c-handle', scope: 'col' }, el( 'span', { class: 'screen-reader-text', text: S.drag } ) ),
					el( 'th', { class: 'tcr-c-on', scope: 'col', text: S.col_on } ),
					el( 'th', { class: 'tcr-c-rule', scope: 'col', text: S.col_rule } ),
					el( 'th', { class: 'tcr-c-when', scope: 'col', text: S.col_when } ),
					el( 'th', { class: 'tcr-c-then', scope: 'col', text: S.col_then } ),
					el( 'th', { class: 'tcr-c-status', scope: 'col', text: S.col_status } ),
					el( 'th', { class: 'tcr-c-actions', scope: 'col' }, el( 'span', { class: 'screen-reader-text', text: S.actions } ) ),
				] ) ),
				tbody,
			] );
			if ( $ && $.fn && $.fn.sortable ) {
				$( tbody ).sortable( {
					handle: '.tcr-handle',
					axis: 'y',
					items: '> tr',
					cursor: 'grabbing',
					helper: function ( e, tr ) {
						tr.children().each( function () {
							$( this ).width( $( this ).width() );
						} );
						return tr;
					},
					update: function () {
						var ids = [];
						tbody.querySelectorAll( 'tr' ).forEach( function ( tr ) {
							ids.push( tr.getAttribute( 'data-id' ) );
						} );
						saveOrder( ids );
					},
				} );
				tbody.querySelectorAll( '.tcr-handle' ).forEach( function ( h ) {
					h.removeAttribute( 'tabindex' );
				} );
			}
			return el( 'div', { class: 'tcr-tablewrap' }, table );
		}

		function render() {
			renderToolbar();
			clear( bodyHost );
			bodyHost.appendChild( state.rules.length ? renderTable() : renderEmpty() );
			if ( pendingFocus ) {
				var tr = bodyHost.querySelector( 'tr[data-id="' + pendingFocus.id + '"]' );
				var btn = tr && tr.querySelector( '[data-act="' + pendingFocus.act + '"]' );
				if ( btn && btn.disabled && tr ) {
					btn = tr.querySelector( '[data-act="' + ( 'up' === pendingFocus.act ? 'down' : 'up' ) + '"]' );
				}
				if ( btn ) {
					btn.focus();
				}
				pendingFocus = null;
			}
		}

		api( 'GET', '/rules' ).then( function ( res ) {
			adopt( res );
			render();
		} ).catch( function ( e ) {
			clear( bodyHost );
			bodyHost.appendChild( el( 'div', { class: 'notice notice-error inline' }, el( 'p', { text: errMessage( e ) } ) ) );
		} );
	}

	/* ---------- the Test a cart tab ---------- */

	function TestApp( root ) {
		var form = { role: 'guest', email: '', orders: '', country: UI.base_country || '', state: '', postcode: '', same: true, bcountry: '', bstate: '', bpostcode: '', coupons: '', method: '', when: '', items: [ { id: '', qty: 1 } ] };
		var results = el( 'div', { class: 'tcr-results', 'aria-live': 'polite' } );
		var pro = UI.pro.active;
		clear( root );

		function field( label, node, help ) {
			var id = uid( 'tcr-tf' );
			node.id = id;
			return el( 'div', { class: 'tcr-field' }, [ el( 'label', { for: id, class: 'tcr-label', text: label } ), node, help ? el( 'p', { class: 'description', text: help } ) : null ] );
		}

		function textInput( key, placeholder ) {
			var n = el( 'input', { type: 'text', class: 'tcr-input', value: form[ key ], placeholder: placeholder || '', autocomplete: 'off' } );
			n.addEventListener( 'input', function () {
				form[ key ] = n.value;
			} );
			return n;
		}

		function plainSelect( key, source, blank ) {
			var n = el( 'select', { class: 'tcr-input' } );
			if ( blank ) {
				n.appendChild( el( 'option', { value: '', text: blank } ) );
			}
			( UI.sources[ source ] || [] ).forEach( function ( o ) {
				n.appendChild( el( 'option', { value: o.value, selected: form[ key ] === o.value, text: o.label } ) );
			} );
			n.addEventListener( 'change', function () {
				form[ key ] = n.value;
			} );
			return n;
		}

		function methodSelect() {
			var n = el( 'select', { class: 'tcr-input' }, el( 'option', { value: '', text: S.tt_picked_none } ) );
			( UI.sources.shipping_methods || [] ).forEach( function ( o ) {
				if ( String( o.value ).indexOf( ':' ) > 0 || 'pickup_location' === o.value ) {
					n.appendChild( el( 'option', { value: o.value, selected: form.method === o.value, text: o.label } ) );
				}
			} );
			n.addEventListener( 'change', function () {
				form.method = n.value;
			} );
			return n;
		}

		var itemsHost = el( 'div', { class: 'tcr-items' } );
		function renderItems() {
			if ( $ && $.fn && $.fn.selectWoo ) {
				$( itemsHost ).find( 'select' ).each( function () {
					try {
						$( this ).selectWoo( 'destroy' );
					} catch ( e ) {
						// Nothing to destroy.
					}
				} );
			}
			clear( itemsHost );
			form.items.forEach( function ( it, i ) {
				var sel = el( 'select', { class: 'tcr-prod', 'aria-label': S.tt_products + ' ' + ( i + 1 ), 'data-placeholder': S.search_products },
					[ el( 'option', { value: '', text: '' } ) ].concat( it.id ? productOptions( it.id ) : [] ) );
				var qty = el( 'input', { type: 'number', min: '1', class: 'tcr-input tcr-qty', value: String( it.qty ), 'aria-label': S.tt_qty + ' ' + ( i + 1 ) } );
				qty.addEventListener( 'input', function () {
					it.qty = parseInt( qty.value, 10 ) || 1;
				} );
				var rm = el( 'button', { type: 'button', class: 'button-link tcr-remove', 'aria-label': S.remove + ' ' + ( i + 1 ), title: S.remove }, el( 'span', { class: 'dashicons dashicons-no-alt', 'aria-hidden': 'true' } ) );
				rm.addEventListener( 'click', function () {
					form.items.splice( i, 1 );
					if ( ! form.items.length ) {
						form.items.push( { id: '', qty: 1 } );
					}
					renderItems();
				} );
				itemsHost.appendChild( el( 'div', { class: 'tcr-itemrow' }, [ sel, qty, rm ] ) );
				onChange( sel, function () {
					it.id = sel.value;
				} );
				enhance( sel, document.body, productAjax() );
				rememberProducts( sel );
			} );
		}
		var addItem = el( 'button', { type: 'button', class: 'button', text: S.tt_add_product } );
		addItem.addEventListener( 'click', function () {
			form.items.push( { id: '', qty: 1 } );
			renderItems();
		} );

		var billingHost = el( 'div', { class: 'tcr-billing' } );
		function renderBilling() {
			clear( billingHost );
			if ( form.same ) {
				return;
			}
			append( billingHost, [
				field( S.tt_billing + ': ' + S.tt_country, plainSelect( 'bcountry', 'countries', '' ) ),
				field( S.tt_state, textInput( 'bstate' ) ),
				pro ? field( S.tt_billing + ': ' + S.tt_postcode, textInput( 'bpostcode' ) ) : null,
			] );
		}
		var same = el( 'input', { type: 'checkbox', checked: form.same } );
		same.addEventListener( 'change', function () {
			form.same = same.checked;
			renderBilling();
		} );

		var go = el( 'button', { type: 'submit', class: 'button button-primary', text: S.tt_show } );
		var f = el( 'form', { class: 'tcr-testform', novalidate: 'novalidate' }, [
			el( 'p', { class: 'tcr-intro', text: S.tt_intro } ),
			el( 'div', { class: 'tcr-grid' }, [
				el( 'fieldset', { class: 'tcr-fs' }, [
					el( 'legend', { text: S.tt_customer } ),
					field( S.tt_role, plainSelect( 'role', 'roles' ) ),
					pro ? field( S.tt_email, textInput( 'email' ) ) : null,
					pro ? field( S.tt_orders, ( function () {
						var n = el( 'input', { type: 'number', min: '0', class: 'tcr-input', value: form.orders } );
						n.addEventListener( 'input', function () {
							form.orders = n.value;
						} );
						return n;
					}() ) ) : null,
				] ),
				el( 'fieldset', { class: 'tcr-fs' }, [
					el( 'legend', { text: S.tt_ships_to } ),
					field( S.tt_country, plainSelect( 'country', 'countries', '' ) ),
					field( S.tt_state, textInput( 'state' ) ),
					pro ? field( S.tt_postcode, textInput( 'postcode' ) ) : null,
					el( 'label', { class: 'tcr-enabled' }, [ same, ' ' + S.tt_billing_same ] ),
					billingHost,
				] ),
				el( 'fieldset', { class: 'tcr-fs tcr-fs-wide' }, [
					el( 'legend', { text: S.tt_products } ),
					itemsHost,
					addItem,
				] ),
				el( 'fieldset', { class: 'tcr-fs' }, [
					el( 'legend', { text: S.tt_coupons } ),
					field( S.tt_coupons, textInput( 'coupons' ), S.tt_coupons_help ),
					field( S.tt_picked, methodSelect() ),
					pro ? field( S.tt_when, ( function () {
						var n = el( 'input', { type: 'datetime-local', class: 'tcr-input', value: CFG.now || '' } );
						form.when = n.value;
						n.addEventListener( 'input', function () {
							form.when = n.value;
						} );
						return n;
					}() ) ) : null,
				] ),
			] ),
			el( 'p', { class: 'submit' }, go ),
		] );

		append( root, [ f, results, el( 'p', { class: 'description tcr-foot', text: S.tt_foot } ) ] );
		renderItems();
		renderBilling();
		f.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			go.disabled = true;
			go.textContent = S.tt_working;
			var input = {
				customer: { role: form.role || 'guest', email: form.email, orders: parseInt( form.orders, 10 ) || 0 },
				ship_to: { country: form.country, state: form.state, postcode: form.postcode },
				billing_same: form.same,
				billing: { country: form.bcountry, state: form.bstate, postcode: form.bpostcode },
				items: form.items.filter( function ( it ) {
					return it.id;
				} ).map( function ( it ) {
					return { product_id: parseInt( it.id, 10 ), variation_id: 0, quantity: it.qty };
				} ),
				coupons: form.coupons,
				shipping_method: form.method,
				when: form.when ? form.when.replace( 'T', ' ' ) : '',
			};
			api( 'POST', '/preview', input ).then( function ( res ) {
				renderResults( res );
			} ).catch( function () {
				clear( results );
				results.appendChild( el( 'div', { class: 'notice notice-error inline' }, el( 'p', { text: S.tt_error } ) ) );
			} ).then( function () {
				go.disabled = false;
				go.textContent = S.tt_show;
			} );
		} );

		/* ----- results ----- */
		function names( by ) {
			return ( by || [] ).map( function ( r ) {
				return r.name;
			} ).join( ', ' );
		}

		function methodList( list, kind ) {
			var ul = el( 'ul', { class: 'tcr-methods' } );
			if ( ! list.length ) {
				ul.appendChild( el( 'li', { class: 'tcr-muted', text: S.tt_no_methods } ) );
			}
			list.forEach( function ( m ) {
				var state_text;
				if ( 'hidden' === m.state ) {
					state_text = S.tt_hidden_by.replace( '%s', names( m.by ) );
				} else if ( 'renamed' === m.state ) {
					state_text = S.tt_renamed_by.replace( '%s', names( m.by ) );
				} else {
					state_text = S.tt_shown;
				}
				var label = 'renamed' === m.state ? [ el( 'del', { text: m.label } ), ' ', el( 'strong', { text: m.renamed } ) ] : m.label;
				ul.appendChild( el( 'li', { class: 'tcr-method tcr-method-' + m.state }, [
					el( 'span', { class: 'tcr-method-name' }, label ),
					el( 'span', { class: 'tcr-state tcr-state-' + m.state, text: state_text } ),
				] ) );
			} );
			return ul;
		}

		function whyLine( r ) {
			var def = UI.conditions[ r.type ];
			var mark = el( 'span', { class: 'tcr-mark ' + ( r.result ? 'is-true' : 'is-false' ), role: 'img', 'aria-label': r.result ? S.tt_yes : S.tt_no, text: r.result ? '✓' : '✗' } );
			if ( ! def ) {
				return el( 'li', null, [ r.type + ' ', mark ] );
			}
			var f2 = def.field || {};
			var c = { type: r.type, op: r.op, value: r.expected };
			var text;
			if ( 'money' === f2.kind || 'number' === f2.kind || 'int' === f2.kind ) {
				var actual = 'money' === f2.kind ? fmtMoney( r.actual ) : fmtNumber( r.actual, f2.unit );
				text = def.label.toLowerCase() + ' ' + actual + ' ' + ( def.ops[ r.op ] || r.op ) + ' ' + valueText( def, c );
			} else {
				text = textOf( condFrag( c ) );
				var found = listOf( r.actual );
				if ( found.length ) {
					var src = 'products' === f2.kind ? 'products' : f2.source;
					text += ' (' + found.map( function ( x ) {
						return src ? labelFor( src, x ) : String( x );
					} ).join( ', ' ) + ')';
				}
			}
			return el( 'li', null, [ text + ' ', mark ] );
		}

		function renderResults( res ) {
			clear( results );
			if ( res.problem ) {
				results.appendChild( el( 'div', { class: 'notice notice-error inline' }, el( 'p', { text: 'unavailable' === res.problem ? S.tt_unavailable : S.tt_error } ) ) );
				return;
			}
			var fo = res.failed_open || {};
			var pay = el( 'section', { class: 'tcr-block' }, [ el( 'h3', { text: S.tt_payment } ), fo.payment ? el( 'p', { class: 'tcr-warn', text: S.tt_failed_open } ) : null, methodList( res.payment || [], 'payment' ) ] );
			var ship = el( 'section', { class: 'tcr-block' }, [ el( 'h3', { text: S.tt_shipping } ), fo.shipping ? el( 'p', { class: 'tcr-warn', text: S.tt_failed_open } ) : null, methodList( res.shipping || [], 'shipping' ) ] );
			var order = el( 'section', { class: 'tcr-block' }, [ el( 'h3', { text: S.tt_order } ) ] );
			order.appendChild( el( 'p', { class: 'tcr-verdict ' + ( res.ok ? 'is-yes' : 'is-no' ), text: res.ok ? S.tt_yes : S.tt_no } ) );
			( res.errors || [] ).forEach( function ( er ) {
				order.appendChild( el( 'p', { class: 'tcr-blockmsg' }, [ el( 'q', { text: er.message } ), er.name ? el( 'span', { class: 'tcr-state tcr-state-hidden', text: ' ' + S.tt_hidden_by.replace( '%s', er.name ) } ) : null ] ) );
			} );

			var seen = {};
			var ran = el( 'ol', { class: 'tcr-ran' } );
			( res.trace || [] ).forEach( function ( t ) {
				var key = t.rule + '|' + t.target;
				if ( seen[ key ] ) {
					return;
				}
				seen[ key ] = true;
				var verdict = t.skipped ? S.tt_skipped : ( t.matched ? S.tt_matched : S.tt_not_matched );
				var why = el( 'ul', { class: 'tcr-why' }, ( t.reasons || [] ).map( whyLine ) );
				ran.appendChild( el( 'li', { class: 'tcr-ran-item ' + ( t.matched ? 'is-matched' : '' ) }, [
					el( 'div', { class: 'tcr-ran-head' }, [ el( 'strong', { text: t.name || t.rule } ), el( 'span', { class: 'tcr-state tcr-state-' + ( t.matched ? 'hidden' : 'shown' ), text: verdict } ) ] ),
					why,
				] ) );
			} );

			append( results, [
				el( 'div', { class: 'tcr-three' }, [ pay, ship, order ] ),
				el( 'section', { class: 'tcr-block tcr-block-wide' }, [ el( 'h3', { text: S.tt_rules_ran } ), ( res.trace || [] ).length ? ran : el( 'p', { class: 'tcr-muted', text: S.tt_none_rules } ) ] ),
			] );
		}
	}

	/* ---------- boot ---------- */

	function boot() {
		var r = document.getElementById( 'tcr-rules' );
		var t = document.getElementById( 'tcr-test' );
		if ( r ) {
			RulesApp( r );
		}
		if ( t ) {
			// The test form needs product names for the rules' sentences only; it works without them.
			TestApp( t );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
