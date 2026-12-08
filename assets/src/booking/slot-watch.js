/**
 * Keeps checking that the slot a visitor is booking is still free.
 */

/**
 * How often to check, in milliseconds.
 */
export const CHECK_INTERVAL = 20000;

/**
 * Starts watching a slot. Checks every `interval` while the page is visible, pauses while it is hidden and
 * checks at once when it shows again. Stops for good when a check says the slot is gone, or when stopped.
 * A failed check is ignored: the next one tries again, and the server decides at submit anyway.
 *
 * @param {Object}                      options
 * @param {function(): Promise<Object>} options.check      Resolves to `{ available }` for the slot.
 * @param {function(): void}            options.onGone     Called once when a check says the slot is gone.
 * @param {number}                      [options.interval] Milliseconds between checks.
 * @param {Document}                    [options.doc]      Document whose visibility pauses the checks.
 * @return {function(): void} Stops watching. Safe to call more than once.
 */
export function watchSlot( {
	check,
	onGone,
	interval = CHECK_INTERVAL,
	doc = document,
} ) {
	let timer = null;
	let checking = false;
	let stopped = false;

	const schedule = () => {
		clearTimeout( timer );
		timer = stopped || doc.hidden ? null : setTimeout( run, interval );
	};

	async function run() {
		timer = null;
		// A check still in flight reschedules when it lands.
		if ( stopped || checking ) {
			return;
		}

		checking = true;
		let available = true;
		try {
			( { available } = await check() );
		} catch {}
		checking = false;

		if ( stopped ) {
			return;
		}
		if ( available === false ) {
			stop();
			onGone();
			return;
		}
		schedule();
	}

	const onVisibility = () => {
		if ( doc.hidden ) {
			clearTimeout( timer );
			timer = null;
		} else {
			run();
		}
	};

	function stop() {
		stopped = true;
		clearTimeout( timer );
		timer = null;
		doc.removeEventListener( 'visibilitychange', onVisibility );
	}

	doc.addEventListener( 'visibilitychange', onVisibility );
	schedule();

	return stop;
}
