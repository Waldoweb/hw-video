( () => {
	'use strict';
	const form = document.getElementById( 'hw-video-settings' );
	const status = form.querySelector( '[role=status]' );
	const { mother, birthday, testMode, cleanup } = form.elements;
	const note = form.querySelector( '#hw-video-cleanup-note' );
	const { __ } = wp.i18n;
	function updateCleanup() {
		if ( testMode.checked ) cleanup.checked = false;
		cleanup.disabled = testMode.checked;
		note.hidden = ! testMode.checked;
	}
	testMode.addEventListener( 'change', updateCleanup );
	form.addEventListener( 'input', () => { status.textContent = ''; } );
	updateCleanup();

	form.addEventListener( 'submit', async event => {
		event.preventDefault();
		const data = { mother: mother.value.trim(), birthday: birthday.value.trim(), cleanup: cleanup.checked };
		data.litterTitle = form.elements.litterTitle.value.trim();
		if ( ! testMode.disabled ) data.testMode = testMode.checked;
		const controls = Array.from( form.elements ).filter( field => ! field.disabled );
		controls.forEach( field => { field.disabled = true; } );
		status.textContent = __( 'Saving…', 'hw-video' );
		try {
			await wp.apiFetch( { path: '/hw-video/v1/settings', method: 'POST', data } );
			status.textContent = __( 'Settings saved.', 'hw-video' );
			if ( data.testMode !== undefined ) {
				status.textContent += ' ' + ( data.testMode ? __( 'Test mode is on.', 'hw-video' ) : __( 'Permanent uploads are on.', 'hw-video' ) );
			}
		} catch ( error ) {
			status.textContent = error.message || __( 'Could not save settings.', 'hw-video' );
		} finally {
			controls.forEach( field => { field.disabled = false; } );
		}
	} );

	// Keep credential changes separate from the ordinary settings form.
	const panel = document.getElementById( 'hw-video-connection' );
	if ( ! panel ) return;
	const find = id => panel.querySelector( '#hwv-' + id );
	const state = panel.querySelector( '[role=status]' );
	const check = find( 'check' ), replace = find( 'replace' ), credentials = find( 'credentials' );
	const token = find( 'new-id' ), secret = find( 'new-secret' ), apply = find( 'apply' );
	const review = find( 'review' ), warning = find( 'switch' ), confirm = find( 'confirm' );
	const api = data => wp.apiFetch( { path: '/hw-video/v1/connection', method: 'POST', data } );
	const message = error => error.code?.startsWith( 'hw_video_' ) ? error.message : __( 'Could not verify the connection. Try again.', 'hw-video' );
	let approval = '';

	function showConnection( result ) {
		state.dataset.state = result.allowed ? 'ok' : 'error';
		state.textContent = result.allowed ? __( 'Connected', 'hw-video' ) : __( 'Missing permissions', 'hw-video' );
		find( 'environment' ).textContent = result.environment;
		find( 'feedback' ).textContent = result.allowed ? '' : __( 'Enable both Mux Video Read and Write permissions.', 'hw-video' );
	}

	async function testConnection() {
		check.disabled = true;
		const locked = replace.disabled;
		replace.disabled = true;
		state.dataset.state = '';
		state.textContent = __( 'Checking…', 'hw-video' );
		find( 'feedback' ).textContent = '';
		try {
			showConnection( await api( { operation: 'status' } ) );
		} catch ( error ) {
			state.dataset.state = 'error';
			state.textContent = __( 'Connection failed', 'hw-video' );
			find( 'environment' ).textContent = '—';
			find( 'feedback' ).textContent = message( error );
		} finally {
			check.disabled = false;
			replace.disabled = locked;
		}
	}

	function resetReview() {
		approval = '';
		review.textContent = '';
		review.dataset.state = '';
		warning.hidden = true;
		confirm.checked = false;
		apply.textContent = __( 'Test Credentials', 'hw-video' );
		apply.disabled = false;
	}

	function edit( open ) {
		credentials.hidden = ! open;
		replace.setAttribute( 'aria-expanded', String( open ) );
		check.disabled = open || panel.dataset.configured !== '1';
		credentials.reset();
		resetReview();
		( open ? token : replace ).focus();
	}

	check.onclick = testConnection;
	replace.onclick = () => edit( credentials.hidden );
	find( 'cancel' ).onclick = () => edit( false );
	token.oninput = secret.oninput = resetReview;
	confirm.onchange = () => { apply.disabled = ! confirm.checked; };
	credentials.addEventListener( 'submit', async event => {
		event.preventDefault();
		if ( apply.disabled || ( ! warning.hidden && ! confirm.checked ) ) return;
		const saving = Boolean( approval );
		const data = { operation: saving ? 'save' : 'test', tokenId: token.value.trim(), secret: secret.value.trim(), approval, confirm: confirm.checked };
		const controls = [ replace, ...credentials.elements ];
		controls.forEach( control => { control.disabled = true; } );
		review.dataset.state = '';
		review.textContent = saving ? __( 'Saving…', 'hw-video' ) : __( 'Checking…', 'hw-video' );
		try {
			const result = await api( data );
			if ( ! saving ) {
				approval = result.approval;
				review.textContent = wp.i18n.sprintf( __( 'Verified for %s. Save to use these credentials.', 'hw-video' ), result.environment );
				warning.hidden = ! result.warning;
				find( 'warning' ).textContent = result.warning;
				apply.textContent = __( 'Save Credentials', 'hw-video' );
				return;
			}

			showConnection( result );
			if ( panel.dataset.configured !== '1' ) {
				// Enable upload controls on first connection. Preserve unsaved edits on rotation.
				testMode.disabled = panel.dataset.modeLocked === '1';
				testMode.checked = result.testMode;
				cleanup.checked = result.cleanup;
				updateCleanup();
			}
			panel.dataset.configured = '1';
			find( 'token-id' ).textContent = result.tokenId;
			find( 'secret-mask' ).textContent = '••••••••••••';
			find( 'source' ).textContent = __( 'Using encrypted credentials saved in WordPress.', 'hw-video' );
			replace.textContent = __( 'Replace Credentials', 'hw-video' );
			document.getElementById( 'hw-video-connect-note' ).hidden = true;
			edit( false );
			state.textContent = __( 'Connected · Credentials saved', 'hw-video' );
		} catch ( error ) {
			resetReview();
			review.dataset.state = 'error';
			review.textContent = message( error );
		} finally {
			controls.forEach( control => { control.disabled = false; } );
			apply.disabled = ! warning.hidden && ! confirm.checked;
			if ( credentials.hidden ) replace.focus();
		}
	} );

	if ( panel.dataset.configured === '1' ) testConnection();
} )();
