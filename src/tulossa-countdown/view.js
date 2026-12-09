/**
 * Counts the server-rendered countdown down, once a second. The time left comes from the
 * server (data-jcore-tulossa-left, in seconds) and is counted on the page's own steady clock,
 * so a visitor whose clock is wrong sees the right time. At zero the page is reloaded once:
 * the site has opened.
 */

/**
 * A number with at least two digits.
 *
 * @param {number} value The number.
 *
 * @return {string} The number, zero-padded.
 */
const pad = ( value ) => String( value ).padStart( 2, '0' );

document.querySelectorAll( '[data-jcore-tulossa-left]' ).forEach( ( el ) => {
	const leftAtLoad = Number( el.dataset.jcoreTulossaLeft );
	const numbers = el.querySelectorAll( '.jcore-tulossa-countdown__number' );
	if ( ! leftAtLoad || numbers.length !== 4 ) {
		return;
	}
	const start = window.performance.now();
	// One reload per launch: if the site is still closed after it (cron late, the launch
	// moved), the page stays as it is instead of reloading again and again.
	const reloadKey = `jcore-tulossa-reloaded-${ el.dataset.jcoreTulossaLaunch }`;

	const tick = () => {
		const left = Math.max(
			0,
			leftAtLoad -
				Math.floor( ( window.performance.now() - start ) / 1000 )
		);
		numbers[ 0 ].textContent = String( Math.floor( left / 86400 ) );
		numbers[ 1 ].textContent = pad( Math.floor( ( left % 86400 ) / 3600 ) );
		numbers[ 2 ].textContent = pad( Math.floor( ( left % 3600 ) / 60 ) );
		numbers[ 3 ].textContent = pad( left % 60 );
		if ( left > 0 ) {
			return;
		}
		window.clearInterval( timer );
		let reloaded = false;
		try {
			reloaded = !! window.sessionStorage.getItem( reloadKey );
			window.sessionStorage.setItem( reloadKey, '1' );
		} catch {
			// No storage (private mode, blocked): reload anyway, once on this page.
		}
		if ( ! reloaded ) {
			// A few seconds for the server to open the site, spread out so not every open page
			// asks at the same moment.
			window.setTimeout(
				() => window.location.reload(),
				3000 + Math.floor( Math.random() * 7000 )
			);
		}
	};
	const timer = window.setInterval( tick, 1000 );
	tick();
} );
