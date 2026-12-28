/**
 * Admin slideshow functionality for Voting Controls page.
 */
(function($) {
	'use strict';

	// The sizes the Critique slideshow writes critiques in, in pixels.
	const CRITIQUE_FONT_LARGEST = 36;
	const CRITIQUE_FONT_SMALLEST = 16;

	/**
	 * Admin slideshow controller.
	 */
	class AdminSlideshow {
		constructor() {
			this.$display = $('#photo-comp-slideshow-modal');
			this.$image = this.$display.find('.slideshow-current-image');
			this.$imageNumber = this.$display.find('.image-number');
			this.$scoreInfo = this.$display.find('.slideshow-score-info');
			this.$progressBar = this.$display.find('.progress-bar');
			this.$pauseBtn = this.$display.find('.slideshow-pause');
			this.$resumeBtn = this.$display.find('.slideshow-resume');
			this.$stopBtn = this.$display.find('.slideshow-stop');
			this.$exitBtn = this.$display.find('.slideshow-exit');
			this.$judges = this.$display.find('.slideshow-judges');
			this.$liveTotal = this.$display.find('.slideshow-live-total');
			this.$liveOver = this.$display.find('.slideshow-live-over');
			this.$critiques = this.$display.find('.slideshow-critiques');

			// State
			this.images = [];
			this.currentIndex = 0;
			this.isRunning = false;
			this.isPaused = false;
			this.interval = null;
			this.progressInterval = null;
			this.startTime = 0;
			this.duration = 0; // Milliseconds each image shows for; 0 waits for a key.
			this.loops = false; // Whether the first image follows the last.
			this.isLoading = false; // Whether a slideshow has been asked for and hasn't started yet.
			this.live = null; // While judging live: the category, its run, and the image and total on screen.
			this.showing = 0; // Goes up with each image shown, so one that loads too late is ignored.

			// Image pre-caching
			this.imageCache = new Map();
			this.meterType = $('#slideshow-meter-type').val() || 'bar';

			this.bindEvents();
			this.initQuickActions();
		}

		/**
		 * Milliseconds each image shows for, from the duration input a start
		 * button names, or the one beside it.
		 */
		durationFor($btn) {
			const $input = $btn.data('duration-input')
				? $($btn.data('duration-input'))
				: $btn.closest('.photo-comp-step').find('.photo-comp-step-duration');

			return parseInt($input.val(), 10) * 1000 || 0;
		}

		createMeterRenderer(type) {
			const $progress = this.$display.find('.slideshow-progress');
			const $progressBar = this.$progressBar;

			if (type === 'line') {
				$progress.addClass('meter-line');
				return {
					update(progress) { $progressBar.css('width', progress + '%'); },
					reset() { $progressBar.css('width', '0%'); },
					destroy() { $progress.removeClass('meter-line'); }
				};
			}

			if (type === 'dots') {
				$progress.addClass('meter-dots');
				for (let i = 0; i < 20; i++) {
					$progress.append('<div class="meter-dot"></div>');
				}
				const $dots = $progress.find('.meter-dot');
				return {
					update(progress) {
						const filledCount = Math.floor(progress / 100 * $dots.length);
						$dots.each(function(i) {
							const $dot = $(this);
							$dot.removeClass('filled filling');
							if (i < filledCount) {
								$dot.addClass('filled');
							} else if (i === filledCount) {
								$dot.addClass('filling');
							}
						});
					},
					reset() { $dots.removeClass('filled filling'); },
					destroy() { $dots.remove(); $progress.removeClass('meter-dots'); }
				};
			}

			if (type === 'radial') {
				$progress.addClass('meter-radial');
				const circumference = 2 * Math.PI * 16;
				const svg = '<svg width="44" height="44" viewBox="0 0 44 44">' +
					'<circle cx="22" cy="22" r="16" fill="none" stroke="rgba(255,255,255,0.2)" stroke-width="3"/>' +
					'<circle class="meter-ring" cx="22" cy="22" r="16" fill="none" stroke="#0073aa" stroke-width="3" stroke-linecap="round" transform="rotate(-90 22 22)" stroke-dasharray="' + circumference + '" stroke-dashoffset="' + circumference + '"/>' +
					'</svg>';
				$progress.append(svg);
				const $ring = $progress.find('.meter-ring');
				return {
					update(progress) { $ring.attr('stroke-dashoffset', circumference * (1 - progress / 100)); },
					reset() { $ring.attr('stroke-dashoffset', circumference); },
					destroy() { $progress.find('svg').remove(); $progress.removeClass('meter-radial'); }
				};
			}

			// Default: bar
			return {
				update(progress) { $progressBar.css('width', progress + '%'); },
				reset() { $progressBar.css('width', '0%'); },
				destroy() {}
			};
		}

		bindEvents() {
			const self = this;

			// Continue button - advances workflow step via AJAX
			$(document).on('click', '.photo-comp-continue-step', function(e) {
				e.preventDefault();
				const $btn = $(this);
				const competitionId = $btn.data('competition-id');
				const categorySlug = $btn.data('category');
				const nextStep = $btn.data('next-step');
				const label = $btn.html();

				$btn.prop('disabled', true).text('Saving...');

				$.ajax({
					url: photoCompetitionManagerSlideshow.ajaxUrl,
					type: 'POST',
					data: {
						action: 'photo_comp_advance_voting_step',
						_wpnonce: photoCompetitionManagerSlideshow.stepNonce,
						competition_id: competitionId,
						category_slug: categorySlug,
						step: nextStep
					},
					success: function(response) {
						if (response.success) {
							window.location.reload();
						} else {
							alert(response.data.message || 'Could not save progress — try again.');
							$btn.prop('disabled', false).html(label);
						}
					},
					error: function() {
						alert('Could not save progress — try again.');
						$btn.prop('disabled', false).html(label);
					}
				});
			});

			// Start slideshow buttons
			$(document).on('click', '.photo-competition-manager-start-slideshow', function() {
				const $btn = $(this);

				const request = {
					action: 'photo_comp_get_slideshow_images',
					category: $btn.data('category')
				};
				if ($btn.data('critiques')) {
					request.critiques = 1;
				}
				self.loadSlideshow($btn, request, false);
			});

			// Judging live: the judges' phones follow, and it waits for their scores.
			$(document).on('click', '.photo-comp-start-live', function() {
				self.startLive($(this));
			});

			// Tell the judges' phones straight away. If this doesn't arrive, they find out in 10 seconds.
			$(window).on('pagehide', function() {
				if (self.live) {
					self.postLive('stop', { run: self.live.run });
				}
			});

			// Every category's images with their scores, over and over until stopped.
			$(document).on('click', '.photo-comp-show-scores', function() {
				self.loadSlideshow($(this), { action: 'photo_comp_get_score_slides' }, true);
			});

			// Browsers keep the Escape that leaves full screen to themselves, so
			// leaving it stops a slideshow that would otherwise never end, or a live
			// one that has nothing left to show.
			$(document).on('fullscreenchange webkitfullscreenchange', function() {
				if (self.isRunning && (self.loops || self.isLiveOver()) && !self.isFullscreen()) {
					self.stop();
				}
			});

			// Going full screen, or leaving it, changes the room there is to write in.
			$(window).on('resize', () => this.fitCritiques());

			// Control buttons
			this.$pauseBtn.on('click', () => this.pause());
			this.$resumeBtn.on('click', () => this.resume());
			this.$stopBtn.on('click', () => this.stop());
			this.$exitBtn.on('click', () => this.stop());

			// Keyboard controls
			$(document).on('keydown.slideshow', function(e) {
				if (!self.isRunning) {
					return;
				}

				switch(e.key) {
					case 'Escape':
						self.stop();
						break;
					case ' ':
					case 'Spacebar':
						e.preventDefault();
						// If duration is 0 (manual mode), space advances to next image
						if (self.duration === 0) {
							self.nextImage();
						} else if (self.isPaused) {
							self.resume();
						} else {
							self.pause();
						}
						break;
					case 'ArrowRight':
						e.preventDefault();
						self.nextImage();
						break;
					case 'ArrowLeft':
						e.preventDefault();
						self.previousImage();
						break;
					case 'ArrowDown':
					case 'PageDown':
						e.preventDefault();
						self.scrollCritiques(1);
						break;
					case 'ArrowUp':
					case 'PageUp':
						e.preventDefault();
						self.scrollCritiques(-1);
						break;
				}
			});
		}

		/**
		 * Initialize quick actions panel functionality.
		 */
		initQuickActions() {
			const self = this;

			// Quick actions toggle
			$(document).on('click', '.quick-actions-toggle', function() {
				const $toggle = $(this);
				const $content = $('#quick-actions-content');
				const isExpanded = $toggle.attr('aria-expanded') === 'true';

				$toggle.attr('aria-expanded', !isExpanded);
				$content.slideToggle(200);

				// Store preference in localStorage
				localStorage.setItem('photoCompQuickActionsExpanded', !isExpanded ? '1' : '0');
			});

			// Restore quick actions state from localStorage
			const savedState = localStorage.getItem('photoCompQuickActionsExpanded');
			if (savedState === '1') {
				$('.quick-actions-toggle').attr('aria-expanded', 'true');
				$('#quick-actions-content').show();
			}

			// QR code toggle button
			$(document).on('click', '.quick-action-qr', function() {
				const $panel = $('#qr-code-panel');
				$panel.slideToggle(200);

				// Generate QR code if not already done
				if (!$panel.data('qr-generated')) {
					self.generateQuickActionsQR();
					$panel.data('qr-generated', true);
				}
			});

			// Copy URL button
			$(document).on('click', '.copy-url-btn', function() {
				const url = $(this).data('url');
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(url).then(function() {
						// Show brief success feedback
						const $btn = $('.copy-url-btn');
						const originalText = $btn.html();
						$btn.html('<span class="dashicons dashicons-yes"></span> Copied!');
						setTimeout(function() {
							$btn.html(originalText);
						}, 2000);
					});
				}
			});
		}

		/**
		 * Generate QR code for quick actions panel.
		 */
		generateQuickActionsQR() {
			const $container = $('.qr-code-container');
			const votingUrl = $container.data('voting-url');

			if (!votingUrl || typeof QRCode === 'undefined') {
				return;
			}

			const $canvas = $container.find('.qr-code-canvas');
			$canvas.empty();

			new QRCode($canvas[0], {
				text: votingUrl,
				width: 560,
				height: 560,
				colorDark: '#000000',
				colorLight: '#ffffff',
				correctLevel: QRCode.CorrectLevel.M
			});
		}

		/**
		 * Fetch the slides a start button asks for, and play them.
		 *
		 * @param {jQuery}  $btn    The button pressed.
		 * @param {Object}  request The AJAX action, and anything it needs besides the competition.
		 * @param {boolean} loops   Whether to start again after the last image.
		 */
		loadSlideshow($btn, request, loops) {
			const self = this;
			const duration = this.durationFor($btn);

			// A double click, or Enter while the button still has the focus.
			if (this.isLoading || this.isRunning) {
				return;
			}
			this.isLoading = true;

			$.ajax({
				url: photoCompetitionManagerSlideshow.ajaxUrl,
				type: 'POST',
				data: Object.assign({
					nonce: photoCompetitionManagerSlideshow.nonce,
					competition_id: $btn.data('competition-id')
				}, request),
				success: function(response) {
					if (response.success && response.data.images && response.data.images.length > 0) {
						self.images = response.data.images;
						self.duration = duration;
						self.loops = loops;
						self.start();
					} else {
						self.isLoading = false;
						alert((response.data && response.data.message) || 'No images found for this category.');
					}
				},
				error: function() {
					self.isLoading = false;
					alert('Failed to load slideshow images.');
				}
			});
		}

		/**
		 * Ask the server about live judging.
		 *
		 * @param {string} route  start, show or stop.
		 * @param {Object} params What to send.
		 * @return {Promise<{data: (Object|undefined), refusal: (string|undefined)}>} Its answer, or why it refused. Neither if the request failed.
		 */
		postLive(route, params) {
			const controller = new AbortController();
			const timeout = setTimeout(() => controller.abort(), 10000);

			return window.fetch(photoCompetitionManagerSlideshow.liveUrls[route], {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': photoCompetitionManagerSlideshow.restNonce },
				keepalive: true,
				signal: controller.signal,
				body: new URLSearchParams(params)
			}).then((response) => response.json().then((answer) => {
				if (response.ok) {
					return { data: answer };
				}
				// 401 and 403: logged out, or the page has been open for longer than its nonce lasts.
				return [401, 403, 409].includes(response.status) ? { refusal: answer.message } : {};
			})).catch(() => ({})).then((result) => {
				clearTimeout(timeout);
				return result;
			});
		}

		/**
		 * Start judging a category live, from the first image missing a score.
		 *
		 * @param {jQuery} $btn The button pressed.
		 */
		startLive($btn) {
			if (this.isLoading || this.isRunning) {
				return;
			}
			this.isLoading = true;

			const category = { competition: $btn.data('competition-id'), category: $btn.data('category') };
			const duration = this.durationFor($btn);

			this.postLive('start', category).then(({ data, refusal }) => {
				if (!data || !data.slides.length) {
					this.isLoading = false;
					alert(refusal || 'Failed to start the slideshow. Check your connection and try again.');
					return;
				}

				this.images = data.slides;
				this.duration = duration;
				this.loops = false;
				this.live = { category: category, run: data.run, image: null, total: null, timer: null, isAsking: false, isLeaving: false };
				this.$display.addClass('is-live');
				this.start(data.start);
			});
		}

		/**
		 * Report the live image on screen, show who has scored it, and ask
		 * again in a second. One at a time, so a late report can't put the
		 * judges back on an earlier image.
		 *
		 * When it's time to leave the image, the last report also stops its
		 * scores, so a score given at the last moment is either in the total
		 * the room sees or refused.
		 */
		reportLive() {
			const live = this.live;
			if (live.isAsking) {
				return;
			}
			clearTimeout(live.timer);
			live.isAsking = true;

			const image = live.image;
			const isClosing = live.isLeaving;
			const params = Object.assign({ run: live.run, image: image.id }, live.category, isClosing ? { closing: 1 } : {});

			this.postLive('show', params).then(({ data, refusal }) => {
				live.isAsking = false;
				if (live !== this.live) {
					return;
				}
				if (refusal) {
					this.stop();
					alert(refusal);
					return;
				}
				// Another image is on its way. Showing it reports it.
				if (image !== live.image) {
					if (live.image) {
						this.reportLive();
					}
					return;
				}

				if (!data) {
					this.$judges.text(photoCompetitionManagerSlideshow.strings.reconnecting);
					this.showLiveOver(false);
				} else if (!data.on_ballot) {
					this.dropLiveImage();
					return;
				} else {
					if (data.total !== live.total) {
						live.isLeaving = false;
					}
					this.showLiveScoring(data);
					// Images come in run order, not by number, so nothing else says this was the last.
					this.showLiveOver(this.isLiveOver());

					if (live.isLeaving && isClosing) {
						this.showImage(this.indexAfter(this.currentIndex), true);
						return;
					}
					// Stop the scores now it's time to leave, or take them again now it's staying.
					if (live.isLeaving !== isClosing) {
						this.reportLive();
						return;
					}
				}
				live.timer = setTimeout(() => this.reportLive(), 1000);
			});
		}

		/**
		 * Tick the judges who have scored, and show the total once they all have.
		 */
		showLiveScoring(data) {
			this.$judges.empty();
			data.judges.forEach((judge) => {
				$('<span class="slideshow-judge"></span>')
					.toggleClass('is-scored', judge.scored)
					.text((judge.scored ? '\u2713 ' : '') + photoCompetitionManagerSlideshow.strings.judge.replace('%d', judge.number))
					.appendTo(this.$judges);
			});

			if (data.total === this.live.total) {
				return;
			}
			this.live.total = data.total;
			this.$liveTotal.toggle(data.total !== null).find('.live-total').text(data.total);

			// A total that changes is shown for its full time again.
			if (this.meterRenderer) this.meterRenderer.reset();
			if (!this.isPaused) {
				this.startAutoAdvance();
			}
		}

		/**
		 * Leave out an image disqualified while it was on screen.
		 */
		dropLiveImage() {
			this.images.splice(this.currentIndex, 1);
			if (!this.images.length) {
				this.stop();
				return;
			}
			this.showImage(Math.min(this.currentIndex, this.images.length - 1), true);
		}

		/**
		 * Put the last-image message where the judges are, since that's where people look, or bring the judges back.
		 */
		showLiveOver(isOver) {
			this.$liveOver.toggle(isOver);
			this.$judges.toggle(!isOver);
		}

		/**
		 * Whether live judging has reached the last image and its total is up.
		 */
		isLiveOver() {
			return Boolean(this.live) && this.live.total !== null && this.currentIndex === this.images.length - 1;
		}

		/**
		 * Whether the slideshow may move on. Judging live, it waits for the
		 * total, and the last image's stays up until the slideshow is stopped.
		 */
		canMoveOn() {
			return !this.live || (this.live.total !== null && !this.isLiveOver());
		}

		/**
		 * Play the slides.
		 *
		 * @param {number} from Index of the first to show.
		 */
		start(from = 0) {
			const self = this;

			// Pre-load the first image, but start even if it can't be loaded
			this.preloadImage(this.images[from].url).catch((error) => {
				console.error('Failed to load first image:', error);
			}).then(() => {
				this.isLoading = false;
				this.isRunning = true;
				this.isPaused = false;

				// Show display first
				this.$display.css('display', 'flex');

				// Show first image (pass true to start timer)
				this.meterRenderer = this.createMeterRenderer(this.meterType);
				this.showImage(from, true);

				// Attempt fullscreen after display is visible
				setTimeout(function() {
					self.requestFullscreen();
				}, 100);
			});
		}

		pause() {
			if (!this.isRunning || this.isPaused || !this.canMoveOn()) {
				return;
			}

			this.isPaused = true;
			this.stopAutoAdvance();
			this.$pauseBtn.hide();
			this.$resumeBtn.show();
		}

		resume() {
			if (!this.isRunning || !this.isPaused) {
				return;
			}

			this.isPaused = false;
			this.startAutoAdvance();
			this.$resumeBtn.hide();
			this.$pauseBtn.show();
		}

		stop() {
			this.isRunning = false;
			this.isPaused = false;
			this.showing++;
			this.stopAutoAdvance();
			this.stopLive();

			// Hide display
			this.$display.fadeOut(300);
			if (this.meterRenderer) {
				this.meterRenderer.reset();
				this.meterRenderer.destroy();
			}
			this.$pauseBtn.show();
			this.$resumeBtn.hide();

			// Exit fullscreen
			this.exitFullscreen();
		}

		/**
		 * Stop judging live, so the judges' phones wait, and bring the page's
		 * count of each judge's scores up to date.
		 */
		stopLive() {
			if (!this.live) {
				return;
			}

			clearTimeout(this.live.timer);
			this.postLive('stop', { run: this.live.run }).then(({ data }) => {
				if (data) {
					$('.photo-comp-judges-progress').load(window.location.href + ' .photo-comp-judges-progress > *');
				}
			});
			this.live = null;
			this.$display.removeClass('is-live');
			this.$judges.empty();
			this.$liveTotal.hide();
			this.showLiveOver(false);
		}

		showImage(index, shouldAutoAdvance = false) {
			if (index < 0 || index >= this.images.length) {
				return;
			}

			this.currentIndex = index;
			const image = this.images[index];
			const showing = ++this.showing;

			// The last image's time is up, however long this one takes to load
			this.stopAutoAdvance();
			if (this.live) {
				// The judges' phones keep the old image until this one is on screen.
				clearTimeout(this.live.timer);
				this.live.image = null;
				this.live.isLeaving = false;
			}

			// Always wait for image to load before displaying and starting timer
			this.preloadImage(image.url).then(() => {
				if (showing !== this.showing) {
					return;
				}

				// Image is loaded, now display it
				this.displaySlide(image);

				// Reset progress bar
				if (this.meterRenderer) this.meterRenderer.reset();
				this.startTime = Date.now();

				// Start auto-advance timer AFTER image is loaded
				if (shouldAutoAdvance && this.isRunning && !this.isPaused) {
					this.stopAutoAdvance();
					this.startAutoAdvance();
				}

				// Pre-cache next image after current one is displayed
				this.precacheNextImage(index);
			}).catch((error) => {
				console.error('Failed to load image:', error);
				if (showing !== this.showing) {
					return;
				}

				// Still try to display even if load failed
				this.displaySlide(image);
				if (this.meterRenderer) this.meterRenderer.reset();
				this.startTime = Date.now();

				// Start auto-advance even if image failed to load
				if (shouldAutoAdvance && this.isRunning && !this.isPaused) {
					this.stopAutoAdvance();
					this.startAutoAdvance();
				}

				// Still try to pre-cache next image
				this.precacheNextImage(index);
			});
		}

		/**
		 * Put an image on screen with its number, or with its score when it has one.
		 */
		displaySlide(image) {
			const hasScore = image.score !== undefined;

			this.$image.attr('src', image.url);
			this.$image.attr('alt', 'Image #' + image.random_number);

			this.$imageNumber.toggle(!hasScore).text('#' + image.random_number);
			this.$scoreInfo.toggle(hasScore);

			if (hasScore) {
				this.$scoreInfo.find('.slide-category').text(image.category + ' – ' + image.grade);
				this.$scoreInfo.find('.slide-score').text(image.score);
				this.$scoreInfo.find('.slide-author').text(image.author || '');
			}

			this.showCritiques(image.critiques || []);

			this.$liveTotal.hide();
			this.showLiveOver(false);
			if (this.live) {
				this.live.total = null;
				this.live.image = image;
				this.$judges.empty();
				this.reportLive();
			}
		}

		/**
		 * Show what judges wrote about an image beside it. Without any, the image has the whole screen.
		 *
		 * @param {string[]} critiques Each judge's critique, as plain text.
		 */
		showCritiques(critiques) {
			this.$critiques.empty().prop('hidden', critiques.length === 0);
			this.$display.toggleClass('has-critiques', critiques.length > 0);
			critiques.forEach((critique) => {
				$('<p class="slideshow-critique"></p>').text(critique).appendTo(this.$critiques);
			});
			this.fitCritiques();
		}

		/**
		 * Make the critiques as large as fits beside the image, for the back of the
		 * room. Below the smallest size worth reading, the panel scrolls.
		 */
		fitCritiques() {
			const panel = this.$critiques[0];
			if (!panel || panel.hidden) {
				return;
			}

			let size = CRITIQUE_FONT_LARGEST;
			panel.style.fontSize = size + 'px';
			while (size > CRITIQUE_FONT_SMALLEST && panel.scrollHeight > panel.clientHeight) {
				size--;
				panel.style.fontSize = size + 'px';
			}
			panel.scrollTop = 0;
		}

		/**
		 * Move critiques too long for the screen on by most of a screenful, or back,
		 * so a remote or keyboard can show the rest. Keeps a line in view to read on from.
		 *
		 * @param {number} direction 1 for further down, -1 for back up.
		 */
		scrollCritiques(direction) {
			const panel = this.$critiques[0];
			if (!panel || panel.hidden) {
				return;
			}
			const top = panel.scrollTop + direction * panel.clientHeight * 0.85;
			panel.scrollTop = Math.max(0, Math.min(top, panel.scrollHeight - panel.clientHeight));
		}

		/**
		 * The index of the image after this one: past the end after the last, unless the slideshow loops.
		 */
		indexAfter(index) {
			return this.loops ? (index + 1) % this.images.length : index + 1;
		}

		nextImage() {
			if (!this.canMoveOn()) {
				return;
			}
			if (this.live) {
				// Once the server has stopped its scores. See reportLive().
				this.stopAutoAdvance();
				this.live.isLeaving = true;
				this.reportLive();
				return;
			}

			const nextIndex = this.indexAfter(this.currentIndex);

			// Check if we've reached the end
			if (nextIndex >= this.images.length) {
				// Slideshow has ended
				this.stop();
				return;
			}

			// Pass true to restart auto-advance after image loads
			this.showImage(nextIndex, true);
		}

		/**
		 * The index of the image before this one: the first stays put, unless the slideshow loops.
		 */
		indexBefore(index) {
			if (index > 0) {
				return index - 1;
			}
			return this.loops ? this.images.length - 1 : 0;
		}

		previousImage() {
			// Pass true to restart auto-advance after image loads
			this.showImage(this.indexBefore(this.currentIndex), true);
		}

		startAutoAdvance() {
			this.stopAutoAdvance();
			if (!this.canMoveOn()) {
				return;
			}

			const self = this;
			const duration = this.duration;

			// If duration is 0, manual mode - no auto-advance
			if (duration === 0) {
				// Hide progress bar in manual mode
				if (this.meterRenderer) this.meterRenderer.reset();
				return;
			}

			// Auto-advance timer
			this.interval = setTimeout(function() {
				self.nextImage();
			}, duration);

			// Progress bar animation
			this.startTime = Date.now();
			this.progressInterval = setInterval(function() {
				const elapsed = Date.now() - self.startTime;
				const progress = Math.min((elapsed / duration) * 100, 100);
				if (self.meterRenderer) self.meterRenderer.update(progress);
			}, 100);
		}

		stopAutoAdvance() {
			if (this.interval) {
				clearTimeout(this.interval);
				this.interval = null;
			}

			if (this.progressInterval) {
				clearInterval(this.progressInterval);
				this.progressInterval = null;
			}
		}

		preloadImage(url) {
			return new Promise((resolve, reject) => {
				// Check if already cached
				if (this.imageCache.has(url)) {
					const cachedImg = this.imageCache.get(url);
					if (cachedImg.complete) {
						// Already loaded, resolve immediately
						resolve(cachedImg);
						return;
					} else {
						// Still loading, wait for it to complete
						cachedImg.addEventListener('load', () => resolve(cachedImg));
						cachedImg.addEventListener('error', () => reject(new Error('Failed to load image: ' + url)));
						return;
					}
				}

				// Create new image and cache it
				const img = new Image();
				this.imageCache.set(url, img);

				img.onload = () => {
					resolve(img);
				};

				img.onerror = () => {
					reject(new Error('Failed to load image: ' + url));
				};

				img.src = url;
			});
		}

		precacheNextImage(currentIndex) {
			// Pre-cache only the next image
			const nextIndex = this.indexAfter(currentIndex);
			if (nextIndex < this.images.length) {
				const nextUrl = this.images[nextIndex].url;
				// Only pre-load if not already cached
				if (!this.imageCache.has(nextUrl) || !this.imageCache.get(nextUrl).complete) {
					this.preloadImage(nextUrl).catch(error => {
						console.error('Failed to pre-cache next image:', error);
					});
				}
			}
		}

		requestFullscreen() {
			const elem = this.$display[0];

			if (elem.requestFullscreen) {
				elem.requestFullscreen();
			} else if (elem.webkitRequestFullscreen) {
				elem.webkitRequestFullscreen();
			} else if (elem.mozRequestFullScreen) {
				elem.mozRequestFullScreen();
			} else if (elem.msRequestFullscreen) {
				elem.msRequestFullscreen();
			}
		}

		isFullscreen() {
			return Boolean(document.fullscreenElement ||
				document.webkitFullscreenElement ||
				document.mozFullScreenElement ||
				document.msFullscreenElement);
		}

		exitFullscreen() {
			// Check if we're actually in fullscreen before trying to exit
			if (!this.isFullscreen()) {
				return; // Already exited, nothing to do
			}

			if (document.exitFullscreen) {
				document.exitFullscreen().catch(() => {
					// Ignore errors - user may have already exited
				});
			} else if (document.webkitExitFullscreen) {
				document.webkitExitFullscreen();
			} else if (document.mozCancelFullScreen) {
				document.mozCancelFullScreen();
			} else if (document.msExitFullscreen) {
				document.msExitFullscreen();
			}
		}
	}

	// Reset category — toggle inline panel.
	$(document).on('click', '.photo-comp-reset-toggle', function(e) {
		e.preventDefault();
		$(this).siblings('.photo-comp-reset-panel').slideToggle(150);
	});

	// Reset cancel.
	$(document).on('click', '.photo-comp-reset-cancel', function(e) {
		e.preventDefault();
		$(this).closest('.photo-comp-reset-panel').slideUp(150);
	});

	// Reset confirm — update href based on checkbox.
	$(document).on('click', '.photo-comp-reset-confirm', function() {
		var $panel = $(this).closest('.photo-comp-reset-panel');
		var clearVotes = $panel.find('.photo-comp-reset-clear-votes').is(':checked');
		$(this).attr('href', clearVotes ? $(this).data('clear-url') : $(this).data('base-url'));
	});

	// Initialize on page load
	$(document).ready(function() {
		new AdminSlideshow();
	});

})(jQuery);
