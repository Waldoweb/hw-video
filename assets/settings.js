( () => {
	'use strict';
	const form = document.getElementById( 'hw-video-settings' );
	const status = form.querySelector( '[role=status]' );
	const { __ } = wp.i18n;
	form.addEventListener( 'submit', async event => {
		event.preventDefault();
		const { mother, birthday, cleanup, submit } = form.elements;
		const data = { mother: mother.value.trim(), birthday: birthday.value.trim(), cleanup: cleanup.checked };
		submit.disabled = true;
		status.textContent = __( 'Saving…', 'hw-video' );
		try {
			await wp.apiFetch( { path: '/hw-video/v1/settings', method: 'POST', data } );
			status.textContent = __( 'Settings saved.', 'hw-video' );
		} catch ( error ) {
			status.textContent = error.message || __( 'Could not save settings.', 'hw-video' );
		} finally {
			submit.disabled = false;
		}
	} );
} )();
