/**
 * Read and set the score picked for an image, with either kind of picker.
 */

/**
 * The score picked.
 *
 * @param {Element} container The picker, or an element around it.
 * @return {string} The score, or '' when none is picked.
 */
export function getScore(container) {
	const control = container.querySelector('input[type="radio"]:checked, select');
	return control ? control.value : '';
}

/**
 * Pick a score.
 *
 * @param {Element} container The picker, or an element around it.
 * @param {string}  score     The score, or '' for none.
 */
export function setScore(container, score) {
	container.querySelectorAll('input[type="radio"]').forEach((radio) => {
		radio.checked = radio.value === score;
	});
	container.querySelectorAll('select').forEach((select) => {
		select.value = score;
	});
}

/**
 * How many of a ballot's images have a score.
 *
 * @param {HTMLFormElement} form The voting form.
 * @return {{scored: number, total: number}} The counts.
 */
export function countScores(form) {
	const items = Array.from(form.querySelectorAll('.voting-image-item'));
	return {
		scored: items.filter((item) => getScore(item) !== '').length,
		total: items.length,
	};
}
