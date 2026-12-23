/**
 * JD Donations → Donations: asks before links marked data-jddn-confirm (mark received, delete).
 */
document.addEventListener( 'click', function ( e ) {
	var link = e.target.closest && e.target.closest( 'a[data-jddn-confirm]' );
	if ( link && ! window.confirm( link.getAttribute( 'data-jddn-confirm' ) ) ) {
		e.preventDefault();
	}
} );
