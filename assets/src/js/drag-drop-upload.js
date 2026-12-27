/**
 * Drag and drop bulk upload functionality.
 *
 * @package PhotoCompetitionManager
 */

import { __, _n, sprintf } from '@wordpress/i18n';

class DragDropUpload {
	constructor(config) {
		this.token = config.token;
		this.apiUrl = config.apiUrl;
		// A copy, since the uploader counts down each category's remaining quota as images go in.
		this.quotas = Object.fromEntries(
			Object.entries(config.quotas).map(([slug, quota]) => [slug, { ...quota }])
		);
		// The page sends a quota only for the categories with room left, so a full one is never offered.
		this.categories = config.categories.filter((cat) => cat.slug in this.quotas);
		this.maxFileSize = config.maxFileSize || 10 * 1024 * 1024; // 10MB default
		this.allowedFormats = config.allowedFormats || ['jpg', 'jpeg', 'png'];
		// In an interclub competition each image names its photographer and may be a substitute.
		this.interclub = config.interclub || { enabled: false, substitutes: 0 };
		this.selectedFiles = [];
		// True while a batch is being sent, when Upload All stays off so no image is sent twice.
		this.uploading = false;

		this.init();
	}

	init() {
		this.dropZone = document.querySelector('.photo-comp-drag-drop-zone');
		this.fileInput = document.querySelector('#batch-file-input');
		this.previewGrid = document.querySelector('.photo-comp-preview-grid');
		this.uploadButton = document.querySelector('.photo-comp-upload-all-btn');
		this.progressSection = document.querySelector('.photo-comp-upload-progress');
		// A live region already in the page, so screen readers announce what's written into it.
		this.statusRegion = document.querySelector('.photo-comp-upload-status');

		if (!this.dropZone || !this.fileInput || !this.previewGrid) {
			return;
		}

		// A copy of the page cached before the region was added: make one, so messages still show.
		if (!this.statusRegion) {
			this.statusRegion = document.createElement('div');
			this.statusRegion.className = 'photo-comp-upload-status';
			this.statusRegion.setAttribute('role', 'status');
			this.statusRegion.setAttribute('aria-atomic', 'false');
			this.progressSection.before(this.statusRegion);
		}

		this.bindEvents();
	}

	bindEvents() {
		// Prevent default drag and drop behavior on the entire document.
		document.addEventListener('dragover', (e) => {
			e.preventDefault();
			e.stopPropagation();
		});

		document.addEventListener('drop', (e) => {
			e.preventDefault();
			e.stopPropagation();
		});

		// Drag and drop events on drop zone.
		this.dropZone.addEventListener('dragover', (e) => this.handleDragOver(e));
		this.dropZone.addEventListener('dragleave', (e) => this.handleDragLeave(e));
		this.dropZone.addEventListener('drop', (e) => this.handleDrop(e));
		this.dropZone.addEventListener('click', () => this.fileInput.click());

		// File input change.
		this.fileInput.addEventListener('change', (e) => this.handleFileSelect(e));

		// Upload all button.
		if (this.uploadButton) {
			this.uploadButton.addEventListener('click', () => this.uploadAll());
		}
	}

	handleDragOver(e) {
		e.preventDefault();
		e.stopPropagation();
		this.dropZone.classList.add('drag-over');
	}

	handleDragLeave(e) {
		e.preventDefault();
		e.stopPropagation();
		this.dropZone.classList.remove('drag-over');
	}

	handleDrop(e) {
		e.preventDefault();
		e.stopPropagation();
		this.dropZone.classList.remove('drag-over');

		const files = Array.from(e.dataTransfer.files);
		this.addFiles(files);
	}

	handleFileSelect(e) {
		const files = Array.from(e.target.files);
		// Browsers don't fire change when the same file is picked twice in a row, so clear the input for the next pick.
		e.target.value = '';
		this.addFiles(files);
	}

