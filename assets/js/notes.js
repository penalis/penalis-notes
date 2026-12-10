(function () {
	'use strict';

	if (typeof window.penalisNotesData === 'undefined') {
		return;
	}

	var cfg = window.penalisNotesData;

	var state = {
		notes: [],
		visible: Boolean(cfg.visible),
		creatingCard: null,
		activeKebab: null,
		fabAddBtn: null,
		fabToggleBtn: null,
		fabCountBadge: null,
		stickyElements: []
	};

	var TYPE_META = {
		note: { label: 'Note', color: 'Yellow' },
		important: { label: 'Important', color: 'Red' },
		info: { label: 'Info', color: 'Purple' },
		idea: { label: 'Idea', color: 'Green' }
	};

	function apiRequest(method, path, body) {
		var options = {
			method: method,
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': cfg.nonce
			}
		};

		if (body !== undefined) {
			options.headers['Content-Type'] = 'application/json';
			options.body = JSON.stringify(body);
		}

		return fetch(cfg.restUrl + path, options).then(function (res) {
			return res.json().catch(function () {
				return {};
			}).then(function (data) {
				if (!res.ok) {
					var err = new Error(data && data.message ? data.message : 'Something went wrong.');
					err.status = res.status;
					throw err;
				}
				return data;
			});
		});
	}

	function showToast(message, isError) {
		var existing = document.querySelector('.pn-toast');
		if (existing) {
			existing.remove();
		}

		var toast = document.createElement('div');
		toast.className = 'pn-toast' + (isError ? ' pn-toast--error' : '');
		toast.setAttribute('role', 'status');
		toast.textContent = message;
		document.body.appendChild(toast);

		window.setTimeout(function () {
			if (toast.parentNode) {
				toast.remove();
			}
		}, 3200);
	}

	function getPageTitle() {
		var h1 = document.querySelector('#wpbody-content .wrap h1, #wpbody-content h1');
		if (h1 && h1.textContent) {
			return h1.textContent.trim().slice(0, 200);
		}
		return document.title.replace(/\s*[‹<].*$/, '').trim().slice(0, 200);
	}

	function pctToPx(pct) {
		var w = Math.max(document.body.clientWidth || window.innerWidth, 320);
		return (pct / 100) * w;
	}

	function pxToPct(px) {
		var w = Math.max(document.body.clientWidth || window.innerWidth, 320);
		return Math.max(0, Math.min(100, (px / w) * 100));
	}

	function clampLeft(px) {
		var maxLeft = Math.max(12, window.innerWidth - 260);
		return Math.min(Math.max(12, px), maxLeft);
	}

	function clampTop(px) {
		var minTop = 44;
		var maxTop = Math.max(minTop, document.documentElement.scrollHeight - 250, window.innerHeight - 250);
		return Math.min(Math.max(minTop, px), maxTop);
	}

	function formatDate(mysqlDate) {
		if (!mysqlDate) {
			return '';
		}
		var parts = String(mysqlDate).split(' ');
		var d = (parts[0] || '').split('-');
		var t = (parts[1] || '').slice(0, 5);
		if (d.length === 3) {
			return d[2] + '/' + d[1] + '/' + d[0] + (t ? ' ' + t : '');
		}
		return mysqlDate;
	}

	function renderSafeTextWithLinks(container, text) {
		container.textContent = '';
		var str = String(text || '');
		var urlRegex = /(https?:\/\/[^\s<>"']+)/g;
		var lastIndex = 0;
		var match;

		while ((match = urlRegex.exec(str)) !== null) {
			if (match.index > lastIndex) {
				container.appendChild(document.createTextNode(str.slice(lastIndex, match.index)));
			}
			var rawUrl = match[0];
			var trailing = '';
			while (/[.,;:!?)]$/.test(rawUrl)) {
				trailing = rawUrl.slice(-1) + trailing;
				rawUrl = rawUrl.slice(0, -1);
			}
			if (rawUrl) {
				var a = document.createElement('a');
				a.href = rawUrl;
				a.target = '_blank';
				a.rel = 'noopener noreferrer';
				a.textContent = rawUrl;
				container.appendChild(a);
			}
			if (trailing) {
				container.appendChild(document.createTextNode(trailing));
			}
			lastIndex = urlRegex.lastIndex;
		}

		if (lastIndex < str.length) {
			container.appendChild(document.createTextNode(str.slice(lastIndex)));
		}
	}

	function getStickyContainer() {
		var el = document.getElementById('pn-sticky-container');
		if (!el) {
			el = document.createElement('div');
			el.id = 'pn-sticky-container';
			document.body.appendChild(el);
		}
		return el;
	}

	function closeActiveKebab() {
		if (state.activeKebab) {
			state.activeKebab.menu.classList.remove('is-open');
			state.activeKebab.trigger.setAttribute('aria-expanded', 'false');
			state.activeKebab = null;
		}
	}

	function showModal(opts) {
		var backdrop = document.createElement('div');
		backdrop.className = 'pn-modal-backdrop';
		backdrop.setAttribute('role', 'dialog');
		backdrop.setAttribute('aria-modal', 'true');

		var modal = document.createElement('div');
		modal.className = 'pn-modal';

		var header = document.createElement('div');
		header.className = 'pn-modal-header';

		var title = document.createElement('h2');
		title.className = 'pn-modal-title';
		title.textContent = opts.title || 'Note';

		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'pn-modal-close';
		closeBtn.setAttribute('aria-label', 'Close');
		closeBtn.innerHTML = '&times;';

		header.appendChild(title);
		header.appendChild(closeBtn);
		modal.appendChild(header);

		var body = document.createElement('div');
		body.className = 'pn-modal-body';
		if (typeof opts.renderBody === 'function') {
			opts.renderBody(body);
		}
		modal.appendChild(body);

		function close() {
			document.removeEventListener('keydown', onKeyDown);
			if (backdrop.parentNode) {
				backdrop.remove();
			}
		}

		function onKeyDown(e) {
			if (e.key === 'Escape') {
				close();
			}
		}

		if (typeof opts.renderFooter === 'function') {
			var footer = document.createElement('div');
			footer.className = 'pn-modal-footer';
			opts.renderFooter(footer, close);
			modal.appendChild(footer);
		}

		closeBtn.addEventListener('click', close);
		backdrop.addEventListener('click', function (e) {
			if (e.target === backdrop) {
				close();
			}
		});
		document.addEventListener('keydown', onKeyDown);

		backdrop.appendChild(modal);
		document.body.appendChild(backdrop);

		return { close: close, modal: modal };
	}

	function confirmDeleteNote(note) {
		showModal({
			title: 'Delete Sticky Note?',
			renderBody: function (body) {
				var p = document.createElement('p');
				p.style.margin = '0';
				p.textContent = 'This note will be permanently deleted for the entire team.';
				body.appendChild(p);
			},
			renderFooter: function (footer, close) {
				var cancelBtn = document.createElement('button');
				cancelBtn.type = 'button';
				cancelBtn.className = 'pn-btn pn-btn--secondary';
				cancelBtn.textContent = 'Cancel';
				cancelBtn.addEventListener('click', close);

				var deleteBtn = document.createElement('button');
				deleteBtn.type = 'button';
				deleteBtn.className = 'pn-btn pn-btn--danger';
				deleteBtn.textContent = 'Delete';
				deleteBtn.addEventListener('click', function () {
					deleteBtn.disabled = true;
					apiRequest('DELETE', '/notes/' + note.id)
						.then(function () {
							state.notes = state.notes.filter(function (n) {
								return n.id !== note.id;
							});
							close();
							renderAll();
							showToast('Note deleted.');
						})
						.catch(function (err) {
							deleteBtn.disabled = false;
							showToast(err.message || 'Failed to delete note.', true);
						});
				});

				footer.appendChild(cancelBtn);
				footer.appendChild(deleteBtn);
			}
		});
	}

	function buildSwatchRow(selectedType, onSelect) {
		var row = document.createElement('div');
		row.className = 'pn-swatch-row';
		row.setAttribute('role', 'radiogroup');
		row.setAttribute('aria-label', 'Select note type');

		Object.keys(TYPE_META).forEach(function (key) {
			var info = TYPE_META[key];
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'pn-swatch' + (key === selectedType ? ' is-active' : '');
			btn.setAttribute('role', 'radio');
			btn.setAttribute('aria-checked', key === selectedType ? 'true' : 'false');

			var dot = document.createElement('span');
			dot.className = 'pn-swatch-dot pn-swatch-dot--' + key;
			btn.appendChild(dot);
			btn.appendChild(document.createTextNode(info.label));

			btn.addEventListener('click', function (e) {
				e.stopPropagation();
				row.querySelectorAll('.pn-swatch').forEach(function (el) {
					el.classList.remove('is-active');
					el.setAttribute('aria-checked', 'false');
				});
				btn.classList.add('is-active');
				btn.setAttribute('aria-checked', 'true');
				onSelect(key);
			});

			row.appendChild(btn);
		});

		return row;
	}

	function deterministicRotation(id) {
		var h1 = (id * 2654435761) >>> 0;
		var h2 = (id * 2246822519) >>> 0;
		var sign = (h2 & 1) ? 1 : -1;
		var deg = 1.2 + (h1 % 180) / 100;
		return (sign * deg).toFixed(2) + 'deg';
	}

	function attachDrag(wrap, card, header, onCommitPosition) {
		header.addEventListener('mousedown', function (e) {
			if (e.button !== 0) {
				return;
			}
			if (e.target.closest('.pn-header-actions, button, input, textarea')) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();

			var rect = wrap.getBoundingClientRect();
			var offsetX = e.clientX - rect.left;
			var offsetY = e.clientY - rect.top;
			var moved = false;

			wrap.classList.add('pn-sticky-dragging');

			function onMove(ev) {
				moved = true;
				var scrollX = window.scrollX || document.documentElement.scrollLeft;
				var scrollY = window.scrollY || document.documentElement.scrollTop;
				var newLeft = clampLeft(ev.clientX - offsetX + scrollX);
				var newTop = clampTop(ev.clientY - offsetY + scrollY);
				wrap.style.left = newLeft + 'px';
				wrap.style.top = newTop + 'px';
			}

			function onUp() {
				document.removeEventListener('mousemove', onMove, true);
				document.removeEventListener('mouseup', onUp, true);
				wrap.classList.remove('pn-sticky-dragging');

				if (!moved) {
					return;
				}

				var finalLeft = parseFloat(wrap.style.left) || 0;
				var finalTop = parseFloat(wrap.style.top) || 80;
				var finalPct = pxToPct(finalLeft);
				wrap._posXPct = finalPct;

				if (typeof onCommitPosition === 'function') {
					onCommitPosition(finalPct, finalTop);
				}
			}

			document.addEventListener('mousemove', onMove, true);
			document.addEventListener('mouseup', onUp, true);
		});
	}

	function enterEditMode(note, wrap, card) {
		wrap.classList.add('pn-sticky-editing');
		card.classList.add('pn-sticky-expanded');

		var body = card.querySelector('.pn-sticky-body');
		body.textContent = '';

		var form = document.createElement('div');
		form.className = 'pn-form';

		var textarea = document.createElement('textarea');
		textarea.className = 'pn-textarea';
		textarea.value = note.content || '';
		textarea.placeholder = 'Write a note...';
		textarea.maxLength = 4000;
		form.appendChild(textarea);

		var selectedType = note.note_type || 'note';
		var swatchRow = buildSwatchRow(selectedType, function (val) {
			Object.keys(TYPE_META).forEach(function (k) {
				card.classList.remove('pn-type-' + k);
			});
			card.classList.add('pn-type-' + val);
			selectedType = val;
			var badge = card.querySelector('.pn-type-badge');
			if (badge) {
				badge.textContent = TYPE_META[val].label;
			}
		});
		form.appendChild(swatchRow);

		var isPrivate = Boolean(note.is_private);
		var privLabel = document.createElement('label');
		privLabel.className = 'pn-private-toggle';
		var privCheck = document.createElement('input');
		privCheck.type = 'checkbox';
		privCheck.checked = isPrivate;
		privCheck.addEventListener('change', function () {
			isPrivate = privCheck.checked;
		});
		privLabel.appendChild(privCheck);
		privLabel.appendChild(document.createTextNode('Private note (only me)'));
		form.appendChild(privLabel);

		var actions = document.createElement('div');
		actions.className = 'pn-form-actions';

		var cancelBtn = document.createElement('button');
		cancelBtn.type = 'button';
		cancelBtn.className = 'pn-btn pn-btn--secondary';
		cancelBtn.textContent = 'Cancel';
		cancelBtn.addEventListener('click', function () {
			renderAll();
		});

		var saveBtn = document.createElement('button');
		saveBtn.type = 'button';
		saveBtn.className = 'pn-btn pn-btn--primary';
		saveBtn.textContent = 'Save';

		function submitEdit() {
			var content = textarea.value.trim();
			if (!content) {
				showToast('Note content cannot be empty.', true);
				textarea.focus();
				return;
			}

			saveBtn.disabled = true;
			apiRequest('PUT', '/notes/' + note.id, {
				content: content,
				note_type: selectedType,
				is_private: isPrivate
			})
				.then(function (updated) {
					state.notes = state.notes.map(function (n) {
						return n.id === updated.id ? updated : n;
					});
					renderAll();
					showToast('Note updated.');
				})
				.catch(function (err) {
					saveBtn.disabled = false;
					showToast(err.message || 'Failed to update note.', true);
				});
		}

		saveBtn.addEventListener('click', submitEdit);

		textarea.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				e.preventDefault();
				renderAll();
			} else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
				e.preventDefault();
				submitEdit();
			}
		});

		actions.appendChild(cancelBtn);
		actions.appendChild(saveBtn);
		form.appendChild(actions);
		body.appendChild(form);

		window.requestAnimationFrame(function () {
			textarea.focus();
			textarea.setSelectionRange(textarea.value.length, textarea.value.length);
		});
	}

	function renderStickyCard(note) {
		var typeKey = TYPE_META[note.note_type] ? note.note_type : 'note';

		var wrap = document.createElement('div');
		wrap.className = 'pn-sticky-wrap';
		var leftPx = clampLeft(note.pos_x ? pctToPx(note.pos_x) : Math.round(window.innerWidth / 2 - 120));
		var topPx = clampTop(note.pos_y || ((window.scrollY || 0) + 90));
		wrap.style.left = leftPx + 'px';
		wrap.style.top = topPx + 'px';
		wrap.style.setProperty('--pn-rot', deterministicRotation(note.id));
		wrap._posXPct = note.pos_x || pxToPct(leftPx);

		var card = document.createElement('div');
		card.className = 'pn-sticky pn-type-' + typeKey;
		card.dataset.noteId = String(note.id);

		// Header
		var header = document.createElement('div');
		header.className = 'pn-sticky-header';

		var grip = document.createElement('span');
		grip.className = 'pn-drag-grip';
		grip.setAttribute('aria-hidden', 'true');
		grip.innerHTML = '&#x2807;&#x2807;';
		header.appendChild(grip);

		var badge = document.createElement('span');
		badge.className = 'pn-type-badge';
		badge.textContent = TYPE_META[typeKey].label;
		header.appendChild(badge);

		var meta = document.createElement('span');
		meta.className = 'pn-sticky-meta';
		meta.textContent = note.author_name || 'Senator';
		meta.title = (note.author_name || 'Senator') + ' • ' + formatDate(note.updated_at || note.created_at);
		header.appendChild(meta);

		if (note.is_private) {
			var priv = document.createElement('span');
			priv.className = 'pn-private-pill';
			priv.textContent = 'Private';
			header.appendChild(priv);
		}

		// Kebab actions
		var actionsWrap = document.createElement('div');
		actionsWrap.className = 'pn-header-actions';

		var kebabBtn = document.createElement('button');
		kebabBtn.type = 'button';
		kebabBtn.className = 'pn-kebab-btn';
		kebabBtn.setAttribute('aria-label', 'Note actions');
		kebabBtn.setAttribute('aria-haspopup', 'true');
		kebabBtn.setAttribute('aria-expanded', 'false');
		kebabBtn.innerHTML = '<span class="dashicons dashicons-ellipsis" aria-hidden="true"></span>';

		var menu = document.createElement('div');
		menu.className = 'pn-kebab-menu';
		menu.setAttribute('role', 'menu');

		var editItem = document.createElement('button');
		editItem.type = 'button';
		editItem.className = 'pn-kebab-item';
		editItem.setAttribute('role', 'menuitem');
		editItem.innerHTML = '<span class="dashicons dashicons-edit" aria-hidden="true"></span> Edit';
		editItem.addEventListener('click', function (e) {
			e.stopPropagation();
			closeActiveKebab();
			enterEditMode(note, wrap, card);
		});
		menu.appendChild(editItem);

		var privItem = document.createElement('button');
		privItem.type = 'button';
		privItem.className = 'pn-kebab-item';
		privItem.setAttribute('role', 'menuitem');
		privItem.innerHTML = note.is_private
			? '<span class="dashicons dashicons-groups" aria-hidden="true"></span> Make Public'
			: '<span class="dashicons dashicons-lock" aria-hidden="true"></span> Make Private';
		privItem.addEventListener('click', function (e) {
			e.stopPropagation();
			closeActiveKebab();
			apiRequest('PUT', '/notes/' + note.id, { is_private: !note.is_private })
				.then(function (updated) {
					state.notes = state.notes.map(function (n) {
						return n.id === updated.id ? updated : n;
					});
					renderAll();
					showToast(updated.is_private ? 'Note set to private.' : 'Note set to public.');
				})
				.catch(function (err) {
					showToast(err.message || 'Failed to update note privacy.', true);
				});
		});
		menu.appendChild(privItem);

		var delItem = document.createElement('button');
		delItem.type = 'button';
		delItem.className = 'pn-kebab-item pn-kebab-item--danger';
		delItem.setAttribute('role', 'menuitem');
		delItem.innerHTML = '<span class="dashicons dashicons-trash" aria-hidden="true"></span> Delete';
		delItem.addEventListener('click', function (e) {
			e.stopPropagation();
			closeActiveKebab();
			confirmDeleteNote(note);
		});
		menu.appendChild(delItem);

		kebabBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			var isSame = state.activeKebab && state.activeKebab.menu === menu;
			closeActiveKebab();
			if (!isSame) {
				menu.classList.add('is-open');
				kebabBtn.setAttribute('aria-expanded', 'true');
				state.activeKebab = { menu: menu, trigger: kebabBtn };
			}
		});

		actionsWrap.appendChild(kebabBtn);
		actionsWrap.appendChild(menu);
		header.appendChild(actionsWrap);
		card.appendChild(header);

		// Body
		var body = document.createElement('div');
		body.className = 'pn-sticky-body';

		var contentEl = document.createElement('div');
		contentEl.className = 'pn-sticky-content';
		renderSafeTextWithLinks(contentEl, note.content);
		body.appendChild(contentEl);

		card.appendChild(body);
		wrap.appendChild(card);

		attachDrag(wrap, card, header, function (finalPct, finalTop) {
			note.pos_x = finalPct;
			note.pos_y = finalTop;
			apiRequest('PATCH', '/notes/' + note.id + '/position', {
				pos_x: finalPct,
				pos_y: finalTop
			}).catch(function (err) {
				showToast(err.message || 'Failed to save note position.', true);
			});
		});

		getStickyContainer().appendChild(wrap);
		state.stickyElements.push(wrap);

		window.requestAnimationFrame(function () {
			if (contentEl.scrollHeight > contentEl.clientHeight + 2) {
				contentEl.classList.add('is-clipped');
				var readMoreBtn = document.createElement('button');
				readMoreBtn.type = 'button';
				readMoreBtn.className = 'pn-overflow-btn';
				readMoreBtn.textContent = 'Read more';
				readMoreBtn.addEventListener('click', function (e) {
					e.stopPropagation();
					showModal({
						title: TYPE_META[typeKey].label + (note.is_private ? ' (Private)' : ''),
						renderBody: function (modalBody) {
							var full = document.createElement('div');
							full.className = 'pn-modal-fulltext';
							renderSafeTextWithLinks(full, note.content);
							modalBody.appendChild(full);

							var info = document.createElement('p');
							info.className = 'pn-modal-meta';
							info.textContent = 'By ' + (note.author_name || 'Senator') + ' • ' + formatDate(note.updated_at || note.created_at);
							modalBody.appendChild(info);
						}
					});
				});
				body.appendChild(readMoreBtn);
			}
		});
	}

	function enterCreateMode() {
		if (state.creatingCard && state.creatingCard.parentNode) {
			var existingTextarea = state.creatingCard.querySelector('.pn-textarea');
			if (existingTextarea) {
				existingTextarea.focus();
			}
			return;
		}

		var selectedType = 'note';
		var isPrivate = cfg.settings && cfg.settings.defaultPrivacy === 'private';

		var scrollX = window.scrollX || document.documentElement.scrollLeft;
		var scrollY = window.scrollY || document.documentElement.scrollTop;
		var startLeft = clampLeft(scrollX + Math.round(window.innerWidth / 2 - 160));
		var startTop = clampTop(scrollY + 90);

		var wrap = document.createElement('div');
		wrap.className = 'pn-sticky-wrap pn-sticky-editing';
		wrap.style.left = startLeft + 'px';
		wrap.style.top = startTop + 'px';
		wrap._posXPct = pxToPct(startLeft);

		var card = document.createElement('div');
		card.className = 'pn-sticky pn-sticky-expanded pn-type-' + selectedType;

		var header = document.createElement('div');
		header.className = 'pn-sticky-header';

		var grip = document.createElement('span');
		grip.className = 'pn-drag-grip';
		grip.setAttribute('aria-hidden', 'true');
		grip.innerHTML = '&#x2807;&#x2807;';
		header.appendChild(grip);

		var badge = document.createElement('span');
		badge.className = 'pn-type-badge';
		badge.textContent = TYPE_META[selectedType].label;
		header.appendChild(badge);

		var meta = document.createElement('span');
		meta.className = 'pn-sticky-meta';
		meta.textContent = 'New note';
		header.appendChild(meta);

		card.appendChild(header);

		var body = document.createElement('div');
		body.className = 'pn-sticky-body';

		var form = document.createElement('div');
		form.className = 'pn-form';

		var textarea = document.createElement('textarea');
		textarea.className = 'pn-textarea';
		textarea.placeholder = 'Write a sticky note for this page...';
		textarea.maxLength = 4000;
		form.appendChild(textarea);

		var swatchRow = buildSwatchRow(selectedType, function (val) {
			Object.keys(TYPE_META).forEach(function (k) {
				card.classList.remove('pn-type-' + k);
			});
			card.classList.add('pn-type-' + val);
			selectedType = val;
			badge.textContent = TYPE_META[val].label;
		});
		form.appendChild(swatchRow);

		var privLabel = document.createElement('label');
		privLabel.className = 'pn-private-toggle';
		var privCheck = document.createElement('input');
		privCheck.type = 'checkbox';
		privCheck.checked = isPrivate;
		privCheck.addEventListener('change', function () {
			isPrivate = privCheck.checked;
		});
		privLabel.appendChild(privCheck);
		privLabel.appendChild(document.createTextNode('Private note (only me)'));
		form.appendChild(privLabel);

		var actions = document.createElement('div');
		actions.className = 'pn-form-actions';

		function closeCreate() {
			if (wrap.parentNode) {
				wrap.remove();
			}
			state.creatingCard = null;
		}

		var cancelBtn = document.createElement('button');
		cancelBtn.type = 'button';
		cancelBtn.className = 'pn-btn pn-btn--secondary';
		cancelBtn.textContent = 'Cancel';
		cancelBtn.addEventListener('click', closeCreate);

		var saveBtn = document.createElement('button');
		saveBtn.type = 'button';
		saveBtn.className = 'pn-btn pn-btn--primary';
		saveBtn.textContent = 'Save';

		function submitCreate() {
			var content = textarea.value.trim();
			if (!content) {
				showToast('Note content cannot be empty.', true);
				textarea.focus();
				return;
			}

			saveBtn.disabled = true;
			var leftNow = parseFloat(wrap.style.left) || startLeft;
			var topNow = parseFloat(wrap.style.top) || startTop;

			apiRequest('POST', '/notes', {
				page_url: cfg.currentPage,
				page_title: getPageTitle(),
				pos_x: pxToPct(leftNow),
				pos_y: topNow,
				content: content,
				note_type: selectedType,
				is_private: isPrivate
			})
				.then(function (created) {
					closeCreate();
					state.notes.push(created);
					if (!state.visible && !(created.note_type === 'important' && cfg.settings.importantAlwaysVisible)) {
						setVisibility(true);
					} else {
						renderAll();
					}
					showToast('Sticky note saved.');
				})
				.catch(function (err) {
					saveBtn.disabled = false;
					showToast(err.message || 'Failed to save note.', true);
				});
		}

		saveBtn.addEventListener('click', submitCreate);

		textarea.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				e.preventDefault();
				closeCreate();
			} else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
				e.preventDefault();
				submitCreate();
			}
		});

		actions.appendChild(cancelBtn);
		actions.appendChild(saveBtn);
		form.appendChild(actions);
		body.appendChild(form);
		card.appendChild(body);
		wrap.appendChild(card);

		attachDrag(wrap, card, header);

		getStickyContainer().appendChild(wrap);
		state.creatingCard = wrap;

		window.requestAnimationFrame(function () {
			textarea.focus();
		});
	}

	function updateControlsUI() {
		var total = state.notes.length;
		var labelText = state.visible ? 'Hide Notes' : 'Show Notes';

		var abCount = document.getElementById('pn-ab-count');
		if (abCount) {
			abCount.textContent = String(total);
			abCount.hidden = total === 0;
		}

		var abToggleLabel = document.getElementById('pn-ab-toggle-label');
		if (abToggleLabel) {
			abToggleLabel.textContent = labelText;
		}

		if (state.fabCountBadge) {
			state.fabCountBadge.textContent = String(total);
			state.fabCountBadge.hidden = total === 0;
		}

		if (state.fabToggleBtn) {
			state.fabToggleBtn.classList.toggle('is-hidden-mode', !state.visible);
			state.fabToggleBtn.setAttribute('aria-label', labelText);
			state.fabToggleBtn.title = labelText;
			var icon = state.fabToggleBtn.querySelector('.dashicons');
			if (icon) {
				icon.className = 'dashicons ' + (state.visible ? 'dashicons-visibility' : 'dashicons-hidden');
			}
		}
	}

	function renderAll() {
		closeActiveKebab();
		state.stickyElements.forEach(function (el) {
			if (el.parentNode) {
				el.remove();
			}
		});
		state.stickyElements = [];

		var alwaysShowImportant = !cfg.settings || cfg.settings.importantAlwaysVisible !== false;

		state.notes.forEach(function (note) {
			var shouldShow = state.visible || (alwaysShowImportant && note.note_type === 'important');
			if (shouldShow) {
				renderStickyCard(note);
			}
		});

		updateControlsUI();
	}

	function setVisibility(nextVisible) {
		state.visible = Boolean(nextVisible);
		renderAll();

		apiRequest('POST', '/user/visibility', { visible: state.visible }).catch(function () {
			showToast('Failed to save visibility preference.', true);
		});
	}

	function toggleVisibility() {
		setVisibility(!state.visible);
	}

	function createFab() {
		var mode = cfg.settings ? cfg.settings.controlMode : 'both';
		if (mode === 'admin_bar') {
			return;
		}

		var fab = document.createElement('div');
		fab.className = 'pn-fab';
		fab.setAttribute('aria-label', 'Penalis Notes Controls');

		var addBtn = document.createElement('button');
		addBtn.type = 'button';
		addBtn.className = 'pn-fab-add';
		addBtn.innerHTML = '<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span>Note</span>';
		addBtn.addEventListener('click', function (e) {
			e.preventDefault();
			enterCreateMode();
		});

		var toggleBtn = document.createElement('button');
		toggleBtn.type = 'button';
		toggleBtn.className = 'pn-fab-toggle';
		toggleBtn.innerHTML = '<span class="dashicons dashicons-visibility" aria-hidden="true"></span>';

		var badge = document.createElement('span');
		badge.className = 'pn-count-badge';
		badge.hidden = true;
		badge.textContent = '0';
		toggleBtn.appendChild(badge);

		toggleBtn.addEventListener('click', function (e) {
			e.preventDefault();
			toggleVisibility();
		});

		fab.appendChild(addBtn);
		fab.appendChild(toggleBtn);
		document.body.appendChild(fab);

		state.fabAddBtn = addBtn;
		state.fabToggleBtn = toggleBtn;
		state.fabCountBadge = badge;
	}

	function bindAdminBar() {
		var addNode = document.querySelector('#wp-admin-bar-penalis-notes-add > a');
		if (addNode) {
			addNode.addEventListener('click', function (e) {
				e.preventDefault();
				enterCreateMode();
			});
		}

		var toggleNode = document.querySelector('#wp-admin-bar-penalis-notes-toggle > a');
		if (toggleNode) {
			toggleNode.addEventListener('click', function (e) {
				e.preventDefault();
				toggleVisibility();
			});
		}
	}

	function loadNotes() {
		var query = '?page_url=' + encodeURIComponent(cfg.currentPage);
		apiRequest('GET', '/notes' + query)
			.then(function (notes) {
				state.notes = Array.isArray(notes) ? notes : [];
				renderAll();
			})
			.catch(function () {
				updateControlsUI();
			});
	}

	function init() {
		createFab();
		bindAdminBar();
		updateControlsUI();
		loadNotes();

		document.addEventListener('click', function (e) {
			if (state.activeKebab && !e.target.closest('.pn-header-actions')) {
				closeActiveKebab();
			}
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && state.activeKebab) {
				closeActiveKebab();
			}
		});

		window.addEventListener('resize', function () {
			state.stickyElements.forEach(function (wrap) {
				if (typeof wrap._posXPct === 'number') {
					wrap.style.left = clampLeft(pctToPx(wrap._posXPct)) + 'px';
				}
			});
			if (state.creatingCard && typeof state.creatingCard._posXPct === 'number') {
				state.creatingCard.style.left = clampLeft(pctToPx(state.creatingCard._posXPct)) + 'px';
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
