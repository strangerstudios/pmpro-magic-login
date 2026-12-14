jQuery( document ).ready( function( $ ) {

	// A page can have more than one login form (e.g. a widget and the Log In page form), and every form
	// built with wp_login_form() gets its own button, so the IDs below can repeat. Match them by attribute
	// and work inside each button's own form instead of looking elements up by ID.

	// Move each magic login div to after its form's password submit button.
	$( '[id="pmpro-magic-login"]' ).each( function() {
		var submit = $( this ).closest( 'form' ).find( '[name="wp-submit"]' ).first();
		if ( submit.length ) {
			$( this ).insertAfter( submit.parent() );
		}
	} );

	$( '[id="pmpro-magic-login-button"]' ).on( 'click', function( e ) {
		e.preventDefault();

		var frm = $( this ).closest( 'form' ).get( 0 );
		if ( ! frm ) {
			return;
		}

		// Username/email is required; password is not.
		var user = frm.querySelector( '[name="log"]' );
		if ( user ) {
			user.required = true;
		}

		var pass = frm.querySelector( '[name="pwd"]' );
		if ( pass ) {
			pass.required = false;
		}

		// Point the form to the magic login action handler.
		frm.action = pmpro_magic_login_js.login_url;

		if ( typeof frm.requestSubmit === 'function' ) {
			frm.requestSubmit();
			return;
		}

		// Fallback for older browsers.
		frm.submit();
	} );

} );