	addFiles(files) {
		const validFiles = files.filter((file) => this.validateFile(file));

		if (validFiles.length === 0) {
			this.showError(__('No valid image files selected.', 'photo-competition-manager'));
			return;
		}

		// Every selected image takes a place, whatever its category, so an over-full category can't hide one.
		const totalRemaining = Object.values(this.quotas).reduce((sum, quota) => sum + quota.remaining, 0);
		const availableSlots = totalRemaining - this.selectedFiles.length;

		if (availableSlots <= 0) {
			this.showError(__('All category quotas are full. Cannot add more files.', 'photo-competition-manager'));
			return;
		}

		// Limit files to available quota slots.
		const filesToAdd = validFiles.slice(0, availableSlots);
		const rejectedCount = validFiles.length - filesToAdd.length;

		if (rejectedCount > 0) {
			const added = sprintf(
				/* translators: %d: number of files added. */
				_n('Only %d file added.', 'Only %d files added.', filesToAdd.length, 'photo-competition-manager'),
				filesToAdd.length
			);
			const rejected = sprintf(
				/* translators: %d: number of files turned away. */
				_n('%d file rejected due to quota limits.', '%d files rejected due to quota limits.', rejectedCount, 'photo-competition-manager'),
				rejectedCount
			);
			this.showError(`${added} ${rejected}`);
		}

		filesToAdd.forEach((file) => {
			const fileId = this.generateFileId();
			const fileData = {
				id: fileId,
				file: file,
				category: '',
				preview: null,
				photographer: '',
				substitute: false,
			};

			this.selectedFiles.push(fileData);
			this.createPreview(fileData);
		});

		this.updateUI();
	}

	getEffectiveRemainingQuota(categorySlug) {
		// Get remaining quota for a category, accounting for already-assigned files.
		const quota = this.quotas[categorySlug];
		if (!quota) {
			return 0;
		}

		const assignedCount = this.selectedFiles.filter((f) => f.category === categorySlug).length;
		return Math.max(0, quota.remaining - assignedCount);
	}

	getAvailableCategories() {
		// Get categories that still have quota available (accounting for assigned files).
		return this.categories.filter((cat) => {
			return this.getEffectiveRemainingQuota(cat.slug) > 0;
		});
	}

	getAvailableCategoriesForFile(fileData) {
		// Get categories available for a specific file.
		// Rules:
		// 1. If file is already assigned: show ALL categories (allow swapping)
		// 2. If file is unassigned: only show categories with remaining quota

		if (fileData.category) {
			// File is assigned - allow swapping to ANY category
			return this.categories.slice(); // Return copy of all categories
		} else {
			// File is unassigned - only show categories with quota
			return this.getAvailableCategories();
		}
	}

	validateFile(file) {
		// Check if it's an image.
		if (!file.type.startsWith('image/')) {
			return false;
		}

		// Check file extension.
		const ext = file.name.split('.').pop().toLowerCase();
		if (!this.allowedFormats.includes(ext)) {
			return false;
		}

		// Check file size.
		if (file.size > this.maxFileSize) {
			this.showError(
				sprintf(
					/* translators: 1: file name, 2: maximum file size, such as "5 MB". */
					__('%1$s is too large. Maximum file size is %2$s.', 'photo-competition-manager'),
					file.name,
					this.formatFileSize(this.maxFileSize)
				)
			);
			return false;
		}

		return true;
	}

	createPreview(fileData) {
		const reader = new FileReader();

		reader.onload = (e) => {
			fileData.preview = e.target.result;
			this.renderPreviewItem(fileData);
		};

		reader.readAsDataURL(fileData.file);
	}

	renderPreviewItem(fileData) {
		const item = document.createElement('div');
		item.className = 'photo-comp-preview-item';
		item.dataset.fileId = fileData.id;

		const img = document.createElement('img');
		img.src = fileData.preview;
		img.alt = fileData.file.name;

		const controls = document.createElement('div');
		controls.className = 'photo-comp-preview-controls';

		const categorySelect = this.createCategorySelect(fileData);
		const removeButton = this.createRemoveButton(fileData);
		const fileInfo = document.createElement('div');
		fileInfo.className = 'photo-comp-file-info';
		fileInfo.textContent = this.formatFileSize(fileData.file.size);

		controls.appendChild(categorySelect);
		if (this.interclub.enabled) {
			controls.appendChild(this.createInterclubFields(fileData));
		}
		controls.appendChild(fileInfo);
		controls.appendChild(removeButton);

		item.appendChild(img);
		item.appendChild(controls);

		this.previewGrid.appendChild(item);
	}

