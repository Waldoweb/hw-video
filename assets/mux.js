// One transfer per editor row. Only UpChunk receives the short-lived Mux URL.
window.hwVideoMux = function ( row, preview, video, file, api ) {
	'use strict';

	const { __ } = wp.i18n;
	const path = '/' + video.id;
	const status = document.createElement( 'div' );
	status.className = 'hwv-message';
	status.setAttribute( 'role', 'status' );
	row.append( status );
	let upload, timer, canceled = false;

	function action( text, callback ) {
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'button-link';
		button.textContent = text;
		button.onclick = callback;
		return button;
	}

	function problem( message, callback ) {
		status.replaceChildren( message + ' ', action( __( 'Retry', 'hw-video' ), callback ) );
	}

	function ready( playback ) {
		row.classList.remove( 'is-uploading' );
		file = null;
		upload = null;
		status.textContent = __( 'Ready', 'hw-video' );
		row.dispatchEvent( new Event( 'hwv-ready' ) );
		const id = encodeURIComponent( playback );
		const image = document.createElement( 'img' );
		image.alt = __( 'Preview video', 'hw-video' );
		image.src = 'https://image.mux.com/' + id + '/thumbnail.jpg?width=200';
		const play = action( '', () => {
			const existing = row.querySelector( 'iframe' );
			if ( existing ) {
				existing.remove();
				return;
			}
			const frame = document.createElement( 'iframe' );
			frame.title = row.querySelector( 'input' ).value;
			frame.src = 'https://player.mux.com/' + id;
			frame.allowFullscreen = true;
			row.append( frame );
		} );
		play.append( image );
		preview.replaceChildren( play );
	}

	function handle( record, attempt ) {
		if ( canceled ) return;
		if ( record.state === 'ready' ) {
			ready( record.playback );
		} else if ( record.state === 'unavailable' ) {
			status.textContent = __( 'Unavailable on Mux. Hidden on all product pages.', 'hw-video' );
		} else if ( record.state === 'expired' ) {
			status.textContent = __( 'Mux test expired. Remove this entry and upload again.', 'hw-video' );
		} else if ( record.state === 'failed' || record.state === 'pending' || ( record.state === 'waiting' && ! file ) ) {
			row.classList.remove( 'is-uploading' );
			if ( file ) {
				problem( __( 'Mux could not process the video.', 'hw-video' ), start );
			} else {
				status.replaceChildren( __( 'Upload incomplete. Remove and add the file again, or ', 'hw-video' ),
					action( __( 'Check status', 'hw-video' ), () => poll() ) );
			}
		} else if ( attempt >= 60 ) {
			problem( __( 'Still processing. You can leave this page.', 'hw-video' ), () => poll() );
		} else {
			status.textContent = __( 'Processing on Mux…', 'hw-video' );
			timer = setTimeout( () => poll( attempt + 1 ), attempt < 10 ? 3000 : 10000 );
		}
	}

	async function poll( attempt = 0 ) {
		if ( canceled ) return;
		status.textContent = __( 'Checking Mux…', 'hw-video' );
		try {
			handle( await api( path + '/sync', 'POST' ), attempt );
		} catch ( error ) {
			problem( error.message || __( 'Could not check status.', 'hw-video' ), () => poll() );
		}
	}

	async function start() {
		row.classList.add( 'is-uploading' );
		status.textContent = __( 'Connecting to Mux…', 'hw-video' );
		const failed = () => {
			row.classList.remove( 'is-uploading' );
			problem( __( 'Upload interrupted.', 'hw-video' ), start );
		};
		try {
			const result = await api( path + '/upload', 'POST' );
			if ( canceled ) return;
			if ( result.video ) {
				row.classList.remove( 'is-uploading' );
				handle( result.video, 0 );
				return;
			}
			const progress = document.createElement( 'progress' );
			progress.max = 100;
			progress.setAttribute( 'aria-label', __( 'Uploading to Mux', 'hw-video' ) );
			const label = document.createTextNode( __( 'Uploading…', 'hw-video' ) );
			status.replaceChildren( label, progress );
			upload = window.UpChunk.createUpload( { endpoint: result.url, file, chunkSize: 5120 } );
			upload.on( 'progress', event => {
				progress.value = event.detail;
				label.textContent = wp.i18n.sprintf( __( 'Uploading… %d%%', 'hw-video' ), Math.floor( event.detail ) );
			} );
			upload.on( 'error', failed );
			upload.on( 'success', () => {
				row.classList.remove( 'is-uploading' );
				upload = null;
				poll();
			} );
		} catch ( error ) {
			row.classList.remove( 'is-uploading' );
			problem( error.message || __( 'Could not start the upload.', 'hw-video' ), start );
		}
	}

	if ( [ 'ready', 'expired', 'unavailable' ].includes( video.state ) ) handle( video, 0 );
	else if ( file ) start();
	else poll();

	return () => {
		canceled = true;
		clearTimeout( timer );
		if ( upload ) upload.abort();
	};
};
