/**
 * Reads, sets and counts the critiques a judge writes, one box to an image.
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * What's written in a critique box.
 *
 * @param {Element} container The box, or an element around it.
 * @return {string} The critique, without the space around it, which isn't saved.
 */
export function getCritique(container) {
	return container.querySelector('.critique-box textarea')?.value.trim() ?? '';
}

/**
 * Put a critique in a box.
 *
 * @param {Element} container The box, or an element around it.
 * @param {string}  critique  The critique.
 */
export function setCritique(container, critique) {
	const box = container.querySelector('.critique-box textarea');
	box.value = critique;
	showLength(box);
}

/**
 * How many of a ballot's images have a critique.
 *
 * @param {HTMLFormElement} form The voting form.
 * @return {string} For example "12 of 40 written", or '' when the voter isn't asked for critiques.
 */
export function describeWritten(form) {
	const boxes = Array.from(form.querySelectorAll('.critique-box'), (box) => box.parentElement);
	return boxes.length === 0
		? ''
		: sprintf(
				/* translators: 1: number of images the judge has written about, 2: number of images in the category */
				__('%1$d of %2$d written', 'photo-competition-manager'),
				boxes.filter((item) => getCritique(item) !== '').length,
				boxes.length
			);
}

/**
 * Say how long the critique in a box is, under it.
 *
 * @param {HTMLTextAreaElement} box The box.
 */
export function showLength(box) {
	const max = Number(box.dataset.maxLength);
	// Counted as the server does: an emoji is one character.
	const length = Array.from(box.value.trim()).length;
	const over = length - max;
	const count = box.parentElement.querySelector('.critique-length');

	/* translators: 1: characters in a critique, 2: most characters allowed */
	count.textContent = sprintf(__('%1$s of %2$s characters', 'photo-competition-manager'), length.toLocaleString(), max.toLocaleString());
	if (over > 0) {
		/* translators: %s: how many characters too many a critique has. Follows "1,003 of 1,000 characters". */
		count.textContent += sprintf(__(': %s too many', 'photo-competition-manager'), over.toLocaleString());
	}
	count.classList.toggle('is-over', over > 0);
	box.setAttribute('aria-invalid', String(over > 0));
}

/**
 * Keep the counts of a ballot's critiques up to date: each one's characters,
 * and the images written about, shown by the submit button.
 *
 * @param {HTMLFormElement} form The voting form.
 */
export function startCountingCritiques(form) {
	const boxes = form.querySelectorAll('.critique-box textarea');
	if (boxes.length === 0) {
		return;
	}

	const counter = document.createElement('p');
	counter.className = 'critique-counter';
	counter.textContent = describeWritten(form);
	form.querySelector('.voting-submit').prepend(counter);

	boxes.forEach((box) => {
		showLength(box);
		box.addEventListener('input', () => {
			showLength(box);
			counter.textContent = describeWritten(form);
		});
	});
}
