(function ($, window, document) {
	'use strict';

	const framework = window.rlFramework || {};

	const rlLog = framework.log || function(){};
	const rlInfo = framework.info || function(){};
	const rlWarn = framework.warn || function(){};
	const rlError = framework.error || function(){};
	const shouldSyncHistory = framework.sync_history === true;
	const useSwalFallback = framework.swal_fallback !== false;

	function blurActiveElementForModal() {
		const active = document.activeElement;
		if (!active) {
			return;
		}

		const isFocusableInput = /^(INPUT|SELECT|TEXTAREA|BUTTON|A)$/i.test(active.tagName);
		if (isFocusableInput && typeof active.blur === 'function') {
			active.blur();
		}
	}

	function safeAlert(message) {
		if (useSwalFallback) {
			window.alert(message);
		}
	}

	function safeSwal(config, fallbackMessage) {
		try {
			if (typeof Swal !== 'undefined' && Swal && typeof Swal.fire === 'function') {
				blurActiveElementForModal();

				// `returnFocus` is not supported for toasts and logs a console warning.
				const options = config && config.toast ? config : Object.assign({ returnFocus: false }, config);

				return Swal.fire(options);
			}
		} catch (err) {
			rlWarn('Swal.fire failed, using alert fallback.', err);
		}

		safeAlert(fallbackMessage || config.text || config.title || 'Action completed.');
		return Promise.resolve();
	}

	function closeSwalIfOpen() {
		if (typeof Swal !== 'undefined' && Swal && typeof Swal.close === 'function') {
			Swal.close();
		}
	}

	/**
	 * Non-blocking feedback. Used for success so saving does not require an extra click.
	 *
	 * The toast is anchored bottom-right (next to the Save button) and forced above the
	 * WordPress admin bar, whose z-index (99999) otherwise clips SweetAlert (1060).
	 */
	function showToast(icon, message) {
		return safeSwal({
			toast: true,
			position: 'bottom-end',
			icon: icon,
			title: message,
			showConfirmButton: false,
			timer: 3000,
			timerProgressBar: true,
			customClass: {
				container: 'rl-toast-container',
				popup: 'rl-toast-popup'
			},
			didOpen: (popup) => {
				const container = popup && popup.parentElement;
				if (!container) {
					return;
				}

				container.style.zIndex = '100001';
				container.style.top = 'auto';
				container.style.bottom = '24px';
				container.style.right = '24px';
			}
		}, message);
	}

	/**
	 * Reflect a pending save on the submit button instead of opening a second dialog.
	 */
	function setButtonBusy($button, busy) {
		if (!$button || !$button.length) {
			return;
		}

		if (busy) {
			if (typeof $button.data('rlOriginalLabel') === 'undefined') {
				$button.data('rlOriginalLabel', $button.text());
			}

			$button
				.prop('disabled', true)
				.addClass('is-busy')
				.attr('aria-busy', 'true')
				.text('Saving...');
			return;
		}

		const originalLabel = $button.data('rlOriginalLabel');
		$button
			.prop('disabled', false)
			.removeClass('is-busy')
			.removeAttr('aria-busy');

		if (originalLabel) {
			$button.text(originalLabel);
		}
	}

	rlInfo('RL Options Framework Script Loaded', {
		debugLevel: framework.debug_level || 'error',
		syncHistory: shouldSyncHistory,
		swalFallback: useSwalFallback,
	});

	/**
	 * Behaviour for the extended field set (slider, spinner, media, gallery, sortable…).
	 */
	function initExtendedFields() {
		// button_set: reflect state on the wrapper
		$(document).on('change', '.rl-button-set input', function() {
			$(this).closest('.rl-button-set').find('.rl-button-set-item').each(function() {
				const $item = $(this);
				$item.toggleClass('is-active', $item.find('input').prop('checked'));
			});
		});

		// slider: keep range and number in sync
		$(document).on('input change', '.rl-slider-range', function() {
			$(this).closest('.rl-slider').find('.rl-slider-number').val(this.value);
		});
		$(document).on('input change', '.rl-slider-number', function() {
			const $slider = $(this).closest('.rl-slider');
			const $range = $slider.find('.rl-slider-range');
			let value = parseFloat(this.value);
			if (isNaN(value)) {
				return;
			}
			const min = parseFloat($range.attr('min') || '0');
			const max = parseFloat($range.attr('max') || '100');
			value = Math.min(max, Math.max(min, value));
			$range.val(value);
		});

		// composite: range mirrors the number input (block-editor behaviour)
		$(document).on('input', '.rl-gb-range', function() {
			const $number = $('#' + $(this).data('rl-range-for'));

			if ($number.length) {
				$number.val(this.value).trigger('input');
			}
		});
		$(document).on('input change', '.rl-gb-number .rl-gb-input', function() {
			const $range = $(this).closest('.rl-gb-row').find('.rl-gb-range');
			const value = parseFloat(this.value);

			if ($range.length && !isNaN(value)) {
				$range.val(value);
			}
		});

		// composite: link the four sides so one value drives them all
		$(document).on('click', '.rl-gb-link', function(event) {
			event.preventDefault();
			const $composite = $(this).closest('.rl-composite');
			const linked = $(this).attr('aria-pressed') !== 'true';

			$composite.find('.rl-gb-link').attr('aria-pressed', linked ? 'true' : 'false');
			$composite.toggleClass('is-linked', linked);

			if (linked) {
				const value = $composite.find('[data-rl-side]').first().val();
				$composite.find('[data-rl-side]').val(value);
			}
		});
		$(document).on('input', '.rl-composite.is-linked [data-rl-side]', function() {
			$(this)
				.closest('.rl-composite')
				.find('[data-rl-side]')
				.not(this)
				.val(this.value);
		});

		// composite: keep the unit suffix inside the number box in sync
		$(document).on('change', '.rl-gb-unit-select', function() {
			const $composite = $(this).closest('.rl-composite');
			const label = $(this).find('option:selected').text();

			$composite.find('[data-rl-suffix]').each(function() {
				$(this).text(label);
			});
			$composite.find('.rl-gb-range').each(function() {
				$(this).attr('aria-valuetext', $(this).val() + ' ' + label);
			});
		});

		// spinner: +/- buttons
		$(document).on('click', '.rl-spinner-up, .rl-spinner-down', function() {
			const $input = $(this).closest('.rl-spinner').find('.rl-spinner-input');
			const step = parseFloat($input.attr('step') || '1') || 1;
			const min = parseFloat($input.attr('min') || '');
			const max = parseFloat($input.attr('max') || '');
			let value = parseFloat($input.val() || '0') + ($(this).hasClass('rl-spinner-up') ? step : -step);
			if (!isNaN(min) && value < min) { value = min; }
			if (!isNaN(max) && value > max) { value = max; }
			$input.val(value).trigger('change');
		});

		// password: reveal toggle
		$(document).on('click', '.rl-password-toggle', function() {
			const $button = $(this);
			const $input = $button.siblings('input');
			const reveal = 'password' === $input.attr('type');

			$input.attr('type', reveal ? 'text' : 'password');
			$button.attr('aria-pressed', reveal ? 'true' : 'false');
			$button.text(reveal ? 'Hide' : 'Show');
		});

		// icon_select: search, pick, clear
		$(document).on('input', '.rl-icon-search', function() {
			const term = String(this.value || '').toLowerCase();
			$(this).siblings('.rl-icon-grid').find('.rl-icon-option').each(function() {
				const $option = $(this);
				$option.toggle($option.data('icon').indexOf(term) !== -1);
			});
		});
		$(document).on('click', '.rl-icon-option', function() {
			const $option = $(this);
			const $wrap = $option.closest('.rl-icon-select');
			$wrap.find('.rl-icon-option').removeClass('is-selected').attr('aria-selected', 'false');
			$option.addClass('is-selected').attr('aria-selected', 'true');
			$wrap.find('.rl-icon-value').val($option.data('icon')).trigger('change');
		});
		$(document).on('click', '.rl-icon-clear', function() {
			const $wrap = $(this).closest('.rl-icon-select');
			$wrap.find('.rl-icon-option').removeClass('is-selected').attr('aria-selected', 'false');
			$wrap.find('.rl-icon-value').val('').trigger('change');
		});

		// media: pick any media type
		$(document).on('click', '.rl-pick-media', function(e) {
			e.preventDefault();
			if (!window.wp || !wp.media) {
				return;
			}

			const $button = $(this);
			const inputId = $button.data('input-id');
			const $input = $('#' + inputId);
			const mediaType = $button.data('media-type') || 'image';
			const $preview = $button.closest('.rl-media-field').find('.rl-media-preview');
			const $clear = $button.siblings('.rl-clear-media');
			const frame = wp.media({ title: 'Select media', button: { text: 'Use this media' }, multiple: false, library: { type: mediaType } });

			frame.on('select', function() {
				const attachment = frame.state().get('selection').first().toJSON();
				$input.val(attachment.url).trigger('change');
				$clear.show();

				if (mediaType === 'video') {
					$preview.empty().append($('<video>', { src: attachment.url, controls: true, css: { maxWidth: '240px', height: 'auto' } }));
				} else if (mediaType === 'audio') {
					$preview.empty().append($('<audio>', { src: attachment.url, controls: true }));
				} else {
					$preview.empty().append($('<img>', { src: attachment.url, css: { maxWidth: '160px', height: 'auto', display: 'block' } }));
				}
			});

			frame.open();
		});
		$(document).on('click', '.rl-clear-media', function(e) {
			e.preventDefault();
			const $button = $(this);
			$('#' + $button.data('input-id')).val('').trigger('change');
			$button.closest('.rl-media-field').find('.rl-media-preview').empty();
			$button.hide();
		});

		// gallery: add / remove attachments
		$(document).on('click', '.rl-gallery-add', function(e) {
			e.preventDefault();
			if (!window.wp || !wp.media) {
				return;
			}

			const $gallery = $(this).closest('.rl-gallery');
			const frame = wp.media({ title: 'Add images', button: { text: 'Add to gallery' }, multiple: true, library: { type: 'image' } });

			frame.on('select', function() {
				const $items = $gallery.find('.rl-gallery-items');

				frame.state().get('selection').each(function(model) {
					const attachment = model.toJSON();
					if ($items.find('[data-id="' + attachment.id + '"]').length) {
						return;
					}
					$items.append(
						$('<span>', { class: 'rl-gallery-item', 'data-id': attachment.id }).append(
							$('<img>', { src: attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url, alt: '' }),
							$('<button>', { type: 'button', class: 'rl-gallery-remove', 'aria-label': 'Remove image', text: '\u00d7' })
						)
					);
				});

				syncGallery($gallery);
			});

			frame.open();
		});
		$(document).on('click', '.rl-gallery-remove', function(e) {
			e.preventDefault();
			const $gallery = $(this).closest('.rl-gallery');
			$(this).closest('.rl-gallery-item').remove();
			syncGallery($gallery);
		});
		function syncGallery($gallery) {
			const ids = $gallery.find('.rl-gallery-item').map(function() {
				return String($(this).data('id'));
			}).get();
			$gallery.find('.rl-gallery-input').val(ids.join(',')).trigger('change');
		}

		// multi_text: add / remove rows
		$(document).on('click', '.rl-multi-text-add', function(e) {
			e.preventDefault();
			const $wrap = $(this).closest('.rl-multi-text');
			const name = $wrap.data('name');
			$wrap.find('.rl-multi-text-rows').append(
				'<div class="rl-multi-text-row"><input type="text" class="regular-text" name="' + name + '[]" value="" />' +
				'<button type="button" class="button rl-multi-text-remove" aria-label="Remove row">&times;</button></div>'
			);
		});
		$(document).on('click', '.rl-multi-text-remove', function(e) {
			e.preventDefault();
			const $rows = $(this).closest('.rl-multi-text-rows');
			$(this).closest('.rl-multi-text-row').remove();
			if (!$rows.children().length) {
				$rows.append('<div class="rl-multi-text-row"><input type="text" class="regular-text" name="' + $(this).closest('.rl-multi-text').data('name') + '[]" value="" /><button type="button" class="button rl-multi-text-remove" aria-label="Remove row">&times;</button></div>');
			}
		});

		// sortable / sorter: enable + drag ordering
		$(document).on('change', '.rl-sortable-toggle', function() {
			const $item = $(this).closest('.rl-sortable-item');
			const enabled = $(this).prop('checked');
			$item.toggleClass('is-enabled', enabled);
			$item.find('.rl-sortable-value').prop('disabled', !enabled);
		});

		let $dragItem = null;
		$(document).on('dragstart', '.rl-sortable-item', function() {
			$dragItem = $(this);
			$(this).addClass('is-dragging');
		});
		$(document).on('dragend', '.rl-sortable-item', function() {
			$(this).removeClass('is-dragging');
		});
		$(document).on('dragover', '.rl-sortable-list', function(e) {
			e.preventDefault();
			if (!$dragItem) {
				return;
			}
			const $list = $(this);
			const $after = $list.find('.rl-sortable-item:not(.is-dragging)').filter(function() {
				const box = this.getBoundingClientRect();
				return e.originalEvent.clientY < box.top + box.height / 2;
			}).first();

			if ($after.length) {
				$dragItem.insertBefore($after);
			} else {
				$list.append($dragItem);
			}
		});
		$(document).on('drop', '.rl-sortable-list', function(e) {
			e.preventDefault();
		});

		// color_gradient: live preview
		$(document).on('input change', '.rl-composite-color_gradient input, .rl-composite-color_gradient select', function() {
			const $wrap = $(this).closest('.rl-composite-color_gradient');
			const $preview = $wrap.next('.rl-gradient-preview');
			if (!$preview.length) {
				return;
			}
			const from = $wrap.find('[name$="[from]"]').val() || 'transparent';
			const to = $wrap.find('[name$="[to]"]').val() || 'transparent';
			const angle = parseInt($wrap.find('[name$="[angle]"]').val() || '180', 10);
			const type = $wrap.find('[name$="[type]"]').val() || 'linear';
			$preview.css('background', type === 'radial'
				? 'radial-gradient(circle, ' + from + ' 0%, ' + to + ' 100%)'
				: 'linear-gradient(' + angle + 'deg, ' + from + ' 0%, ' + to + ' 100%)');
		});

		// code: CodeMirror
		initCodeEditors();
	}

	function initCodeEditors() {
		if (!window.wp || !wp.codeEditor || typeof wp.codeEditor.initialize !== 'function') {
			return;
		}

		const settings = window.rlCodeEditorSettings || {};
		document.querySelectorAll('textarea.rl-code-editor').forEach(function(textarea) {
			if (textarea.dataset.rlCodeMirrorReady === '1') {
				return;
			}
			textarea.dataset.rlCodeMirrorReady = '1';

			try {
				wp.codeEditor.initialize(textarea, settings);
			} catch (err) {
				rlWarn('Code editor init failed.', err);
			}
		});
	}

	function initTooltips() {
		if (typeof tippy === 'undefined') {
			rlError('Tippy.js not loaded');
			return;
		}

		rlLog('Initializing Tippy.js tooltips...');
		
		tippy('[data-tippy-content]', {
			allowHTML: true,
			theme: 'light-border',
			placement: 'right',
			maxWidth: 350,
			arrow: true,
			interactive: false,
			zIndex: 99999
		});
		
		rlLog('✓ Tippy.js tooltips initialized');
	}

	function initColorPickers(scope) {
		const container = scope ? $(scope) : $(document);
		const fields = container.find('.rl-color-field');
		if (!fields.length) {
			return;
		}

		rlLog('Initializing color pickers...', fields.length);

		fields.each(function() {
			const $field = $(this);
			// Prevent re-initialization if already wrapped by wp-picker
			if ($field.closest('.wp-picker-container').length) {
				return;
			}

			const options = {};

			// Parse field-level data-palettes or data-palette
			let rawPalette = $field.attr('data-palettes');
			if (rawPalette === undefined) {
				rawPalette = $field.attr('data-palette');
			}

			if (rawPalette !== undefined && rawPalette !== null && rawPalette !== '') {
				if (rawPalette === 'false' || rawPalette === false) {
					options.palettes = false;
				} else if (rawPalette === 'true' || rawPalette === true) {
					if (window.rlFramework && Array.isArray(window.rlFramework.color_palette) && window.rlFramework.color_palette.length) {
						options.palettes = window.rlFramework.color_palette;
					} else {
						options.palettes = true;
					}
				} else {
					try {
						options.palettes = JSON.parse(rawPalette);
					} catch (e) {
						options.palettes = rawPalette.split(',').map(function(item) {
							return item.trim();
						});
					}
				}
			} else if (window.rlFramework && Array.isArray(window.rlFramework.color_palette) && window.rlFramework.color_palette.length) {
				options.palettes = window.rlFramework.color_palette;
			}

			if (typeof $field.wpColorPicker === 'function') {
				$field.wpColorPicker(options);
			}
		});
	}

	function initColorPaletteFields() {
		$(document).on('change', '.rl-color-palette-radio', function() {
			const $radio = $(this);
			const $item = $radio.closest('.rl-color-palette-item');
			const $field = $radio.closest('.rl-color-palette-field');

			$field.find('.rl-color-palette-item').removeClass('is-selected');
			if ($radio.is(':checked')) {
				$item.addClass('is-selected');
			}

			$field.trigger('rl_color_palette_change', [$radio.val()]);
		});
	}

	function syncDateTimeValue(targetId) {
		const hiddenInput = document.getElementById(targetId);
		if (!hiddenInput) {
			return;
		}

		const wrapper = hiddenInput.closest('.rl-datetime-field');
		if (!wrapper) {
			return;
		}

		const dateInput = wrapper.querySelector('.rl-datetime-date');
		const timeInput = wrapper.querySelector('.rl-datetime-time');
		if (!dateInput || !timeInput) {
			return;
		}

		const dateValue = String(dateInput.value || '').trim();
		const timeValue = String(timeInput.value || '').trim() || '00:00';
		hiddenInput.value = dateValue ? (dateValue + ' ' + timeValue) : '';
	}

	function initDateTimePickers() {
		const wrappers = Array.from(document.querySelectorAll('.rl-datetime-field'));
		if (!wrappers.length) {
			return;
		}

		rlLog('Initializing datetime pickers...', wrappers.length, 'fields found');

		wrappers.forEach((wrapper) => {
			const dateInput = wrapper.querySelector('.rl-datetime-date');
			const timeInput = wrapper.querySelector('.rl-datetime-time');
			const targetId = dateInput && dateInput.dataset ? dateInput.dataset.targetId : null;

			if (!dateInput || !timeInput || !targetId) {
				return;
			}

			if ($.fn && typeof $.fn.datepicker === 'function') {
				$(dateInput).datepicker({
					dateFormat: 'yy-mm-dd',
					changeMonth: true,
					changeYear: true,
					beforeShow: function () {
						setTimeout(function () {
							$('#ui-datepicker-div').css('z-index', 99999);
						}, 0);
					}
				});
			}

			const sync = function () {
				syncDateTimeValue(targetId);
			};

			dateInput.addEventListener('change', sync);
			dateInput.addEventListener('input', sync);
			timeInput.addEventListener('change', sync);
			timeInput.addEventListener('input', sync);

			sync();
		});
	}

	function initTabs() {
		const navWrapper = document.querySelector('.rl-options-page .nav-tab-wrapper');
		if (!navWrapper) {
			rlLog('No nav wrapper found, skipping tabs init');
			return;
		}

		const links = Array.from(navWrapper.querySelectorAll('a[data-rl-tab]'));
		const panels = Array.from(document.querySelectorAll('.rl-options-page .rl-tab-panel'));
		
		rlLog('Tabs initialized:', links.length, 'tabs found');
		rlLog('Tab slugs:', links.map(l => l.dataset.rlTab));

		function activateTab(slug, saveToHistory = true) {
			rlLog('Activating tab:', slug);
			
			links.forEach((link) => {
				const isActive = link.dataset.rlTab === slug;
				link.classList.toggle('nav-tab-active', isActive);
				link.setAttribute('aria-selected', isActive ? 'true' : 'false');
				link.setAttribute('tabindex', isActive ? '0' : '-1');
			});

			panels.forEach((panel) => {
				const isActive = panel.dataset.rlPanel === slug;
				panel.classList.toggle('is-active', isActive);
				panel.setAttribute('aria-hidden', isActive ? 'false' : 'true');
				
				// Open first accordion section when tab becomes active
				if (isActive) {
					openFirstAccordionInPanel(panel);
					openFirstSidebarInPanel(panel);
					initColorPickers(panel);
					initCodeEditors();
				}
			});

			if (saveToHistory) {
				// Save to localStorage for persistence after save
				try {
					localStorage.setItem('rl_framework_active_tab', slug);
					rlLog('Saved active tab to localStorage:', slug);
				} catch (err) {
					rlLog('LocalStorage not available:', err);
				}
				
				if (shouldSyncHistory) {
					const activeLink = links.find((link) => link.dataset.rlTab === slug);
					if (activeLink) {
						try {
							window.history.replaceState({}, document.title, activeLink.getAttribute('href'));
						} catch (err) {
							rlWarn('History sync blocked for tab navigation.', err);
						}
					}
				}
			}
		}

		links.forEach((link) => {
			link.addEventListener('click', (event) => {
				event.preventDefault();
				activateTab(link.dataset.rlTab);
			});
		});

		// Keyboard navigation between tabs (WAI-ARIA tabs pattern), following the
		// declared orientation: Up/Down on a vertical tablist, Left/Right on a
		// horizontal one. Home/End work in both.
		const isVerticalTablist = () => (navWrapper.getAttribute('aria-orientation') || 'horizontal') === 'vertical';

		navWrapper.addEventListener('keydown', (event) => {
			const visibleLinks = links.filter((link) => link.offsetParent !== null);
			const currentIndex = visibleLinks.indexOf(document.activeElement);

			if (currentIndex === -1) {
				return;
			}

			const vertical = isVerticalTablist();
			let nextIndex = null;
			if (vertical && event.key === 'ArrowDown') {
				nextIndex = (currentIndex + 1) % visibleLinks.length;
			} else if (vertical && event.key === 'ArrowUp') {
				nextIndex = (currentIndex - 1 + visibleLinks.length) % visibleLinks.length;
			} else if (!vertical && event.key === 'ArrowRight') {
				nextIndex = (currentIndex + 1) % visibleLinks.length;
			} else if (!vertical && event.key === 'ArrowLeft') {
				nextIndex = (currentIndex - 1 + visibleLinks.length) % visibleLinks.length;
			} else if (event.key === 'Home') {
				nextIndex = 0;
			} else if (event.key === 'End') {
				nextIndex = visibleLinks.length - 1;
			}

			if (nextIndex === null || nextIndex === currentIndex) {
				return;
			}

			event.preventDefault();
			const nextLink = visibleLinks[nextIndex];
			nextLink.focus();
			activateTab(nextLink.dataset.rlTab);
		});
		
		// Restore last active tab from localStorage or URL hash
		let initialTab = null;
		
		// Priority 1: URL hash
		if (window.location.hash) {
			const hash = window.location.hash.substring(1);
			if (links.some(l => l.dataset.rlTab === hash)) {
				initialTab = hash;
				rlLog('Restoring tab from URL hash:', initialTab);
			}
		}
		
		// Priority 2: localStorage (for persistence after save)
		if (!initialTab) {
			try {
				const savedTab = localStorage.getItem('rl_framework_active_tab');
				if (savedTab && links.some(l => l.dataset.rlTab === savedTab)) {
					initialTab = savedTab;
					rlLog('Restoring tab from localStorage:', initialTab);
				}
			} catch (err) {
				// Ignore
			}
		}
		
		// Activate the initial tab
		if (initialTab) {
			activateTab(initialTab, false);
		}

		refreshTabSeparators(navWrapper);
		window.addEventListener('resize', () => refreshTabSeparators(navWrapper));
	}

	/**
	 * Hide group separators left without a visible tab in their group
	 * (for example when tab conditions hide every tab of a group).
	 */
	function syncTabSeparators(nav) {
		if (!nav) {
			return;
		}

		Array.from(nav.children).forEach((child) => {
			if (!child.classList || !child.classList.contains('rl-tabs-separator')) {
				return;
			}

			let sibling = child.nextElementSibling;
			let hasVisibleTab = false;
			while (sibling && !sibling.classList.contains('rl-tabs-separator')) {
				if (sibling.matches('a[data-rl-tab]') && sibling.style.display !== 'none') {
					hasVisibleTab = true;
					break;
				}
				sibling = sibling.nextElementSibling;
			}

			child.style.display = hasVisibleTab ? '' : 'none';
		});
	}

	/**
	 * In a horizontal (or wrapped) tab strip, hide separators whose group-start
	 * tab begins a new row or wrapped away from its rule, so a divider never
	 * lands at the start of a row.
	 */
	function syncSeparatorLayout(nav) {
		if (!nav || !nav.querySelector('.rl-tabs-separator')) {
			return;
		}

		const isColumn = window.getComputedStyle(nav).flexDirection === 'column';
		Array.from(nav.querySelectorAll('.rl-tabs-separator')).forEach((separator) => {
			if (isColumn) {
				separator.style.visibility = '';
				return;
			}

			const next = separator.nextElementSibling;
			if (!next || !next.matches('a[data-rl-tab]') || next.style.display === 'none') {
				separator.style.visibility = '';
				return;
			}

			let previousTab = separator.previousElementSibling;
			while (previousTab && (!previousTab.matches('a[data-rl-tab]') || previousTab.style.display === 'none')) {
				previousTab = previousTab.previousElementSibling;
			}

			const separatorRect = separator.getBoundingClientRect();
			const nextRect = next.getBoundingClientRect();
			const previousTop = previousTab ? previousTab.getBoundingClientRect().top : null;
			const startsRow = previousTop === null || Math.abs(previousTop - nextRect.top) > 1;
			const aligned = separatorRect.top < nextRect.bottom && separatorRect.bottom > nextRect.top;

			separator.style.visibility = (startsRow || !aligned) ? 'hidden' : '';
		});
	}

	function refreshTabSeparators(nav) {
		syncTabSeparators(nav);
		syncSeparatorLayout(nav);
	}

	function initSidebarNavigation() {
		const sidebarLinks = document.querySelectorAll('.rl-sidebar-link');
		const sectionContents = document.querySelectorAll('.rl-section-content');

		if (!sidebarLinks.length || !sectionContents.length) {
			return;
		}

		sidebarLinks.forEach((link) => {
			link.addEventListener('click', (event) => {
				event.preventDefault();
				const sectionId = link.dataset.section;

				// Update sidebar active state
				sidebarLinks.forEach((l) => l.classList.remove('rl-sidebar-active'));
				link.classList.add('rl-sidebar-active');

				// Update content visibility
				sectionContents.forEach((content) => {
					const isActive = content.dataset.sectionContent === sectionId;
					content.classList.toggle('is-active', isActive);
				});

				// Update URL hash only when explicitly enabled.
				if (shouldSyncHistory && window.history && window.history.replaceState) {
					try {
						window.history.replaceState({}, document.title, link.getAttribute('href'));
					} catch (err) {
						rlWarn('History sync blocked for sidebar navigation.', err);
					}
				}
			});
		});

		// Handle direct hash navigation
		if (window.location.hash) {
			const hash = window.location.hash.substring(1);
			const targetLink = Array.from(sidebarLinks).find((l) => l.dataset.section === hash);
			if (targetLink) {
				targetLink.click();
			}
		}
	}
	
	function openFirstAccordionInPanel(panel) {
		const firstSection = panel.querySelector('.rl-section.is-accordion');
		if (!firstSection) {
			return;
		}
		
		const toggle = firstSection.querySelector('.rl-accordion-toggle');
		const content = firstSection.querySelector('.rl-accordion-content');
		
		if (!toggle || !content) {
			return;
		}
		
		// Only open if not already open
		if (!firstSection.classList.contains('is-open')) {
			firstSection.classList.add('is-open');
			toggle.setAttribute('aria-expanded', 'true');
			content.style.maxHeight = content.scrollHeight + 'px';
			rlLog('Opened first accordion section in panel:', panel.dataset.rlPanel);
		}
	}

	function openFirstSidebarInPanel(panel) {
		const sidebarLinks = panel.querySelectorAll('.rl-sidebar-link');
		const sectionContents = panel.querySelectorAll('.rl-section-content');

		if (!sidebarLinks.length || !sectionContents.length) {
			return;
		}

		const firstLink = sidebarLinks[0];
		const target = firstLink.dataset.section;

		sidebarLinks.forEach((link) => link.classList.remove('rl-sidebar-active'));
		firstLink.classList.add('rl-sidebar-active');

		sectionContents.forEach((content) => {
			const isActive = content.dataset.sectionContent === target;
			content.classList.toggle('is-active', isActive);
		});
	}

	function updateSidebarSectionsVisibility(panel) {
		if (!panel) {
			return;
		}

		const sidebarLinks = Array.from(panel.querySelectorAll('.rl-sidebar-link'));
		const sectionContents = Array.from(panel.querySelectorAll('.rl-section-content'));

		if (!sidebarLinks.length || !sectionContents.length) {
			return;
		}

		const isFieldVisible = (field) => {
			if (!field) {
				return false;
			}
			if (field.classList.contains('is-hidden')) {
				return false;
			}
			if (field.offsetParent === null && window.getComputedStyle(field).display === 'none') {
				return false;
			}
			return true;
		};

		sectionContents.forEach((sectionContent) => {
			const sectionId = sectionContent.dataset.sectionContent;
			const link = sidebarLinks.find((item) => item.dataset.section === sectionId);
			if (!link) {
				return;
			}

			const sectionElement = sectionContent.querySelector('.rl-section');
			const isSectionHidden = sectionElement && sectionElement.classList.contains('is-hidden');

			const fields = Array.from(sectionContent.querySelectorAll('.rl-field'));
			// A section has visible fields ONLY if it's not explicitly hidden itself
			const hasVisibleFields = !isSectionHidden && fields.some(isFieldVisible);

			sectionContent.style.display = hasVisibleFields ? '' : 'none';
			link.style.display = hasVisibleFields ? '' : 'none';
			if (link.parentElement) {
				link.parentElement.style.display = hasVisibleFields ? '' : 'none';
			}
		});

		const visibleLinks = sidebarLinks.filter((link) => link.style.display !== 'none');
		const currentActive = panel.querySelector('.rl-sidebar-link.rl-sidebar-active');

		if (!visibleLinks.length) {
			return;
		}

		if (!currentActive || currentActive.style.display === 'none') {
			sidebarLinks.forEach((link) => link.classList.remove('rl-sidebar-active'));
			const firstVisible = visibleLinks[0];
			firstVisible.classList.add('rl-sidebar-active');

			sectionContents.forEach((content) => {
				const isActive = content.dataset.sectionContent === firstVisible.dataset.section;
				content.classList.toggle('is-active', isActive);
			});
		}
	}

	function updateAllSidebarSectionsVisibility() {
		document.querySelectorAll('.rl-options-page .rl-tab-panel').forEach((panel) => {
			updateSidebarSectionsVisibility(panel);
		});
	}

	function escapeSelectorValue(value) {
		if (window.CSS && typeof window.CSS.escape === 'function') {
			return window.CSS.escape(value);
		}
		return String(value).replace(/([ #;?%&,.+*~\':"!^$\[\]()=>|\/])/g, '\\$1');
	}

	function clearFieldErrorFocus() {
		document.querySelectorAll('.rl-options-page .rl-field.rl-field-error-focus').forEach((field) => {
			field.classList.remove('rl-field-error-focus');
		});
	}

	function findFieldWrapper(fieldId) {
		if (!fieldId) {
			return null;
		}

		const escapedFieldId = escapeSelectorValue(fieldId);
		let wrapper = document.querySelector('.rl-options-page .rl-field[data-field-id="' + escapedFieldId + '"]');
		if (wrapper) {
			return wrapper;
		}

		const fieldName = framework.optionField + '[' + fieldId + ']';
		const input = document.querySelector('.rl-options-page [name="' + fieldName + '"]')
			|| document.querySelector('.rl-options-page [name="' + fieldName + '[]"]');

		return input ? input.closest('.rl-field') : null;
	}

	function focusInvalidField(fieldId, errorMeta) {
		if (!fieldId) {
			return;
		}

		const targetTab = errorMeta && errorMeta.tab_id ? errorMeta.tab_id : null;
		if (targetTab) {
			const tabLink = document.querySelector('.rl-options-page .nav-tab-wrapper a[data-rl-tab="' + escapeSelectorValue(targetTab) + '"]');
			if (tabLink && !tabLink.classList.contains('nav-tab-active')) {
				tabLink.click();
			}
		}

		let wrapper = findFieldWrapper(fieldId);
		if (!wrapper) {
			return;
		}

		const sectionContent = wrapper.closest('.rl-section-content');
		if (sectionContent && sectionContent.dataset.sectionContent) {
			const sectionId = sectionContent.dataset.sectionContent;
			const sidebarLink = document.querySelector('.rl-options-page .rl-sidebar-link[data-section="' + escapeSelectorValue(sectionId) + '"]');
			if (sidebarLink) {
				sidebarLink.click();
				wrapper = findFieldWrapper(fieldId) || wrapper;
			}
		}

		clearFieldErrorFocus();
		wrapper.classList.add('rl-field-error-focus');

		wrapper.scrollIntoView({ behavior: 'smooth', block: 'center' });

		const firstInput = wrapper.querySelector('input, select, textarea, button');
		if (firstInput && typeof firstInput.focus === 'function') {
			firstInput.focus({ preventScroll: true });
		}

		window.setTimeout(() => {
			wrapper.classList.remove('rl-field-error-focus');
		}, 2500);
	}

	function initAccordions() {
		const sections = document.querySelectorAll('.rl-section.is-accordion');
		sections.forEach((section) => {
			const toggle = section.querySelector('.rl-accordion-toggle');
			const content = section.querySelector('.rl-accordion-content');

			if (!toggle || !content) {
				return;
			}

			toggle.addEventListener('click', () => {
				const isOpen = section.classList.toggle('is-open');
				toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
				if (isOpen) {
					content.style.maxHeight = content.scrollHeight + 'px';
				} else {
					content.style.maxHeight = null;
				}
			});

			// Open by default if a child field has validation errors in future.
			if (section.classList.contains('is-open')) {
				content.style.maxHeight = content.scrollHeight + 'px';
				toggle.setAttribute('aria-expanded', 'true');
			}
		});
	}
	
	function initFieldChangeListeners() {
		rlLog('Initializing field change listeners...');
		
		const form = document.querySelector('.rl-options-form');
		if (!form) {
			rlLog('No form found');
			return;
		}
		
		// Listen to all input changes
		form.addEventListener('change', function(e) {
			const target = e.target;
			const name = target.name;
			
			// Only log option fields
			if (name && name.includes(framework.optionField)) {
				const fieldId = name.match(/\[([^\]]+)\]/);
				const value = target.type === 'checkbox' ? target.checked : target.value;
				
				rlLog('📝 Field Changed:', {
					fieldId: fieldId ? fieldId[1] : name,
					type: target.type || target.tagName.toLowerCase(),
					newValue: value,
					name: name
				});
			}
		});
		
		rlLog('Field change listeners initialized');
	}

	function getFieldValue(form, fieldKey) {
		const fieldName = framework.optionField + '[' + fieldKey + ']';
		const inputs = form.querySelectorAll('[name="' + fieldName + '"], [name="' + fieldName + '[]"]');

		if (!inputs.length) {
			return null;
		}

		const input = inputs[0];

		switch (input.type) {
			case 'checkbox':
				return input.checked;

			case 'radio': {
				const checked = form.querySelector('[name="' + fieldName + '"]:checked');
				return checked ? checked.value : null;
			}

			case 'select-multiple': {
				return Array.from(input.selectedOptions).map((option) => option.value);
			}

			case 'number':
				if (input.value === '') {
					return null;
				}
				return input.step && parseFloat(input.step) !== parseInt(input.step, 10)
					? parseFloat(input.value)
					: parseInt(input.value, 10);

			default:
				return input.value;
		}
	}

	function parseJsonAttribute(raw, fallback = null) {
		if (!raw) {
			return fallback;
		}
		try {
			return JSON.parse(raw);
		} catch (err) {
			return fallback;
		}
	}

	function getCurrentFormState(form) {
		const state = {};
		if (!form) {
			return state;
		}

		const fields = Array.from(form.querySelectorAll('[name^="' + framework.optionField + '["]'));
		fields.forEach((input) => {
			const match = String(input.name || '').match(/\[([^\]]+)\]/);
			if (!match) {
				return;
			}
			const key = match[1];
			state[key] = getFieldValue(form, key);
		});

		return state;
	}

	function clearInlineError(wrapper) {
		if (!wrapper) {
			return;
		}
		wrapper.classList.remove('rl-field-inline-error-active');
		const node = wrapper.querySelector('.rl-field-inline-error');
		if (node) {
			node.textContent = '';
			node.style.display = 'none';
		}
	}

	function setInlineError(wrapper, message) {
		if (!wrapper) {
			return;
		}
		const node = wrapper.querySelector('.rl-field-inline-error');
		if (!node) {
			return;
		}
		wrapper.classList.add('rl-field-inline-error-active');
		node.textContent = String(message || '').trim();
		node.style.display = node.textContent ? '' : 'none';
	}

	function collectDependencyFields(wrapper, providerConfig) {
		const watched = new Set();
		const dependsOn = parseJsonAttribute(wrapper.dataset.dependsOn, []);
		if (Array.isArray(dependsOn)) {
			dependsOn.forEach((key) => {
				if (typeof key === 'string' && key) {
					watched.add(key);
				}
			});
		}

		const params = providerConfig && providerConfig.params && typeof providerConfig.params === 'object'
			? providerConfig.params
			: {};
		Object.keys(params).forEach((paramName) => {
			const fieldRef = params[paramName];
			if (typeof fieldRef === 'string' && fieldRef) {
				watched.add(fieldRef);
			}
		});

		return Array.from(watched);
	}

	function applyProviderOptions(wrapper, options) {
		if (!wrapper || !Array.isArray(options)) {
			return;
		}

		const select = wrapper.querySelector('select');
		if (!select) {
			return;
		}

		const previousValue = select.value;
		const hasEmptyOption = Array.from(select.options).some((o) => String(o.value) === '');
		select.innerHTML = '';

		if (hasEmptyOption) {
			const emptyOption = document.createElement('option');
			emptyOption.value = '';
			emptyOption.textContent = '';
			select.appendChild(emptyOption);
		}

		options.forEach((item) => {
			if (!item || typeof item !== 'object') {
				return;
			}
			const value = String(item.value || '');
			if (!value) {
				return;
			}
			const label = String(item.label || value);
			const option = document.createElement('option');
			option.value = value;
			option.textContent = label;
			select.appendChild(option);
		});

		if (previousValue && Array.from(select.options).some((o) => o.value === previousValue)) {
			select.value = previousValue;
		} else if (previousValue) {
			// Keep a saved value that the refreshed list no longer offers, otherwise
			// the next save would silently persist the empty/default option.
			const staleOption = document.createElement('option');
			staleOption.value = previousValue;
			staleOption.textContent = previousValue;
			select.appendChild(staleOption);
			select.value = previousValue;
			rlWarn('Provider options do not include the saved value; keeping it.', previousValue);
		} else if (hasEmptyOption) {
			select.value = '';
		}
	}

	function requestFieldOptions(form, wrapper) {
		const provider = parseJsonAttribute(wrapper.dataset.optionsProvider, null);
		if (!provider || typeof provider !== 'object') {
			return Promise.resolve([]);
		}

		const fieldId = wrapper.dataset.fieldId || '';
		if (!fieldId) {
			return Promise.resolve([]);
		}

		const payload = {
			action: provider.action || framework.provider_action,
			nonce: framework.nonce,
			field_id: fieldId,
			current_state: getCurrentFormState(form),
			provider: provider,
		};

		return $.post(framework.ajax_url, payload)
			.then((response) => {
				const data = (response && response.data) ? response.data : {};
				if (response && response.success && Array.isArray(data.options)) {
					return data.options;
				}
				return [];
			})
			.catch(() => []);
	}

	function validateFieldInline(form, wrapper) {
		if (!form || !wrapper) {
			return Promise.resolve(true);
		}

		const fieldId = wrapper.dataset.fieldId || '';
		if (!fieldId) {
			return Promise.resolve(true);
		}

		const payload = {};
		Array.from(new FormData(form).entries()).forEach(([key, value]) => {
			if (key !== 'action' && key !== 'nonce') {
				payload[key] = value;
			}
		});

		payload.action = framework.validate_action;
		payload.nonce = framework.nonce;
		payload.field_id = fieldId;

		return $.post(framework.ajax_url, payload).then((response) => {
			if (response && response.success) {
				clearInlineError(wrapper);
				return true;
			}

			const message = response && response.data && response.data.message
				? response.data.message
				: 'Invalid value.';
			setInlineError(wrapper, message);
			return false;
		}).catch(() => true);
	}

	function initDependencyProviders() {
		const form = document.querySelector('.rl-options-page form');
		if (!form) {
			return;
		}

		const providerFields = Array.from(form.querySelectorAll('.rl-field.has-options-provider'));
		if (!providerFields.length) {
			return;
		}

		providerFields.forEach((wrapper) => {
			const provider = parseJsonAttribute(wrapper.dataset.optionsProvider, {});
			const watched = collectDependencyFields(wrapper, provider);

			const refresh = () => {
				requestFieldOptions(form, wrapper).then((options) => {
					if (Array.isArray(options) && options.length) {
						applyProviderOptions(wrapper, options);
					}
					validateFieldInline(form, wrapper);
				});
			};

			watched.forEach((fieldKey) => {
				const fieldName = framework.optionField + '[' + fieldKey + ']';
				const deps = form.querySelectorAll('[name="' + fieldName + '"] , [name="' + fieldName + '[]"]');
				deps.forEach((input) => {
					input.addEventListener('change', refresh);
					input.addEventListener('input', refresh);
				});
			});

			const ownInputs = wrapper.querySelectorAll('input,select,textarea');
			ownInputs.forEach((input) => {
				input.addEventListener('change', () => validateFieldInline(form, wrapper));
				input.addEventListener('input', () => validateFieldInline(form, wrapper));
			});

			refresh();
		});
	}

	function fillSelectOptions(select, options, preserveValue = true) {
		if (!select) {
			return;
		}
		const previous = preserveValue ? select.value : '';
		select.innerHTML = '';
		const empty = document.createElement('option');
		empty.value = '';
		empty.textContent = '';
		select.appendChild(empty);

		(options || []).forEach((item) => {
			if (!item || typeof item !== 'object' || !item.value) {
				return;
			}
			const opt = document.createElement('option');
			opt.value = String(item.value);
			opt.textContent = String(item.label || item.value);
			select.appendChild(opt);
		});

		if (previous && Array.from(select.options).some((o) => o.value === previous)) {
			select.value = previous;
		}
	}

	function loadGeoOptions(endpointPath) {
		const base = String(framework.rest_base || '');
		if (!base) {
			return Promise.resolve([]);
		}
		const url = base.replace(/\/$/, '') + endpointPath;
		return $.getJSON(url).then((data) => (Array.isArray(data) ? data : [])).catch(() => []);
	}

	function initGeoFieldTypes() {
		const form = document.querySelector('.rl-options-page form');
		if (!form) {
			return;
		}

		const stateFields = Array.from(form.querySelectorAll('select.rl-geo-state[data-country-field]'));
		stateFields.forEach((stateSelect) => {
			const fieldKey = stateSelect.getAttribute('data-country-field') || '';
			if (!fieldKey) {
				return;
			}
			const countryName = framework.optionField + '[' + fieldKey + ']';
			const countryInput = form.querySelector('[name="' + countryName + '"]');
			if (!countryInput) {
				return;
			}

			const refresh = () => {
				const code = String(countryInput.value || '').toUpperCase();
				if (!code) {
					fillSelectOptions(stateSelect, []);
					return;
				}
				loadGeoOptions('/countries/' + encodeURIComponent(code) + '/subdivisions').then((options) => {
					fillSelectOptions(stateSelect, options);
				});
			};

			countryInput.addEventListener('change', refresh);
			countryInput.addEventListener('input', refresh);
			refresh();
		});

		const cityFields = Array.from(form.querySelectorAll('select.rl-geo-city'));
		cityFields.forEach((citySelect) => {
			const countryField = citySelect.getAttribute('data-country-field') || '';
			const subdivisionField = citySelect.getAttribute('data-subdivision-field') || '';
			const staticCountry = String(citySelect.getAttribute('data-country') || '').toUpperCase();

			const refresh = () => {
				let country = staticCountry;
				if (countryField) {
					const cInput = form.querySelector('[name="' + framework.optionField + '[' + countryField + ']"]');
					country = cInput ? String(cInput.value || '').toUpperCase() : country;
				}
				if (!country) {
					fillSelectOptions(citySelect, []);
					return;
				}

				let subdivision = '';
				if (subdivisionField) {
					const sInput = form.querySelector('[name="' + framework.optionField + '[' + subdivisionField + ']"]');
					subdivision = sInput ? String(sInput.value || '') : '';
				}

				const query = subdivision ? ('?subdivision=' + encodeURIComponent(subdivision)) : '';
				loadGeoOptions('/countries/' + encodeURIComponent(country) + '/municipalities' + query).then((options) => {
					fillSelectOptions(citySelect, options);
				});
			};

			if (countryField) {
				const cInput = form.querySelector('[name="' + framework.optionField + '[' + countryField + ']"]');
				if (cInput) {
					cInput.addEventListener('change', refresh);
					cInput.addEventListener('input', refresh);
				}
			}
			if (subdivisionField) {
				const sInput = form.querySelector('[name="' + framework.optionField + '[' + subdivisionField + ']"]');
				if (sInput) {
					sInput.addEventListener('change', refresh);
					sInput.addEventListener('input', refresh);
				}
			}

			refresh();
		});

		const groupFields = Array.from(form.querySelectorAll('.rl-country-state-city-field'));
		groupFields.forEach((group) => {
			const countrySelect = group.querySelector('.rl-csc-country');
			const stateSelect = group.querySelector('.rl-csc-state');
			const citySelect = group.querySelector('.rl-csc-city');
			if (!countrySelect || !stateSelect || !citySelect) {
				return;
			}

			const refreshStates = () => {
				const country = String(countrySelect.value || '').toUpperCase();
				if (!country) {
					fillSelectOptions(stateSelect, []);
					fillSelectOptions(citySelect, []);
					return;
				}
				loadGeoOptions('/countries/' + encodeURIComponent(country) + '/subdivisions').then((options) => {
					fillSelectOptions(stateSelect, options);
					refreshCities();
				});
			};

			const refreshCities = () => {
				const country = String(countrySelect.value || '').toUpperCase();
				if (!country) {
					fillSelectOptions(citySelect, []);
					return;
				}
				const subdivision = String(stateSelect.value || '');
				const query = subdivision ? ('?subdivision=' + encodeURIComponent(subdivision)) : '';
				loadGeoOptions('/countries/' + encodeURIComponent(country) + '/municipalities' + query).then((options) => {
					fillSelectOptions(citySelect, options);
				});
			};

			countrySelect.addEventListener('change', refreshStates);
			stateSelect.addEventListener('change', refreshCities);
			refreshStates();
		});
	}

	function evaluateSingleCondition(form, condition) {
		const fieldValue = getFieldValue(form, condition.field);
		const compareValue = condition.value;
		const operator = (condition.operator || 'equals').toLowerCase();

		switch (operator) {
			case 'equals':
			case '==':
				if (fieldValue === true && compareValue === '1') return true;
				if (fieldValue === false && compareValue === '0') return true;
				if (fieldValue === null && (compareValue === '0' || compareValue === false || compareValue === '')) return true;
				return String(fieldValue) === String(compareValue);
			case 'not_equals':
			case '!=':
				if (fieldValue === true && compareValue === '1') return false;
				if (fieldValue === false && compareValue === '0') return false;
				if (fieldValue === null && (compareValue === '0' || compareValue === false || compareValue === '')) return false;
				return String(fieldValue) !== String(compareValue);
			case '>':
			case 'greater_than':
				return Number(fieldValue) > Number(compareValue);
			case '>=':
			case 'greater_than_or_equal':
				return Number(fieldValue) >= Number(compareValue);
			case '<':
			case 'less_than':
				return Number(fieldValue) < Number(compareValue);
			case '<=':
			case 'less_than_or_equal':
				return Number(fieldValue) <= Number(compareValue);
			case 'in':
				return Array.isArray(compareValue)
					? compareValue.includes(fieldValue)
					: fieldValue === compareValue;
			case 'not_in':
				return Array.isArray(compareValue)
					? !compareValue.includes(fieldValue)
					: fieldValue !== compareValue;
			case 'truthy':
				return Boolean(fieldValue);
			case 'falsy':
				return !fieldValue;
			default:
				return true;
		}
	}

	/**
	 * Normalize a raw conditions value into a group object {relation, rules}.
	 * Handles:
	 *   - Already-normalized groups: {relation, rules}
	 *   - Flat arrays of rules:       [{field, operator, value}, ...]
	 *   - Single rule objects:         {field, operator, value}
	 */
	function normalizeConditions(raw) {
		if (!raw) return null;

		// Already a group object
		if (raw.rules && Array.isArray(raw.rules)) {
			return raw;
		}

		// Flat array — treat each element as a rule (AND logic)
		if (Array.isArray(raw)) {
			if (!raw.length) return null;
			return { relation: 'AND', rules: raw };
		}

		// Single rule object
		if (raw.field) {
			return { relation: 'AND', rules: [raw] };
		}

		return null;
	}

	function evaluateConditionGroup(form, group) {
		if (!group || !group.rules || !group.rules.length) {
			return true;
		}

		const relation = group.relation || 'AND';

		for (let i = 0; i < group.rules.length; i++) {
			const rule = group.rules[i];
			let result = false;

			if (rule.relation) {
				result = evaluateConditionGroup(form, rule);
			} else if (rule.field) {
				result = evaluateSingleCondition(form, rule);
			}

			if (relation === 'AND' && !result) {
				return false;
			}
			if (relation === 'OR' && result) {
				return true;
			}
		}

		return relation === 'AND';
	}

	function evaluateConditions(form, fieldWrapper) {
		if (!fieldWrapper.dataset.conditions) {
			return;
		}

		let raw;
		try {
			raw = JSON.parse(fieldWrapper.dataset.conditions);
		} catch (err) {
			return;
		}

		const conditions = normalizeConditions(raw);
		if (!conditions) {
			return;
		}

		const result = evaluateConditionGroup(form, conditions);
		fieldWrapper.classList.toggle('is-hidden', !result);
	}

	function initConditions() {
		const form = document.querySelector('.rl-options-page form');
		if (!form) {
			return;
		}

		const conditionalFields = Array.from(form.querySelectorAll('.rl-field.has-conditions, .rl-section.has-conditions'));
		if (!conditionalFields.length) {
			return;
		}

		const dependenciesMap = new Map();

		function extractFieldsFromGroup(group, set) {
			if (!group || !group.rules) return;
			group.rules.forEach((rule) => {
				if (rule.relation) {
					extractFieldsFromGroup(rule, set);
				} else if (rule.field) {
					set.add(rule.field);
				}
			});
		}

		conditionalFields.forEach((fieldWrapper) => {
			let raw;
			try {
				raw = JSON.parse(fieldWrapper.dataset.conditions);
			} catch (err) {
				return;
			}

			const conditions = normalizeConditions(raw);
			if (!conditions) return;

			const fieldKeys = new Set();
			extractFieldsFromGroup(conditions, fieldKeys);

			fieldKeys.forEach((key) => {
				if (!dependenciesMap.has(key)) {
					dependenciesMap.set(key, []);
				}
				dependenciesMap.get(key).push(fieldWrapper);
			});
		});

		function runEvaluation() {
			conditionalFields.forEach((fieldWrapper) => evaluateConditions(form, fieldWrapper));
			updateAllSidebarSectionsVisibility();
		}

		dependenciesMap.forEach((fields, fieldKey) => {
			const fieldName = framework.optionField + '[' + fieldKey + ']';
			const inputs = form.querySelectorAll('[name="' + fieldName + '"], [name="' + fieldName + '[]"]');

			inputs.forEach((input) => {
				input.addEventListener('change', runEvaluation);
				input.addEventListener('input', runEvaluation);
				if (input.type === 'checkbox' || input.type === 'radio') {
					input.addEventListener('click', runEvaluation);
				}
			});
		});

		runEvaluation();
	}

	function initTabConditions() {
		const form = document.querySelector('.rl-options-page form');
		if (!form) {
			rlLog('No form found for tab conditions');
			return;
		}

		const navWrapper = document.querySelector('.rl-options-page .nav-tab-wrapper');
		if (!navWrapper) {
			rlLog('No nav wrapper found for tab conditions');
			return;
		}

		const tabLinks = Array.from(navWrapper.querySelectorAll('a[data-rl-tab]'));
		const tabPanels = Array.from(document.querySelectorAll('.rl-options-page .rl-tab-panel'));
		
		// Parse tab conditions from data attributes
		const tabConditions = {};
		tabLinks.forEach((link) => {
			const conditionsAttr = link.getAttribute('data-tab-conditions');
			if (conditionsAttr) {
				try {
					const raw = JSON.parse(conditionsAttr);
					const normalized = normalizeConditions(raw);
					if (normalized) {
						tabConditions[link.dataset.rlTab] = normalized;
					}
				} catch (err) {
					rlError('Failed to parse tab conditions for', link.dataset.rlTab, err);
				}
			}
		});

		if (Object.keys(tabConditions).length === 0) {
			rlLog('No tab conditions found');
			return;
		}

		rlLog('Tab conditions initialized:', Object.keys(tabConditions));

		// Extract dependencies for tabs to listen to changes
		const tabDependenciesMap = new Map();
		function extractFieldsFromGroup(group, set) {
			if (!group || !group.rules) return;
			group.rules.forEach((rule) => {
				if (rule.relation) {
					extractFieldsFromGroup(rule, set);
				} else if (rule.field) {
					set.add(rule.field);
				}
			});
		}

		Object.values(tabConditions).forEach((conditions) => {
			const fieldKeys = new Set();
			extractFieldsFromGroup(conditions, fieldKeys);
			
			fieldKeys.forEach((key) => {
				if (!tabDependenciesMap.has(key)) {
					tabDependenciesMap.set(key, true);
				}
			});
		});

		function evaluateTabConditions() {
			tabLinks.forEach((link) => {
				const tabSlug = link.dataset.rlTab;
				const conditions = tabConditions[tabSlug];
				
				if (!conditions) {
					return;
				}

				// Check all conditions recursively
				const allConditionsMet = evaluateConditionGroup(form, conditions);

				// Show/hide tab link
				if (allConditionsMet) {
					link.style.display = '';
					link.classList.remove('rl-tab-hidden');
				} else {
					link.style.display = 'none';
					link.classList.add('rl-tab-hidden');
					
					// If this tab is currently active, switch to the first visible tab
					if (link.classList.contains('nav-tab-active')) {
						const firstVisibleTab = tabLinks.find(l => l.style.display !== 'none');
						if (firstVisibleTab) {
							firstVisibleTab.click();
						}
					}
				}

				// Also hide/show the corresponding panel
				const panel = tabPanels.find(p => p.dataset.rlPanel === tabSlug);
				if (panel) {
					if (allConditionsMet) {
						panel.style.display = '';
					} else {
						panel.style.display = 'none';
					}
				}
			});

			refreshTabSeparators(navWrapper);
			updateAllSidebarSectionsVisibility();
		}


		// Attach listeners to tab dependencies

		tabDependenciesMap.forEach((_, fieldKey) => {
			const fieldName = framework.optionField + '[' + fieldKey + ']';
			const inputs = form.querySelectorAll('[name="' + fieldName + '"], [name="' + fieldName + '[]"]');

			inputs.forEach((input) => {
				input.addEventListener('change', evaluateTabConditions);
				input.addEventListener('input', evaluateTabConditions);
				if (input.type === 'checkbox' || input.type === 'radio') {
					input.addEventListener('click', evaluateTabConditions);
				}
			});
		});

		evaluateTabConditions();
	}

	function initImportExport() {
		// Export functionality
		const exportBtns = document.querySelectorAll('.rl-field-export-btn');
		exportBtns.forEach(btn => {
			btn.addEventListener('click', function() {
				const jsonData = this.getAttribute('data-export-json');
				if (!jsonData) return;
				
				try {
					const blob = new Blob([jsonData], { type: "application/json" });
					const url = URL.createObjectURL(blob);
					const a = document.createElement("a");
					a.href = url;
					a.download = rlFramework.optionField + "-export.json";
					document.body.appendChild(a);
					a.click();
					document.body.removeChild(a);
					URL.revokeObjectURL(url);
					rlLog('Export downloaded successfully.');
				} catch (err) {
					rlError('Failed to generate export file:', err);
				}
			});
		});

		// Import functionality
		const importFiles = document.querySelectorAll('.rl-field-import-file');
		importFiles.forEach(fileInput => {
			fileInput.addEventListener('change', function(e) {
				const file = e.target.files[0];
				if (!file) return;

				const wrapper = this.closest('.rl-field-control');
				const textarea = wrapper.querySelector('.rl-field-import-textarea');
				const statusMsg = wrapper.querySelector('.rl-field-import-status');

				if (!textarea) return;

				const reader = new FileReader();
				reader.onload = function(evt) {
					textarea.value = evt.target.result;
					if (statusMsg) {
						statusMsg.style.display = 'block';
					}
					rlLog('Import file loaded into textarea, ready for save.');
				};
				reader.readAsText(file);
			});
		});
	}

	function initReset() {
		const resetBtns = document.querySelectorAll('.rl-field-reset-btn');
		resetBtns.forEach(btn => {
			btn.addEventListener('click', function(e) {
				const confirmMsg = this.getAttribute('data-confirm-msg');
				if (!window.confirm(confirmMsg)) {
					return;
				}
				
				const wrapper = this.closest('.rl-field-control');
				if (!wrapper) return;
				
				const hiddenInput = wrapper.querySelector('.rl-field-reset-input');
				if (hiddenInput) {
					hiddenInput.value = '1';
					// Automatically submit the form
					const form = this.closest('form');
					if (form) {
						if (typeof jQuery !== 'undefined') {
							jQuery(form).trigger('submit');
						} else {
							form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
						}
					}
				}
			});
		});

		const resetSectionBtns = document.querySelectorAll('.rl-field-reset-section-btn');
		resetSectionBtns.forEach(btn => {
			btn.addEventListener('click', function(e) {
				const confirmMsg = this.getAttribute('data-confirm-msg');
				if (!window.confirm(confirmMsg)) {
					return;
				}
				
				const wrapper = this.closest('.rl-field-control');
				if (!wrapper) return;
				
				const hiddenInput = wrapper.querySelector('.rl-field-reset-section-input');
				if (hiddenInput) {
					hiddenInput.value = this.getAttribute('data-payload');
					// Automatically submit the form
					const form = this.closest('form');
					if (form) {
						if (typeof jQuery !== 'undefined') {
							jQuery(form).trigger('submit');
						} else {
							form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
						}
					}
				}
			});
		});
	}


	$(document).ready(function () {
		rlLog('='.repeat(70));
		rlLog('🚀 RL Options Framework Initializing...');
		rlLog('Debug mode:', window.rlFrameworkDebug === true ? 'ENABLED ✅' : 'DISABLED ❌');
		rlLog('To enable debug: window.rlFrameworkDebug = true');
		
		initTooltips();
		initColorPickers();
		initExtendedFields();
		initColorPaletteFields();
		initDateTimePickers();
		initTabs();
		initSidebarNavigation();
		initAccordions();
		initConditions();
		initGeoFieldTypes();
		initDependencyProviders();
		initTabConditions();
		initImportExport();
		initReset();
		updateAllSidebarSectionsVisibility();
		
		// Open first accordion section in the active panel on page load
		const activePanel = document.querySelector('.rl-tab-panel.is-active');
		if (activePanel) {
			openFirstAccordionInPanel(activePanel);
		}
		
		// Add AJAX form submission
		const $form = $('.rl-options-page form');
		if ($form.length) {
			rlLog('✓ Form found, setting up AJAX submission');
			rlLog('Form ID:', $form.attr('id'));
			rlLog('Form fields count:', $form.find('input, select, textarea').length);
			
			// Remove default submit handler
			let isSaving = false;

			$form.off('submit').on('submit', function(e) {
				e.preventDefault();

				if (isSaving) {
					return false;
				}

				$(this).trigger('rl:validated-submit');
			}).off('rl:validated-submit').on('rl:validated-submit', function() {
				
				if (isSaving) {
					return false;
				}
				
				isSaving = true;
				
				rlLog('='.repeat(70));
				rlLog('📝 FORM SUBMISSION TRIGGERED');
				rlLog('='.repeat(70));
				
				// Rich-text fields live in TinyMCE until they are flushed to their textarea.
				if (window.tinymce && typeof window.tinymce.triggerSave === 'function') {
					try {
						window.tinymce.triggerSave();
					} catch (err) {
						rlWarn('TinyMCE sync failed.', err);
					}
				}

				const formData = $(this).serialize();
				let $submitBtn = $(this).find('button[type="submit"], input[type="submit"]');

				// In the sidebar layout the Save button lives in the tab card, outside
				// the form, and is associated with it through the `form` attribute.
				if (this.id) {
					const externalSubmit = document.querySelectorAll(
						'button[type="submit"][form="' + this.id + '"], input[type="submit"][form="' + this.id + '"]'
					);
					if (externalSubmit.length) {
						$submitBtn = $submitBtn.add(externalSubmit);
					}
				}
				
				// Log form data details
				rlLog('Form Details:');
				rlLog('  - AJAX URL:', rlFramework.ajax_url);
				rlLog('  - Form data length:', formData.length, 'bytes');
				rlLog('  - Option field prefix:', rlFramework.optionField);
				
				// Parse and log specific fields
				const formParams = new URLSearchParams(formData);
				const optionField = rlFramework.optionField;
				
				rlLog('Fields Being Saved:');
				let fieldCount = 0;
				for (const [key, value] of formParams.entries()) {
					// Only log option fields, not WordPress nonces etc
					if (key.includes(optionField)) {
						const cleanKey = key.replace(optionField + '[', '').replace(']', '');
						rlLog(`  ✓ ${cleanKey} = "${value}"`);
						fieldCount++;
					}
				}
				rlLog(`Total option fields: ${fieldCount}`);
				
				// Disable submit button and show inline progress (no modal needed).
				setButtonBusy($submitBtn, true);
				rlLog('Submit button disabled');
				rlLog('Sending AJAX request...');
				
				$.ajax({
					url: rlFramework.ajax_url,
					type: 'POST',
					data: formData + '&action=' + rlFramework.ajax_action + '&nonce=' + rlFramework.nonce,
					success: function(response) {
						rlLog('='.repeat(70));
						rlLog('✅ AJAX REQUEST SUCCESSFUL');
						rlLog('Response:', response);
						rlLog('Response type:', typeof response);
						
						setButtonBusy($submitBtn, false);
						isSaving = false;
						
						// Handle response - it might be a string or object
						let data = response;
						if (typeof response === 'string') {
							try {
								data = JSON.parse(response);
							} catch (e) {
								rlError('Failed to parse response as JSON:', e);
								rlError('Raw response:', response);
								
								closeSwalIfOpen();
								safeSwal({
									icon: 'error',
									title: 'Error',
									text: 'Invalid server response. Check console for details.',
									confirmButtonText: 'OK'
								}, 'Invalid server response. Check browser console for details.');
								rlLog('='.repeat(70));
								return;
							}
						}
						
						rlLog('Parsed data:', data);
						rlLog('data.success:', data.success);
						rlLog('data.data:', data.data);
						
						if (data.success) {
							const message = (data.data && data.data.message) || 'Settings saved successfully.';
							const saved = (data.data && data.data.saved) || {};
							
							rlLog('✓ Settings saved successfully');
							rlLog('  - Message:', message);
							rlLog('  - Saved fields:', saved);
							
							closeSwalIfOpen();
							showToast('success', message);

							if (data.data && data.data.imported) {
								window.setTimeout(function() {
									window.location.reload();
								}, 900);
							}
						} else {

							const message = (data.data && data.data.message) || (data.message) || 'Failed to save settings.';
							const fieldErrors = (data.data && data.data.field_errors) || {};
							const errorFieldIds = Object.keys(fieldErrors);
							const firstErrorFieldId = errorFieldIds.length ? errorFieldIds[0] : null;
							const firstErrorMeta = firstErrorFieldId ? fieldErrors[firstErrorFieldId] : null;
							
							rlError('❌ Save failed');
							rlError('  - Message:', message);
							rlError('  - Full response:', data);
							
							closeSwalIfOpen();
							safeSwal({
								icon: 'error',
								title: 'Error',
								text: message,
								confirmButtonText: 'OK'
							}, message).then(() => {
								if (firstErrorFieldId) {
									focusInvalidField(firstErrorFieldId, firstErrorMeta || {});
								}
							});
						}
						rlLog('='.repeat(70));
					},
					error: function(xhr, status, error) {
						rlLog('='.repeat(70));
						rlError('❌ AJAX REQUEST FAILED');
						rlError('Status:', status);
						rlError('Error:', error);
						rlError('XHR Status:', xhr.status);
						rlError('XHR Response:', xhr.responseText);
						rlError('Full XHR:', xhr);
						rlLog('='.repeat(70));
						
						setButtonBusy($submitBtn, false);
						isSaving = false;
						
						const responseText = (xhr && typeof xhr.responseText === 'string') ? xhr.responseText.trim() : '';
						const isSecurityError = xhr && xhr.status === 403;
						const isNonceFailure = responseText === '-1' || (responseText && responseText.toLowerCase().includes('security check failed'));

						closeSwalIfOpen();
						safeSwal({
							icon: 'error',
							title: 'Error',
							text: (isSecurityError || isNonceFailure)
								? 'Security check failed or session expired. Please refresh the page and try again.'
								: 'An error occurred while saving settings. Check console for details.',
							confirmButtonText: 'OK'
						}, 'An error occurred while saving settings.');
					},
					complete: function() {
						rlLog('AJAX request completed');
					}
				});
				
				return false;
			});
			
			// Add debugging for form field changes
			$form.find('select, input, textarea').on('change', function() {
				const $field = $(this);
				const fieldName = $field.attr('name');
				const fieldValue = $field.val();
				const fieldType = $field.attr('type') || $field.prop('tagName').toLowerCase();
				
				rlLog('📝 Field Changed:');
				rlLog('  - Name:', fieldName);
				rlLog('  - Type:', fieldType);
				rlLog('  - New Value:', fieldValue);
				rlLog('  - Element:', $field[0]);
			});
			
			rlLog('✓ Field change listeners attached');
		} else {
			rlError('❌ WARNING: Form not found (.rl-options-page form)');
			rlLog('Available forms:', $('form').length);
		}
		
		// Initialize WordPress Media Uploader for image fields
		let mediaUploader;
		
		$(document).on('click', '.rl-upload-image-button', function(e) {
			e.preventDefault();
			
			const $button = $(this);
			const inputId = $button.data('input-id');
			const $input = $('#' + inputId);
			const $preview = $button.siblings('.rl-image-preview');
			const $removeBtn = $button.siblings('.rl-remove-image-button');
			
			// If the uploader object has already been created, reopen it
			if (mediaUploader) {
				mediaUploader.open();
				return;
			}
			
			// Create the media uploader
			mediaUploader = wp.media({
				title: 'Choose Image',
				button: {
					text: 'Use this image'
				},
				multiple: false
			});
			
			// When an image is selected, update the input and preview
			mediaUploader.on('select', function() {
				const attachment = mediaUploader.state().get('selection').first().toJSON();
				
				$input.val(attachment.url).trigger('change');
				$preview.empty().append($('<img>', { src: attachment.url, css: { maxWidth: '200px', height: 'auto', display: 'block' } }));
				$removeBtn.show();
				
				rlLog('Image selected:', attachment.url);
			});
			
			// Open the uploader
			mediaUploader.open();
		});
		
		// Handle remove image button
		$(document).on('click', '.rl-remove-image-button', function(e) {
			e.preventDefault();
			
			const $button = $(this);
			const inputId = $button.data('input-id');
			const $input = $('#' + inputId);
			const $preview = $button.siblings('.rl-image-preview');
			
			$input.val('').trigger('change');
			$preview.html('');
			$button.hide();
			
			rlLog('Image removed');
		});
		
		rlLog('✓ Media uploader initialized');
		
		rlLog('✅ RL Options Framework Initialized Successfully');
		rlLog('='.repeat(70));
	});
})(jQuery, window, document);