	/**
	 * Build an image's photographer field, and its substitute box when the panel takes substitutes.
	 *
	 * @param {Object} fileData The selected file.
	 * @return {HTMLElement} The fields.
	 */
	createInterclubFields(fileData) {
		const container = document.createElement('div');
		container.className = 'photo-comp-interclub-fields';

		const nameLabel = document.createElement('label');
		nameLabel.append(__('Photographer:', 'photo-competition-manager'), ' ');
		const nameInput = document.createElement('input');
		nameInput.type = 'text';
		nameInput.className = 'photo-comp-photographer-input';
		nameInput.maxLength = 191;
		nameInput.required = true;
		nameInput.addEventListener('input', (e) => {
			fileData.photographer = e.target.value.trim();
			this.updateUploadButton();
		});
		nameLabel.appendChild(nameInput);
		container.appendChild(nameLabel);

		if (this.interclub.substitutes > 0) {
			const substituteLabel = document.createElement('label');
			const checkbox = document.createElement('input');
			checkbox.type = 'checkbox';
			checkbox.className = 'photo-comp-substitute-checkbox';
			checkbox.addEventListener('change', (e) => {
				fileData.substitute = e.target.checked;
				this.updateUploadButton();
				this.updateQuotaWarning();
			});
			substituteLabel.append(checkbox, ' ', __('Substitute', 'photo-competition-manager'));
			container.appendChild(substituteLabel);
		}

		return container;
	}

	createCategorySelect(fileData) {
		const container = document.createElement('div');
		container.className = 'photo-comp-category-select-container';

		// Get available categories for this specific file (includes its current category even if exhausted).
		const availableCategories = this.getAvailableCategoriesForFile(fileData);

		// If only one category is available, auto-select it and show as text.
		if (availableCategories.length === 1) {
			const cat = availableCategories[0];

			// Auto-assign the category.
			fileData.category = cat.slug;

			// Display as text instead of dropdown.
			container.appendChild(this.createCategoryLabel(cat));

			// Trigger update since we auto-assigned.
			this.updateUploadButton();
			this.updateQuotaWarning();

			return container;
		}

		// Multiple categories available - show dropdown.
		const select = document.createElement('select');
		select.className = 'photo-comp-category-select';
		select.dataset.fileId = fileData.id;

		this.fillCategoryOptions(select, availableCategories);

		select.addEventListener('change', (e) => {
			fileData.category = e.target.value;
			this.updateUploadButton();
			this.updateQuotaWarning();
			this.refreshCategorySelects();
		});

		container.appendChild(select);
		return container;
	}

	/**
	 * Build the text shown in place of the dropdown when only one category fits.
	 *
	 * The label is added as text, so a category label with HTML in it shows as written.
	 *
	 * @param {Object} cat The category.
	 * @return {HTMLElement} The label.
	 */
	createCategoryLabel(cat) {
		const categoryLabel = document.createElement('div');
		categoryLabel.className = 'photo-comp-category-label';

		const heading = document.createElement('strong');
		heading.textContent = __('Category:', 'photo-competition-manager');
		categoryLabel.append(heading, ` ${cat.label}`);

		const remaining = this.remainingText(cat);
		if (remaining) {
			const small = document.createElement('small');
			small.textContent = remaining;
			categoryLabel.append(' ', small);
		}

		return categoryLabel;
	}

	/**
	 * Replace a dropdown's options with a prompt and the given categories.
	 *
	 * @param {HTMLSelectElement} select     The dropdown.
	 * @param {Object[]}          categories The categories to offer.
	 */
	fillCategoryOptions(select, categories) {
		select.replaceChildren();

		const defaultOption = document.createElement('option');
		defaultOption.value = '';
		defaultOption.textContent = __('-- Select Category --', 'photo-competition-manager');
		select.appendChild(defaultOption);

		categories.forEach((cat) => {
			const option = document.createElement('option');
			option.value = cat.slug;
			const remaining = this.remainingText(cat);
			option.textContent = remaining ? `${cat.label} ${remaining}` : cat.label;
			select.appendChild(option);
		});
	}

