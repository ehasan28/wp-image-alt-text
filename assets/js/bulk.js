/**
 * Admin script for the plugin's Media page. Runs on every tab (Settings, Bulk,
 * Activity Log) and wires up whatever elements are present:
 *
 *  - Bulk Generate: throttled queue with progress, review/auto handling, 429
 *    pause+retry (capped), real error messages, per-row remove, Clear results,
 *    and automatic resume after leaving/returning to the tab (state in
 *    localStorage).
 *  - Settings: filters the model dropdown to the chosen provider.
 *  - Activity Log: Revert a change, Clear the log.
 *
 * @package Onylogy_Image_Alt_Text
 */
( function () {
	'use strict';

	if ( typeof window.OIAT === 'undefined' ) {
		return;
	}

	var cfg = window.OIAT;
	var STORE_KEY = 'oiat_bulk_state_v1';
	var MAX_RETRIES = 4;
	var uidCounter = 0;
	var groupCounter = 0;

	function toast( message, type ) {
		if ( window.oiatToast ) {
			window.oiatToast( message, type );
		}
	}

	function $( id ) {
		return document.getElementById( id );
	}

	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function sleep( ms ) {
		return new Promise( function ( r ) {
			setTimeout( r, ms );
		} );
	}

	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = s == null ? '' : String( s );
		return d.innerHTML;
	}

	function api( path, method, body ) {
		return fetch( cfg.restUrl + path, {
			method: method || 'GET',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				return { status: r.status, data: j };
			} ).catch( function () {
				return { status: r.status, data: null };
			} );
		} );
	}

	/* ---------------- Bulk generation ---------------- */

	var els = {};
	var state = null;

	function defaultState() {
		return {
			ids: [],
			index: 0,
			mode: cfg.mode,
			missingOnly: true,
			stopped: true,
			throttleMs: 1500,
			batchSize: 3,
			batchPauseMs: 0,
			done: 0,
			failed: 0,
			skipped: 0,
			results: [],
		};
	}

	function loadState() {
		try {
			var raw = window.localStorage.getItem( STORE_KEY );
			return raw ? JSON.parse( raw ) : null;
		} catch ( e ) {
			return null;
		}
	}

	function saveState() {
		try {
			window.localStorage.setItem( STORE_KEY, JSON.stringify( state ) );
		} catch ( e ) {}
	}

	function clearState() {
		try {
			window.localStorage.removeItem( STORE_KEY );
		} catch ( e ) {}
	}

	var running = false;

	function setProgress() {
		var total = state.ids.length;
		var pct = total ? Math.round( ( state.index / total ) * 100 ) : 0;
		els.bar.style.width = pct + '%';
		els.text.textContent = state.index + ' / ' + total;
		els.wrap.hidden = total === 0;
	}

	function pendingCount() {
		return state.results.filter( function ( r ) {
			return r.cls === 'is-generated';
		} ).length;
	}

	function updateResultsBar() {
		var n = state.results.length;
		els.bar2.hidden = n === 0;
		var images = {};
		state.results.forEach( function ( r ) {
			images[ r.group || ( 'g' + r.id ) ] = true;
		} );
		var imgCount = Object.keys( images ).length;
		var pending = pendingCount();
		els.count.textContent = imgCount + ' ' + ( imgCount === 1 ? 'image' : 'images' ) + ( pending ? ' · ' + pending + ' unsaved' : '' );
		if ( els.saveAll ) {
			els.saveAll.hidden = pending === 0;
		}
	}

	function saveAll() {
		var pending = state.results.filter( function ( r ) {
			return r.cls === 'is-generated';
		} );
		if ( ! pending.length ) {
			return;
		}
		els.saveAll.disabled = true;
		var chain = Promise.resolve();
		pending.forEach( function ( r ) {
			chain = chain.then( function () {
				return api( '/apply', 'POST', { id: r.id, field: r.field || 'alt', text: r.text } ).then( function () {
					r.cls = 'is-applied';
					var row = els.results.querySelector( '[data-uid="' + r.uid + '"]' );
					if ( row ) {
						row.classList.remove( 'is-generated' );
						row.classList.add( 'is-applied' );
					}
				} );
			} );
		} );
		chain.then( function () {
			els.saveAll.disabled = false;
			saveState();
			renderAllResults();
			toast( pending.length + ' ' + ( pending.length === 1 ? 'field saved' : 'fields saved' ) );
		} );
	}

	function removeResult( uid ) {
		state.results = state.results.filter( function ( r ) {
			return r.uid !== uid;
		} );
		var row = els.results.querySelector( '[data-uid="' + uid + '"]' );
		if ( row ) {
			var group = row.closest( '.oiat-image-group' );
			row.remove();
			// Drop the whole image card once its last row is gone.
			if ( group && ! group.querySelector( '.oiat-result-row' ) ) {
				group.remove();
			}
		}
		saveState();
		updateResultsBar();
	}

	// Get (or create) the body element of an image's group card.
	function getGroupBody( group, id, thumb ) {
		var g = els.results.querySelector( '[data-group="' + group + '"]' );
		if ( ! g ) {
			g = document.createElement( 'div' );
			g.className = 'oiat-image-group';
			g.dataset.group = group;

			var head = document.createElement( 'div' );
			head.className = 'oiat-image-group-head';

			if ( thumb ) {
				var img = document.createElement( 'img' );
				img.className = 'oiat-thumb';
				img.src = thumb;
				img.alt = '';
				img.loading = 'lazy';
				head.appendChild( img );
			}

			var label = document.createElement( 'span' );
			label.className = 'oiat-image-group-id';
			label.textContent = '#' + id;
			head.appendChild( label );

			g.appendChild( head );

			var body = document.createElement( 'div' );
			body.className = 'oiat-image-group-body';
			g.appendChild( body );

			els.results.insertBefore( g, els.results.firstChild );
		}
		return g.querySelector( '.oiat-image-group-body' );
	}

	function renderRow( r ) {
		var row = document.createElement( 'div' );
		row.className = 'oiat-result-row ' + ( r.cls || '' );
		row.dataset.uid = r.uid;

		if ( r.field ) {
			var fieldEl = document.createElement( 'span' );
			fieldEl.className = 'oiat-result-field';
			fieldEl.textContent = ( cfg.fieldLabels && cfg.fieldLabels[ r.field ] ) ? cfg.fieldLabels[ r.field ] : r.field;
			row.appendChild( fieldEl );
		}

		if ( r.cls === 'is-generated' ) {
			var input = document.createElement( 'input' );
			input.type = 'text';
			input.className = 'oiat-result-input';
			input.value = r.text || '';
			input.addEventListener( 'input', function () {
				r.text = input.value;
				saveState();
			} );
			row.appendChild( input );

			var save = document.createElement( 'button' );
			save.type = 'button';
			save.className = 'button oiat-result-save';
			save.textContent = cfg.i18n.save;
			save.addEventListener( 'click', function () {
				save.disabled = true;
				api( '/apply', 'POST', { id: r.id, field: r.field || 'alt', text: input.value } ).then( function () {
					r.cls = 'is-applied';
					r.text = input.value;
					row.classList.remove( 'is-generated' );
					row.classList.add( 'is-applied' );
					save.textContent = '✓';
					saveState();
					toast( cfg.i18n.applied );
				} ).catch( function () {
					save.disabled = false;
					toast( cfg.i18n.failed, 'error' );
				} );
			} );
			row.appendChild( save );
		} else {
			var span = document.createElement( 'span' );
			span.className = 'oiat-result-text';
			span.innerHTML = esc( r.text ) + ( r.note ? ' <em class="oiat-muted">(' + esc( r.note ) + ')</em>' : '' );
			row.appendChild( span );
		}

		var rm = document.createElement( 'button' );
		rm.type = 'button';
		rm.className = 'oiat-result-remove';
		rm.setAttribute( 'aria-label', 'Remove' );
		rm.textContent = '×';
		rm.addEventListener( 'click', function () {
			removeResult( r.uid );
		} );
		row.appendChild( rm );

		// Group all fields of one image into a single card.
		var group = r.group || ( 'g' + r.id );
		getGroupBody( group, r.id, r.thumb ).appendChild( row );
	}

	function addResult( id, text, cls, note, field, group, thumb ) {
		var r = { uid: ++uidCounter, id: id, text: text, cls: cls, note: note || '', field: field || '', group: group || ( 'g' + id ), thumb: thumb || '' };
		state.results.push( r );
		renderRow( r );
		updateResultsBar();
	}

	function renderAllResults() {
		els.results.innerHTML = '';
		state.results.forEach( function ( r ) {
			if ( r.uid > uidCounter ) {
				uidCounter = r.uid;
			}
			renderRow( r );
		} );
		updateResultsBar();
	}

	async function processOne( id ) {
		var apply = state.mode === 'auto';
		var attempt = 0;
		var group = 'g' + id + '-' + ( ++groupCounter ); // Unique card for this image/run.

		while ( true ) {
			var res = await api( '/generate-fields', 'POST', { id: id, apply: apply } );

			var isRate = res.status === 429 || ( res.data && res.data.code === 'oiat_rate_limited' );
			if ( isRate && attempt < MAX_RETRIES ) {
				attempt++;
				var wait = ( res.data && res.data.retry_after ? res.data.retry_after : 30 ) * 1000;
				els.status.textContent = cfg.i18n.paused + ' (' + attempt + '/' + MAX_RETRIES + ')';
				await sleep( wait );
				continue;
			}

			var thumb = ( res.data && res.data.thumb ) ? res.data.thumb : '';

			// Whole-image failure (no key, hard error, exhausted retries).
			if ( ! res.data || ! res.data.ok ) {
				state.failed++;
				var msg = ( res.data && res.data.message ) ? res.data.message : cfg.i18n.failed;
				addResult( id, msg, 'is-failed', '', '', group, thumb );
				return;
			}

			// Per-field outcomes — all grouped under one image card.
			var fields = res.data.fields || {};
			Object.keys( fields ).forEach( function ( field ) {
				var o = fields[ field ];
				if ( o.status === 'applied' ) {
					state.done++;
					addResult( id, o.text, 'is-applied', '', field, group, thumb );
				} else if ( o.status === 'skipped' ) {
					state.skipped++;
					addResult( id, o.text, 'is-skipped', cfg.i18n.skipped, field, group, thumb );
				} else if ( o.status === 'failed' ) {
					state.failed++;
					addResult( id, o.message || cfg.i18n.failed, 'is-failed', '', field, group, thumb );
				} else {
					state.done++;
					addResult( id, o.text, 'is-generated', '', field, group, thumb );
				}
			} );
			return;
		}
	}

	async function run() {
		running = true;
		state.stopped = false;
		els.start.disabled = true;
		els.stop.disabled = false;

		while ( running && state.index < state.ids.length ) {
			var id = state.ids[ state.index ];
			els.status.textContent = cfg.i18n.generating + ' #' + id;
			await processOne( id );

			state.index++;
			setProgress();
			saveState();

			if ( state.index < state.ids.length ) {
				// Delay between each image; a real, longer pause after every batch.
				var isBatchEnd = state.batchSize > 0 && state.batchPauseMs > 0 && state.index % state.batchSize === 0;
				var delay = isBatchEnd ? state.batchPauseMs : state.throttleMs;
				els.status.textContent = isBatchEnd
					? 'Batch of ' + state.batchSize + ' done — pausing ' + Math.round( delay / 1000 ) + 's…'
					: 'Waiting ' + ( delay / 1000 ).toFixed( 1 ) + 's before next image…';
				await sleep( delay );
			}
		}

		running = false;
		els.start.disabled = false;
		els.stop.disabled = true;

		if ( state.index >= state.ids.length ) {
			state.stopped = true;
			els.status.textContent = cfg.i18n.done + ' (' + state.done + ' ✓, ' + state.skipped + ' ' + cfg.i18n.skipped + ', ' + state.failed + ' ' + cfg.i18n.failed + ')';
		}
		saveState();
	}

	function start() {
		if ( running ) {
			return; // Ignore double-clicks / a second run while one is active.
		}
		var missingOnly = $( 'oiat-missing-only' ).checked;
		els.results.innerHTML = '';

		api( '/queue?missing_only=' + ( missingOnly ? '1' : '0' ), 'GET' ).then( function ( res ) {
			state = defaultState();
			var ids = ( res.data && res.data.ids ) || [];

			// Apply the "process up to N now" cap.
			var limitEl = $( 'oiat-run-limit' );
			var cap = limitEl ? parseInt( limitEl.value, 10 ) : 0;
			if ( cap && cap > 0 && ids.length > cap ) {
				ids = ids.slice( 0, cap );
			}

			state.ids = ids;
			state.mode = res.data.mode;
			state.missingOnly = missingOnly;
			state.throttleMs = res.data.throttle_ms;
			state.batchSize = res.data.batch_size;
			state.batchPauseMs = res.data.batch_pause_ms || 0;
			setProgress();
			saveState();
			run();
		} ).catch( function () {
			els.status.textContent = cfg.i18n.failed;
		} );
	}

	function stop() {
		running = false;
		state.stopped = true;
		els.stop.disabled = true;
		els.start.disabled = false;
		els.status.textContent = 'Stopped at ' + state.index + ' / ' + state.ids.length + '. Press Start to run again.';
		saveState();
	}

	function clearResults() {
		clearState();
		state = defaultState();
		els.results.innerHTML = '';
		els.wrap.hidden = true;
		els.status.textContent = '';
		updateResultsBar();
	}

	function initBulk() {
		els = {
			start: $( 'oiat-start' ),
			stop: $( 'oiat-stop' ),
			wrap: $( 'oiat-progress-wrap' ),
			bar: $( 'oiat-progress-bar' ),
			text: $( 'oiat-progress-text' ),
			status: $( 'oiat-progress-status' ),
			results: $( 'oiat-results' ),
			bar2: $( 'oiat-results-bar' ),
			count: $( 'oiat-results-count' ),
			clear: $( 'oiat-clear-results' ),
			saveAll: $( 'oiat-save-all' ),
		};

		if ( ! els.start ) {
			return; // Not on the Bulk tab.
		}

		var saved = loadState();
		state = saved || defaultState();

		// Drop stale/empty rows left over from a previous session so the results
		// bar never shows with an empty list.
		state.results = ( state.results || [] ).filter( function ( r ) {
			return r && typeof r.text === 'string' && r.text.trim() !== '';
		} );

		if ( state.results.length ) {
			els.wrap.hidden = false;
			setProgress();
			renderAllResults();
		}
		// Always recompute so the bar hides when there is nothing to show.
		updateResultsBar();

		els.start.addEventListener( 'click', start );
		els.stop.addEventListener( 'click', stop );
		if ( els.clear ) {
			els.clear.addEventListener( 'click', clearResults );
		}
		if ( els.saveAll ) {
			els.saveAll.addEventListener( 'click', saveAll );
		}

		// Auto-resume an unfinished run when returning to the tab.
		if ( saved && saved.ids && saved.index < saved.ids.length && ! saved.stopped ) {
			els.status.textContent = cfg.i18n.generating;
			run();
		}

		// Warn before leaving while a run is active.
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( running ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	}

	/* ---------------- Settings: filter models to provider ---------------- */

	function initModelFilter() {
		var providerSel = $( 'oiat-provider' );
		var modelSel = $( 'oiat-model' );
		if ( ! providerSel || ! modelSel ) {
			return;
		}
		var filter = function () {
			var pid = providerSel.value;
			Array.prototype.forEach.call( modelSel.options, function ( opt ) {
				if ( ! opt.value ) {
					return;
				}
				opt.hidden = opt.getAttribute( 'data-provider' ) !== pid;
			} );
			if ( modelSel.selectedOptions[ 0 ] && modelSel.selectedOptions[ 0 ].hidden ) {
				modelSel.value = '';
			}
		};
		providerSel.addEventListener( 'change', filter );
		filter();
	}

	/* ---------------- Activity Log: revert + clear ---------------- */

	function initLog() {
		document.querySelectorAll( '.oiat-revert' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				btn.disabled = true;
				var id = parseInt( btn.getAttribute( 'data-id' ), 10 );
				var field = btn.getAttribute( 'data-field' ) || 'alt';
				var old = btn.getAttribute( 'data-old' ) || '';
				api( '/apply', 'POST', { id: id, field: field, text: old } ).then( function ( res ) {
					if ( res.data && res.data.ok ) {
						var row = btn.closest( 'tr' );
						row.classList.add( 'oiat-reverted' );
						var newCell = row.querySelector( '.oiat-log-new' );
						if ( newCell ) {
							newCell.innerHTML = '<em class="oiat-muted">reverted to previous</em>';
						}
						btn.textContent = '✓';
						toast( 'Reverted to the previous value' );
					} else {
						btn.disabled = false;
						toast( ( res.data && res.data.message ) || 'Revert failed', 'error' );
					}
				} ).catch( function () {
					btn.disabled = false;
					toast( 'Revert failed', 'error' );
				} );
			} );
		} );

		var clearBtn = $( 'oiat-clear-log' );
		if ( clearBtn ) {
			clearBtn.addEventListener( 'click', function () {
				if ( ! window.confirm( 'Clear the activity log? This does not change any alt text.' ) ) {
					return;
				}
				clearBtn.disabled = true;
				api( '/clear-log', 'POST' ).then( function () {
					toast( 'Activity log cleared' );
					setTimeout( function () {
						window.location.reload();
					}, 700 );
				} );
			} );
		}
	}

	/* ---------------- API key clear (×) ---------------- */

	function initKeys() {
		document.querySelectorAll( '.oiat-key-row' ).forEach( function ( row ) {
			var clearBtn = row.querySelector( '.oiat-key-clear' );
			var flag = row.querySelector( '.oiat-key-remove-flag' );
			var input = row.querySelector( 'input[type="password"], input[type="text"]' );
			var note = row.querySelector( '.oiat-key-removed-note' );
			if ( ! clearBtn || ! flag || ! input ) {
				return;
			}

			clearBtn.addEventListener( 'click', function () {
				flag.value = '1';
				input.value = '';
				row.classList.add( 'is-removing' );
				if ( note ) {
					note.hidden = false;
				}
			} );

			// Typing a new key cancels the pending removal.
			input.addEventListener( 'input', function () {
				if ( input.value !== '' ) {
					flag.value = '0';
					row.classList.remove( 'is-removing' );
					if ( note ) {
						note.hidden = true;
					}
				}
			} );
		} );
	}

	/* ---------------- Reset all settings ---------------- */

	function initReset() {
		var btn = $( 'oiat-reset' );
		if ( ! btn ) {
			return;
		}
		btn.addEventListener( 'click', function () {
			if ( ! window.confirm( 'Reset ALL plugin settings to defaults and clear the activity log? Your images’ saved alt text is not affected.' ) ) {
				return;
			}
			btn.disabled = true;
			api( '/reset', 'POST' ).then( function ( res ) {
				if ( res.data && res.data.ok ) {
					clearState(); // also wipe browser-side bulk results for a clean slate.
					window.location.href = window.location.pathname + '?page=oiat-settings&tab=fields&oiat-notice=reset';
				} else {
					btn.disabled = false;
					toast( 'Reset failed', 'error' );
				}
			} ).catch( function () {
				btn.disabled = false;
			} );
		} );
	}

	/* ---------------- Capacity calculator ---------------- */

	function initCalc() {
		var root = $( 'oiat-calc' );
		if ( ! root ) {
			return;
		}

		var presets = {
			groq:   { rpm: 30, rpd: 1000, tpm: 30000, tpd: 500000 },
			gemini: { rpm: 15, rpd: 1500, tpm: 1000000, tpd: 0 },
		};

		var el = {
			preset: $( 'oiat-calc-preset' ),
			rpm: $( 'oiat-calc-rpm' ),
			rpd: $( 'oiat-calc-rpd' ),
			tpm: $( 'oiat-calc-tpm' ),
			tpd: $( 'oiat-calc-tpd' ),
			input: $( 'oiat-calc-input' ),
			delay: $( 'oiat-calc-delay' ),
			target: $( 'oiat-calc-target' ),
			results: $( 'oiat-calc-results' ),
		};

		function num( input ) {
			var v = parseInt( input.value, 10 );
			return isNaN( v ) ? 0 : v;
		}

		function fmt( n ) {
			if ( n === Infinity ) {
				return 'no limit';
			}
			return Math.floor( n ).toLocaleString();
		}

		function outputTokens() {
			var sum = 0;
			root.querySelectorAll( '.oiat-calc-field' ).forEach( function ( c ) {
				if ( c.checked ) {
					sum += parseInt( c.getAttribute( 'data-out' ), 10 ) || 0;
				}
			} );
			return sum;
		}

		function minWithLabel( pairs ) {
			// pairs: [value, label]; ignores Infinity unless all Infinity.
			var best = Infinity;
			var label = '';
			pairs.forEach( function ( p ) {
				if ( p[ 0 ] < best ) {
					best = p[ 0 ];
					label = p[ 1 ];
				}
			} );
			return { value: best, label: label };
		}

		function recalc() {
			var rpm = num( el.rpm ), rpd = num( el.rpd ), tpm = num( el.tpm ), tpd = num( el.tpd );
			var perImage = num( el.input ) + outputTokens();
			var delay = num( el.delay );
			if ( perImage < 1 ) {
				perImage = 1;
			}

			var perMin = minWithLabel( [
				[ rpm > 0 ? rpm : Infinity, 'requests/min' ],
				[ tpm > 0 ? Math.floor( tpm / perImage ) : Infinity, 'tokens/min' ],
				[ delay > 0 ? Math.floor( 60000 / delay ) : Infinity, 'your delay setting' ],
			] );

			var perDay = minWithLabel( [
				[ rpd > 0 ? rpd : Infinity, 'requests/day' ],
				[ tpd > 0 ? Math.floor( tpd / perImage ) : Infinity, 'tokens/day' ],
			] );

			var target = num( el.target );
			var lines = '';

			lines += row( 'Tokens per image', fmt( perImage ) + ' (' + fmt( num( el.input ) ) + ' in + ' + outputTokens() + ' out)' );
			lines += row( 'Max images per minute', fmt( perMin.value ) + ( perMin.label ? ' <span class="oiat-muted">(capped by ' + perMin.label + ')</span>' : '' ) );
			lines += row( 'Max images per day', fmt( perDay.value ) + ( perDay.label ? ' <span class="oiat-muted">(capped by ' + perDay.label + ')</span>' : '' ) );

			// Time / sessions for the target.
			if ( target > 0 && perMin.value !== Infinity ) {
				var mins = target / perMin.value;
				var timeStr = mins < 60 ? ( Math.ceil( mins ) + ' min' ) : ( ( mins / 60 ).toFixed( 1 ) + ' hours' );
				if ( perDay.value !== Infinity && target > perDay.value ) {
					var days = Math.ceil( target / perDay.value );
					lines += row( 'To process ' + fmt( target ) + ' images',
						'Exceeds the daily cap — spread over ~' + days + ' day' + ( days > 1 ? 's' : '' ) +
						' (about ' + fmt( perDay.value ) + '/day). Active processing ≈ ' + timeStr + ' total.' );
				} else {
					lines += row( 'To process ' + fmt( target ) + ' images', '≈ ' + timeStr + ' of processing, in one session.' );
				}
			}

			lines += '<p class="oiat-muted oiat-calc-note">Per-minute limits reset every 60 seconds; the daily cap resets once every 24 hours. If you hit the daily cap, the run continues after the reset — just come back to the Bulk tab.</p>';

			el.results.innerHTML = lines;
		}

		function row( k, v ) {
			return '<div class="oiat-calc-row"><span class="oiat-calc-k">' + k + '</span><span class="oiat-calc-v">' + v + '</span></div>';
		}

		el.preset.addEventListener( 'change', function () {
			var p = presets[ el.preset.value ];
			if ( p ) {
				el.rpm.value = p.rpm;
				el.rpd.value = p.rpd;
				el.tpm.value = p.tpm;
				el.tpd.value = p.tpd;
			}
			recalc();
		} );

		root.querySelectorAll( 'input, select' ).forEach( function ( input ) {
			input.addEventListener( 'input', function () {
				// Manual edits switch the preset to Custom (but not when changing the preset itself).
				if ( input !== el.preset && [ el.rpm, el.rpd, el.tpm, el.tpd ].indexOf( input ) !== -1 ) {
					el.preset.value = 'custom';
				}
				recalc();
			} );
		} );

		recalc();
	}

	function initNotices() {
		var s = window.location.search;
		if ( s.indexOf( 'settings-updated=true' ) !== -1 ) {
			toast( 'Settings saved' );
		}
		if ( s.indexOf( 'oiat-notice=reset' ) !== -1 ) {
			toast( 'All settings reset to defaults' );
		}
	}

	ready( function () {
		initBulk();
		initModelFilter();
		initLog();
		initReset();
		initKeys();
		initCalc();
		initNotices();
	} );
} )();
