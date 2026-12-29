( () => {
	'use strict';

	// Each link also targets its own iframe when JavaScript is unavailable.
	document.addEventListener( 'click', event => {
		const choice = event.target.closest( '.hw-video-gallery .hw-video-choice' );
		if ( ! choice || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) return;

		const gallery = choice.closest( '.hw-video-gallery' );
		const frame = gallery.querySelector( '.hw-video-screen' );
		if ( ! frame ) return;

		event.preventDefault();
		if ( choice.getAttribute( 'aria-current' ) === 'true' ) return;

		gallery.querySelector( '[aria-current="true"]' )?.setAttribute( 'aria-current', 'false' );
		choice.setAttribute( 'aria-current', 'true' );
		frame.title = choice.querySelector( '.hw-video-label' ).textContent;
		frame.src = choice.href;
	} );
} )();
