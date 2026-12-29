var hivepress = {

	/**
	 * Gets component selector.
	 */
	getSelector: function (name) {
		return '[data-component~="' + name + '"]';
	},

	/**
	 * Gets component object.
	 */
	getComponent: function (name) {
		return jQuery(this.getSelector(name));
	},

	/**
	 * Checks if URL is safe to open.
	 */
	isSafeURL: function (url) {
		try {
			return ['http:', 'https:'].includes(new URL(url, window.location.href).protocol);
		} catch (error) {
			return false;
		}
	},

	/**
	 * Checks if URL is local.
	 */
	isLocalURL: function (url) {
		try {
			return [window.location.origin, new URL(hivepressCoreData.apiURL).origin].includes(new URL(url, window.location.href).origin);
		} catch (error) {
			return false;
		}
	},

	/**
	 * Sanitizes component options.
	 */
	sanitizeOptions: function (options, depth = 0) {
		if (depth > 10) {
			return;
		}

		if (Array.isArray(options)) {
			return options.map(function (value) {
				return hivepress.sanitizeOptions(value, depth + 1);
			}).filter(function (value) {
				return value !== undefined;
			});
		}

		if (jQuery.isPlainObject(options)) {
			var sanitizedOptions = {};

			Object.keys(options).forEach(function (name) {
				var value = hivepress.sanitizeOptions(options[name], depth + 1);

				if (value !== undefined) {
					sanitizedOptions[name] = value;
				}
			});

			return sanitizedOptions;
		}

		if (['boolean', 'number'].includes(typeof options) || (typeof options === 'string' && !/[<>"'`]/.test(options))) {
			return options;
		}
	},
};

(function ($) {
	'use strict';

	var pageRequest = null;

	/**
	 * Renders page block.
	 */
	function renderPage(url, block, push, loading) {
		var container = $('[data-block=' + block + ']'),
			loadingContainer = loading ? $('[data-block=' + loading + ']') : container,
			renderURL = new URL(url),
			pageURL = null;

		if (!container.length) {
			window.location.href = url;

			return Promise.resolve();
		}

		loadingContainer.attr('data-state', 'loading');

		renderURL.searchParams.set('_render', 1);

		if (pageRequest) {
			pageRequest.abort();
		}

		pageRequest = new AbortController();

		return fetch(renderURL, {
			mode: 'same-origin',
			signal: pageRequest.signal,
		}).then(function (response) {
			if (!response.ok) {
				throw new Error();
			}

			pageURL = new URL(response.url || renderURL);

			pageURL.searchParams.delete('_render');

			return response.text();
		}).then(function (html) {
			var newContainer = $($.parseHTML(html, document, true)).filter('[data-block=' + block + ']').first();

			if (!newContainer.length) {
				throw new Error();
			}

			if (newContainer.attr('data-title')) {
				document.title = newContainer.attr('data-title');
			}

			if (push && String(pageURL) !== window.location.href) {
				if (!history.state || !history.state.hivepressBlock) {
					history.replaceState($.extend({}, history.state, { hivepressBlock: block, hivepressLoading: loading }), '');
				}

				history.pushState($.extend({}, history.state, { hivepressBlock: block, hivepressLoading: loading }), '', String(pageURL));
			}

			loadingContainer.attr('data-state', '');

			$('html, body').stop(true);

			container.replaceWith(newContainer);

			hivepress.initUI(newContainer);

			if (push) {
				var scrollContainer = $('[data-block=' + (loading || block) + ']').first();

				if (scrollContainer.length && scrollContainer.offset().top < $(window).scrollTop()) {
					$('html, body').animate({
						scrollTop: scrollContainer.offset().top,
					}, {
						duration: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 500,
						step: function (now, tween) {
							tween.end = scrollContainer.offset().top;
						},
					});
				}
			}
		}).catch(function (error) {
			if (error.name !== 'AbortError') {
				window.location.href = url;
			}
		});
	}

	hivepress.initUI = function (container = null) {
		if (container === null) {
			container = $('body');
		}

		// Link
		container.find(hivepress.getSelector('link')).on('click', function (e) {
			var url = $(this).data('url');

			if (url.indexOf('#') !== 0 && hivepress.isSafeURL(url)) {
				window.location.href = url;
			}

			e.preventDefault();
		});

		// URL
		container.find('input[type=url]').focusout(function () {
			var value = $(this).val();

			if (value && !value.startsWith('https://') && !value.startsWith('http://')) {
				$(this).val('https://' + value);
			}
		});

		// Image
		container.find(hivepress.getSelector('image')).each(function () {
			var image = $(this);

			image.on('click', function () {
				if (hivepress.isSafeURL(image.data('zoom'))) {
					$.fancybox.open({ src: new URL(image.data('zoom'), window.location.href).href }, {
						buttons: ['close'],
					});
				}
			});
		});

		// Modal
		container.find('a[href^="#"], button[data-url^="#"]').each(function () {
			var link = $(this),
				url = link.is('a') ? link.attr('href') : link.attr('data-url'),
				id = url.substring(1);

			if (id && $(document.getElementById(id)).is(hivepress.getSelector('modal'))) {
				link.on('click', function (e) {
					$.fancybox.close();
					$.fancybox.open({
						src: url,
						touch: false,
					});

					e.preventDefault();
				});
			}
		});

		// Copy
		container.find(hivepress.getSelector('copy')).each(function () {
			var element = $(this);

			element.on('click', function () {
				var input = $('<input type="text">');

				input.appendTo($('body')).val(element.text()).select();

				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(element.text()).catch(() => {
						document.execCommand('copy');
					});
				} else {
					document.execCommand('copy');
				}

				input.remove();
			});
		});

		// Storage
		container.find('[data-restore]').filter('form *').each(function () {
			var field = $(this),
				inputs = field.is(':input[name!=""]') ? field : field.find(':input[name!=""]'),
				name = 'hp_field_' + inputs.first().attr('name').replace('[]', ''),
				stored = null;

			try {
				stored = localStorage.getItem(name);
			} catch (error) { }

			if (!stored) {
				return;
			}

			try {
				stored = JSON.parse(stored);

				if (stored.expires > Date.now()) {
					stored.value.forEach(function (value, index) {
						inputs.eq(index).val(value);
					});

					setTimeout(function () {
						inputs.trigger('change');
					});

					return;
				}
			} catch (error) { }

			localStorage.removeItem(name);
		});

		container.find('[data-store]').filter('form *').each(function () {
			var field = $(this),
				inputs = field.is(':input[name!=""]') ? field : field.find(':input[name!=""]'),
				name = 'hp_field_' + inputs.first().attr('name').replace('[]', '');

			function storeValues() {
				var values = inputs.map(function () {
					return $(this).val();
				}).get();

				try {
					if (values.every(function (value) { return value === ''; })) {
						localStorage.removeItem(name);
					} else {
						localStorage.setItem(name, JSON.stringify({
							value: values,
							expires: Date.now() + 24 * 60 * 60 * 1000,
						}));
					}
				} catch (error) { }
			}

			storeValues();

			inputs.on('change', storeValues);
		});

		// Number
		container.find(hivepress.getSelector('number')).each(function () {
			var field = $(this),
				disallowedKeys = ['+', 'e'];

			field.on('keypress paste', function (e) {
				if (e.type === 'paste') {
					var text = (e.originalEvent.clipboardData || window.clipboardData).getData('text');

					for (var i = 0; i < text.length; i++) {
						if (disallowedKeys.includes(text[i])) {
							e.preventDefault();

							return;
						}
					}
				} else if (disallowedKeys.includes(e.key)) {
					e.preventDefault();
				}
			});

			if (field.data('mode') === 'range' && field.is(':visible')) {
				field.wrap('<div class="' + field.attr('class').split(' ')[0] + '--number-range" />');

				$('<div />').insertAfter(field).slider({
					min: Number(field.attr('min')),
					max: Number(field.attr('max')),
					value: Number(field.val()),

					slide: function (e, ui) {
						field.val(ui.value);
					},
				}).wrap('<div />');
			}
		});

		// Repeater
		container.find(hivepress.getSelector('repeater')).each(function () {
			var container = $(this),
				itemContainer = container.find('tbody');

			itemContainer.find(':input[required]').removeAttr('required');

			var firstItem = container.find('tr:first'),
				sampleItem = firstItem.clone();

			itemContainer.sortable({
				handle: '[data-sort]',
			});

			if (firstItem.length) {
				container.find('[data-add]').on('click', function () {
					var newItem = sampleItem.clone(),
						index = Math.random().toString(36).slice(2);

					if (index) {
						newItem.find(':input').each(function () {
							var field = $(this),
								name = field.attr('name'),
								pattern = /\[([^\]]+)\]/,
								match = name.match(pattern);

							if (match) {
								field.attr('name', name.replace(match[1], index));
							}

							if (field.attr('type') === 'checkbox') {
								var id = 'a' + Math.random().toString(36).slice(2);

								field.attr('id', id);
								field.closest('label').attr('for', id);
							} else {
								field.val('');
							}
						});

						newItem.appendTo(itemContainer);
					}

					hivepress.initUI(newItem);
				});
			}

			container.on('click', '[data-remove]', function () {
				if (container.find('tr').length > 1) {
					$(this).closest('tr').remove();
				}
			});
		});

		// Select
		container.find('select' + hivepress.getSelector('select')).each(function () {
			var field = $(this),
				rangeOptions = [],
				settings = {
					width: '100%',
					dropdownAutoWidth: false,
					minimumResultsForSearch: 20,
					templateResult: function (state) {
						if (state.hasOwnProperty('error')) {
							return state.error;
						}

						var template = state.text,
							level = 0;

						if (state.element) {
							level = parseInt($(state.element).data('level'));
							template = $('<div />').css('padding-inline-start', 20 * level + 'px').text(template);
						}

						return template;
					},
				};

			if (field.data('options')) {
				$.extend(settings, field.data('options'));
			}

			if (field.data('placeholder')) {
				settings['placeholder'] = field.data('placeholder');
			}

			if (field.data('style') === 'inline') {
				$.extend(settings, {
					containerCssClass: 'select2-selection--inline',
					dropdownCssClass: 'select2-dropdown--inline',
					width: 'resolve',
					dropdownAutoWidth: true,
					minimumResultsForSearch: -1,
				});
			}

			if (field.data('template') === 'icon') {
				var template = function (icon) {
					var output = icon.text;

					if (icon.id) {
						output = '<i class="fas fa-fw fa-' + icon.id + '"></i> ' + icon.text;
					}

					return output;
				};

				$.extend(settings, {
					templateResult: template,
					templateSelection: template,
					escapeMarkup: function (output) {
						return output;
					},
				});
			}

			if (field.data('source')) {
				$.extend(settings, {
					ajax: {
						url: field.data('source'),
						dataType: 'json',
						delay: 250,
						cache: true,
						data: function (params) {
							var term = field.data('mode') !== 'range' ? params.term : null;

							return {
								's': term,
								'search': term,
								'parent_value': field.data('parent-value'),
								'_page': params.page,
								'_wpnonce': hivepressCoreData.apiNonce,

								// @deprecated since core version 1.8.5.
								'context': 'list',
							};
						},
						processResults: function (response, params) {
							var results = [],
								more = false;

							if (response && response.hasOwnProperty('data')) {
								results = response.data;

								if (results && results.hasOwnProperty('results')) {
									more = results.page < results.total_pages;

									results = $.map(results.results, function (result) {
										return {
											id: result.id,
											text: result.title || result.name,
										};
									});
								}
							}

							if (!Array.isArray(results)) {
								results = [];
							}

							$.each(results, function (index, result) {
								if (result.id != null) {
									result.id = String(result.id);
								}
							});

							if (field.data('mode') === 'range') {
								rangeOptions = (params.page > 1 ? rangeOptions : []).concat($.grep(results, function (result) {
									return result.range !== false;
								}));

								results = $.grep(results, function (result) {
									return !result.disabled;
								});
							}

							return {
								results: results,
								pagination: {
									more: more,
								},
							};
						},
					},
				});

				if (field.data('parent')) {
					var parentField = field.closest('form').find(':input[name="' + field.data('parent') + '"]');

					if (parentField.length) {
						parentField.on('change', function () {
							field.data('parent-value', $(this).val());
							field.val(null).trigger('change');
						});
					}
				} else {
					settings['minimumInputLength'] = 3;
				}
			}

			if (field.data('input')) {
				$.extend(settings, {
					tags: true,
					tokenSeparators: [','],
				});
			}

			if (field.data('multistep')) {
				var options = [];

				field.find('option').each(function () {
					var option = $(this);

					options.push({
						id: parseInt(option.val()),
						text: option.text(),
						parent: parseInt(option.data('parent')),
					});
				});

				var currentID = parseInt(field.val()),
					currentOption = options.find(function (option) {
						return option.id === currentID;
					});

				if (currentOption && currentOption.parent) {
					var currentOptions = options.filter(function (option) {
						return option.id === currentOption.parent || option.parent === currentOption.parent;
					});

					if (currentOptions.length > 1) {
						currentOptions[0] = $.extend({}, currentOptions[0], {
							id: currentOptions[0].parent,
							text: ($('html').attr('dir') === 'rtl' ? '→ ' : '← ') + currentOptions[0].text,
						});

						field.html('').select2($.extend({}, settings, { data: currentOptions }));

						field.val(currentID).trigger('change');
					}
				} else {
					field.find('option[data-level]').remove();
				}
			}

			if (field.data('mode') === 'range' && field.prop('multiple')) {
				var templateResult = settings['templateResult'];

				$.extend(settings, {
					templateResult: function (state) {
						if (state.disabled && !state.loading) {
							return null;
						}

						return templateResult(state);
					},
				});

				field.on('select2:selecting select2:unselecting', function (e) {
					var options = rangeOptions;

					if (!field.data('source')) {
						options = field.find('option').map(function () {
							return {
								id: this.value,
								text: this.text,
								disabled: this.disabled,
							};
						}).get();
					}

					var optionIDs = options.map(function (option) {
							return option.id;
						}),
						minValues = parseInt(field.data('min-values')) || 1,
						values = field.val() || [],
						currentIndex = optionIDs.indexOf(String(e.params.args.data.id)),
						indexes = $.map(values, function (value) {
							var index = optionIDs.indexOf(value);

							return index >= 0 ? index : null;
						}).sort(function (a, b) {
							return a - b;
						}),
						firstIndex = indexes[0],
						lastIndex = indexes[indexes.length - 1],
						isRange = indexes.length === values.length && lastIndex - firstIndex === indexes.length - 1;

					if (e.type === 'select2:selecting') {
						var startIndex = null,
							endIndex = null;

						if (values.length && isRange && currentIndex >= 0 && (currentIndex === firstIndex - 1 || currentIndex === lastIndex + 1)) {
							startIndex = Math.min(currentIndex, firstIndex);
							endIndex = Math.max(currentIndex, lastIndex);
						} else if (currentIndex >= 0 && minValues > 1) {
							for (var index = currentIndex; index >= 0 && index > currentIndex - minValues; index--) {
								if (index + minValues <= options.length && !options.slice(index, index + minValues).some(function (option) {
									return option.disabled;
								})) {
									startIndex = index;
									endIndex = index + minValues - 1;

									break;
								}
							}

							if (startIndex === null) {
								e.preventDefault();

								return;
							}
						}

						field.val(null);

						if (startIndex !== null) {
							$.each(options.slice(startIndex, endIndex + 1), function (index, option) {
								var element = field.find('option').filter(function () {
									return this.value === option.id;
								});

								if (!element.length) {
									element = $(new Option(option.text, option.id));
								}

								if (field.data('source')) {
									field.append(element);
								}

								element.prop('selected', true);
							});
						}
					} else if (isRange) {
						var isMiddle = currentIndex > firstIndex && currentIndex < lastIndex,
							isAfter = isMiddle && currentIndex - firstIndex < minValues && lastIndex - currentIndex >= minValues,
							count = isMiddle ? (isAfter ? lastIndex - currentIndex : currentIndex - firstIndex) : indexes.length - 1;

						if (count < minValues) {
							field.val(null);
						} else if (isMiddle) {
							field.val($.map(indexes, function (index) {
								return (isAfter ? index >= currentIndex : index <= currentIndex) ? optionIDs[index] : null;
							}));
						}
					}
				});

				field.on('select2:select', function (e) {
					if (e.params.data.range === false) {
						field.select2('close');
					}
				});
			}

			field.on('select2:select', function () {
				var field = $(this);

				if (field.data('multistep')) {
					var currentID = parseInt(field.val()),
						currentOptions = options.filter(function (option) {
							return option.id === currentID || option.parent === currentID;
						});

					if (!currentID || currentOptions.length > 1) {
						if (!currentID) {
							currentOptions = options.filter(function (option) {
								return !option.parent;
							});
						} else {
							currentOptions[0] = $.extend({}, currentOptions[0], {
								id: currentOptions[0].parent,
								text: ($('html').attr('dir') === 'rtl' ? '→ ' : '← ') + currentOptions[0].text,
							});
						}

						field.html('').select2($.extend({}, settings, { data: currentOptions }));

						field.val(null);

						field.select2('open');

						return false;
					}
				}

				if (field.data('render')) {
					var container = field.closest('[data-model]'),
						form = field.closest('form'),
						data = new FormData(form.get(0)),
						editors = [];

					form.find(hivepress.getSelector('phone')).each(function () {
						if (this.hasOwnProperty('_iti')) {
							data.set($(this).data('name'), this._iti.getNumber());
						}
					});

					data.append('_id', container.data('id'));
					data.append('_model', container.data('model'));
					data.delete('_wpnonce');

					container.attr('data-state', 'loading');

					$.ajax({
						url: field.data('render'),
						method: 'POST',
						data: data,
						contentType: false,
						processData: false,
						beforeSend: function (xhr) {
							xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);

							if (typeof tinyMCE !== 'undefined') {
								$.each(tinymce.editors, function (index, editor) {
									if (container.has(editor.targetElm).length) {
										editors.push({
											id: editor.id,
											settings: editor.settings,
											content: editor.getContent(),
										});
									}
								});

								$.each(editors, function (index, editor) {
									var instance = tinymce.get(editor.id);

									if (instance) {
										tinymce.remove(instance);
									}
								});
							}
						},
						complete: function (xhr) {
							var response = xhr.responseJSON;

							if (typeof response !== 'undefined' && response.hasOwnProperty('data') && response.data.hasOwnProperty('html')) {
								var newContainer = $(response.data.html);

								container.replaceWith(newContainer);

								hivepress.initUI(newContainer);

								if (typeof tinyMCE !== 'undefined') {
									$.each(editors, function (index, editor) {
										tinymce.init($.extend(editor.settings, {
											selector: '#' + editor.id,
											setup: function (instance) {
												instance.on('init', function () {
													instance.setContent(editor.content);
												});
											}
										}));
									});
								}

								if (typeof grecaptcha !== 'undefined') {
									var captcha = newContainer.find('.g-recaptcha');

									if (captcha.length && captcha.data('sitekey')) {
										grecaptcha.render(captcha.get(0), {
											'sitekey': captcha.data('sitekey'),
										});
									}
								}
							}
						},
					});
				}
			});

			if (!field.data('select2-id')) {
				field.select2(settings);
			}
		});

		// Phone
		container.find(hivepress.getSelector('phone')).each(function () {
			var element = $(this),
				field = element,
				fieldName = field.attr('name'),
				settings = {
					strictMode: true,
					separateDialCode: true,
					onlyCountries: [],

					loadUtils: () => import(intlTelInputData.utilsURL),
				};

			if (element.data('countries')) {
				settings['onlyCountries'] = element.data('countries');
			}

			if (element.data('country')) {
				settings['initialCountry'] = element.data('country');
			}

			if (element.is('input')) {
				$.extend(settings, {
					i18n: window.intlTelInputi18n,

					hiddenInput: (telInputName) => ({
						phone: fieldName,
					}),
				});

				field.data('name', fieldName);
				field.removeAttr('name');
			} else {
				field = $('<input>');

				field.val(element.text());
			}

			try {
				var iti = window.intlTelInput(field.get(0), settings);
			} catch (error) {
				field.siblings('input[name="' + fieldName + '"]').remove();

				field.attr('name', fieldName);

				return;
			}

			if (element.is('input')) {
				this._iti = iti;
			} else {
				iti.promise.then(() => {
					var formattedNumber = field.val(),
						countryData = iti.getSelectedCountryData();

					if (settings.onlyCountries.length !== 1 && countryData && countryData.dialCode) {
						formattedNumber = '+' + countryData.dialCode + ' ' + formattedNumber;
					}

					element.text(formattedNumber);

					iti.destroy();
				});
			}
		});

		// Date
		container.find(hivepress.getSelector('date')).each(function () {
			var field = $(this),
				ranges = field.data('ranges'),
				settings = {
					allowInput: true,
					altInput: true,
					dateFormat: 'Y-m-d',
					altFormat: 'Y-m-d',
					defaultHour: 0,
					disable: [],
					disableMobile: true,
					onReady: function (selectedDates, dateStr, instance) {
						$(instance.altInput).attr('inputmode', 'none');
					},
					onOpen: function (selectedDates, dateStr, instance) {
						$(instance.altInput).prop('readonly', true);

						$(instance.element).find('[data-clear]').show();
					},
					onClose: function (selectedDates, dateStr, instance) {
						$(instance.altInput).prop('readonly', false);
						$(instance.altInput).blur();

						$(instance.element).find('[data-clear]').hide();

						if ($(instance.element).data('reset')) {
							instance.clear();

							$(instance.element).data('reset', false);
						}
					}
				};

			$.extend(settings, hivepress.sanitizeOptions(field.data('options')));

			if (field.is('div')) {
				settings['wrap'] = true;
				settings['altInputClass'] = '';

				field.find('[data-clear]').on('click', function () {
					field.data('reset', true);
				});
			}

			if (field.data('format')) {
				settings['dateFormat'] = field.data('format');
			}

			if (field.data('display-format')) {
				settings['altFormat'] = field.data('display-format');
			}

			if (field.data('time')) {
				settings['enableTime'] = true;
			}

			if (field.is('[data-offset]')) {
				settings['minDate'] = new Date().fp_incr(field.data('offset'));
			}

			if (field.data('min-date')) {
				settings['minDate'] = field.data('min-date');
			}

			if (field.is('[data-window]')) {
				settings['maxDate'] = new Date().fp_incr(field.data('window'));
			}

			if (field.data('max-date')) {
				settings['maxDate'] = field.data('max-date');
			}

			if (field.data('enabled-dates')) {
				settings['enable'] = field.data('enabled-dates');
			}

			if (field.data('disabled-dates')) {
				settings['disable'] = field.data('disabled-dates');
			}

			if (field.data('disabled-days')) {
				var disabledDays = field.data('disabled-days');

				if (disabledDays.length) {
					function disableDate(date) {
						return disabledDays.indexOf(date.getDay()) !== -1;
					}

					settings['disable'].push(disableDate);
				}
			}

			if (ranges) {
				settings['onDayCreate'] = function (dObj, dStr, fp, dayElem) {
					if (dayElem.className.includes('disabled')) {
						return;
					}

					var time = Math.floor(dayElem.dateObj.getTime() / 1000) - dayElem.dateObj.getTimezoneOffset() * 60;

					$.each(ranges, function (index, range) {
						if (range.start <= time && time < range.end) {
							$('<span class="flatpickr-day-label" />').text(new DOMParser().parseFromString(range.label, 'text/html').body.textContent).appendTo(dayElem);
							dayElem.className += ' flatpickr-status';

							if (range.hasOwnProperty('status')) {
								dayElem.className += ' flatpickr-status--' + range.status;
							}

							return false;
						}
					});
				};
			}

			if (field.data('mode')) {
				settings['mode'] = field.data('mode');

				if (field.data('mode') === 'multiple') {
					$.extend(settings, {
						conjunction: '; ',
					});
				} else if (field.data('mode') === 'range') {
					var fields = field.parent().find('input[type="hidden"]').not(field),
						minLength = field.data('min-length'),
						maxLength = field.data('max-length');

					field.parent().on('change', function (e) {
						if (!fields.is(e.target)) {
							e.stopPropagation();
						}
					});

					function disableDates(selectedDates, instance) {
						if (selectedDates.length !== 1 || !ranges) {
							return;
						}

						var time = Math.floor(selectedDates[0].getTime() / 1000) - selectedDates[0].getTimezoneOffset() * 60,
							prevTime = null,
							nextTime = null;

						$.each(ranges, function (index, range) {
							if (range.hasOwnProperty('status') && range.status === 'error') {
								if (range.start <= time && time < range.end) {
									instance.clear();

									prevTime = null;
									nextTime = null;

									return false;
								} else if (time >= range.end) {
									prevTime = range.end;
								} else if (time < range.start) {
									nextTime = range.start;

									return false;
								}
							}
						});

						if (!prevTime && !nextTime) {
							return;
						}

						$.each(instance.days.children, function (index, dayElem) {
							var dayTime = Math.floor(dayElem.dateObj.getTime() / 1000) - dayElem.dateObj.getTimezoneOffset() * 60;

							if ((prevTime && dayTime < prevTime) || (nextTime && dayTime > nextTime)) {
								dayElem.className += ' flatpickr-disabled';
							}
						});
					}

					$.extend(settings, {
						defaultDate: [fields.eq(0).val(), fields.eq(1).val()],
						errorHandler: function (error) { },
						onChange: function (selectedDates, dateStr, instance) {
							disableDates(selectedDates, instance);

							if (selectedDates.length === 2) {
								if (minLength || maxLength) {
									var length = Math.floor((selectedDates[1].getTime() - selectedDates[0].getTime()) / (1000 * 86400)),
										shift = 0;

									if (length < minLength) {
										shift = minLength - length;
									} else if (length > maxLength) {
										shift = maxLength - length;
									}

									if (shift) {
										selectedDates[1].setDate(selectedDates[1].getDate() + shift);

										instance.setDate(selectedDates);
										instance.open();
									}
								}

								var formattedDates = selectedDates.map(function (date) {
									return hivepress.dateFormatter.formatDate(date, settings['dateFormat']);
								});

								fields.eq(0).val(formattedDates[0]);
								fields.eq(1).val(formattedDates[1]);
							} else {
								fields.eq(0).val('');
								fields.eq(1).val('');
							}

							if (selectedDates.length !== 1) {
								fields.eq(0).trigger('change');
							}
						},
						onMonthChange: function (selectedDates, dateStr, instance) {
							disableDates(selectedDates, instance);
						},
					});
				}
			}

			$.extend(settings, {
				time_24hr: settings['altFormat'].indexOf('a') === -1 && settings['altFormat'].indexOf('A') === -1,
				parseDate: function (date, format) {
					var parsedDate = hivepress.dateFormatter.parseDate(date, format);

					if (format === 'U') {
						parsedDate = new Date(parsedDate.toLocaleString('en-US', {
							timeZone: 'UTC',
						}));
					}

					return parsedDate;
				},
				formatDate: function (date, format) {
					var formattedDate = hivepress.dateFormatter.formatDate(date, format);

					if (format === 'U') {
						formattedDate = parseInt(formattedDate) - date.getTimezoneOffset() * 60;
					}

					return formattedDate;
				},
			});

			field.removeAttr('data-prev-arrow data-next-arrow');

			field.flatpickr(settings);
		});

		// Time
		container.find(hivepress.getSelector('time')).each(function () {
			var field = $(this),
				settings = {
					allowInput: true,
					altInput: true,
					noCalendar: true,
					enableTime: true,
					dateFormat: 'U',
					altFormat: 'g:i A',
					defaultHour: 0,
					disableMobile: true,
					parseDate: function (date, format) {
						var parsedDate = hivepress.dateFormatter.parseDate(date, format);

						if (format === 'U') {
							parsedDate = new Date(parsedDate.toLocaleString('en-US', {
								timeZone: 'UTC',
							}));
						}

						return parsedDate;
					},
					formatDate: function (date, format) {
						if (format === 'U') {
							return date.getHours() * 3600 + date.getMinutes() * 60 + date.getSeconds();
						}

						return hivepress.dateFormatter.formatDate(date, format);
					},
					onReady: function (selectedDates, dateStr, instance) {
						$(instance.altInput).attr('inputmode', 'none');
					},
					onOpen: function (selectedDates, dateStr, instance) {
						$(instance.altInput).prop('readonly', true);

						$(instance.element).find('[data-clear]').show();
					},
					onClose: function (selectedDates, dateStr, instance) {
						$(instance.altInput).prop('readonly', false);
						$(instance.altInput).blur();

						$(instance.element).find('[data-clear]').hide();

						if ($(instance.element).data('reset')) {
							instance.clear();

							$(instance.element).data('reset', false);
						}
					}
				};

			$.extend(settings, hivepress.sanitizeOptions(field.data('options')));

			if (field.is('div')) {
				settings['wrap'] = true;
				settings['altInputClass'] = '';

				field.find('[data-clear]').on('click', function () {
					field.data('reset', true);
				});
			}

			if (field.data('display-format')) {
				settings['altFormat'] = field.data('display-format');
			}

			if (settings['altFormat'].indexOf('a') === -1 && settings['altFormat'].indexOf('A') === -1) {
				settings['time_24hr'] = true;
			}

			field.removeAttr('data-prev-arrow data-next-arrow');

			field.flatpickr(settings);
		});

		// File upload
		container.find('input[type=file]' + hivepress.getSelector('file-upload')).each(function () {
			var field = $(this),
				container = field.parents('[data-model]:first'),
				submitButton = field.closest('form').find(':submit'),
				selectLabel = field.closest('label'),
				selectButton = selectLabel.find('button').first(),
				messageContainer = selectLabel.parent().find(hivepress.getSelector('messages')).first(),
				responseContainer = selectLabel.parent().children('div').first();

			field.fileupload({
				url: field.data('url'),
				dataType: 'json',
				paramName: 'file',
				limitConcurrentUploads: 2,
				dropZone: selectLabel,
				pasteZone: null,
				formData: {
					'parent_model': container.data('model'),
					'parent_field': field.data('name'),
					'parent': container.data('id'),
					'render': true,
					'_wpnonce': hivepressCoreData.apiNonce,
				},
				add: function (e, data) {
					var maxSize = field.data('max-size'),
						maxFiles = field.data('max-files'),
						messages = field.data('messages');

					messageContainer.hide().html('');

					if (maxSize && data.files[0].size > maxSize) {
						messageContainer.html('<div>' + messages.max_size + '</div>').show();

						return;
					}

					if (maxFiles && (responseContainer.children().length + data.originalFiles.length) > maxFiles) {
						messageContainer.html('<div>' + messages.max_files + '</div>').show();

						return;
					}

					data.submit();
				},
				start: function () {
					field.prop('disabled', true);

					selectButton.prop('disabled', true);
					selectButton.attr('data-state', 'loading');

					if (submitButton.length) {
						submitButton.prop('disabled', true);
						submitButton.attr('data-state', 'loading');
					}

					messageContainer.hide().html('');
				},
				stop: function () {
					field.prop('disabled', false);

					selectButton.prop('disabled', false);
					selectButton.attr('data-state', '');

					if (submitButton.length) {
						submitButton.prop('disabled', false);
						submitButton.attr('data-state', '');
					}
				},
				always: function (e, data) {
					var response = data.jqXHR.responseJSON;

					if (data.jqXHR.status < 400 && response.hasOwnProperty('data')) {
						if (field.prop('multiple')) {
							responseContainer.append(response.data.html);
						} else {
							responseContainer.html(response.data.html);
						}
					} else if (response.hasOwnProperty('error')) {
						if (response.error.hasOwnProperty('errors')) {
							$.each(response.error.errors, function (index, error) {
								messageContainer.append('<div>' + error.message + '</div>');
							});
						} else if (response.error.hasOwnProperty('message')) {
							messageContainer.html('<div>' + response.error.message + '</div>');
						}

						if (!messageContainer.is(':empty')) {
							messageContainer.show();
						}
					} else if (data.jqXHR.status >= 400 && response.message) {
						messageContainer.html($('<div />').text(response.message)).show();
					}
				},
			});
		});

		// Sortable
		container.find(hivepress.getSelector('sortable')).each(function () {
			var container = $(this);

			container.sortable({
				stop: function () {
					if (container.children().length > 1) {
						container.children().each(function (index) {
							if (!hivepress.isLocalURL($(this).data('url'))) {
								return;
							}

							$.ajax({
								url: $(this).data('url'),
								method: 'POST',
								data: {
									'sort_order': index,
								},
								beforeSend: function (xhr) {
									xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);
								},
							});
						});
					}
				},
			});
		});

		// Chart
		container.find(hivepress.getSelector('chart')).each(function () {
			var canvas = $(this),
				chart = new Chart(canvas, {
					type: 'line',
					options: {
						plugins: {
							legend: {
								rtl: $('html').attr('dir') === 'rtl',
							},
							tooltip: {
								rtl: $('html').attr('dir') === 'rtl',
							},
						},
						scales: {
							y: {
								beginAtZero: true,
								ticks: {
									stepSize: 1,
								},
							},
							x: {
								type: 'time',
								time: {
									tooltipFormat: 'MMM D, YYYY',
									unit: 'week',
									displayFormats: {
										'week': 'MMM D, YYYY',
									},
								},
							},
						},
					},
					data: {
						labels: canvas.data('labels'),
						datasets: canvas.data('datasets'),
					},
				});
		});

		// Render
		container.find('[data-render]').each(function () {
			var element = $(this),
				renderSettings = element.data('render');

			if (!renderSettings || element.is('form, input, select, textarea')) {
				return;
			}

			if (!renderSettings.url) {
				element.on('click', 'a[href]', function (e) {
					var url = this.href;

					if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || !hivepress.isLocalURL(url)) {
						return;
					}

					renderPage(url, renderSettings.block, true, renderSettings.loading);

					e.preventDefault();
				});
			} else {
				var currentPage = 1,
					maxPage = 1;

				if (renderSettings.hasOwnProperty('pages')) {
					maxPage = renderSettings.pages;
				}

				renderSettings = $.extend({ type: 'replace' }, renderSettings);

				function renderBlock() {
					var url = new URL(renderSettings.url),
						container = $('[data-block=' + renderSettings.block + ']'),
						loadingContainer = $();

					if (!hivepress.isLocalURL(url)) {
						return;
					}

					if (!container.length) {
						if (renderSettings.hasOwnProperty('interval')) {
							clearInterval(renderInterval);
						}

						return;
					}

					if (element.is('button')) {
						element.attr('data-state', 'loading');
					}

					if (!renderSettings.hasOwnProperty('interval')) {
						loadingContainer = renderSettings.loading ? $('[data-block=' + renderSettings.loading + ']') : container;

						loadingContainer.attr('data-state', 'loading');
					}

					url.searchParams.set('_render', true);

					if (currentPage < maxPage) {
						url.searchParams.set('_page', currentPage + 1);
					}

					$.ajax({
						url: url,
						method: 'GET',
						contentType: false,
						processData: false,
						beforeSend: function (xhr) {
							if ($('body').hasClass('logged-in')) {
								xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);
							}
						},
						complete: function (xhr) {
							var response = xhr.responseJSON;

							loadingContainer.attr('data-state', '');

							if (typeof response !== 'undefined' && response.hasOwnProperty('data') && response.data.hasOwnProperty('html')) {
								var newContainer = $(response.data.html);

								if (element.is('button')) {
									element.attr('data-state', '');
								}

								if ('append' === renderSettings.type) {
									container.append(newContainer);
								} else {
									container.replaceWith(newContainer);
								}

								if (currentPage < maxPage - 1) {
									currentPage++;
								} else if (maxPage > 1) {
									element.remove();
								}

								hivepress.initUI(newContainer);
							}
						},
					});
				}

				if (renderSettings.hasOwnProperty('interval')) {
					var renderInterval = setInterval(renderBlock, renderSettings.interval * 1000);
				} else {
					element.on('click', function (e) {
						e.preventDefault();

						renderBlock();
					});
				}
			}
		});

		// Form
		var forms = container.find(hivepress.getSelector('form'));

		if (container.is('form')) {
			forms = container;
		}

		forms.each(function () {
			var form = $(this),
				captcha = form.find('.g-recaptcha'),
				captchaId = $('.g-recaptcha').index(captcha.get(0)),
				submitButton = form.find(':submit'),
				renderSettings = form.data('render');

			if (form.data('autosubmit') === true) {
				var submitTimeout = null;

				form.attr('data-autosubmit', 'active');

				form.on('change', function () {
					clearTimeout(submitTimeout);

					if (!$.fancybox.getInstance()) {
						submitTimeout = setTimeout(function () {
							form.submit();
						}, 400);
					}
				});

				form.on('submit', function () {
					clearTimeout(submitTimeout);
				});
			}

			if (renderSettings) {
				renderSettings = $.extend({ event: 'change', type: 'replace' }, renderSettings);

				if ('change' === renderSettings.event) {
					form.on('change', function () {
						var container = $('[data-block=' + renderSettings.block + ']'),
							loadingContainer = renderSettings.loading ? $('[data-block=' + renderSettings.loading + ']') : container,
							data = new FormData(form.get(0)),
							request = form.data('renderRequest');

						if (!container.length) {
							return;
						}

						if (request && loadingContainer.attr('data-state') === 'loading') {
							request.abort();
						}

						loadingContainer.attr('data-state', 'loading');

						data.append('_render', true);
						data.delete('_wpnonce');

						form.data('renderRequest', $.ajax({
							url: renderSettings.url,
							method: 'POST',
							data: data,
							contentType: false,
							processData: false,
							beforeSend: function (xhr) {
								if ($('body').hasClass('logged-in')) {
									xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);
								}
							},
							complete: function (xhr) {
								var response = xhr.responseJSON;

								loadingContainer.attr('data-state', '');

								if (typeof response !== 'undefined' && response.hasOwnProperty('data') && response.data.hasOwnProperty('html')) {
									var newContainer = $(response.data.html);

									if ('append' === renderSettings.type) {
										container.append(newContainer);
									} else {
										container.replaceWith(newContainer);
									}

									hivepress.initUI(newContainer);
								}
							},
						}));
					});
				}
			}

			form.on('submit', function () {
				submitButton.prop('disabled', true);
				submitButton.attr('data-state', 'loading');
			});

			if (form.data('action')) {
				var messageContainer = form.find(hivepress.getSelector('messages')).first(),
					messageClass = messageContainer.attr('class').split(' ')[0];

				form.on('submit', function (e) {
					if (typeof tinyMCE !== 'undefined') {
						tinyMCE.triggerSave();
					}

					var formData = new FormData(form.get(0));

					messageContainer.hide().html('').removeClass(messageClass + '--success ' + messageClass + '--error');

					if (form.data('resubmit')) {
						formData.append('_resubmit', true);
					}

					if (renderSettings && renderSettings.event === 'submit') {
						var renderContainer = $('[data-block=' + renderSettings.block + ']'),
							loadingContainer = renderSettings.loading ? $('[data-block=' + renderSettings.loading + ']') : renderContainer;

						if (renderContainer.length) {
							loadingContainer.attr('data-state', 'loading');

							formData.append('_render', true);
						}
					}

					$.ajax({
						url: form.data('action'),
						method: 'POST',
						data: formData,
						contentType: false,
						processData: false,
						beforeSend: function (xhr) {
							var method = form.data('method') ? form.data('method') : form.attr('method');

							if (method !== 'POST') {
								xhr.setRequestHeader('X-HTTP-Method-Override', method);
							}

							if ($('body').hasClass('logged-in') || $('body').hasClass('wp-admin')) {
								xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);
							}
						},
						complete: function (xhr) {
							var response = xhr.responseJSON,
								redirect = form.data('redirect');

							if (form.data('resubmit') && xhr.status < 400 && response && response.data && response.data.resubmit === true) {
								form.trigger('submit');

								return;
							}

							submitButton.prop('disabled', false);
							submitButton.attr('data-state', '');

							if (typeof grecaptcha !== 'undefined' && captcha.length) {
								grecaptcha.reset(captchaId);
							}

							if (response == null || (xhr.status < 400 && response.hasOwnProperty('data'))) {
								if (response && response.data && response.data.message) {
									messageContainer.addClass(messageClass + '--success').html($('<div />').text(response.data.message)).show();
								} else if (form.data('message') && ![202, 307].includes(xhr.status)) {
									messageContainer.addClass(messageClass + '--success').html('<div>' + form.data('message') + '</div>').show();
								}

								if (redirect || [202, 307].includes(xhr.status)) {
									if (typeof redirect === 'string') {
										window.location.replace(redirect);
									} else {
										window.location.reload(true);
									}
								} else if (form.data('reset') || !form.is('[data-id]')) {
									form.trigger('reset');

									form.find(hivepress.getSelector('file-upload')).each(function () {
										var field = $(this),
											selectLabel = field.closest('label'),
											responseContainer = selectLabel.parent().children('div').first();

										responseContainer.html('');
									});
								}
							} else if (response.hasOwnProperty('error')) {
								if (response.error.hasOwnProperty('errors')) {
									$.each(response.error.errors, function (index, error) {
										messageContainer.append('<div>' + error.message + '</div>');
									});
								} else if (response.error.hasOwnProperty('message')) {
									messageContainer.html('<div>' + response.error.message + '</div>');
								}

								if (!messageContainer.is(':empty')) {
									messageContainer.addClass(messageClass + '--error').show();
								}
							} else if (xhr.status >= 400 && response.message) {
								messageContainer.html($('<div />').text(response.message)).addClass(messageClass + '--error').show();
							}

							if (messageContainer.is(':visible') && form.offset().top < $(window).scrollTop()) {
								$('html, body').animate({
									scrollTop: form.offset().top,
								}, 500);
							}

							if (renderSettings && renderSettings.event === 'submit' && renderContainer.length) {
								loadingContainer.attr('data-state', '');

								if (typeof response !== 'undefined' && response.hasOwnProperty('data') && response.data.hasOwnProperty('html')) {
									var newContainer = $(response.data.html);

									if ('append' === renderSettings.type) {
										renderContainer.append(newContainer);
									} else {
										renderContainer.replaceWith(newContainer);
									}

									hivepress.initUI(newContainer);
								}
							}
						},
					});

					e.preventDefault();
				});
			} else if (renderSettings && renderSettings.event === 'submit' && form.attr('method') === 'GET') {
				form.on('submit', function (e) {
					var url = new URL(form.attr('action'), window.location.href);

					if (!$('[data-block=' + renderSettings.block + ']').length || !hivepress.isLocalURL(url)) {
						return;
					}

					$.fancybox.close();

					setTimeout(function () {
						url.search = form.serialize();

						renderPage(url, renderSettings.block, true, renderSettings.loading).finally(function () {
							submitButton.prop('disabled', false);
							submitButton.attr('data-state', '');
						});
					});

					e.preventDefault();
				});
			}

			form.find('input[readonly], textarea[readonly]').on('click', function () {
				this.select();

				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(this.value).catch(() => {
						document.execCommand('copy');
					});
				} else {
					document.execCommand('copy');
				}
			});
		});

		// Field
		container.find(hivepress.getSelector('field')).each(function () {
			var field = $(this),
				parents = field.data('parent'),
				parentFields = [];

			if (parents) {
				if (typeof parents !== 'object') {
					var parentName = parents;

					parents = {};
					parents[parentName] = null;
				}

				$.each(parents, function (name, values) {
					var parentField = field.closest('form').find(':input[name="' + name + '"],:input[name="' + name + '[]"]');

					if (parentField.length) {
						parentFields.push({
							field: parentField,
							values: values,
						});
					}
				});

				if (field.parent().is('td')) {
					field = field.closest('tr');
				} else if (field.is(':input')) {
					field = field.closest('div');
				}

				if (parentFields.length) {
					var isVisible = function () {
						return parentFields.every(function (parent) {
							var values = parent.field.is(':checkbox, :radio') ? parent.field.filter(':checked').map(function () {
								return $(this).val();
							}).get() : $.makeArray(parent.field.val());

							if (parent.field.parentsUntil('form').filter(function () {
								return this.style.display === 'none';
							}).length) {
								return false;
							}

							if (parent.values === null) {
								return values.some(function (value) {
									return !$.isEmptyObject(value);
								});
							}

							return (values.length ? values : ['']).some(function (value) {
								return $.inArray(String(value), parent.values) !== -1;
							});
						});
					};

					var visible = isVisible();

					if (!visible) {
						field.hide();
					}

					$.each(parentFields, function (index, parent) {
						parent.field.on('input change hivepress:toggle', function () {
							if (isVisible() !== visible) {
								visible = !visible;

								field.toggle(visible);
								field.find(':input').trigger('hivepress:toggle');
							}
						});
					});
				}
			}
		});

		$(document).trigger('hivepress:init', [container]);
	}

	$(document).ready(function () {

		// Date formatter
		hivepress.dateFormatter = new DateFormatter();

		// Date picker
		var language = hivepressCoreData.language;

		if ($('html').attr('dir') === 'rtl') {
			flatpickr.setDefaults({
				position: 'auto right',
			});
		}

		if (language === 'el') {
			language = 'gr';
		}

		if (flatpickr.l10ns.hasOwnProperty(language)) {
			var dateSettings = flatpickr.l10ns[language];

			flatpickr.localize(dateSettings);

			hivepress.dateFormatter = new DateFormatter({
				dateSettings: {
					days: dateSettings.weekdays.longhand,
					daysShort: dateSettings.weekdays.shorthand,
					months: dateSettings.months.longhand,
					monthsShort: dateSettings.months.shorthand,
					meridiem: dateSettings.hasOwnProperty('amPM') ? dateSettings.amPM : ['AM', 'PM'],
				},
			});
		}

		// File delete
		$(document).on('click tap touchstart', hivepress.getSelector('file-delete'), function (e) {
			var container = $(this).parent();

			if (hivepress.isLocalURL($(this).data('url'))) {
				$.ajax({
					url: $(this).data('url'),
					method: 'DELETE',
					beforeSend: function (xhr) {
						xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);
					},
				});
			}

			container.remove();

			e.preventDefault();
		});

		// Page history
		$(window).on('popstate', function (e) {
			var state = e.originalEvent.state;

			if (state && state.hivepressBlock) {
				renderPage(window.location.href, state.hivepressBlock, false, state.hivepressLoading);
			}
		});

		// Initialize UI
		hivepress.initUI();
	});
})(jQuery);
