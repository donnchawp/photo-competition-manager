/**
 * Post to one of the plugin's REST routes from the voting page.
 */

// What the server answers when it refuses. Any other error is a failed request.
const REFUSED = 409;

/**
 * Post, and tell a refusal from a failure.
 *
 * @param {string} url     The route.
 * @param {Object} params  What to send.
 * @param {number} timeout How long to let it take before it counts as failed, in milliseconds.
 * @return {Promise<{data?: Object, refusal?: {code: string, message: string}}>} The answer, or why it was refused. Neither if the request failed.
 */
export async function post(url, params, timeout) {
	const controller = new AbortController();
	const timer = setTimeout(() => controller.abort(), timeout);
	try {
		const response = await window.fetch(url, {
			method: 'POST',
			// For a site behind a login prompt or a bot check. WordPress ignores its own login without a nonce.
			credentials: 'same-origin',
			signal: controller.signal,
			// So the browser finishes the request if the page closes.
			keepalive: true,
			body: new URLSearchParams(params),
		});
		const answer = await response.json();
		if (response.status === REFUSED) {
			return { refusal: answer };
		}
		return response.ok ? { data: answer } : {};
	} catch (e) {
		return {};
	} finally {
		clearTimeout(timer);
	}
}
