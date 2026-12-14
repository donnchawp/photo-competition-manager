/**
 * Saves a judge's scores and critiques to their draft ballot as they work, so they can stop
 * and carry on later on any device. A draft counts for nothing until they
 * submit. Members' ballots aren't saved until they're submitted.
 */
import { __, sprintf } from '@wordpress/i18n';
import { getScore } from './ballot-scores';
import { getCritique } from './critiques';
import { post } from './post';

// How long after a change to save it, and after a failed save to try again, in milliseconds.
const PAUSE = 1000;
const RETRY = 10000;

// How long to let a save take before it counts as failed, in milliseconds.
const TIMEOUT = 15000;

// Refusals of one score or critique. Any other is of the whole ballot.
const SINGLE_REFUSALS = ['not_on_ballot', 'invalid_score', 'critique_too_long', 'critiques_off'];

// Each judge's form => its scores and critiques not saved yet.
const drafts = new WeakMap();

/**
 * Whether the form's scores and critiques are saved as the voter works: a judge's are.
 *
 * @param {HTMLFormElement} form The voting form.
 * @return {boolean} Whether they are.
 */
export function savesDraft(form) {
	return Boolean(form.dataset.draftUrl);
}

/**
 * Whether the form has changes the server hasn't saved yet.
 *
 * @param {HTMLFormElement} form The voting form.
 * @return {boolean} Whether it does.
 */
export function hasUnsavedChanges(form) {
	return drafts.get(form).size > 0;
}

/**
 * Make the element that says whether the judge's changes are saved.
 *
 * Every one next to or in the form is kept up to date.
 *
 * @return {HTMLElement} The element, empty until something is shown.
 */
export function makeDraftStatus() {
	const status = document.createElement('p');
	status.className = 'draft-status';
	status.setAttribute('role', 'status');
	return status;
}

/**
 * Save one score or critique to the judge's draft.
 *
 * @param {HTMLFormElement} form  The voting form.
 * @param {string}          field What it is: score or critique.
 * @param {string}          image Image ID.
 * @param {string}          value The score or critique, or '' when it was cleared.
 * @return {Promise<{saved?: boolean, refusal?: {code: string, message: string}}>} Whether it was saved, or why it was refused. Neither if the save failed.
 */
async function save(form, field, image, value) {
	const { data, refusal } = await post(
		form.dataset.draftUrl,
		{ judge: form.dataset.judge, category: form.elements.category.value, image, [field]: value },
		TIMEOUT
	);
	return { saved: data?.saved, refusal };
}

/**
 * Start saving a judge's scores and critiques as they change.
 *
 * @param {HTMLFormElement} form The voting form.
 */