	/**
	 * How many more images a category takes, such as "(2 remaining)".
	 *
	 * Left out for a category that takes only one image.
	 *
	 * @param {Object} cat The category.
	 * @return {string} The text, or an empty string.
	 */
	remainingText(cat) {
		if (this.quotas[cat.slug].quota <= 1 && !(this.interclub.substitutes > 0)) {
			return '';
		}

		const remaining = this.getEffectiveRemainingQuota(cat.slug);
		return sprintf(
			/* translators: %d: number of images the category still takes. */
			_n('(%d remaining)', '(%d remaining)', remaining, 'photo-competition-manager'),
			remaining
		);
	}

	refreshCategorySelects() {
		// Refresh all category selects/labels to reflect current quota availability.
		this.selectedFiles.forEach((fileData) => {
			const item = this.previewGrid.querySelector(`[data-file-id="${fileData.id}"]`);
			// Rebuilding a locked image's control would unlock it.
			if (!item || fileData.locked) {
				return;
			}

			const controlsDiv = item.querySelector('.photo-comp-preview-controls');
			if (!controlsDiv) {
				return;
			}

			// Get the current category select container.
			const existingContainer = controlsDiv.querySelector('.photo-comp-category-select-container');
			if (!existingContainer) {
				return;
			}

			// Get available categories for this specific file (includes current category even if exhausted).
			const availableCategories = this.getAvailableCategoriesForFile(fileData);

			if (availableCategories.length === 0) {
				return;
			}

			// A dropdown that still has a choice to offer keeps its place; its options are refreshed below.
			const existingSelect = existingContainer.querySelector('select');
			if (existingSelect && availableCategories.length > 1) {
				return;
			}

			// Otherwise rebuild it: a label when one category fits (auto-assigned), a dropdown when several do.
			existingContainer.replaceWith(this.createCategorySelect(fileData));
		});

		// Fill the dropdowns last, so their counts include every file given its only category above.
		this.selectedFiles.forEach((fileData) => {
			const select = this.previewGrid.querySelector(`select[data-file-id="${fileData.id}"]`);
			const availableCategories = this.getAvailableCategoriesForFile(fileData);
			if (!select || availableCategories.length < 2) {
				return;
			}

			this.fillCategoryOptions(select, availableCategories);
			select.value = fileData.category;
		});

		this.updateUploadButton();
	}

	updateQuotaWarning() {
		// Remove existing warning.
		const existingWarning = document.querySelector('.photo-comp-quota-warning');
		if (existingWarning) {
			existingWarning.remove();
		}

		const problem = this.quotaProblem();
		if (problem) {
			const warning = document.createElement('div');
			warning.className = 'photo-comp-quota-warning';
			warning.textContent = problem;
			this.previewGrid.parentNode.insertBefore(warning, this.previewGrid);
		}
	}

	createRemoveButton(fileData) {
		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'photo-comp-remove-btn';
		button.textContent = __('Remove', 'photo-competition-manager');
		button.setAttribute(
			'aria-label',
			sprintf(
				/* translators: %s: file name. */
				__('Remove %s', 'photo-competition-manager'),
				fileData.file.name
			)
		);

		button.addEventListener('click', () => {
			this.removeFile(fileData.id);
		});

		return button;
	}

	removeFile(fileId) {
		this.selectedFiles = this.selectedFiles.filter((f) => f.id !== fileId);

		const item = this.previewGrid.querySelector(`[data-file-id="${fileId}"]`);
		if (item) {
			item.remove();
		}

		this.updateUI();
		this.refreshCategorySelects();
	}

