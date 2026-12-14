/**
 * Client-side validation for voting forms.
 *
 * Ensures all images have received a vote before allowing form submission.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { countScores, getScore, setScore } from './ballot-scores';

(function () {
	'use strict';

	/**
	 * Make a paragraph holding the given text, so a translation can't add markup.
	 *
	 * @param {string} text      The paragraph's text.
	 * @param {string} className The paragraph's class, if any.
	 * @return {HTMLParagraphElement} The paragraph.
	 */
	function paragraph(text, className = '') {
		const p = document.createElement('p');
		p.className = className;
		p.textContent = text;
		return p;
	}

	// Where the other categories' scores wait, in this tab only, while one category is submitted.
	const KEPT_SCORES = 'photo-competition-kept-scores';

	let submission = null;
	let othersKept = false;

	/**
	 * Keep the scores of every ballot but the one being submitted, for the next page.
	 *
	 * @param {HTMLFormElement} submitting The ballot being submitted.
	 * @return {boolean} Whether they were kept. A browser can refuse to store anything.
	 */
	function keepOtherScores(submitting) {
		const scores = {};
		document.querySelectorAll('.voting-form').forEach((form) => {
			if (form !== submitting) {
				form.querySelectorAll('.voting-image-item').forEach((item) => {
					scores[item.dataset.imageId] = getScore(item);
				});
			}
		});

		try {
			window.sessionStorage.setItem(KEPT_SCORES, JSON.stringify(scores));
			return true;
		} catch {
			return false;
		}
	}

	/**
	 * Put back the scores kept when another category was submitted. They're
	 * used once, so someone voting later on this device doesn't get them.
	 */
	function restoreKeptScores() {
		let scores;
		try {
			scores = JSON.parse(window.sessionStorage.getItem(KEPT_SCORES)) || {};
			window.sessionStorage.removeItem(KEPT_SCORES);
		} catch {
			return;
		}

		document.querySelectorAll('.voting-form .voting-image-item').forEach((item) => {
			if (scores[item.dataset.imageId]) {
				setScore(item, scores[item.dataset.imageId]);
			}
		});
	}

	/**
	 * Ask before losing scores, except for the ballot being submitted.
	 *
	 * @param {BeforeUnloadEvent} event The browser's navigation event.
	 */
	function warnBeforeLosingScores(event) {
		const submitting = submission && !submission.defaultPrevented ? submission.target : null;
		// If the voter stays, the next attempt to leave must count this ballot too.
		submission = null;
		if (submitting && othersKept) {
			return;
		}

		const ballots = document.querySelectorAll('.voting-form');
		for (const form of ballots) {
			if (form !== submitting && countScores(form).scored > 0) {
				event.preventDefault();
				event.returnValue = true;
				return;
			}
		}
	}

	/**
	 * Initialize voting form validation.
	 */
	function initVotingValidation() {
		// Before anything else, so the thank-you page, which has no ballot, clears them too.
		restoreKeptScores();

		const votingForms = document.querySelectorAll('.voting-form');

		if (votingForms.length === 0) {
			return;
		}

		window.addEventListener('beforeunload', warnBeforeLosingScores);

		votingForms.forEach((form) => {
			// Track vote changes to provide real-time feedback
			const voteInputs = form.querySelectorAll(
				'input[name^="votes["], select[name^="votes["]'
			);

			voteInputs.forEach((input) => {
				input.addEventListener('change', () => {
					updateVoteCounter(form);
				});
			});

			// Initialize counter
			updateVoteCounter(form);
		});

		// Use event delegation at document level for submit events
		// This ensures we catch the event even if something else is interfering
		document.addEventListener(
			'submit',
			(e) => {
				// Check if this is a voting form
				if (
					e.target &&
					e.target.classList &&
					e.target.classList.contains('voting-form')
				) {
					if (!validateAllImagesVoted(e.target)) {
						e.preventDefault();
						e.stopPropagation();
						e.stopImmediatePropagation();
						showValidationError(e.target);
						return false;
					}
					submission = e;
					othersKept = keepOtherScores(e.target);
				}
			},
			true
		); // Use capture phase
	}

	/**
	 * Mark the images that still need a vote, and count the rest.
	 *
	 * @param {HTMLFormElement} form The voting form.
	 * @return {{scored: number, total: number}} How many images have a vote, out of how many.
	 */
	function markMissingVotes(form) {
		const items = form.querySelectorAll('.voting-image-item');
		let scored = 0;
		items.forEach((item) => {
			const missing = getScore(item) === '';
			item.classList.toggle('vote-missing', missing);
			scored += missing ? 0 : 1;
		});
		return { scored, total: items.length };
	}

	/**
	 * Check if all images have received a vote.
	 *
	 * @param {HTMLFormElement} form The voting form.
	 * @return {boolean} True if all images have votes, false otherwise.
	 */
	function validateAllImagesVoted(form) {
		const { scored, total } = markMissingVotes(form);
		return scored === total;
	}

	/**
	 * Update the vote counter display.
	 *
	 * @param {HTMLFormElement} form The voting form.
	 */
	function updateVoteCounter(form) {
		const { scored: votedCount, total: totalImages } = markMissingVotes(form);

		// Update or create counter
		let counter = form.querySelector('.vote-counter');
		if (!counter) {
			counter = document.createElement('div');
			counter.className = 'vote-counter';
			const submitSection = form.querySelector('.voting-submit');
			if (submitSection) {
				submitSection.insertBefore(counter, submitSection.firstChild);
			}
		}

		const allVoted = votedCount === totalImages;

		counter.replaceChildren(
			allVoted
				? paragraph(
						'✓ ' +
							sprintf(
								/* translators: %d: number of images in the competition */
								_n('All %d image has been voted for.', 'All %d images have been voted for.', totalImages, 'photo-competition-manager'),
								totalImages
							),
						'vote-counter-complete'
					)
				: paragraph(
						sprintf(
							/* translators: 1: number of images voted for, 2: number of images in the competition */
							_n(
								'You have voted for %1$d of %2$d image. Please vote for all images before submitting.',
								'You have voted for %1$d of %2$d images. Please vote for all images before submitting.',
								totalImages,
								'photo-competition-manager'
							),
							votedCount,
							totalImages
						),
						'vote-counter-incomplete'
					)
		);

		// Update submit button state
		const submitButton = form.querySelector('button[type="submit"]');
		if (submitButton) {
			if (allVoted) {
				submitButton.disabled = false;
				submitButton.classList.remove('button-disabled');
			} else {
				submitButton.disabled = true;
				submitButton.classList.add('button-disabled');
			}
		}
	}

	/**
	 * Show validation error message.
	 *
	 * @param {HTMLFormElement} form The voting form.
	 */
	function showValidationError(form) {
		// Remove any existing error
		const existingError = form.querySelector('.voting-validation-error');
		if (existingError) {
			existingError.remove();
		}

		// Get count of missing votes
		const imageItems = form.querySelectorAll('.voting-image-item');
		const missingItems = form.querySelectorAll('.vote-missing');

		// Create error message
		const error = document.createElement('div');
		error.className = 'voting-validation-error error';
		error.style.cssText =
			'background: #f8d7da; border: 1px solid #f5c2c7; color: #842029; padding: 15px 20px; margin: 20px 0; border-radius: 4px; font-size: 16px;';
		const heading = paragraph('');
		heading.style.margin = '0 0 10px 0';
		const strong = document.createElement('strong');
		strong.textContent = '⚠️ ' + __('Please vote for all images before submitting.', 'photo-competition-manager');
		heading.append(strong);
		const detail = paragraph(
			sprintf(
				/* translators: 1: number of images still needing a vote, 2: number of images in the competition */
				_n(
					'You need to vote for %1$d more image out of %2$d total. Images missing votes are highlighted with a red border below.',
					'You need to vote for %1$d more images out of %2$d total. Images missing votes are highlighted with a red border below.',
					missingItems.length,
					'photo-competition-manager'
				),
				missingItems.length,
				imageItems.length
			)
		);
		detail.style.margin = '0';
		error.append(heading, detail);

		// Insert error before submit button or at top of form
		const submitSection = form.querySelector('.voting-submit');
		if (submitSection) {
			submitSection.insertBefore(error, submitSection.firstChild);
		} else {
			// Fallback: insert at top of form
			form.insertBefore(error, form.firstChild);
		}

		// Also show alert for visibility
		alert(
			sprintf(
				/* translators: %d: number of images in the competition */
				_n('Please vote for all %d image before submitting.', 'Please vote for all %d images before submitting.', imageItems.length, 'photo-competition-manager'),
				imageItems.length
			) +
				'\n\n' +
				sprintf(
					/* translators: %d: number of images still needing a vote */
					_n('You still need to vote for %d more image.', 'You still need to vote for %d more images.', missingItems.length, 'photo-competition-manager'),
					missingItems.length
				)
		);

		// Scroll to first missing vote
		const firstMissing = form.querySelector('.vote-missing');
		if (firstMissing) {
			setTimeout(() => {
				firstMissing.scrollIntoView({
					behavior: 'smooth',
					block: 'center',
				});
			}, 100);
		}
	}

	// Initialize when DOM is ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initVotingValidation);
	} else {
		initVotingValidation();
	}
})();
