/**
 * JD Donations → Statistics: editing a date means a custom range.
 */
( function () {
	var period = document.getElementById( 'jddn-stats-period' );
	if ( ! period ) {
		return;
	}
	document.querySelectorAll( '#jddn-stats-from, #jddn-stats-to' ).forEach( function ( el ) {
		el.addEventListener( 'change', function () { period.value = 'custom'; } );
	} );
} )();