	updateUI() {
		if (this.selectedFiles.length === 0) {
			this.dropZone.classList.remove('has-files');
			this.previewGrid.style.display = 'none';
			if (this.uploadButton) {
				this.uploadButton.style.display = 'none';
			}
		} else {
			this.dropZone.classList.add('has-files');
			this.previewGrid.style.display = 'grid';
			if (this.uploadButton) {
				this.uploadButton.style.display = 'block';
			}
		}

		this.updateUploadButton();
		this.updateQuotaWarning();
	}

	updateUploadButton() {
		if (!this.uploadButton) {
			return;
		}

		const allCategoriesAssigned = this.selectedFiles.every((f) => f.category !== '');
		const allPhotographersNamed = !this.interclub.enabled || this.selectedFiles.every((f) => f.photographer !== '');
		const quotaValid = this.validateQuotas();

		const ready = this.selectedFiles.length > 0 && allCategoriesAssigned && allPhotographersNamed && quotaValid;

		this.uploadButton.disabled = this.uploading || !ready;
	}

	validateQuotas() {
		return this.quotaProblem() === '';
	}

	/**
	 * What's wrong with the selection's categories, if anything.
	 *
	 * @return {string} The warning to show, or an empty string.
	 */
	quotaProblem() {
		const tooMany = __(
			'Warning: You have assigned more images to a category than your remaining quota allows. Please adjust your selections.',
			'photo-competition-manager'
		);

		// Count files per category, and in an interclub panel its entries and substitutes apart.
		const counts = {};
		this.selectedFiles.forEach((fileData) => {
			if (fileData.category) {
				const count = (counts[fileData.category] ||= { all: 0, entered: 0, substitutes: 0 });
				++count.all;
				++count[fileData.substitute ? 'substitutes' : 'entered'];
			}
		});

		for (const [category, count] of Object.entries(counts)) {
			const quota = this.quotas[category];
			if (!quota || count.all > quota.remaining) {
				return tooMany;
			}

			if (!this.interclub.enabled) {
				continue;
			}

			const label = this.categories.find((cat) => cat.slug === category)?.label ?? category;

			if (count.entered > quota.entered_remaining) {
				// The images fit the category, so the extra entries fit as substitutes.
				const extra = count.entered - quota.entered_remaining;
				const chosen =
					0 === quota.entered_remaining
						? sprintf(
								/* translators: 1: entries chosen, 2: category label. */
								_n(
									"You've chosen %1$d %2$s entry, but the panel already has all its entries.",
									"You've chosen %1$d %2$s entries, but the panel already has all its entries.",
									count.entered,
									'photo-competition-manager'
								),
								count.entered,
								label
						  )
						: sprintf(
								/* translators: 1: entries chosen, 2: category label, 3: entries the panel still takes. */
								_n(
									"You've chosen %1$d %2$s entry, but the panel has room for %3$d more.",
									"You've chosen %1$d %2$s entries, but the panel has room for %3$d more.",
									count.entered,
									'photo-competition-manager'
								),
								count.entered,
								label,
								quota.entered_remaining
						  );

				return [
					chosen,
					sprintf(
						/* translators: %d: entries to make substitutes. */
						_n('Tick Substitute on %d image.', 'Tick Substitute on %d images.', extra, 'photo-competition-manager'),
						extra
					),
				].join(' ');
			}

			if (count.substitutes > quota.substitutes_remaining) {
				// The images fit the category, so the extra substitutes fit as entries.
				const extra = count.substitutes - quota.substitutes_remaining;

				return [
					sprintf(
						/* translators: 1: images ticked as substitutes, 2: category label, 3: substitutes the panel still takes. */
						_n(
							"You've ticked %1$d %2$s image as a substitute, but the panel has room for %3$d more.",
							"You've ticked %1$d %2$s images as substitutes, but the panel has room for %3$d more.",
							count.substitutes,
							'photo-competition-manager'
						),
						count.substitutes,
						label,
						quota.substitutes_remaining
					),
					sprintf(
						/* translators: %d: substitutes to enter instead. */
						_n(
							'Untick Substitute on %d image to enter it.',
							'Untick Substitute on %d images to enter them.',
							extra,
							'photo-competition-manager'
						),
						extra
					),
				].join(' ');
			}
		}

		return '';
	}

