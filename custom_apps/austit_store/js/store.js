/**
 * austit_store – Oberflaeche ohne Textfelder: alles laeuft ueber Kacheln,
 * Chips und Schalter. Nutzer ohne technische Erfahrung brauchen nichts
 * weiter als Klicks.
 *
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

(function () {
	'use strict';

	var base = OC.generateUrl('/apps/austit_store');
	var state = { apps: [], groups: [], isAdmin: false, suche: '', kategorie: '', userInstallable: [], installable: [] };

	function $(id) { return document.getElementById(id); }

	function token() {
		return (typeof oc_requesttoken !== 'undefined') ? oc_requesttoken : '';
	}

	function api(method, path, body) {
		var options = {
			method: method,
			headers: { 'requesttoken': token() }
		};
		if (body !== undefined) {
			options.headers['Content-Type'] = 'application/json';
			options.body = JSON.stringify(body);
		}
		return fetch(base + path, options).then(function (res) {
			return res.json().then(
				function (data) {
					if (!res.ok) {
						throw new Error(data.error || ('HTTP ' + res.status));
					}
					return data;
				},
				function () { throw new Error('HTTP ' + res.status); }
			);
		});
	}

	function text(value) {
		var span = document.createElement('span');
		span.textContent = value || '';
		return span;
	}

	function el(tag, className, child) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (child) {
			node.appendChild(child);
		}
		return node;
	}

	var resultTimer = null;
	function message(textValue, ok) {
		var box = $('store-result');
		box.textContent = textValue;
		box.classList.toggle('store-msg-error', ok === false);
		box.hidden = false;
		if (resultTimer !== null) {
			clearTimeout(resultTimer);
		}
		resultTimer = setTimeout(function () { box.hidden = true; }, 6000);
	}

	function busy(node, label) {
		node.disabled = true;
		node.dataset.oldLabel = node.textContent;
		node.textContent = label;
	}

	function unbusy(node) {
		node.disabled = false;
		if (node.dataset.oldLabel) {
			node.textContent = node.dataset.oldLabel;
		}
	}

	// ------------------------------------------------------------ App-Kachel

	function iconNode(app) {
		if (app.icon) {
			var img = el('img', 'store-app-icon');
			img.src = app.icon;
			img.alt = '';
			img.loading = 'lazy';
			img.addEventListener('error', function () {
				img.replaceWith(letterIcon(app.name));
			});
			return img;
		}
		return letterIcon(app.name);
	}

	function letterIcon(name) {
		var wrap = el('span', 'store-app-icon store-app-icon-buchstabe');
		wrap.appendChild(text((name || '?').charAt(0).toUpperCase()));
		return wrap;
	}

	function statusBadge(app) {
		if (app.isSystem) {
			return el('span', 'store-badge store-badge-system', text('Standard-App'));
		}
		if (!app.enabled) {
			return el('span', 'store-badge store-badge-aus', text('deaktiviert'));
		}
		if (app.enabledGroups && app.enabledGroups.length > 0) {
			return el('span', 'store-badge store-badge-gruppen', text('nur Gruppen'));
		}
		return el('span', 'store-badge store-badge-an', text('aktiv'));
	}

	// ---------------------------------------------- Freigabe-Chips (Admin)

	function freigabeRow(app) {
		var row = el('div', 'store-freigabe');
		row.appendChild(el('span', 'store-freigabe-titel', text('Freigabe für Nutzer')));

		var alleChip = el('button', 'store-chip', text('Alle Nutzer'));
		alleChip.type = 'button';
		var freigabe = app.freigabe;
		var alle = Array.isArray(freigabe) && freigabe.length === 0;
		alleChip.classList.toggle('store-chip-an', alle);
		alleChip.addEventListener('click', function () {
			app.freigabe = alle ? null : [];
			persistFreigabe(app);
			renderApps();
		});
		row.appendChild(alleChip);

		state.groups.forEach(function (group) {
			var chip = el('button', 'store-chip', text(group.name));
			chip.type = 'button';
			var aktiv = Array.isArray(app.freigabe) && app.freigabe.indexOf(group.id) !== -1;
			chip.classList.toggle('store-chip-an', aktiv);
			chip.addEventListener('click', function () {
				if (!Array.isArray(app.freigabe)) {
					app.freigabe = [];
				}
				var index = app.freigabe.indexOf(group.id);
				if (index === -1) {
					app.freigabe.push(group.id);
				} else {
					app.freigabe.splice(index, 1);
				}
				persistFreigabe(app);
				renderApps();
			});
			row.appendChild(chip);
		});

		if (!Array.isArray(app.freigabe)) {
			row.appendChild(el('span', 'store-freigabe-keine', text('nicht freigegeben')));
		}

		var installChip = el('button', 'store-chip store-chip-install' + (state.userInstallable.indexOf(app.id) !== -1 ? ' store-chip-an' : ''), text('Selbst-Installation erlaubt'));
		installChip.type = 'button';
		installChip.addEventListener('click', function () {
			var index = state.userInstallable.indexOf(app.id);
			if (index === -1) {
				state.userInstallable.push(app.id);
			} else {
				state.userInstallable.splice(index, 1);
			}
			api('PUT', '/api/config', { userInstallable: state.userInstallable }).then(function () {
				message(index === -1
					? 'Mitglieder dürfen „' + app.name + '“ jetzt selbst installieren.'
					: 'Selbst-Installation für „' + app.name + '“ deaktiviert.', true);
				renderApps();
			}).catch(function (e) {
				message(e.message, false);
			});
		});
		row.appendChild(el('span', 'store-freigabe-titel', text('Selbst-Service')));
		row.appendChild(installChip);
		return row;
	}

	function persistFreigabe() {
		var userApps = {};
		state.apps.forEach(function (app) {
			if (Array.isArray(app.freigabe)) {
				userApps[app.id] = app.freigabe;
			}
		});
		return api('PUT', '/api/config', { userApps: userApps }).catch(function (e) {
			message('Freigabe konnte nicht gespeichert werden: ' + e.message, false);
		});
	}

	// --------------------------------------------------------------- Render

	function appCard(app) {
		var card = el('article', 'store-app-kachel');

		var kopf = el('div', 'store-app-kopf');
		kopf.appendChild(iconNode(app));
		var titelWrap = el('div', 'store-app-titelwrap');
		titelWrap.appendChild(el('span', 'store-app-name', text(app.name)));
		titelWrap.appendChild(el('span', 'store-app-version', text('Version ' + (app.version || '?'))));
		kopf.appendChild(titelWrap);
		kopf.appendChild(statusBadge(app));
		if (app.core) {
			var label = app.id.indexOf('austit') === 0 ? 'austit App' : 'Nextcloud';
			kopf.appendChild(el('span', 'store-badge store-badge-kat', text(label)));
		}
		card.appendChild(kopf);

		if (app.summary) {
			card.appendChild(el('p', 'store-app-beschreibung', text(app.summary)));
		}
		if ((app.categories || []).length > 0) {
			var cats = el('div', 'store-app-kategorien');
			(app.categories || []).forEach(function (cat) {
				cats.appendChild(el('span', 'store-badge store-badge-kat', text(cat)));
			});
			card.appendChild(cats);
		}

		if (state.isAdmin) {
			card.appendChild(freigabeRow(app));
			card.appendChild(adminActions(app));
		} else {
			card.appendChild(userActions(app));
		}
		return card;
	}

	function adminActions(app) {
		var actions = el('div', 'store-app-aktionen');

		if (app.enabled) {
			var ausBtn = el('button', 'store-btn-secondary', text('Deaktivieren'));
			ausBtn.type = 'button';
			ausBtn.disabled = app.isSystem;
			ausBtn.title = app.isSystem ? 'Standard-Apps bleiben immer aktiv.' : '';
			ausBtn.addEventListener('click', function () {
				busy(ausBtn, '…');
				api('POST', '/api/disable', { appId: app.id }).then(loadApps).catch(function (e) {
					unbusy(ausBtn);
					message(e.message, false);
				});
			});
			actions.appendChild(ausBtn);
		} else {
			var anBtn = el('button', 'store-btn-primary', text('Aktivieren'));
			anBtn.type = 'button';
			anBtn.addEventListener('click', function () {
				busy(anBtn, '…');
				api('POST', '/api/enable', { appId: app.id }).then(function () {
					message('„' + app.name + '“ ist jetzt aktiviert.', true);
					loadApps();
				}).catch(function (e) {
					unbusy(anBtn);
					message(e.message, false);
				});
			});
			actions.appendChild(anBtn);
		}

		var removeBtn = el('button', 'store-btn-gefahr', text('Entfernen'));
		removeBtn.type = 'button';
		removeBtn.disabled = app.isSystem;
		removeBtn.title = app.isSystem ? 'Standard-Apps können nicht entfernt werden.' : '';
		removeBtn.addEventListener('click', function () {
			if (!window.confirm('App „' + app.name + '“ wirklich entfernen?')) {
				return;
			}
			busy(removeBtn, '…');
			api('POST', '/api/remove', { appId: app.id }).then(function () {
				message('„' + app.name + '“ wurde entfernt.', true);
				loadApps();
			}).catch(function (e) {
				unbusy(removeBtn);
				message(e.message, false);
			});
		});
		if (!app.core) {
			actions.appendChild(removeBtn);
		}
		return actions;
	}

	function userActions(app) {
		var row = el('div', 'store-app-aktionen');

		var toggleWrap = el('label', 'store-schalter-wrap');
		var toggle = el('input', 'store-schalter');
		toggle.type = 'checkbox';
		toggle.checked = !!app.selected;
		toggle.disabled = !!app.required;
		toggle.addEventListener('change', function () {
			var selected = toggle.checked;
			api('PUT', '/api/selection', { appId: app.id, selected: selected }).then(function () {
				message(selected
					? '„' + app.name + '“ ist für dich aktiviert.'
					: '„' + app.name + '“ ist für dich deaktiviert.', true);
			}).catch(function (e) {
				toggle.checked = !selected;
				message(e.message, false);
			});
		});
		toggleWrap.appendChild(toggle);
		toggleWrap.appendChild(el('span', 'store-schalter-bahn'));
		toggleWrap.appendChild(el('span', 'store-schalter-text',
			text(app.required ? 'immer aktiv (Standard-App)' : (app.selected ? 'aktiviert' : 'deaktiviert'))));
		row.appendChild(toggleWrap);
		return row;
	}

	function appPasst(app) {
		if (state.kategorie !== '' && (app.categories || []).indexOf(state.kategorie) === -1) {
			return false;
		}
		if (state.suche !== '') {
			var heuhaufen = ((app.name || '') + ' ' + (app.id || '') + ' ' + (app.summary || '')).toLowerCase();
			return heuhaufen.indexOf(state.suche) !== -1;
		}
		return true;
	}

	function renderKategorien() {
		var wrap = $('store-kategorien');
		if (!wrap) { return; }
		wrap.textContent = '';
		var kategorien = [];
		state.apps.forEach(function (app) {
			(app.categories || []).forEach(function (cat) {
				if (kategorien.indexOf(cat) === -1) { kategorien.push(cat); }
			});
		});
		if (kategorien.length === 0) { return; }

		function chip(label, wert) {
			var c = el('button', 'store-chip store-kat-chip' + (state.kategorie === wert ? ' store-chip-an' : ''), text(label));
			c.type = 'button';
			c.addEventListener('click', function () {
				state.kategorie = wert;
				renderKategorien();
				renderApps();
			});
			wrap.appendChild(c);
		}

		chip('Alle', '');
		kategorien.sort().forEach(function (kat) {
			chip(kat, kat);
		});
	}

	function renderApps() {
		var grid = $('store-app-grid');
		grid.textContent = '';
		var sichtbar = state.apps.filter(appPasst);
		$('store-apps-msg').hidden = state.apps.length > 0;
		if (state.apps.length === 0) {
			$('store-apps-msg').textContent = 'Keine Apps vorhanden.';
		}
		$('store-apps-leer').hidden = sichtbar.length > 0 || state.apps.length === 0;
		sichtbar.forEach(function (app) {
			grid.appendChild(appCard(app));
		});
	}

	function loadApps() {
		return api('GET', '/api/apps').then(function (data) {
			state.apps = data.apps || [];
			state.groups = data.groups || [];
			state.isAdmin = !!data.isAdmin;
			state.userInstallable = data.userInstallable || [];
			state.installable = data.installable || [];
			renderKategorien();
			renderApps();
			renderInstallable();
		}).catch(function (e) {
			$('store-apps-msg').hidden = false;
			$('store-apps-msg').textContent = e.message;
		});
	}

	// -------------------------------------------------- Nextcloud App Store

	function ncCard(ncApp) {
		var card = el('article', 'store-app-kachel store-nc-kachel');
		var kopf = el('div', 'store-app-kopf');
		kopf.appendChild(letterIcon(ncApp.name));
		var titelWrap = el('div', 'store-app-titelwrap');
		titelWrap.appendChild(el('span', 'store-app-name', text(ncApp.name)));
		titelWrap.appendChild(el('span', 'store-app-version', text(ncApp.version ? 'Version ' + ncApp.version : '')));
		kopf.appendChild(titelWrap);
		if (ncApp.certified) {
			kopf.appendChild(el('span', 'store-badge store-badge-system', text('geprüft')));
		}
		card.appendChild(kopf);

		card.appendChild(el('p', 'store-app-beschreibung', text(ncApp.summary || '')));

		var actions = el('div', 'store-app-aktionen');
		var installBtn = el('button', 'store-btn-primary', text('Hinzufügen'));
		installBtn.type = 'button';
		installBtn.addEventListener('click', function () {
			busy(installBtn, 'Installiere …');
			api('POST', '/api/appstore', { appId: ncApp.id }).then(function () {
				message('„' + ncApp.name + '“ wurde installiert und aktiviert.', true);
				sucheNcApps();
				loadApps();
			}).catch(function (e) {
				unbusy(installBtn);
				message(e.message, false);
			});
		});
		actions.appendChild(installBtn);
		card.appendChild(actions);
		return card;
	}

	function sucheNcApps() {
		var query = $('store-nc-suche').value.trim();
		var msg = $('store-nc-msg');
		var grid = $('store-nc-grid');
		msg.textContent = 'Suche im Nextcloud App Store …';
		grid.textContent = '';
		api('GET', '/api/appstore?q=' + encodeURIComponent(query)).then(function (data) {
			grid.textContent = '';
			var apps = data.apps || [];
			msg.textContent = apps.length === 0
				? 'Keine weiteren Apps gefunden.'
				: apps.length + ' App(s) verfügbar – bereits installierte sind ausgeblendet.';
			apps.forEach(function (ncApp) {
				grid.appendChild(ncCard(ncApp));
			});
		}).catch(function (e) {
			msg.textContent = e.message;
		});
	}

	// ------------------------------------------------------------- Upload

	function eigeneAppHochladen() {
		var input = $('store-upload-file');
		var msg = $('store-upload-msg');
		var btn = $('store-upload-btn');
		if (!input.files || input.files.length === 0) {
			msg.textContent = 'Bitte zuerst eine ZIP-Datei auswählen.';
			return;
		}
		var form = new FormData();
		form.append('appzip', input.files[0]);
		form.append('requesttoken', token());
		busy(btn, 'Lädt hoch …');
		msg.textContent = '';
		fetch(base + '/api/upload', { method: 'POST', body: form }).then(function (res) {
			return res.json().then(function (data) {
				if (!res.ok) {
					throw new Error(data.error || ('HTTP ' + res.status));
				}
				return data;
			});
		}).then(function (data) {
			unbusy(btn);
			input.value = '';
			var textValue = 'App „' + data.appId + '“ (Version ' + (data.version || '?') + ') wurde installiert und aktiviert.';
			if (data.backedUp) {
				textValue += ' Vorherige Version wurde gesichert.';
			}
			msg.textContent = textValue;
			loadApps();
		}).catch(function (e) {
			unbusy(btn);
			msg.textContent = e.message;
		});
	}

	// ------------------------------------------- Selbst-Installation (Nutzer)

	function renderInstallable() {
		var section = $('store-install-card');
		if (!section) { return; }
		var grid = $('store-install-grid');
		grid.textContent = '';
		section.hidden = state.installable.length === 0;
		state.installable.forEach(function (app) {
			var card = el('article', 'store-app-kachel');
			var kopf = el('div', 'store-app-kopf');
			kopf.appendChild(iconNode(app));
			var titelWrap = el('div', 'store-app-titelwrap');
			titelWrap.appendChild(el('span', 'store-app-name', text(app.name)));
			titelWrap.appendChild(el('span', 'store-app-version', text(app.version ? 'Version ' + app.version : '')));
			kopf.appendChild(titelWrap);
			card.appendChild(kopf);
			if (app.summary) {
				card.appendChild(el('p', 'store-app-beschreibung', text(app.summary)));
			}
			var actions = el('div', 'store-app-aktionen');
			var btn = el('button', 'store-btn-primary', text('Installieren'));
			btn.type = 'button';
			btn.addEventListener('click', function () {
				busy(btn, 'Installiere …');
				api('POST', '/api/selfinstall', { appId: app.id }).then(function () {
					message('„' + app.name + '“ ist jetzt für dich aktiviert.', true);
					loadApps();
				}).catch(function (e) {
					unbusy(btn);
					message(e.message, false);
				});
			});
			actions.appendChild(btn);
			card.appendChild(actions);
			grid.appendChild(card);
		});
	}

	// ---------------------------------------------------------------- Start

	document.addEventListener('DOMContentLoaded', function () {
		var uploadBtn = $('store-upload-btn');
		if (uploadBtn) {
			uploadBtn.addEventListener('click', eigeneAppHochladen);
		}
		var appSuche = $('store-app-suche');
		if (appSuche) {
			appSuche.addEventListener('input', function () {
				state.suche = appSuche.value.trim().toLowerCase();
				renderApps();
			});
		}
		var searchBtn = $('store-nc-search-btn');
		if (searchBtn) {
			searchBtn.addEventListener('click', sucheNcApps);
			$('store-nc-suche').addEventListener('keydown', function (event) {
				if (event.key === 'Enter') {
					sucheNcApps();
				}
			});
		}
		loadApps();
	});
})();
