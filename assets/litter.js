// Read unsaved ACF values without requiring ACF on sites using ordinary post meta.
window.hwVideoLitter = function ( panel, api, write, element, button, libraryLink ) {
	'use strict';
	const { __, sprintf } = wp.i18n;
	const suggestions = panel.querySelector( '.hwv-suggestions' );
	const status = panel.querySelector( '.hwv-status' );
	const selectors = Object.fromEntries( [ 'mother', 'birthday' ].map( key => [
		key, '.acf-field[data-name="' + CSS.escape( panel.dataset[ key ] ) + '"]',
	] ) );
	let current, sequence = 0, timer;

	function fields() {
		const values = {};
		for ( const [ name, selector ] of Object.entries( selectors ) ) {
			const field = document.querySelector( selector );
			if ( ! field ) continue;
			if ( field.dataset.type === 'relationship' ) {
				const items = field.querySelectorAll( '.values .acf-rel-item[data-id]' );
				values[ name ] = items.length === 1 ? items[0].dataset.id : '';
			} else {
				const control = field.querySelector( 'select, .acf-date-picker input[type=hidden], input[type=text][name], input[type=number], input[type=date]' );
				if ( control ) values[ name ] = control.multiple && control.selectedOptions.length !== 1 ? '' : control.value;
			}
		}
		return values;
	}

	function render( row ) {
		const box = row.querySelector( '.hwv-sharing' );
		if ( ! box ) return;
		box.replaceChildren();
		if ( ! current?.key || ! row.dataset.id || row.dataset.ready !== 'true' ) return;

		const id = Number( row.dataset.id );
		const marked = current.attached.includes( id );
		const details = element( 'details', '' );
		details.append( element( 'summary', '', marked ? __( 'Litter video', 'hw-video' ) : __( 'Share with litter', 'hw-video' ) ) );
		details.append( element( 'p', '', sprintf( __( 'Same mother · Born %s', 'hw-video' ), current.birthday ) ) );
		const choices = element( 'div', 'hwv-puppies' );
		let available = 0;
		for ( const puppy of current.puppies ) {
			const label = element( 'label', '' );
			const check = document.createElement( 'input' );
			check.type = 'checkbox';
			check.value = puppy.id;
			check.checked = check.disabled = puppy.videos.includes( id );
			if ( ! check.disabled ) available++;
			label.append( check, puppy.title || '#' + puppy.id );
			choices.append( label );
		}
		if ( current.puppies.length ) details.append( choices );
		else details.append( element( 'p', '', __( 'No matching puppies yet.', 'hw-video' ) ) );

		details.append( element( 'p', '', __( 'Litter videos are offered to future matches. Each puppy must be selected before sharing.', 'hw-video' ) ) );
		const selected = () => Array.from( choices.querySelectorAll( 'input:checked:enabled' ), el => Number( el.value ) );
		const key = current.key;
		const submit = button( __( 'Share with selected', 'hw-video' ), () => share( 'share' ) );
		submit.className = 'button button-secondary';
		submit.disabled = true;
		choices.onchange = () => { submit.disabled = ! selected().length; };
		if ( available ) details.append( submit );
		const marking = marked ? __( 'Stop suggesting for this litter', 'hw-video' ) : __( 'Mark for later only', 'hw-video' );
		details.append( button( marking, () => share( marked ? 'unmark' : 'mark' ) ) );
		box.append( details );

		async function share( action ) {
			const puppies = action === 'share' ? selected() : [];
			if ( action === 'share' && ! puppies.length ) return;
			details.querySelectorAll( 'button' ).forEach( control => { control.disabled = true; } );
			try {
				const data = { puppies, key, fields: fields(), action };
				const record = await write( () => api( '/' + id + '/share', 'POST', data ) );
				row.dispatchEvent( new CustomEvent( 'hwv-shared', { detail: record } ) );
				const messages = {
					mark: __( 'Marked as a litter video.', 'hw-video' ),
					unmark: __( 'Suggestions stopped. Existing links are unchanged.', 'hw-video' ),
					share: __( 'Shared with the selected puppies.', 'hw-video' ),
				};
				status.textContent = messages[ action ];
			} catch ( error ) {
				status.textContent = error.message || __( 'Could not share this video.', 'hw-video' );
			}
			refresh();
		}
	}

	function redraw() {
		suggestions.replaceChildren();
		if ( current?.suggestions?.length ) {
			suggestions.append( element( 'strong', '', __( 'Videos from this litter', 'hw-video' ) ) );
			for ( const video of current.suggestions ) suggestions.append( libraryLink( video ) );
		}
		panel.querySelectorAll( '.hwv-row' ).forEach( render );
	}

	async function refresh() {
		const request = ++sequence;
		try {
			const result = await api( '/litter', 'POST', { fields: fields() } );
			if ( request !== sequence ) return;
			current = result;
			redraw();
		} catch {
			if ( request !== sequence ) return;
			current = null;
			redraw();
			suggestions.append( button( __( 'Retry litter matching', 'hw-video' ), refresh ) );
		}
	}

	// ACF date and post object widgets dispatch jQuery change events.
	window.jQuery( document ).on( 'change input', Object.values( selectors ).join( ',' ), () => {
		sequence++;
		clearTimeout( timer );
		current = null;
		redraw();
		timer = setTimeout( refresh, 350 );
	} );
	return { refresh, render };
};