	async uploadAll() {
		if (this.selectedFiles.length === 0) {
			return;
		}

		this.uploading = true;
		this.updateUploadButton();
		this.uploadButton.textContent = __('Uploading...', 'photo-competition-manager');

		// Show progress section with progress bar.
		this.progressSection.style.display = 'block';
		const status = document.createElement('p');
		status.textContent = sprintf(
			/* translators: %d: number of images being uploaded. */
			_n('Uploading %d image...', 'Uploading %d images...', this.selectedFiles.length, 'photo-competition-manager'),
			this.selectedFiles.length
		);

		const barContainer = document.createElement('div');
		barContainer.className = 'photo-comp-progress-bar-container';
		const bar = document.createElement('div');
		bar.className = 'photo-comp-progress-bar';
		bar.id = 'upload-progress-bar';
		const barText = document.createElement('div');
		barText.className = 'photo-comp-progress-text';
		barText.id = 'upload-progress-text';
		barText.textContent = '0%';
		barContainer.append(bar, barText);

		this.progressSection.replaceChildren(status, barContainer);
		// Only the last batch's summary goes; a message shown just before stays for its few seconds.
		this.statusRegion.querySelector(':scope > p')?.remove();

		// One image per request, so no request is bigger than PHP's post_max_size allows.
		const files = this.selectedFiles.slice();
		const results = [];
		const entered = [];
		let removed = 0;

		for (const [index, fileData] of files.entries()) {
			// The member took it out while it waited its turn.
			if (!this.selectedFiles.includes(fileData)) {
				removed += 1;
				continue;
			}

			this.setLocked(fileData, true);
			const result = await this.uploadOne(fileData, (sent) => {
				this.updateProgressBar(Math.round(((index + sent) / files.length) * 100));
			});
			if (!result.success) {
				this.setLocked(fileData, false);
			}

			// The link or session was refused, so the rest would be too: say why once and stop.
			if (result.refused) {
				results.push({ success: false, error: result.error });
				break;
			}

			if (result.success) {
				entered.push(fileData);
				results.push(result);
			} else {
				results.push({
					success: false,
					error: sprintf(
						/* translators: 1: file name, 2: why the upload failed. */
						__('%1$s: %2$s', 'photo-competition-manager'),
						fileData.file.name,
						result.error
					),
				});
			}

			this.updateProgressBar(Math.round(((index + 1) / files.length) * 100));
		}

		// The images that went in are entries now, so they leave the selection and use up their quota.
		// Upload All can then only send the images that didn't go in.
		entered.forEach((fileData) => {
			const quota = this.quotas[fileData.category];
			quota.remaining -= 1;
			const kind = fileData.substitute ? 'substitutes_remaining' : 'entered_remaining';
			if (typeof quota[kind] === 'number') {
				quota[kind] -= 1;
			}
			this.removeFile(fileData.id);
		});
		this.uploading = false;
		this.uploadButton.textContent = __('Upload All', 'photo-competition-manager');
		this.updateUI();

		this.showResults(results, files.length - removed);
	}

	/**
	 * Lock or unlock an image's controls.
	 *
	 * An image is locked once it's being sent, because removing it or changing
	 * its category then couldn't change what's entered.
	 *
	 * @param {Object}  fileData The selected file.
	 * @param {boolean} locked   Whether to lock it.
	 */
	setLocked(fileData, locked) {
		fileData.locked = locked;
		this.previewGrid
			.querySelectorAll(`[data-file-id="${fileData.id}"] :is(select, input, button)`)
			.forEach((control) => {
				control.disabled = locked;
			});

		// Its category control wasn't rebuilt while it was locked.
		if (!locked) {
			this.refreshCategorySelects();
		}
	}

