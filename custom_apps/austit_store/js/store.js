/**
 * austit_store – Admin-UI (mit Tags & Skript-Generator).
 */
(function () {
	'use strict';

	var base = OC.generateUrl('/apps/austit_store');
	var allRepos = [];
	var isAdmin = false;
	var canInstall = false;

	function $(id) { return document.getElementById(id); }

	function fetchJson(url, options) {
		options = options || {};
		options.headers = Object.assign({}, options.headers || {}, {
			requesttoken: OC.requestToken
		});
		return fetch(url, options).then(function (res) {
			return res.json().then(function (data) { return { ok: res.ok, data: data }; });
		});
	}

	function post(url, body) {
		return fetchJson(url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body)
		});
	}

	function loadConfig() {
		fetchJson(base + '/api/config').then(function (r) {
			if (!r.ok) { return; }
			$('store-owner').value = r.data.owner || 'Austitdev';
			$('store-tags-map').value = JSON.stringify(r.data.tagsMap || {}, null, 1);
			$('store-user-apps').value = JSON.stringify(r.data.userApps || {}, null, 1);
			$('store-system-apps').value = JSON.stringify(r.data.systemApps || [], null, 1);
			$('store-approved-repos').value = JSON.stringify(r.data.approvedRepos || [], null, 1);
			$('store-group-managers').value = JSON.stringify(r.data.groupManagers || {}, null, 1);
			if (r.data.tokenSet) {
				$('store-token').placeholder = 'bereits gesetzt (leer lassen zum Behalten)';
			}
		});
	}

	function saveConfig() {
		var tagsMap = {};
		try {
			tagsMap = JSON.parse($('store-tags-map').value || '{}');
		} catch (e) {
			$('store-config-msg').textContent = 'Tags-JSON ist ungültig.';
			return;
		}
		var userApps = {};
		try {
			userApps = JSON.parse($('store-user-apps').value || '{}');
		} catch (e) {
			$('store-config-msg').textContent = 'Freigabe-JSON ist ungültig.';
			return;
		}
		var systemApps = [];
		try {
			systemApps = JSON.parse($('store-system-apps').value || '[]');
			if (!Array.isArray(systemApps)) {
				throw new Error('Expected a JSON array.');
			}
		} catch (e) {
			$('store-config-msg').textContent = 'Standard-Apps müssen als JSON-Liste angegeben werden.';
			return;
		}
		var approvedRepos = [];
		try {
			approvedRepos = JSON.parse($('store-approved-repos').value || '[]');
			if (!Array.isArray(approvedRepos)) { throw new Error('Expected a JSON array.'); }
		} catch (e) {
			$('store-config-msg').textContent = 'Freigegebene Repositories müssen als JSON-Liste angegeben werden.';
			return;
		}
		var groupManagers = {};
		try {
			groupManagers = JSON.parse($('store-group-managers').value || '{}');
			if (!groupManagers || Array.isArray(groupManagers) || typeof groupManagers !== 'object') { throw new Error('Expected a JSON object.'); }
		} catch (e) {
			$('store-config-msg').textContent = 'Gruppenleitungen müssen als JSON-Objekt angegeben werden.';
			return;
		}
		var body = {
			owner: $('store-owner').value.trim(),
			tagsMap: tagsMap,
			userApps: userApps,
			systemApps: systemApps,
			approvedRepos: approvedRepos,
			groupManagers: groupManagers
		};
		if ($('store-token').value.trim() !== '') { body.token = $('store-token').value.trim(); }
		fetchJson(base + '/api/config', {
			method: 'PUT',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body)
		}).then(function (r) {
			$('store-config-msg').textContent = r.ok ? 'Gespeichert.' : (r.data.error || 'Fehler');
			if (r.ok) { loadRepos(); }
		});
	}

	function activeTagFilter() {
		return $('store-tag-filter').value || '';
	}

	function renderTagFilter(tags) {
		var sel = $('store-tag-filter');
		var current = sel.value;
		sel.innerHTML = '';
		var allOpt = document.createElement('option');
		allOpt.value = '';
		allOpt.textContent = 'Alle Tags';
		sel.appendChild(allOpt);
		tags.forEach(function (tag) {
			var opt = document.createElement('option');
			opt.value = tag;
			opt.textContent = tag;
			sel.appendChild(opt);
		});
		sel.value = current;
	}

	function loadRepos() {
		$('store-repos-msg').textContent = 'Lade Apps …';
		fetchJson(base + '/api/repos').then(function (r) {
			var tbody = $('store-repos-rows');
			tbody.innerHTML = '';
			if (!r.ok) {
				$('store-repos-msg').textContent = r.data.error || 'Fehler beim Laden.';
				return;
			}
			isAdmin = !!r.data.isAdmin;
			canInstall = !!r.data.canInstall;
			allRepos = r.data.repos || [];
			var groupSelect = $('store-managed-groups');
			if (groupSelect && Array.isArray(r.data.managedGroups)) {
				groupSelect.innerHTML = '';
				r.data.managedGroups.forEach(function (group) {
					var option = document.createElement('option');
					option.value = group.id;
					option.textContent = group.name;
					groupSelect.appendChild(option);
				});
			}
			renderTagFilter(r.data.tags || []);
			renderRepos();
			$('store-repos-msg').textContent = allRepos.length === 0
				? 'Aktuell sind keine Apps für dich freigegeben.'
				: 'Konto: ' + r.data.owner;
		});
	}

	function loadAvailableApps() {
		var message = $('store-available-msg');
		fetchJson(base + '/api/available').then(function (r) {
			var tbody = $('store-available-rows');
			tbody.innerHTML = '';
			if (!r.ok) {
				message.textContent = r.data.error || 'Apps konnten nicht geladen werden.';
				return;
			}
			var apps = r.data.apps || [];
			message.textContent = apps.length === 0
				? 'Es sind aktuell keine Apps für dich freigegeben.'
				: 'Die Auswahl steuert nur deine Store-Ansicht. Die technische Aktivierung bleibt Sache der Administration.';
			apps.forEach(function (app) {
				var tr = document.createElement('tr');
				[app.name, app.version || '–'].forEach(function (text) {
					var td = document.createElement('td');
					td.textContent = text;
					tr.appendChild(td);
				});
				var actionTd = document.createElement('td');
				var button = document.createElement('button');
				button.className = app.selected ? 'store-btn-secondary' : 'store-install-btn';
				button.textContent = app.required
					? 'Standard-App'
					: (app.selected ? 'Aus meiner Auswahl entfernen' : 'In meine Auswahl aufnehmen');
				button.disabled = app.required;
				if (!app.required) {
					button.addEventListener('click', function () {
						button.disabled = true;
						fetchJson(base + '/api/selection', {
							method: 'PUT',
							headers: { 'Content-Type': 'application/json' },
							body: JSON.stringify({ appId: app.id, selected: !app.selected })
						}).then(function (result) {
							if (!result.ok) {
								$('store-result').textContent = result.data.error || 'Auswahl konnte nicht gespeichert werden.';
								button.disabled = false;
								return;
							}
							$('store-result').textContent = '';
							loadAvailableApps();
						});
					});
				}
				actionTd.appendChild(button);
				tr.appendChild(actionTd);
				tbody.appendChild(tr);
			});
		});
	}

	function renderRepos() {
		var tbody = $('store-repos-rows');
		tbody.innerHTML = '';
		var filter = activeTagFilter();
		allRepos.forEach(function (repo) {
			if (filter && (repo.tags || []).indexOf(filter) === -1) {
				return;
			}
			var tr = document.createElement('tr');

			var checkTd = document.createElement('td');
			if (isAdmin) {
				var cb = document.createElement('input');
				cb.type = 'checkbox';
				cb.className = 'store-select-repo';
				cb.setAttribute('data-full-name', repo.full_name);
				cb.setAttribute('data-branch', repo.default_branch || 'main');
				checkTd.appendChild(cb);
			}
			tr.appendChild(checkTd);

			var nameTd = document.createElement('td');
			var badge = document.createElement('span');
			badge.className = repo.private ? 'store-badge store-badge-private' : 'store-badge';
			badge.textContent = repo.private ? 'privat' : 'öffentlich';
			nameTd.appendChild(document.createTextNode(repo.name + ' '));
			nameTd.appendChild(badge);
			tr.appendChild(nameTd);

			var tagsTd = document.createElement('td');
			(repo.tags || []).forEach(function (tag) {
				var t = document.createElement('span');
				t.className = 'store-badge store-tag-badge';
				t.textContent = tag;
				t.style.marginRight = '4px';
				tagsTd.appendChild(t);
			});
			if ((repo.tags || []).length === 0) {
				tagsTd.textContent = '–';
			}
			tr.appendChild(tagsTd);

			var descTd = document.createElement('td');
			descTd.textContent = repo.description || '–';
			tr.appendChild(descTd);

			var updTd = document.createElement('td');
			updTd.textContent = repo.updated_at ? new Date(repo.updated_at).toLocaleDateString('de-DE') : '–';
			tr.appendChild(updTd);

			var actionTd = document.createElement('td');
			var btn = document.createElement('button');
			btn.className = 'store-install-btn';
			btn.textContent = 'Installieren / Aktualisieren';
			btn.disabled = !canInstall;
			btn.addEventListener('click', function () { installRepo(repo, btn); });
			actionTd.appendChild(btn);

			var verBtn = document.createElement('button');
			verBtn.className = 'store-btn-secondary';
			verBtn.style.marginLeft = '8px';
			verBtn.textContent = 'Version prüfen';
			verBtn.addEventListener('click', function () { checkVersion(repo, verBtn); });
			actionTd.appendChild(verBtn);

			tr.appendChild(actionTd);

			tbody.appendChild(tr);
		});
	}

	function installRepo(repo, btn) {
		var branch = repo.default_branch || 'main';
		var groups = [];
		var groupSelect = $('store-managed-groups');
		if (groupSelect) {
			groups = Array.from(groupSelect.selectedOptions).map(function (option) { return option.value; });
			if (groups.length === 0) {
				$('store-result').textContent = 'Bitte mindestens eine verwaltete Gruppe auswählen.';
				return;
			}
		}
		if (!window.confirm('App ' + repo.name + ' (Branch ' + branch + ') herunterladen und installieren?')) {
			return;
		}
		btn.disabled = true;
		btn.textContent = 'Lädt …';
		$('store-result').textContent = '';
		post(base + '/api/install', { repo: repo.full_name, branch: branch, enable: isAdmin, groups: groups }).then(function (r) {
			btn.disabled = false;
			btn.textContent = 'Installieren / Aktualisieren';
			if (!r.ok) {
				$('store-result').textContent = 'Fehler: ' + (r.data.error || 'unbekannt');
				return;
			}
			var msg = 'App „' + r.data.appId + '“ installiert (Version ' + (r.data.version || '?') + ').';
			if (!isAdmin && r.data.groups && r.data.groups.length) {
				msg += ' Freigegeben für: ' + r.data.groups.join(', ') + '.';
			}
			if (r.data.previousVersion) {
				msg += ' Update von Version ' + r.data.previousVersion + '.';
			}
			if (r.data.backedUp) {
				msg += ' Vorherige Version wurde gesichert.';
			}
			if (r.data.occ) {
				msg += '\nocc: ' + (r.data.occ.ok ? 'OK' : 'FEHLER') + '\n' + r.data.occ.output;
			}
			$('store-result').textContent = msg;
			if (isAdmin) { loadInstalled(); }
		});
	}

	function checkVersion(repo, btn) {
		var branch = repo.default_branch || 'main';
		btn.disabled = true;
		btn.textContent = 'Prüft …';
		fetchJson(base + '/api/version?repo=' + encodeURIComponent(repo.full_name) + '&branch=' + encodeURIComponent(branch)).then(function (r) {
			btn.disabled = false;
			btn.textContent = 'Version prüfen';
			if (!r.ok) {
				$('store-result').textContent = 'Fehler: ' + (r.data.error || 'unbekannt');
				return;
			}
			var msg;
			if (!r.data.installed) {
				msg = 'App „' + r.data.appId + '“ ist noch nicht installiert. Verfügbare Version: ' + (r.data.remoteVersion || '?') + '.';
			} else if (r.data.upToDate) {
				msg = 'App „' + r.data.appId + '“ ist aktuell (Version ' + r.data.installedVersion + ').';
			} else {
				msg = 'Update verfügbar für „' + r.data.appId + '“: ' + r.data.installedVersion + ' → ' + r.data.remoteVersion + '.';
			}
			$('store-result').textContent = msg;
		});
	}

	function removeToken() {
		if (!window.confirm('Gespeicherten GitHub-Token wirklich entfernen? Private Repos sind danach nicht mehr sichtbar.')) {
			return;
		}
		fetchJson(base + '/api/token', { method: 'DELETE' }).then(function (r) {
			$('store-config-msg').textContent = r.ok ? 'Token entfernt.' : (r.data.error || 'Fehler');
			loadConfig();
		});
	}

	function selectedRepos() {
		var repos = [];
		document.querySelectorAll('.store-select-repo:checked').forEach(function (cb) {
			repos.push({
				full_name: cb.getAttribute('data-full-name'),
				branch: cb.getAttribute('data-branch') || 'main'
			});
		});
		return repos;
	}

	function generateScript() {
		var repos = selectedRepos();
		if (repos.length === 0) {
			$('store-result').textContent = 'Bitte zuerst Repos per Häkchen auswählen.';
			return;
		}
		post(base + '/api/script', { repos: repos }).then(function (r) {
			if (!r.ok) {
				$('store-result').textContent = 'Fehler: ' + (r.data.error || 'unbekannt');
				return;
			}
			$('store-script').value = r.data.script;
			$('store-script-block').hidden = false;
			$('store-result').textContent = '';
		});
	}

	function copyScript() {
		$('store-script').select();
		document.execCommand('copy');
		$('store-result').textContent = 'Skript in Zwischenablage kopiert.';
	}

	function downloadScript() {
		var blob = new Blob([$('store-script').value], { type: 'text/x-shellscript' });
		var a = document.createElement('a');
		a.href = URL.createObjectURL(blob);
		a.download = 'austit-install.sh';
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(a.href);
	}

	function loadInstalled() {
		fetchJson(base + '/api/installed').then(function (r) {
			var tbody = $('store-installed-rows');
			tbody.innerHTML = '';
			if (!r.ok) { return; }
			r.data.apps.forEach(function (app) {
				var tr = document.createElement('tr');

				function td(text) {
					var el = document.createElement('td');
					el.textContent = text;
					tr.appendChild(el);
				}

				td(app.id);
				td(app.name);
				td(app.version || '–');

				var actionTd = document.createElement('td');
				var enableBtn = document.createElement('button');
				enableBtn.className = 'store-btn-secondary';
				enableBtn.style.marginRight = '8px';
				enableBtn.textContent = 'Aktivieren';
				enableBtn.addEventListener('click', function () {
					post(base + '/api/enable', { appId: app.id }).then(function (res) {
						$('store-result').textContent = 'occ: ' + (res.data.occ && res.data.occ.ok ? 'OK' : 'FEHLER')
							+ '\n' + (res.data.occ ? res.data.occ.output : '');
					});
				});
				actionTd.appendChild(enableBtn);

				var rmBtn = document.createElement('button');
				rmBtn.className = 'store-btn-secondary';
				rmBtn.textContent = 'Entfernen';
				rmBtn.addEventListener('click', function () {
				if (!window.confirm('App ' + app.id + ' deaktivieren und aus custom_apps entfernen? (Backup wird angelegt)')) {
						return;
					}
					post(base + '/api/remove', { appId: app.id }).then(function (res) {
						$('store-result').textContent = res.ok ? 'Entfernt (Backup im App-Data-Ordner).' : (res.data.error || 'Fehler');
					if (isAdmin) { loadInstalled(); }
				});
				});
				actionTd.appendChild(rmBtn);

				tr.appendChild(actionTd);
				tbody.appendChild(tr);
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		// Admin-Bereiche existieren nur in der Admin-Ansicht im Markup.
		isAdmin = !!document.getElementById('store-config');
		var hasCatalog = !!document.getElementById('store-repos-card');
		if (isAdmin) {
			$('store-save-config').addEventListener('click', saveConfig);
			var rmTok = $('store-remove-token');
			if (rmTok) { rmTok.addEventListener('click', removeToken); }
			$('store-generate-script').addEventListener('click', generateScript);
			$('store-copy-script').addEventListener('click', copyScript);
			$('store-download-script').addEventListener('click', downloadScript);
			loadConfig();
			loadInstalled();
		}
		if (hasCatalog) {
			$('store-refresh').addEventListener('click', loadRepos);
			$('store-tag-filter').addEventListener('change', renderRepos);
			loadRepos();
		} else if (!isAdmin) {
			loadAvailableApps();
		}
	});
})();
