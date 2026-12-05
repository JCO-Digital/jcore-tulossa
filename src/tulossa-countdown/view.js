/**
 * Counts the server-rendered countdown down to its launch time (data-launch, in UTC
 * milliseconds), once a second. At zero the page is reloaded: the site has opened.
 */
/**
 * A number with at least two digits.
 *
 * @param {number} value The number.
 *
 * @return {string} The number, zero-padded.
 */
const pad = ( value ) => String( value ).padStart( 2, '0' );

document.querySelectorAll( '[data-jcore-tulossa-launch]' ).forEach( ( el ) => {
	const launch = Number( el.dataset.jcoreTulossaLaunch );
	const numbers = el.querySelectorAll( '.jcore-tulossa-countdown__number' );
	if ( ! launch || numbers.length !== 4 ) {
		return;
	}

	const tick = () => {
		const left = Math.max(
			0,
			Math.floor( ( launch - Date.now() ) / 1000 )
		);
		numbers[ 0 ].textContent = String( Math.floor( left / 86400 ) );
		numbers[ 1 ].textContent = pad( Math.floor( ( left % 86400 ) / 3600 ) );
		numbers[ 2 ].textContent = pad( Math.floor( ( left % 3600 ) / 60 ) );
		numbers[ 3 ].textContent = pad( left % 60 );
		if ( left === 0 ) {
			window.clearInterval( timer );
			// Give the server a moment to open the site before asking again.
			window.setTimeout( () => window.location.reload(), 3000 );
		}
	};
	const timer = window.setInterval( tick, 1000 );
	tick();
} );
