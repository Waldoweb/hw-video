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
} )();