export function startSavingDraft(form) {
	// Each change by its field and image, so an image's score and critique are saved apart.
	const unsaved = new Map();
	// Field => image ID => the scores or critiques the server may have from this page. Submitted with
	// the ballot, so the server can tell when another device has changed one since.
	const seenInputs = { score: form.elements.draft_seen, critique: form.elements.critiques_seen };
	const seen = {
		score: JSON.parse(seenInputs.score.value),
		critique: seenInputs.critique ? JSON.parse(seenInputs.critique.value) : {},
	};
	let timer = null;
	let saving = false;

	drafts.set(form, unsaved);

	form.querySelector('.voting-submit').before(makeDraftStatus());

	// The voting gallery's full-screen view has its own status, next to the form.
	function show(text, failed = false) {
		form.parentElement.querySelectorAll('.draft-status').forEach((element) => {
			// The same text again would be read out again, at every key.
			if (element.textContent !== text) {
				element.textContent = text;
			}
			element.classList.toggle('is-unsaved', failed);
		});
	}

	function saveAfter(delay) {
		clearTimeout(timer);
		timer = setTimeout(saveAll, delay);
	}

	function setSeen(field, image, values) {
		seen[field][image] = Array.from(new Set(values));
		seenInputs[field].value = JSON.stringify(seen[field]);
	}

	/**
	 * Save a changed score or critique as it is now.
	 *
	 * @param {string} key Its key in unsaved.
	 * @return {Promise<{problem: string, stop: boolean}>} Why it wasn't saved, or '', and whether the others won't be either.
	 */
	async function saveChange(key) {
		const { field, image, value } = unsaved.get(key);
		// Until the server answers, it may have this one or the one before.
		setSeen(field, image, [...(seen[field][image] || ['']), value]);

		const { saved, refusal } = await save(form, field, image, value);
		if (refusal) {
			return {
				/* translators: %s: why a score or critique wasn't saved */
				problem: sprintf(__('Not saved. %s', 'photo-competition-manager'), refusal.message),
				stop: !SINGLE_REFUSALS.includes(refusal.code),
			};
		}
		if (!saved) {
			saveAfter(RETRY);
			return { problem: __('Not saved, check your connection', 'photo-competition-manager'), stop: true };
		}

		setSeen(field, image, [value]);
		if (unsaved.get(key)?.value === value) {
			unsaved.delete(key);
		}
		return { problem: '', stop: false };
	}

	function showResult(problem) {
		if (problem) {
			show(problem, true);
		} else if (unsaved.size === 0) {
			show(__('Saved', 'photo-competition-manager'));
		}
	}

	// One at a time, so an older score or critique can't arrive after its newer one.
	async function saveAll() {
		clearTimeout(timer);
		timer = null;

		if (saving) {
			saveAfter(PAUSE);
			return;
		}

		saving = true;
		let problem = '';
		for (const key of Array.from(unsaved.keys())) {
			// Saved meanwhile, when the page was hidden.
			if (!unsaved.has(key)) {
				continue;
			}
			const result = await saveChange(key);
			problem = result.problem || problem;
			if (result.stop) {
				break;
			}
		}
		saving = false;
		showResult(problem);
	}

	// All at once, because the page may not live to send a second one.
	async function saveAllNow() {
		clearTimeout(timer);
		timer = null;

		const results = await Promise.all(Array.from(unsaved.keys(), saveChange));
		showResult(results.map(({ problem }) => problem).find(Boolean));
	}

	function changed(field, item) {
		const image = item.dataset.imageId;
		unsaved.set(`${field} ${image}`, { field, image, value: field === 'score' ? getScore(item) : getCritique(item) });
		show(__('Saving…', 'photo-competition-manager'));
		saveAfter(PAUSE);
	}

	show(
		seenInputs.critique
			? __('Your scores and critiques are saved as you go. You can stop and open your link again later, on any device.', 'photo-competition-manager')
			: __('Your scores are saved as you go. You can stop and open your link again later, on any device.', 'photo-competition-manager')
	);

	form.addEventListener('change', (e) => {
		if (e.target.closest('.vote-selector')) {
			changed('score', e.target.closest('.voting-image-item'));
		}
	});
	form.addEventListener('input', (e) => {
		if (e.target.closest('.critique-box')) {
			changed('critique', e.target.closest('.voting-image-item'));
		}
	});

	// A phone that's locked or switched to another app may never run the timer, or the rest of a
	// save. Neither means nothing to save, or only refused changes, which wait for another change.
	document.addEventListener('visibilitychange', () => {
		if (document.visibilityState === 'hidden' && (timer || saving)) {
			saveAllNow();
		}
	});

	// A refused ballot comes back with the scores and critiques posted, which the draft may not have.
	const draft = JSON.parse(form.dataset.draft);
	form.querySelectorAll('.voting-image-item').forEach((item) => {
		const score = getScore(item);
		if (score !== '' && score !== String(draft[item.dataset.imageId])) {
			changed('score', item);
		}
		if (seenInputs.critique && getCritique(item) !== (seen.critique[item.dataset.imageId] || [''])[0]) {
			changed('critique', item);
		}
	});
}
