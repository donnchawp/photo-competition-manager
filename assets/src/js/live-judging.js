/**
 * A judge's phone while judging live. It shows the image the slideshow has on
 * screen, and saves the judge's score for it as soon as it's tapped.
 */
import { __, sprintf } from '@wordpress/i18n';
import { getScore, setScore } from './ballot-scores';
import { post } from './post';

// How long between asking what's on screen, in milliseconds.
const POLL = 2000;

// How long to let a request take before it counts as failed, in milliseconds.
const TIMEOUT = 10000;

/**
 * Keep a judge's page in step with the slideshow.
 *
 * @param {HTMLElement} page The page's live judging element.
 */
function follow(page) {
	const { judge, judgeUrl, draftUrl } = page.dataset;
	const waiting = page.querySelector('.live-judging-waiting');
	const view = page.querySelector('.live-judging-image');
	const picture = view.querySelector('img');
	const status = page.querySelector('.live-judging-status');

	let image = null;
	let category = '';
	// The judge's score for the image, as the server has it.
	let saved = '';
	let saving = false;
	// Goes up with each tap and each save, so an answer from before one doesn't undo it on screen.
	let changes = 0;
	let timer = null;
	let polling = false;
	let connectionLost = false;
	// Whether what's said is about the last image, and stays up when the next one comes.
	let keepSaying = false;

	function say(text, failed = false) {
		status.textContent = text;
		status.classList.toggle('is-unsaved', failed);
	}

	function sayTooLate(number, score) {
		say(
			score === ''
				? /* translators: %s: image number, e.g. "#4" */
				  sprintf(__('Too late to score %s.', 'photo-competition-manager'), `#${number}`)
				: sprintf(
						/* translators: 1: image number, e.g. "#4", 2: the judge's score for it */
						__('Too late to change %1$s. Your score for it is still %2$s.', 'photo-competition-manager'),
						`#${number}`,
						score
				  ),
			true
		);
	}

	function showImage(next) {
		image = next;
		saved = '';
		changes++;
		setScore(view, '');
		if (!keepSaying) {
			say('');
		}
		keepSaying = false;

		waiting.hidden = Boolean(image);
		view.hidden = !image;
		if (image) {
			const number = `#${image.number}`;
			view.querySelector('.live-judging-number').textContent = number;
			/* translators: %s: image number, e.g. "#4" */
			picture.alt = sprintf(__('Image %s', 'photo-competition-manager'), number);
			picture.src = image.url;
		}
	}

	function showAnswer({ data, refusal }, upToDate) {
		if (refusal) {
			showImage(null);
			say(refusal.message, true);
			return;
		}
		if (!data) {
			connectionLost = true;
			say(__('No connection. Trying again…', 'photo-competition-manager'), true);
			return;
		}
		if (connectionLost) {
			connectionLost = false;
			say('');
		}

		category = data.category;
		if (data.image?.id !== image?.id) {
			showImage(data.image);
		} else if (!upToDate) {
			return;
		}

		// It may have been changed on the judge's other device.
		const score = data.score === null ? '' : String(data.score);
		if (image && score !== saved) {
			saved = score;
			setScore(view, score);
		}
	}

	async function poll() {
		if (polling) {
			return;
		}
		clearTimeout(timer);
		polling = true;
		const before = changes;
		const answer = await post(judgeUrl, { judge }, TIMEOUT);
		polling = false;
		showAnswer(answer, before === changes && !saving);
		// Showing the page again asks at once.
		if (document.visibilityState !== 'hidden') {
			timer = setTimeout(poll, POLL);
		}
	}

	// One at a time, so an older score can't arrive after a newer one.
	async function save() {
		if (saving) {
			return;
		}

		const scored = image;
		const score = getScore(view);
		const before = saved;
		saving = true;
		keepSaying = false;
		say(__('Saving…', 'photo-competition-manager'));
		const { data, refusal } = await post(draftUrl, { judge, category, image: scored.id, score }, TIMEOUT);
		saving = false;
		changes++;

		const hasMovedOn = image?.id !== scored.id;
		const isTooLate = refusal?.code === 'not_on_screen';
		if (isTooLate) {
			sayTooLate(scored.number, before);
			keepSaying = !hasMovedOn;
		}

		// The slideshow has moved on meanwhile, and the judge may have scored the next image.
		if (hasMovedOn) {
			if (getScore(view) !== saved) {
				save();
			}
			return;
		}

		if (data) {
			saved = score;
		}
		if (getScore(view) !== score) {
			save();
			return;
		}
		if (data) {
			say(__('Saved', 'photo-competition-manager'));
			return;
		}

		// Back to what the server has, because tapping a picked score again does nothing.
		setScore(view, saved);
		if (isTooLate) {
			return;
		}
		say(
			refusal
				? /* translators: %s: why the score wasn't saved */
				  sprintf(__('Not saved. %s', 'photo-competition-manager'), refusal.message)
				: __('Not saved. Check your connection, then tap your score again.', 'photo-competition-manager'),
			true
		);
	}

	view.addEventListener('change', () => {
		changes++;
		// A dropdown's empty choice isn't a score, and a score given can only be changed.
		if (getScore(view) === '') {
			setScore(view, saved);
			return;
		}
		save();
	});

	// A phone that was locked or in another app catches up at once.
	document.addEventListener('visibilitychange', () => {
		if (document.visibilityState === 'visible') {
			poll();
		}
	});

	poll();
}

function start() {
	document.querySelectorAll('.photo-comp-live-judging').forEach(follow);
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', start);
} else {
	start();
}
