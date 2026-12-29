( () => {
	'use strict';

	const panel = document.querySelector( '#hw-video .hwv' );
	if ( ! panel ) return;

	const { __, sprintf } = wp.i18n;
	const mux = panel.dataset.provider !== 'simulated';
	const base = '/hw-video/v1/products/' + panel.dataset.product + '/videos';
	const api = ( path = '', method = 'GET', data ) => wp.apiFetch( { path: base + path, method, data } );
	const productTitle = document.getElementById( 'title' );
	const picker = panel.querySelector( '[type=file]' );
	const drop = panel.querySelector( '.hwv-drop' );
	const toggle = panel.querySelector( '.hwv-toggle' );
	const library = panel.querySelector( '#hwv-library' );
	const search = library.querySelector( 'input' );
	const results = library.querySelector( '.hwv-results' );
	const status = panel.querySelector( '.hwv-status' );
	const list = panel.querySelector( 'ol' );
	const litter = window.hwVideoLitter( panel, api, write, element, button, libraryLink );

	function element( tag, className, text = '' ) {
		const el = document.createElement( tag );
		el.className = className;
		el.textContent = text;
		return el;
	}

	function button( label, action, icon ) {
		const el = element( 'button', 'button-link', label );
		el.type = 'button';
		if ( icon ) {
			el.classList.add( 'dashicons', 'dashicons-' + icon );
			el.setAttribute( 'aria-label', label );
			el.title = label;
			el.textContent = '';
		}
		el.addEventListener( 'click', action );
		return el;
	}

	function errorMessage( error ) {
		return error.message || __( 'Could not save. Check your connection.', 'hw-video' );
	}

	// Serialize link changes so fast selections preserve file order.
	let pending = Promise.resolve();
	let busy = 0;
	function write( action ) {
		busy++;
		updateControls();
		const job = pending.then( action ).finally( () => {
			busy--;
			updateControls();
		} );
		pending = job.catch( () => {} );
		return job;
	}

	function updateControls() {
		const rows = Array.from( list.children );
		const locked = busy || rows.some( row => ! row.dataset.id );
		rows.forEach( ( row, i ) => {
			row.querySelector( '.dashicons-arrow-up-alt2' ).disabled = locked || ! i;
			row.querySelector( '.dashicons-arrow-down-alt2' ).disabled = locked || i === rows.length - 1;
		} );
	}

	async function move( row, direction ) {
		const rows = Array.from( list.children );
		const index = rows.indexOf( row );
		const other = rows[ index + direction ];
		if ( ! other ) return;
		rows.splice( index, 1 );
		rows.splice( index + direction, 0, row );
		try {
			await write( () => api( '', 'PUT', { ids: rows.map( item => Number( item.dataset.id ) ) } ) );
			list.insertBefore( row, direction < 0 ? other : other.nextSibling );
			updateControls();
			row.querySelector( 'input' ).focus();
			status.textContent = __( 'Order saved.', 'hw-video' );
		} catch ( error ) {
			if ( error.data?.status === 409 ) {
				status.replaceChildren( errorMessage( error ), ' ', button( __( 'Refresh list', 'hw-video' ), load ) );
			} else {
				status.textContent = errorMessage( error );
			}
		}
	}

	function suggestedTitle( number ) {
		const name = productTitle?.value.trim();
		if ( ! name ) return sprintf( __( 'Video %d', 'hw-video' ), number );
		const suffix = number > 1 ? ' ' + number : '';
		return name.slice( 0, 200 - suffix.length ) + suffix;
	}

	// Update the suggestions immediately, then save after typing pauses.
	function refreshTitles() {
		for ( const row of list.children ) row.dispatchEvent( new Event( 'hwv-product-name' ) );
	}
	productTitle?.addEventListener( 'input', refreshTitles );
	productTitle?.addEventListener( 'change', refreshTitles );

	function addRow( video, file ) {
		const row = element( 'li', 'hwv-row' );
		const preview = element( 'div', 'hwv-preview' );
		const title = element( 'input', 'widefat' );
		title.type = 'text';
		title.maxLength = 200;
		title.value = video.title;
		title.setAttribute( 'aria-label', __( 'Video title', 'hw-video' ) );
		const singleUse = element( 'small', 'hwv-usage hwv-single-use' );
		const usage = element( 'small', 'hwv-usage' );
		const message = element( 'div', 'hwv-message' );
		message.setAttribute( 'role', 'status' );
		const controls = element( 'div', 'hwv-controls' );
		const up = button( __( 'Move up', 'hw-video' ), () => move( row, -1 ), 'arrow-up-alt2' );
		const down = button( __( 'Move down', 'hw-video' ), () => move( row, 1 ), 'arrow-down-alt2' );
		const remove = button( __( 'Remove', 'hw-video' ), detach );
		remove.title = __( 'Remove from this product only', 'hw-video' );
		controls.append( up, down, remove );
		const info = element( 'div', 'hwv-info' );
		info.append( title, controls );
		row.append( preview, info, singleUse, usage, message, element( 'div', 'hwv-sharing' ) );
		row.addEventListener( 'hwv-shared', event => {
			// A litter toggle may rename the clip. Preserve edits typed during the request.
			if ( autoNumber || ! row.classList.contains( 'is-dirty' ) ) {
				clearTimeout( renameTimer );
				row.classList.remove( 'is-dirty' );
				title.value = event.detail.title;
				autoNumber = event.detail.autoNumber;
			}
			saved( event.detail );
		} );
		row.addEventListener( 'hwv-ready', () => {
			row.dataset.ready = 'true';
			litter.render( row );
		} );
		if ( file ) list.append( row );
		else list.insertBefore( row, list.querySelector( 'li:not([data-id])' ) );

		let url, timer, cancelTransfer, renameTimer;
		let autoNumber = video.autoNumber;
		row.dataset.number = autoNumber;
		// Development sites often use HTTP, where randomUUID isn't available.
		const token = file && Array.from( crypto.getRandomValues( new Uint8Array( 16 ) ),
			byte => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
		const fallback = () => preview.replaceChildren( element( 'span', 'dashicons dashicons-video-alt3' ) );
		if ( file ) {
			const clip = element( 'video', '' );
			clip.muted = true;
			clip.playsInline = true;
			clip.preload = 'metadata';
			url = URL.createObjectURL( file );
			clip.onerror = fallback;
			clip.src = url + '#t=0.1';
			preview.append( clip );
			preview.title = file.name;
			if ( mux ) save();
			else simulate();
		} else {
			fallback();
			saved( video );
		}
		updateControls();

		function saved( record ) {
			// A late retry appends on the server, after any earlier successes.
			if ( ! video.id ) {
				const lastSaved = Array.from( list.children ).filter( item => item.dataset.id ).pop();
				if ( row.previousElementSibling !== ( lastSaved || null ) ) {
					if ( lastSaved ) lastSaved.after( row );
					else list.prepend( row );
				}
			}
			if ( mux && ! cancelTransfer ) {
				cancelTransfer = window.hwVideoMux( row, preview, record, file, api );
			}
			if ( ! record.autoNumber || ! record.canRename ) autoNumber = 0;
			video = record;
			row.dataset.id = video.id;
			title.readOnly = ! video.canRename;
			if ( video.state === 'ready' ) row.dataset.ready = 'true';
			litter.render( row );
			singleUse.textContent = video.products === 1 ? __( 'Used on this product.', 'hw-video' ) : '';
			const notices = [];
			if ( video.products > 1 ) notices.push( sprintf( __( 'Shared by %d puppies.', 'hw-video' ), video.products ) );
			if ( video.uses > 1 ) notices.push( __( 'Renaming changes all uses.', 'hw-video' ) );
			if ( title.readOnly ) notices.push( __( 'Title is read-only.', 'hw-video' ) );
			usage.textContent = notices.join( ' ' );
			message.replaceChildren();
			updateControls();
		}

		function simulate() {
			const progress = element( 'progress', '' );
			progress.max = 100;
			progress.setAttribute( 'aria-label', __( 'Simulated upload', 'hw-video' ) );
			message.replaceChildren( __( 'Simulating upload…', 'hw-video' ), progress );
			timer = setInterval( () => {
				progress.value += 5;
				if ( progress.value === 100 ) {
					clearInterval( timer );
					message.textContent = __( 'Simulating processing…', 'hw-video' );
					timer = setTimeout( save, 500 );
				}
			}, 100 );
		}

		async function save() {
			if ( ! row.isConnected || title.readOnly || remove.disabled ) return;
			clearTimeout( renameTimer );
			const number = autoNumber;
			const value = title.value.trim();
			if ( ! value ) {
				message.replaceChildren( __( 'Enter a title.', 'hw-video' ), ' ', button( __( 'Retry', 'hw-video' ), save ) );
				return;
			}
			if ( video.id && value === video.title && video.autoNumber === number ) {
				title.value = video.title;
				row.classList.remove( 'is-dirty' );
				message.replaceChildren();
				return;
			}
			remove.disabled = true;
			message.textContent = __( 'Saving…', 'hw-video' );
			try {
				const record = await write( () => video.id
					? api( '/' + video.id, 'PATCH', { title: value, uses: video.uses, autoNumber: number } )
					: api( '', 'POST', { title: value, token, autoNumber: number, provider: panel.dataset.provider } ) );
				saved( record );
				if ( title.value.trim() === value ) title.value = record.title;
				if ( title.value === record.title && autoNumber === record.autoNumber ) {
					row.classList.remove( 'is-dirty' );
					message.textContent = mux ? '' : __( 'Saved', 'hw-video' );
				} else if ( document.activeElement !== title ) {
					queueMicrotask( save );
				}
			} catch ( error ) {
				if ( error.code === 'hw_video_auto_disabled' ) {
					const stillAutomatic = !! autoNumber;
					clearTimeout( renameTimer );
					saved( error.data.video );
					if ( stillAutomatic ) {
						title.value = video.title;
						row.classList.remove( 'is-dirty' );
					}
					message.textContent = errorMessage( error );
					return;
				}
				if ( error.code === 'hw_video_usage_changed' ) saved( error.data.video );
				message.replaceChildren( errorMessage( error ), ' ', button( __( 'Retry', 'hw-video' ), save ) );
			} finally {
				remove.disabled = false;
			}
		}

		row.addEventListener( 'hwv-product-name', () => {
			if ( ! autoNumber || title.readOnly ) return;
			title.value = suggestedTitle( autoNumber );
			clearTimeout( renameTimer );
			row.classList.toggle( 'is-dirty', title.value !== video.title );
			if ( video.id && title.value !== video.title ) renameTimer = setTimeout( save, 650 );
		} );
		title.addEventListener( 'input', () => {
			clearTimeout( renameTimer );
			autoNumber = 0;
			row.classList.toggle( 'is-dirty', title.value !== video.title || !! video.autoNumber );
		} );
		title.addEventListener( 'blur', () => {
			if ( video.id && ( title.value !== video.title || autoNumber !== video.autoNumber ) ) save();
		} );
		title.addEventListener( 'keydown', event => {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				title.blur();
			}
		} );

		async function detach() {
			clearTimeout( timer );
			remove.disabled = true;
			title.disabled = true;
			try {
				if ( video.id ) await write( () => api( '/' + video.id, 'DELETE' ) );
				if ( cancelTransfer ) cancelTransfer();
				if ( url ) URL.revokeObjectURL( url );
				row.remove();
				litter.refresh();
				updateControls();
				status.textContent = __( 'Removed from this product.', 'hw-video' );
				if ( ! library.hidden ) findVideos();
			} catch ( error ) {
				message.textContent = errorMessage( error );
				remove.disabled = false;
				title.disabled = false;
			}
		}
	}

	function select( files ) {
		status.replaceChildren();
		let number = Math.max( list.childElementCount, ...Array.from( list.children, row => Number( row.dataset.number ) ) );
		for ( const file of files ) {
			if ( ! file.type.startsWith( 'video/' ) || ! file.size ) {
				status.textContent = __( 'Skipped empty files or unsupported file types.', 'hw-video' );
				continue;
			}
			number++;
			addRow( { title: suggestedTitle( number ), autoNumber: number }, file );
		}
		picker.value = '';
	}

	drop.onclick = () => picker.click();
	picker.onchange = () => select( picker.files );
	drop.ondragover = event => {
		event.preventDefault();
		drop.classList.add( 'is-over' );
	};
	drop.ondragleave = () => drop.classList.remove( 'is-over' );
	drop.ondrop = event => {
		event.preventDefault();
		drop.classList.remove( 'is-over' );
		if ( ! drop.disabled ) select( event.dataTransfer.files );
	};

	function libraryLink( video ) {
		const link = button( video.title, async () => {
			link.disabled = true;
			try {
				const record = await write( () => api( '/' + video.id, 'PUT' ) );
				if ( ! list.querySelector( '[data-id="' + record.id + '"]' ) ) addRow( record );
				status.textContent = __( 'Added to this product.', 'hw-video' );
				litter.refresh();
				if ( ! library.hidden ) findVideos();
			} catch ( error ) {
				status.textContent = errorMessage( error );
				link.disabled = false;
			}
		} );
		const count = wp.i18n._n( '%d use', '%d uses', video.uses, 'hw-video' );
		link.append( element( 'small', '', sprintf( count, video.uses ) ) );
		if ( video.cleanup ) {
			link.classList.add( 'hwv-queued' );
			link.append( element( 'span', '', sprintf( __( 'Cleanup scheduled for %s. Adding this clip cancels cleanup.', 'hw-video' ), video.cleanup ) ) );
		}
		return link;
	}

	let query = 0;
	async function findVideos( page = 1 ) {
		const current = ++query;
		results.textContent = __( 'Searching…', 'hw-video' );
		try {
			const data = await api( '/library?search=' + encodeURIComponent( search.value ) + '&page=' + page );
			if ( current !== query ) return;
			results.textContent = data.videos.length ? '' : __( 'No matching videos.', 'hw-video' );
			for ( const video of data.videos ) {
				results.append( libraryLink( video ) );
			}
			if ( page > 1 ) results.append( button( __( 'Previous', 'hw-video' ), () => findVideos( page - 1 ) ) );
			if ( data.more ) results.append( button( __( 'Next', 'hw-video' ), () => findVideos( page + 1 ) ) );
		} catch ( error ) {
			if ( current === query ) results.textContent = errorMessage( error );
		}
	}

	toggle.onclick = () => {
		library.hidden = ! library.hidden;
		toggle.setAttribute( 'aria-expanded', String( ! library.hidden ) );
		if ( ! library.hidden ) {
			search.focus();
			findVideos();
		}
	};
	let debounce;
	search.oninput = () => {
		clearTimeout( debounce );
		debounce = setTimeout( findVideos, 250 );
	};
	search.onkeydown = event => {
		if ( event.key === 'Enter' ) event.preventDefault();
	};

	async function load() {
		const initialName = productTitle?.value;
		drop.disabled = toggle.disabled = true;
		status.textContent = __( 'Loading videos…', 'hw-video' );
		try {
			const videos = await api();
			list.replaceChildren();
			videos.forEach( video => addRow( video ) );
			litter.refresh();
			if ( initialName !== productTitle?.value ) refreshTitles();
			status.replaceChildren();
			drop.disabled = toggle.disabled = false;
		} catch ( error ) {
			status.replaceChildren( errorMessage( error ), ' ', button( __( 'Retry', 'hw-video' ), load ) );
		}
	}
	// WordPress also uses a normal form submission when publishing a product.
	window.addEventListener( 'beforeunload', event => {
		if ( busy || list.querySelector( '.is-uploading, .is-dirty, li:not([data-id])' ) ) {
			event.preventDefault();
			event.returnValue = true;
		}
	} );
	load();
} )();