	/**
	 * Upload one image to the batch endpoint.
	 *
	 * A 401, 403 or 404 refuses the whole upload (a bad link, an expired
	 * session, a missing competition), so the result says it's refused.
	 *
	 * @param {Object}   fileData   The selected file and its category.
	 * @param {Function} onProgress Called with the fraction of this image sent so far, 0 to 1.
	 * @return {Promise<Object>} Resolves to { success: true } or { success: false, error, refused }.
	 */
	uploadOne(fileData, onProgress) {
		const formData = new FormData();
		formData.append('file_0', fileData.file);
		formData.append('assignments[file_0]', fileData.category);
		if (this.interclub.enabled) {
			formData.append('photographers[file_0]', fileData.photographer);
			formData.append('substitutes[file_0]', fileData.substitute ? '1' : '');
		}

		return new Promise((resolve) => {
			const xhr = new XMLHttpRequest();

			xhr.upload.addEventListener('progress', (event) => {
				if (event.lengthComputable && event.total > 0) {
					onProgress(event.loaded / event.total);
				}
			});

			xhr.addEventListener('load', () => {
				let data = null;
				try {
					data = JSON.parse(xhr.responseText);
				} catch (error) {
					// Not JSON: a web server in front of WordPress answered, such as nginx refusing a big body.
				}

				if (xhr.status >= 200 && xhr.status < 300 && data && data.results && data.results.file_0) {
					resolve(data.results.file_0);
					return;
				}

				let error = (data && data.message) || __('Upload failed. Please try again.', 'photo-competition-manager');
				if (xhr.status === 413 && !(data && data.message)) {
					error = __('That image is too big. Check the size limit under the upload form.', 'photo-competition-manager');
				}

				resolve({ success: false, error, refused: [401, 403, 404].includes(xhr.status) });
			});

			xhr.addEventListener('error', () => {
				resolve({
					success: false,
					error: __('Network error. Please check your connection and try again.', 'photo-competition-manager'),
				});
			});

			xhr.addEventListener('abort', () => {
				resolve({ success: false, error: __('Upload cancelled.', 'photo-competition-manager') });
			});

			xhr.open(
				'POST',
				`${this.apiUrl}photo-comp/v1/upload/batch?token=${encodeURIComponent(this.token)}`
			);
			xhr.setRequestHeader('X-WP-Nonce', window.photoCompUpload?.nonce || '');
			xhr.send(formData);
		});
	}

	updateProgressBar(percent) {
		const progressBar = document.getElementById('upload-progress-bar');
		const progressText = document.getElementById('upload-progress-text');

		if (progressBar) {
			progressBar.style.width = `${percent}%`;
		}

		if (progressText) {
			progressText.textContent = `${percent}%`;
		}
	}

	/**
	 * Show how each upload went.
	 *
	 * The summary is styled as a success only when every image went in, as a
	 * notice when some did, and as an error when none did. It's announced
	 * through the page's live region, and takes focus when anything failed.
	 *
	 * When every image went in and none was added meanwhile, the page reloads to
	 * show the new entries. Otherwise there's a button to reload, so the member
	 * can see which images to fix, or send the ones they added, first.
	 *
	 * @param {Object[]} results One { success, error } per image sent, or one error for a refused upload.
	 * @param {number}   total   How many images the batch had, less any removed before their turn.
	 */
	showResults(results, total) {
		const failures = results.filter((result) => !result.success);
		const successCount = results.length - failures.length;
		const failedCount = total - successCount;

		let message = successCount > 0
			? sprintf(
				/* translators: %d: number of images uploaded. */
				_n('Successfully uploaded %d image.', 'Successfully uploaded %d images.', successCount, 'photo-competition-manager'),
				successCount
			)
			: __('No images were uploaded.', 'photo-competition-manager');
		if (failedCount > 0) {
			message += ' ' + sprintf(
				/* translators: %d: number of images that failed to upload. */
				_n('%d upload failed.', '%d uploads failed.', failedCount, 'photo-competition-manager'),
				failedCount
			);
		}

		const summary = document.createElement('p');
		if (failedCount === 0) {
			summary.className = 'success';
		} else {
			summary.className = successCount > 0 ? 'notice' : 'error';
		}
		summary.textContent = message;
		// Above any message still showing, which removes itself after a few seconds.
		this.statusRegion.prepend(summary);

		// The progress box holds only the failures from here on, so it's hidden when there are none.
		// A refused upload always adds a failure, so failures is empty exactly when failedCount is 0.
		if (failedCount > 0) {
			const errorList = document.createElement('ul');
			errorList.className = 'photo-comp-error-list';

			failures.forEach((result) => {
				const li = document.createElement('li');
				li.textContent = result.error;
				errorList.appendChild(li);
			});

			this.progressSection.replaceChildren(errorList);
			this.progressSection.style.display = 'block';

			// Take keyboard users to the summary, so the failures listed under it come next.
			summary.tabIndex = -1;
			summary.focus();
		} else {
			this.progressSection.replaceChildren();
			this.progressSection.style.display = 'none';
		}

		if (successCount === 0) {
			return;
		}

		// Everything went in and nothing is left to send: reload to show the new entries once the message has been seen.
		if (failedCount === 0 && this.selectedFiles.length === 0) {
			setTimeout(() => this.reloadOrOffer(), 2000);
			return;
		}

		// A reload would lose the images still selected and any failures listed, so leave it to the member.
		this.offerReload();
	}

