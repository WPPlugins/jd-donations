/**
 * JD Donations → Migrate: runs the import steps over admin-ajax and shows progress.
 * Config (ajax URL, action, nonce, texts) comes from jddnMigrate, added with wp_add_inline_script().
 */
( function () {
	var cfg = window.jddnMigrate;
	var start = document.getElementById( 'jddn-migrate-start' );
	if ( ! cfg || ! start ) {
		return; // Not on the "ready to migrate" step.
	}
	var bar = document.querySelector( '#jddn-migrate-progress progress' );
	var status = document.getElementById( 'jddn-migrate-status' );
	var totals = { campaigns: 0, images: 0, donations: 0, skipped: 0 };
	var text = cfg.text;

	function step( name, after ) {
		var body = new FormData();
		body.append( 'action', cfg.action );
		body.append( '_wpnonce', cfg.nonce );
		body.append( 'step', name );
		body.append( 'after', after || 0 );
		return fetch( cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
			if ( ! r.success ) { throw new Error( r.data || 'error' ); }
			return r.data;
		} );
	}
	function donations( after ) {
		return step( 'donations', after ).then( function ( d ) {
			totals.donations += d.imported;
			totals.skipped += d.skipped;
			bar.value = totals.donations + totals.skipped;
			status.textContent = text.donations.replace( '%d', totals.donations + totals.skipped );
			return d.done ? null : donations( d.last_id );
		} );
	}
	start.addEventListener( 'click', function () {
		start.disabled = true;
		document.getElementById( 'jddn-migrate-progress' ).hidden = false;
		status.textContent = text.campaigns;
		step( 'campaigns' ).then( function ( c ) {
			totals.campaigns = c.imported;
			totals.images = c.images;
			totals.skipped += c.skipped;
			return donations( 0 );
		} ).then( function () {
			return step( 'finish' );
		} ).then( function () {
			bar.value = bar.max;
			status.textContent = text.done.replace( '%1$d', totals.campaigns ).replace( '%2$d', totals.images ).replace( '%3$d', totals.donations ).replace( '%4$d', totals.skipped );
		} ).catch( function ( e ) {
			status.textContent = text.error + e.message;
			start.disabled = false;
		} );
	} );
} )();
