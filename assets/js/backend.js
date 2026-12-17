(function($) {
	'use strict';

	$(document).ready(function() {

		// Template
		if (typeof wp !== 'undefined' && wp.hasOwnProperty('data')) {
			var isSavedPost = false;

			wp.data.subscribe(function() {
				var editor = wp.data.select('core/editor');

				if (editor && 'hp_template' === editor.getCurrentPostType() && editor.isSavingPost() && !editor.isAutosavingPost() && editor.didPostSaveRequestSucceed()) {
					var field = $('select[name=hp_template]');

					if (field.length && field.val() !== editor.getEditedPostSlug()) {
						var interval = setInterval(function() {
							if (!editor.isSavingPost() && !isSavedPost) {
								window.location.reload();

								isSavedPost = true;
								clearInterval(interval);
							}
						}, 500);
					}
				}
			});

			$(document).on('change', 'select[name=hp_template]', function() {
				var editor = wp.data.select('core/editor'),
					value = $(this).val();

				if (!editor) {
					return;
				}

				if (value) {
					wp.data.dispatch('core/editor').unlockPostSaving('hp_template');

					// Save new template.
					if (value !== editor.getEditedPostSlug() && ['auto-draft', 'draft'].indexOf(editor.getEditedPostAttribute('status')) !== -1) {
						wp.data.dispatch('core/editor').savePost();
					}
				} else {
					wp.data.dispatch('core/editor').lockPostSaving('hp_template');
				}
			});

			$('select[name=hp_template]').trigger('change');
		}

		// Notice
		hivepress.getComponent('notice').each(function() {
			var notice = $(this);

			notice.find('button, .button').on('click', function(e) {
				var button = $(this),
					option = notice.data('option');

				if (button.is('button')) {
					option = null;
				} else if (!option) {
					return;
				}

				$.ajax({
					url: notice.data('url'),
					method: 'POST',
					data: {
						'dismissed': true,
						'option': option,
					},
					beforeSend: function(xhr) {
						xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);
					},
					complete: function(xhr) {
						if (!button.is('button')) {
							notice.slideUp(100);
						}
					},
				});

				if (!button.is('button')) {
					e.preventDefault();
				}
			});
		});

		// File select
		$(document).on('click', hivepress.getSelector('file-select'), function(e) {
			var button = $(this),
				container = button.parent().children('div').clone(),
				frame = wp.media({
					title: button.text(),
					button: {
						text: button.text(),
					},
					library: {
						type: ['image'],
					},
					multiple: false,
				});

			frame.on('select', function() {
				var attachment = frame.state().get('selection').first().toJSON();

				container.find('img').remove();
				$('<img />').attr('src', attachment.url).prependTo(container);

				button.parent().children('div').remove();
				container.prependTo(button.parent());

				container.find('input[type="hidden"]').val(attachment.id);
			});

			frame.open();

			e.preventDefault();
		});

		// File remove
		$(document).on('click', hivepress.getSelector('file-remove'), function(e) {
			var container = $(this).parent();

			container.find('img').remove();
			container.find('input[type="hidden"]').val('');

			e.preventDefault();
		});

		// Plugin deactivate
		$('a#deactivate-hivepress').on('click', function(e) {
			$.fancybox.close();
			$.fancybox.open({
				src: '#hivepress_deactivate_modal',
				touch: false,
			});

			e.preventDefault();
		});

		// MCP button
		hivepress.getComponent('mcp-button').each(function() {
			var button = $(this),
				url = button.data('url'),
				name = button.data('name'),
				form = button.closest('form'),
				passwordField = form.find('input[name=hp_mcp_password]'),
				authorizationField = form.find('input[name=hp_mcp_authorization]'),
				fields = passwordField.add(authorizationField),
				request = function(method, requestURL, data) {
					return $.ajax({
						url: requestURL,
						method: method,
						data: data,
						beforeSend: function(xhr) {
							xhr.setRequestHeader('X-WP-Nonce', hivepressCoreData.apiNonce);
						},
					});
				};

			fields.closest('tr').hide();

			fields.on('hivepress:toggle', function() {
				if (!passwordField.val()) {
					fields.closest('tr').hide();
				}
			});

			form.on('submit', function() {
				fields.prop('disabled', true);
			});

			button.on('click', function() {
				var newItem = null;

				button.prop('disabled', true);

				request('POST', url, {
					name: name,
				}).then(function(item) {
					newItem = item;

					return request('GET', url);
				}).then(function(items) {
					return items.filter(function(item) {
						return item.name === name && item.uuid !== newItem.uuid;
					}).reduce(function(promise, item) {
						return promise.then(function() {
							return request('DELETE', item._links.self[0].href);
						});
					}, $.when());
				}).done(function() {
					var password = newItem.password.replace(/\s/g, '');

					passwordField.val(password);
					authorizationField.val('Basic ' + btoa(unescape(encodeURIComponent(button.data('login') + ':' + password))));

					fields.closest('tr').show();
				}).fail(function(xhr) {
					window.alert(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : xhr.statusText);
				}).always(function() {
					button.prop('disabled', false);
				});
			});
		});
	});
})(jQuery);
