// Read unsaved ACF values without requiring ACF on sites using ordinary post meta.
window.hwVideoLitter = function ( panel, api, write, element, button, libraryLink ) {
	'use strict';
	const { __ } = wp.i18n;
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

	const saving = new WeakSet();

	function render( row ) {
		const box = row.querySelector( '.hwv-sharing' );
		if ( ! box || saving.has( row ) ) return;

		// A title save or a change to another clip can redraw the list mid-selection.
		const selected = () => Array.from( box.querySelectorAll( '.hwv-puppies input:checked:enabled' ), el => Number( el.value ) );
		const keep = box.dataset.key === current?.key ? selected() : [];
		box.replaceChildren();
		if ( ! current?.key || ! row.dataset.id || row.dataset.ready !== 'true' ) return;

		const id = Number( row.dataset.id );
		const key = current.key;
		const marked = current.attached.includes( id );
		box.dataset.key = key;
		const label = element( 'label', 'hwv-litter' );
		const toggle = document.createElement( 'input' );
		toggle.type = 'checkbox';
		toggle.checked = marked;
		toggle.onchange = () => save( toggle.checked ? 'mark' : 'unmark' );
		label.append( toggle, __( 'Litter video', 'hw-video' ) );
		box.append( label );
		if ( ! marked ) return;

		if ( ! current.puppies.length ) {
			box.append( element( 'p', '', __( 'No other puppies in this litter yet.', 'hw-video' ) ) );
			return;
		}

		const choices = element( 'div', 'hwv-puppies' );
		choices.setAttribute( 'role', 'group' );
		choices.setAttribute( 'aria-label', __( 'Matching littermates', 'hw-video' ) );
		let available = false;
		for ( const puppy of current.puppies ) {
			const choice = element( 'label', '' );
			const check = document.createElement( 'input' );
			check.type = 'checkbox';
			check.value = puppy.id;
			check.disabled = puppy.videos.includes( id );
			check.checked = check.disabled || keep.includes( puppy.id );
			if ( ! check.disabled ) available = true;
			choice.append( check, puppy.title || '#' + puppy.id );
			choices.append( choice );
		}
		box.append( choices );
		if ( available ) {
			const submit = button( __( 'Share with selected', 'hw-video' ), () => save( 'share', selected() ) );
			submit.className = 'button button-secondary';
			submit.disabled = ! selected().length;
			choices.onchange = () => { submit.disabled = ! selected().length; };
			box.append( submit );
		}

		async function save( action, puppies = [] ) {
			if ( saving.has( row ) || ( action === 'share' && ! puppies.length ) ) return;
			saving.add( row );
			box.querySelectorAll( 'input, button' ).forEach( control => { control.disabled = true; } );
			status.textContent = __( 'Saving…', 'hw-video' );
			try {
				const data = { puppies, key, fields: fields(), action };
				const categories = document.getElementById( 'product_catchecklist' );
				if ( action === 'mark' && categories ) {
					data.fields.categories = Array.from( categories.querySelectorAll( 'input[type=checkbox]:checked' ), input => Number( input.value ) );
				}
				const record = await write( () => api( '/' + id + '/share', 'POST', data ) );
				row.dispatchEvent( new CustomEvent( 'hwv-shared', { detail: record } ) );
				const messages = {
					mark: __( 'This video will be suggested for matching puppies.', 'hw-video' ),
					unmark: __( 'Suggestions stopped. Existing links are unchanged.', 'hw-video' ),
					share: __( 'Shared with the selected puppies.', 'hw-video' ),
				};
				status.textContent = messages[ action ];
			} catch ( error ) {
				status.textContent = error.message || __( 'Could not save the litter video.', 'hw-video' );
			} finally {
				await refresh();
				saving.delete( row );
				render( row );
			}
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