	/**
	 * Reload the page to show the new entries, unless the member has picked more images since.
	 */
	reloadOrOffer() {
		// The batch that's uploading shows its own results when it ends.
		if (this.uploading) {
			return;
		}

		if (this.selectedFiles.length > 0) {
			this.offerReload();
			return;
		}

		window.location.reload();
	}

	/**
	 * Show a button that reloads the page.
	 */
	offerReload() {
		// A second batch may have shown one already.
		this.progressSection.querySelector('.photo-comp-refresh-btn')?.remove();

		const refreshButton = document.createElement('button');
		refreshButton.type = 'button';
		refreshButton.className = 'photo-comp-refresh-btn';
		refreshButton.textContent = __('Show my entries', 'photo-competition-manager');
		refreshButton.addEventListener('click', () => window.location.reload());
		this.progressSection.appendChild(refreshButton);
		this.progressSection.style.display = 'block';
	}

	showError(message) {
		const errorDiv = document.createElement('div');
		errorDiv.className = 'photo-comp-error-message';
		errorDiv.textContent = message;

		// Added below whatever is there, so a batch's summary stays on screen.
		this.statusRegion.appendChild(errorDiv);

		setTimeout(() => {
			errorDiv.remove();
		}, 5000);
	}

	generateFileId() {
		return `file_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`;
	}

	formatFileSize(bytes) {
		const sizes = [
			__('Bytes', 'photo-competition-manager'),
			__('KB', 'photo-competition-manager'),
			__('MB', 'photo-competition-manager'),
			__('GB', 'photo-competition-manager'),
		];
		const k = 1024;
		const i = bytes === 0 ? 0 : Math.floor(Math.log(bytes) / Math.log(k));
		const size = Math.round(bytes / Math.pow(k, i) * 100) / 100;
		return sprintf(
			/* translators: 1: file size, such as "2.5", 2: unit, such as "MB". */
			__('%1$s %2$s', 'photo-competition-manager'),
			this.formatNumber(size),
			sizes[i]
		);
	}

	/**
	 * Format a number the way the site's language writes it, such as "2,5" on a German site.
	 *
	 * The site's language comes from the page's lang attribute, which WordPress sets.
	 *
	 * @param {number} number The number.
	 * @return {string} The formatted number.
	 */
	formatNumber(number) {
		try {
			return new Intl.NumberFormat(document.documentElement.lang || undefined).format(number);
		} catch (e) {
			// A theme can print a lang attribute Intl doesn't accept.
			return String(number);
		}
	}
}

// Initialize when DOM is ready.
if (typeof window.photoCompUpload !== 'undefined') {
	document.addEventListener('DOMContentLoaded', () => {
		new DragDropUpload(window.photoCompUpload);
	});
} else {
	// Log warning if configuration data is missing.
	console.warn('Photo Competition Manager: Upload configuration data (photoCompUpload) not found. Drag-and-drop upload will not be available.');
}
