/**
 * The optional CAPTCHA in the booking form: Cloudflare Turnstile or hCaptcha, whichever the site owner turned on.
 * Both providers' scripts expose the same calls (`render`, `getResponse`, `reset`) on a global, so one adapter
 * drives either. The provider's script is loaded by the page, only when the owner turned a CAPTCHA on.
 */

/**
 * The global each provider's script defines.
 */
const GLOBALS = { turnstile: 'turnstile', hcaptcha: 'hcaptcha' };

/**
 * How often to look for the provider's script while it loads, and for how long.
 */
const POLL_MS = 200;
const GIVE_UP_MS = 30000;

/**
 * Creates the CAPTCHA for one widget, or nothing when the owner hasn't turned one on.
 *
 * @param {Object|null} config           `captcha` from the widget config: `{ provider, siteKey }`, or null.
 * @param {HTMLElement} container        Where the challenge goes. It must not be re-created between renders.
 * @param {Object}      options
 * @param {Window}      options.win      Window the provider's script runs in.
 * @param {Function}    options.onChange Called when the token appears, expires or fails.
 * @return {Object|null} `{ show(), token(), reset() }`, or null when off.
 */
export function createCaptcha(
	config,
	container,
	{ win, onChange = () => {} }
) {
	const name = GLOBALS[ config?.provider ];

	if ( ! name || typeof config.siteKey !== 'string' || ! config.siteKey ) {
		return null;
	}

	let widgetId = null;
	let waited = 0;
	let timer = null;

	const api = () => win[ name ];

	const draw = () => {
		timer = null;
		if ( widgetId !== null ) {
			return;
		}

		if ( ! api()?.render ) {
			// The script loads asynchronously; look again soon, but not forever.
			if ( waited < GIVE_UP_MS ) {
				waited += POLL_MS;
				timer = win.setTimeout( draw, POLL_MS );
			}
			return;
		}

		widgetId = api().render( container, {
			sitekey: config.siteKey,
			callback: () => onChange(),
			'expired-callback': () => onChange(),
			'error-callback': () => onChange(),
		} );
	};

	return {
		/**
		 * Draws the challenge, once, as soon as the provider's script is ready.
		 */
		show() {
			if ( widgetId === null && timer === null ) {
				draw();
			}
		},

		/**
		 * @return {string} The token to send with the booking, or empty while the challenge isn't passed.
		 */
		token() {
			return widgetId === null
				? ''
				: api()?.getResponse( widgetId ) || '';
		},

		/**
		 * Starts a new challenge: each token can be checked only once.
		 */
		reset() {
			if ( widgetId !== null ) {
				api()?.reset( widgetId );
			}
		},
	};
}
