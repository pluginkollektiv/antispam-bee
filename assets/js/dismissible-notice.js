/**
 * Dismiss an Antispam Bee admin notice via AJAX.
 *
 * Shared by every dismissible notice the plugin renders. Each notice carries
 * its own dismiss action, nonce and fallback URL as data attributes, so a
 * single script can handle all of them generically.
 */
( () => {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', () => {
		const notices = document.querySelectorAll( '[data-antispam-bee-dismissible-notice]' );

		for ( const notice of notices ) {
			notice.addEventListener( 'click', ( event ) => {
				const dismiss = event.target.closest(
					'.notice-dismiss, [data-antispam-bee-dismiss]'
				);

				if ( ! dismiss ) {
					return;
				}

				// Core already hides and removes the notice for its own close
				// button, so only block the Dismiss link's default navigation.
				if ( ! dismiss.closest( '.notice-dismiss' ) ) {
					event.preventDefault();
				}

				const {
					antispamBeeDismissAction: action,
					antispamBeeDismissNonce: nonce,
					antispamBeeDismissLink: href,
				} = notice.dataset;

				// The notice may already be gone once core has handled the close
				// button, so only hide it here when the AJAX call finished before
				// core's own removal.
				wp.ajax.post( action, {
					_ajax_nonce: nonce,
				} )
					.done( () => {
						if ( notice.isConnected ) {
							notice.style.display = 'none';
						}
					} )
					.fail( () => {
						if ( href ) {
							window.location.href = href;
						}
					} );
			} );
		}
	} );
} )();
