(function () {
	'use strict';

	if (typeof window.penalisNotesAdminData === 'undefined') {
		return;
	}

	var cfg = window.penalisNotesAdminData;
	var root = document.getElementById('penalis-notes-admin-app');
	if (!root) {
		return;
	}

	var TYPE_META = cfg.noteTypes || {
		note: { label: 'Note' },
		important: { label: 'Important' },
		info: { label: 'Info' },
		idea: { label: 'Idea' }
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
					throw new Error(data && data.message ? data.message : 'Something went wrong.');
				}
				return data;
			});
		});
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

	function renderAllNotesTab() {
		var urlParams = new URLSearchParams(window.location.search);
		var listState = {
			page: Math.max(1, parseInt(urlParams.get('paged') || '1', 10) || 1),
			search: urlParams.get('search') || '',
			noteType: urlParams.get('note_type') || '',
			visibility: urlParams.get('visibility') || 'all',
			selectedIds: {},
			items: [],
			total: 0,
			totalPages: 1,
			summary: { total: 0, important: 0, public: 0, private_mine: 0 }
		};

		root.textContent = '';

		// KPI Grid
		var kpiGrid = document.createElement('div');
		kpiGrid.className = 'pn-kpi-grid';
		var kpis = [
			{ key: 'total', label: 'Total Active', cls: '' },
			{ key: 'important', label: 'Important', cls: 'pn-kpi-card--important' },
			{ key: 'public', label: 'Public (Team)', cls: '' },
			{ key: 'private_mine', label: 'My Private', cls: '' }
		];
		var kpiValues = {};
		kpis.forEach(function (k) {
			var card = document.createElement('div');
			card.className = 'pn-kpi-card ' + k.cls;
			var lbl = document.createElement('span');
			lbl.className = 'pn-kpi-label';
			lbl.textContent = k.label;
			var val = document.createElement('span');
			val.className = 'pn-kpi-value';
			val.textContent = '0';
			card.appendChild(lbl);
			card.appendChild(val);
			kpiGrid.appendChild(card);
			kpiValues[k.key] = val;
		});
		root.appendChild(kpiGrid);

		// Main card
		var card = document.createElement('div');
		card.className = 'pn-card';

		var toolbar = document.createElement('div');
		toolbar.className = 'pn-toolbar';

		var filters = document.createElement('div');
		filters.className = 'pn-toolbar-filters';

		var searchInput = document.createElement('input');
		searchInput.type = 'search';
		searchInput.className = 'pn-input pn-input--search';
		searchInput.placeholder = 'Search note content, page, or author...';
		searchInput.value = listState.search;
		filters.appendChild(searchInput);

		var typeSelect = document.createElement('select');
		typeSelect.className = 'pn-select';
		[
			{ value: '', label: 'All Types' },
			{ value: 'note', label: 'Note (Yellow)' },
			{ value: 'important', label: 'Important (Red)' },
			{ value: 'info', label: 'Info (Purple)' },
			{ value: 'idea', label: 'Idea (Green)' }
		].forEach(function (opt) {
			var o = document.createElement('option');
			o.value = opt.value;
			o.textContent = opt.label;
			if (opt.value === listState.noteType) {
				o.selected = true;
			}
			typeSelect.appendChild(o);
		});
		filters.appendChild(typeSelect);

		var visSelect = document.createElement('select');
		visSelect.className = 'pn-select';
		[
			{ value: 'all', label: 'All Visibility' },
			{ value: 'public', label: 'Public' },
			{ value: 'private', label: 'My Private' }
		].forEach(function (opt) {
			var o = document.createElement('option');
			o.value = opt.value;
			o.textContent = opt.label;
			if (opt.value === listState.visibility) {
				o.selected = true;
			}
			visSelect.appendChild(o);
		});
		filters.appendChild(visSelect);

		var bulkBtn = document.createElement('button');
		bulkBtn.type = 'button';
		bulkBtn.className = 'pn-admin-btn pn-admin-btn--danger';
		bulkBtn.disabled = true;
		bulkBtn.textContent = 'Delete Selected';

		toolbar.appendChild(filters);
		toolbar.appendChild(bulkBtn);
		card.appendChild(toolbar);

		var tableWrap = document.createElement('div');
		tableWrap.className = 'pn-table-wrap';
		card.appendChild(tableWrap);

		var paginationEl = document.createElement('div');
		paginationEl.className = 'pn-pagination';
		card.appendChild(paginationEl);

		root.appendChild(card);

		function selectedList() {
			return Object.keys(listState.selectedIds).filter(function (id) {
				return Boolean(listState.selectedIds[id]);
			}).map(function (id) {
				return parseInt(id, 10);
			});
		}

		function updateBulkButton() {
			var count = selectedList().length;
			bulkBtn.disabled = count === 0;
			bulkBtn.textContent = count > 0 ? 'Delete Selected (' + count + ')' : 'Delete Selected';
		}

		function renderTable() {
			tableWrap.textContent = '';

			if (!listState.items.length) {
				var empty = document.createElement('div');
				empty.className = 'pn-empty-state';
				empty.textContent = 'No notes match the current filters.';
				tableWrap.appendChild(empty);
				paginationEl.style.display = 'none';
				updateBulkButton();
				return;
			}

			var table = document.createElement('table');
			table.className = 'pn-table';

			var thead = document.createElement('thead');
			var headRow = document.createElement('tr');

			var thCheck = document.createElement('th');
			thCheck.className = 'pn-table-col-check';
			var selectAll = document.createElement('input');
			selectAll.type = 'checkbox';
			selectAll.setAttribute('aria-label', 'Select all notes');
			selectAll.checked = listState.items.every(function (item) {
				return Boolean(listState.selectedIds[item.id]);
			});
			selectAll.addEventListener('change', function () {
				listState.items.forEach(function (item) {
					listState.selectedIds[item.id] = selectAll.checked;
				});
				renderTable();
			});
			thCheck.appendChild(selectAll);
			headRow.appendChild(thCheck);

			['Type', 'Note', 'Page', 'Author', 'Updated', 'Actions'].forEach(function (label) {
				var th = document.createElement('th');
				th.textContent = label;
				headRow.appendChild(th);
			});
			thead.appendChild(headRow);
			table.appendChild(thead);

			var tbody = document.createElement('tbody');
			listState.items.forEach(function (item) {
				var tr = document.createElement('tr');

				var tdCheck = document.createElement('td');
				var cb = document.createElement('input');
				cb.type = 'checkbox';
				cb.checked = Boolean(listState.selectedIds[item.id]);
				cb.setAttribute('aria-label', 'Select note #' + item.id);
				cb.addEventListener('change', function () {
					listState.selectedIds[item.id] = cb.checked;
					updateBulkButton();
				});
				tdCheck.appendChild(cb);
				tr.appendChild(tdCheck);

				var tdType = document.createElement('td');
				var badge = document.createElement('span');
				badge.className = 'pn-badge pn-badge--' + item.note_type;
				badge.textContent = (TYPE_META[item.note_type] && TYPE_META[item.note_type].label) || 'Note';
				tdType.appendChild(badge);
				if (item.is_private) {
					tdType.appendChild(document.createElement('br'));
					var privBadge = document.createElement('span');
					privBadge.className = 'pn-badge pn-badge--private';
					privBadge.textContent = 'Private';
					tdType.appendChild(privBadge);
				}
				tr.appendChild(tdType);

				var tdContent = document.createElement('td');
				var excerpt = document.createElement('div');
				excerpt.className = 'pn-note-excerpt';
				excerpt.textContent = item.content.length > 220 ? item.content.slice(0, 220) + '...' : item.content;
				tdContent.appendChild(excerpt);
				tr.appendChild(tdContent);

				var tdPage = document.createElement('td');
				var link = document.createElement('a');
				link.className = 'pn-page-link';
				link.href = item.admin_url;
				link.textContent = item.page_title || 'Open Page';
				tdPage.appendChild(link);
				var pathSpan = document.createElement('span');
				pathSpan.className = 'pn-page-path';
				pathSpan.textContent = item.page_url;
				tdPage.appendChild(pathSpan);
				tr.appendChild(tdPage);

				var tdAuthor = document.createElement('td');
				tdAuthor.textContent = item.author_name || 'Senator';
				tr.appendChild(tdAuthor);

				var tdDate = document.createElement('td');
				tdDate.textContent = formatDate(item.updated_at || item.created_at);
				tr.appendChild(tdDate);

				var tdAction = document.createElement('td');
				var delBtn = document.createElement('button');
				delBtn.type = 'button';
				delBtn.className = 'pn-admin-btn pn-admin-btn--sm pn-admin-btn--danger';
				delBtn.textContent = 'Delete';
				delBtn.addEventListener('click', function () {
					if (!window.confirm('Permanently delete this sticky note?')) {
						return;
					}
					delBtn.disabled = true;
					apiRequest('DELETE', '/notes/' + item.id)
						.then(function () {
							delete listState.selectedIds[item.id];
							fetchNotes();
						})
						.catch(function (err) {
							delBtn.disabled = false;
							window.alert(err.message || 'Failed to delete note.');
						});
				});
				tdAction.appendChild(delBtn);
				tr.appendChild(tdAction);

				tbody.appendChild(tr);
			});

			table.appendChild(tbody);
			tableWrap.appendChild(table);

			paginationEl.style.display = 'flex';
			paginationEl.textContent = '';

			var info = document.createElement('span');
			info.textContent = 'Showing page ' + listState.page + ' of ' + listState.totalPages + ' (' + listState.total + ' notes)';
			paginationEl.appendChild(info);

			var btns = document.createElement('div');
			btns.className = 'pn-pagination-btns';

			var prevBtn = document.createElement('button');
			prevBtn.type = 'button';
			prevBtn.className = 'pn-admin-btn pn-admin-btn--sm';
			prevBtn.textContent = 'Previous';
			prevBtn.disabled = listState.page <= 1;
			prevBtn.addEventListener('click', function () {
				if (listState.page > 1) {
					listState.page -= 1;
					fetchNotes();
				}
			});

			var nextBtn = document.createElement('button');
			nextBtn.type = 'button';
			nextBtn.className = 'pn-admin-btn pn-admin-btn--sm';
			nextBtn.textContent = 'Next';
			nextBtn.disabled = listState.page >= listState.totalPages;
			nextBtn.addEventListener('click', function () {
				if (listState.page < listState.totalPages) {
					listState.page += 1;
					fetchNotes();
				}
			});

			btns.appendChild(prevBtn);
			btns.appendChild(nextBtn);
			paginationEl.appendChild(btns);
			updateBulkButton();
		}

		function fetchNotes() {
			var params = new URLSearchParams({
				page: String(listState.page),
				per_page: '20',
				search: listState.search,
				note_type: listState.noteType,
				visibility: listState.visibility
			});

			apiRequest('GET', '/notes/all?' + params.toString())
				.then(function (data) {
					listState.items = Array.isArray(data.items) ? data.items : [];
					listState.total = data.total || 0;
					listState.totalPages = data.total_pages || 1;
					listState.summary = data.summary || listState.summary;

					Object.keys(kpiValues).forEach(function (k) {
						kpiValues[k].textContent = String(listState.summary[k] || 0);
					});

					renderTable();
				})
				.catch(function (err) {
					tableWrap.textContent = '';
					var errDiv = document.createElement('div');
					errDiv.className = 'pn-empty-state';
					errDiv.textContent = err.message || 'Failed to load notes.';
					tableWrap.appendChild(errDiv);
				});
		}

		var searchTimer = null;
		searchInput.addEventListener('input', function () {
			window.clearTimeout(searchTimer);
			searchTimer = window.setTimeout(function () {
				listState.search = searchInput.value.trim();
				listState.page = 1;
				fetchNotes();
			}, 260);
		});

		typeSelect.addEventListener('change', function () {
			listState.noteType = typeSelect.value;
			listState.page = 1;
			fetchNotes();
		});

		visSelect.addEventListener('change', function () {
			listState.visibility = visSelect.value;
			listState.page = 1;
			fetchNotes();
		});

		bulkBtn.addEventListener('click', function () {
			var ids = selectedList();
			if (!ids.length) {
				return;
			}
			if (!window.confirm('Permanently delete ' + ids.length + ' selected sticky notes?')) {
				return;
			}
			bulkBtn.disabled = true;
			apiRequest('POST', '/notes/bulk-delete', { ids: ids })
				.then(function () {
					listState.selectedIds = {};
					fetchNotes();
				})
				.catch(function (err) {
					bulkBtn.disabled = false;
					window.alert(err.message || 'Failed to delete selected notes.');
				});
		});

		fetchNotes();
	}

	function renderSettingsTab() {
		var settings = Object.assign({
			control_mode: 'both',
			notes_visible_default: true,
			important_always_visible: true,
			default_privacy: 'public',
			delete_on_uninstall: false
		}, cfg.settings || {});

		root.textContent = '';

		var form = document.createElement('form');
		form.className = 'pn-settings-card';

		// Control mode
		var g1 = document.createElement('div');
		g1.className = 'pn-setting-group';
		var l1 = document.createElement('span');
		l1.className = 'pn-setting-label';
		l1.textContent = 'Note Controls Placement';
		g1.appendChild(l1);

		var radios = document.createElement('div');
		radios.className = 'pn-radio-list';
		[
			{ value: 'both', label: 'Both — WP Admin Bar (top) & Floating Button (bottom-right)' },
			{ value: 'fab', label: 'Floating Action Button only (bottom-right)' },
			{ value: 'admin_bar', label: 'WP Admin Bar only (top toolbar)' }
		].forEach(function (opt) {
			var lbl = document.createElement('label');
			lbl.className = 'pn-radio-item';
			var input = document.createElement('input');
			input.type = 'radio';
			input.name = 'control_mode';
			input.value = opt.value;
			input.checked = settings.control_mode === opt.value;
			input.addEventListener('change', function () {
				settings.control_mode = opt.value;
			});
			lbl.appendChild(input);
			lbl.appendChild(document.createTextNode(opt.label));
			radios.appendChild(lbl);
		});
		g1.appendChild(radios);
		form.appendChild(g1);

		// Visibility defaults
		var g2 = document.createElement('div');
		g2.className = 'pn-setting-group';
		var l2 = document.createElement('span');
		l2.className = 'pn-setting-label';
		l2.textContent = 'Sticky Notes Visibility';
		g2.appendChild(l2);

		var visDefaultLbl = document.createElement('label');
		visDefaultLbl.className = 'pn-check-item';
		var visDefaultCb = document.createElement('input');
		visDefaultCb.type = 'checkbox';
		visDefaultCb.checked = Boolean(settings.notes_visible_default);
		visDefaultCb.addEventListener('change', function () {
			settings.notes_visible_default = visDefaultCb.checked;
		});
		visDefaultLbl.appendChild(visDefaultCb);
		visDefaultLbl.appendChild(document.createTextNode('Show sticky notes by default for team members who have not set a preference'));
		g2.appendChild(visDefaultLbl);

		var impLbl = document.createElement('label');
		impLbl.className = 'pn-check-item';
		impLbl.style.marginTop = '8px';
		var impCb = document.createElement('input');
		impCb.type = 'checkbox';
		impCb.checked = Boolean(settings.important_always_visible);
		impCb.addEventListener('change', function () {
			settings.important_always_visible = impCb.checked;
		});
		impLbl.appendChild(impCb);
		impLbl.appendChild(document.createTextNode('Always display Important (Red) notes even when notes are hidden'));
		g2.appendChild(impLbl);
		form.appendChild(g2);

		// Default privacy
		var g3 = document.createElement('div');
		g3.className = 'pn-setting-group';
		var l3 = document.createElement('span');
		l3.className = 'pn-setting-label';
		l3.textContent = 'Default Privacy for New Notes';
		g3.appendChild(l3);

		var privRadios = document.createElement('div');
		privRadios.className = 'pn-radio-list';
		[
			{ value: 'public', label: 'Public — visible and editable by all Senators (Administrators & Editors)' },
			{ value: 'private', label: 'Private — visible only to the author (can be changed per note)' }
		].forEach(function (opt) {
			var lbl = document.createElement('label');
			lbl.className = 'pn-radio-item';
			var input = document.createElement('input');
			input.type = 'radio';
			input.name = 'default_privacy';
			input.value = opt.value;
			input.checked = settings.default_privacy === opt.value;
			input.addEventListener('change', function () {
				settings.default_privacy = opt.value;
			});
			lbl.appendChild(input);
			lbl.appendChild(document.createTextNode(opt.label));
			privRadios.appendChild(lbl);
		});
		g3.appendChild(privRadios);
		form.appendChild(g3);

		// Uninstall data retention
		var g4 = document.createElement('div');
		g4.className = 'pn-setting-group';
		var l4 = document.createElement('span');
		l4.className = 'pn-setting-label';
		l4.textContent = 'Data Management';
		g4.appendChild(l4);

		var uninstLbl = document.createElement('label');
		uninstLbl.className = 'pn-check-item';
		var uninstCb = document.createElement('input');
		uninstCb.type = 'checkbox';
		uninstCb.checked = Boolean(settings.delete_on_uninstall);
		uninstCb.addEventListener('change', function () {
			settings.delete_on_uninstall = uninstCb.checked;
		});
		uninstLbl.appendChild(uninstCb);
		uninstLbl.appendChild(document.createTextNode('Delete the Penalis Notes database table and settings when the plugin is uninstalled'));
		g4.appendChild(uninstLbl);

		var uninstDesc = document.createElement('p');
		uninstDesc.className = 'pn-setting-desc';
		uninstDesc.textContent = 'Disabled by default so your notes remain safe if the plugin is temporarily deactivated or reinstalled.';
		g4.appendChild(uninstDesc);
		form.appendChild(g4);

		// Footer
		var footer = document.createElement('div');
		footer.className = 'pn-settings-footer';

		var saveBtn = document.createElement('button');
		saveBtn.type = 'submit';
		saveBtn.className = 'pn-admin-btn pn-admin-btn--primary';
		saveBtn.textContent = 'Save Settings';

		var statusBox = document.createElement('div');

		footer.appendChild(saveBtn);
		footer.appendChild(statusBox);
		form.appendChild(footer);

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			saveBtn.disabled = true;
			statusBox.textContent = '';

			apiRequest('POST', '/settings', settings)
				.then(function (updated) {
					cfg.settings = updated;
					saveBtn.disabled = false;
					statusBox.className = 'pn-notice pn-notice--success';
					statusBox.textContent = 'Settings saved. Reload the page to apply control placement changes.';
				})
				.catch(function (err) {
					saveBtn.disabled = false;
					statusBox.className = 'pn-notice pn-notice--error';
					statusBox.textContent = err.message || 'Failed to save settings.';
				});
		});

		root.appendChild(form);
	}

	var activeTab = root.getAttribute('data-tab') || 'notes';
	if (activeTab === 'settings' && cfg.isAdmin) {
		renderSettingsTab();
	} else {
		renderAllNotesTab();
	}
})();
