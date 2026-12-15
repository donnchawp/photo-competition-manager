/**
 * Set the text of an element screen readers read out when it changes.
 *
 * The same text again would be read out again, at every key, so it's left alone.
 *
 * @param {Element} element The element.
 * @param {string}  text    Its text.
 */
export function setLiveText(element, text) {
	if (element.textContent !== text) {
		element.textContent = text;
	}
}
