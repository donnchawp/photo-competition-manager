/**
 * The voting gallery: opens the ballot's images full screen.
 */
import { __, sprintf } from '@wordpress/i18n';
import { countScores, getScore, setScore } from './ballot-scores';
import { describeWritten, setCritique, showLength } from './critiques';
import { makeDraftStatus, savesDraft } from './draft-ballot';

(function () {
	'use strict';

	// How far a finger moves across the image, in pixels, to count as a swipe.
	const SWIPE_DISTANCE = 50;

	/**
	 * Whether the page is pinched larger.
	 *
	 * @return {boolean} Whether it is.
	 */
	function isZoomed() {
		return Boolean(window.visualViewport) && window.visualViewport.scale > 1;
	}

	/**
	 * Make an element.
	 *
	 * @param {string} tag       Tag name.
	 * @param {string} className Its class.
	 * @param {string} text      Its text, if any.
	 * @return {HTMLElement} The element.
	 */
	function make(tag, className, text = '') {
		const element = document.createElement(tag);
		element.className = className;
		element.textContent = text;
		return element;
	}

	/**
	 * Make a button.
	 *
	 * @param {string}   className Its class.
	 * @param {string}   label     Its name for screen readers.
	 * @param {string}   symbol    What it shows.
	 * @param {Function} onClick   What it does.
	 * @return {HTMLButtonElement} The button.
	 */
	function makeButton(className, label, symbol, onClick) {
		const button = make('button', className, symbol);
		button.type = 'button';
		button.setAttribute('aria-label', label);
		button.addEventListener('click', onClick);
		return button;
	}

	/**
	 * Copy an image's score picker or critique box, so it can be on the page twice.
	 *
	 * The copy belongs to no form, so only the grid's is submitted.
	 *
	 * @param {Element} original The grid's picker or box.
	 * @param {string}  name     What to call the copy's controls.
	 * @return {Element} The copy. Cloning doesn't copy what's picked or typed.
	 */
	function copyControls(original, name) {
		const copy = original.cloneNode(true);
		copy.querySelectorAll('[name]').forEach((control) => {
			control.name = name;
		});
		['id', 'for', 'aria-labelledby', 'aria-describedby'].forEach((attribute) => {
			copy.querySelectorAll(`[${attribute}]`).forEach((element) => {
				element.setAttribute(attribute, `${element.getAttribute(attribute)}_gallery`);
			});
		});
		return copy;
	}

	/**
	 * Copy an image's score picker.
	 *
	 * @param {Element} original The grid's picker.
	 * @return {Element} The copy, with the same score picked.
	 */
	function copyPicker(original) {
		const copy = copyControls(original, 'voting-gallery-score');
		setScore(copy, getScore(original));
		return copy;
	}

	/**
	 * Make a ballot's images open full screen. Each category has its own ballot, so its own full-screen view.
	 *
	 * @param {HTMLFormElement} form   The voting form.
	 * @param {number}          number Which of the page's galleries it is.
	 */
	function initGallery(form, number) {
		const links = Array.from(form.querySelectorAll('.image-link'));

		const dialog = make('dialog', 'voting-gallery-view');
		const title = make('p', 'voting-gallery-title');
		const stage = make('div', 'voting-gallery-stage');
		const previous = makeButton('voting-gallery-previous', __('Previous image', 'photo-competition-manager'), '‹', () => move(-1));
		const next = makeButton('voting-gallery-next', __('Next image', 'photo-competition-manager'), '›', () => move(1));
		const count = make('p', 'voting-gallery-count');
		const score = make('div', 'voting-gallery-score');
		// Only where the grid has critique boxes.
		const critique = form.querySelector('.critique-box') ? make('div', 'voting-gallery-critique') : null;
		let current = 0;
		let touch = null;
		// Whether the picker was last used with a mouse or finger, not the keyboard.
		let pointed = false;

		title.id = `voting-gallery-title-${number}`;
		dialog.setAttribute('aria-labelledby', title.id);
		dialog.tabIndex = -1;
		// Moving to another image, or scoring one, is read out.
		title.setAttribute('aria-live', 'polite');
		count.setAttribute('aria-live', 'polite');
		dialog.append(
			title,
			count,
			makeButton('voting-gallery-close', __('Close', 'photo-competition-manager'), '×', () => dialog.close()),
			stage,
			previous,
			score,
			next
		);
		if (critique) {
			score.after(critique);
		}
		if (savesDraft(form)) {
			dialog.append(makeDraftStatus());
		}
		form.after(dialog);

		const gridItem = () => links[current].closest('.voting-image-item');
		const gridPicker = () => gridItem().querySelector('.vote-selector');

		function updateCount() {
			const { scored, total } = countScores(form);
			/* translators: 1: number of images scored, 2: number of images in the category */
			const scoredText = sprintf(__('%1$d of %2$d scored', 'photo-competition-manager'), scored, total);
			const text = [scoredText, describeWritten(form)].filter(Boolean).join(', ');
			// The same text again would be read out again, at every key.
			if (count.textContent !== text) {
				count.textContent = text;
			}
		}

		/**
		 * Show an image, and load the one after it ready for the next move.
		 *
		 * @param {number} index Which of the ballot's images.
		 */
		function show(index) {
			const link = links[index];
			current = index;
			// A new element, so the image before it doesn't stay up while this one loads.
			const image = make('img', 'voting-gallery-image');
			image.alt = link.querySelector('img').alt;
			image.src = link.href;
			stage.replaceChildren(image);
			title.textContent = image.alt;

			// Someone scoring from the keyboard stays in the picker from one image to the next. For anyone
			// else the browser's ring around the first score would make it look picked.
			const inPicker = score.contains(document.activeElement);
			score.replaceChildren(copyPicker(gridPicker()));
			if (inPicker && pointed) {
				dialog.focus();
			} else if (inPicker) {
				(score.querySelector('input:checked') || score.querySelector('input, select')).focus();
			}
			if (critique) {
				const box = copyControls(gridItem().querySelector('.critique-box'), 'voting-gallery-critique');
				critique.replaceChildren(box);
				setCritique(critique, gridItem().querySelector('.critique-box textarea').value);
			}
			updateCount();

			// aria-disabled, as disabling a button drops the focus it may have.
			previous.setAttribute('aria-disabled', String(index === 0));
			next.setAttribute('aria-disabled', String(index === links.length - 1));
			if (links[index + 1]) {
				new Image().src = links[index + 1].href;
			}
		}

		/**
		 * Show the next or previous image, if there is one.
		 *
		 * @param {number} step 1 for the next, -1 for the previous.
		 */
		function move(step) {
			if (links[current + step]) {
				show(current + step);
			}
		}

		score.addEventListener('change', () => {
			setScore(gridPicker(), getScore(score));
			// The form's own counter and submit button listen for this on the grid's controls.
			gridPicker().querySelector('input:checked, select').dispatchEvent(new Event('change', { bubbles: true }));
			updateCount();
		});

		critique?.addEventListener('input', (e) => {
			showLength(e.target);
			const box = gridItem().querySelector('.critique-box textarea');
			box.value = e.target.value;
			// The form's own counts and its draft listen for this on the grid's box.
			box.dispatchEvent(new Event('input', { bubbles: true }));
			updateCount();
		});

		score.addEventListener('pointerdown', () => {
			pointed = true;
		});
		score.addEventListener('keydown', (e) => {
			if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') {
				pointed = false;
			}
		});

		// Left and right move between images even in the picker, where they'd change the score. Up and down still do.
		// In the critique box they move through the text.
		dialog.addEventListener('keydown', (e) => {
			if (critique?.contains(e.target)) {
				return;
			}
			const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
			if (step && !e.altKey && !e.ctrlKey && !e.metaKey) {
				e.preventDefault();
				move(step);
			}
		});

		// Also fires when the browser closes the view itself, with Escape or Android's back button.
		dialog.addEventListener('close', () => {
			links[current].focus({ preventScroll: true });
			links[current].scrollIntoView({ block: 'center' });
		});

		// The stylesheet keeps sideways swipes from the browser, but that would also stop a zoomed image being dragged sideways.
		if (window.visualViewport) {
			window.visualViewport.addEventListener('resize', () => stage.classList.toggle('is-zoomed', isZoomed()));
		}

		stage.addEventListener(
			'touchstart',
			(e) => {
				// Two fingers pinch, and one moves around an image already zoomed in on.
				touch = e.touches.length === 1 && !isZoomed() ? e.touches[0] : null;
			},
			{ passive: true }
		);
		stage.addEventListener('touchend', (e) => {
			if (!touch) {
				return;
			}
			const x = e.changedTouches[0].clientX - touch.clientX;
			const y = e.changedTouches[0].clientY - touch.clientY;
			touch = null;
			if (Math.abs(x) >= SWIPE_DISTANCE && Math.abs(x) > Math.abs(y)) {
				move(x < 0 ? 1 : -1);
			}
		});

		links.forEach((link, index) => {
			link.addEventListener('click', (e) => {
				// Ctrl, Cmd and Shift still open a tab or window.
				if (e.ctrlKey || e.metaKey || e.shiftKey) {
					return;
				}
				e.preventDefault();
				show(index);
				dialog.showModal();
				dialog.focus();
			});
		});
	}

	function initGalleries() {
		// A browser without modal dialogs follows the links, which open the images in a new tab.
		if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) {
			return;
		}
		document.querySelectorAll('.voting-form.voting-gallery').forEach(initGallery);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initGalleries);
	} else {
		initGalleries();
	}
})();
