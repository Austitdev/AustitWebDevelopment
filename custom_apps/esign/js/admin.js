/*
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 */
/**
 * esign – Admin-UI.
 */
(function () {
	'use strict';

	var base = OC.generateUrl('/apps/esign');

	function $(id) { return document.getElementById(id); }

	function fetchJson(url, options) {
		return fetch(url, options).then(function (res) {
			return res.json().then(function (data) { return { ok: res.ok, status: res.status, data: data }; });
		});
	}

	function loadConfig() {
		fetchJson(base + '/api/config').then(function (r) {
			if (!r.ok) { return; }
			$('esign-webhook-url').textContent = r.data.webhookUrl || '';
			$('esign-mail-from').value = r.data.mailFrom || '';
			$('esign-mail-name').value = r.data.mailFromName || 'austit';
			$('esign-creditor-id').value = r.data.creditorId || '';
			if (r.data.stripeKeySet) {
				$('esign-stripe-key').placeholder = 'bereits gesetzt';
			}
			if (r.data.webhookSecretSet) {
				$('esign-webhook-secret').placeholder = 'bereits gesetzt';
			}
		});
	}

	function saveConfig() {
		var body = {};
		if ($('esign-stripe-key').value.trim() !== '') { body.stripeApiKey = $('esign-stripe-key').value.trim(); }
		if ($('esign-webhook-secret').value.trim() !== '') { body.stripeWebhookSecret = $('esign-webhook-secret').value.trim(); }
		if ($('esign-mail-from').value.trim() !== '') { body.mailFrom = $('esign-mail-from').value.trim(); }
		if ($('esign-mail-name').value.trim() !== '') { body.mailFromName = $('esign-mail-name').value.trim(); }
		body.creditorId = $('esign-creditor-id').value.trim();

		fetchJson(base + '/api/config', {
			method: 'PUT',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body)
		}).then(function (r) {
			$('esign-config-msg').textContent = r.ok ? 'Gespeichert.' : (r.data.error || 'Fehler');
			if (r.ok) { loadConfig(); }
		});
	}

	function createRequest() {
		var msg = $('esign-create-msg');
		msg.textContent = '';
		var body = {
			fullName: $('esign-name').value.trim(),
			email: $('esign-email').value.trim(),
			iban: $('esign-iban').value.trim(),
			purpose: $('esign-purpose').value.trim(),
			amountCents: parseInt($('esign-amount').value || '0', 10) || 0
		};
		fetchJson(base + '/api/requests', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body)
		}).then(function (r) {
			if (r.ok) {
				msg.textContent = 'Anfrage erstellt, E-Mail versendet.';
				$('esign-created-link').textContent = r.data.warning ? r.data.warning : '';
				$('esign-name').value = '';
				$('esign-email').value = '';
				$('esign-iban').value = '';
				$('esign-purpose').value = '';
				$('esign-amount').value = '';
				loadRequests();
			} else {
				msg.textContent = r.data.error || 'Fehler';
			}
		});
	}

	function chargeRequest(id) {
		var amountStr = window.prompt('Betrag in Cent (z. B. 4999 für 49,99 €):', '');
		if (amountStr === null) { return; }
		var amount = parseInt(amountStr, 10);
		if (isNaN(amount) || amount <= 0) {
			window.alert('Ungültiger Betrag.');
			return;
		}
		fetchJson(base + '/api/requests/' + id + '/charge', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ amountCents: amount })
		}).then(function (r) {
			if (r.ok) {
				window.alert('Lastschrift ausgelöst. Status: ' + r.data.status);
			} else {
				window.alert(r.data.error || 'Fehler');
			}
			loadRequests();
		});
	}

	function revokeRequest(id) {
		if (!window.confirm('Anfrage wirklich widerrufen? Der Kunde kann den Link dann nicht mehr nutzen.')) {
			return;
		}
		fetchJson(base + '/api/requests/' + id + '/revoke', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: '{}'
		}).then(loadRequests);
	}

	var statusLabels = {
		pending: 'offen',
		signed: 'unterschrieben',
		charged: 'Lastschrift läuft',
		paid: 'bezahlt',
		failed: 'fehlgeschlagen',
		revoked: 'widerrufen'
	};

	function loadRequests() {
		fetchJson(base + '/api/requests').then(function (r) {
			if (!r.ok) { return; }
			var tbody = $('esign-rows');
			tbody.innerHTML = '';
			r.data.forEach(function (req) {
				var tr = document.createElement('tr');

				function td(text) {
					var el = document.createElement('td');
					el.textContent = text;
					tr.appendChild(el);
					return el;
				}

				td(new Date(req.createdAt * 1000).toLocaleDateString('de-DE'));
				td(req.fullName);
				td(req.email);
				td(req.purpose);
				td(req.amountCents ? (req.amountCents / 100).toFixed(2) + ' €' : '–');

				var statusTd = td('');
				var badge = document.createElement('span');
				badge.className = 'esign-status esign-status-' + req.status;
				badge.textContent = statusLabels[req.status] || req.status;
				statusTd.appendChild(badge);

				var actionTd = document.createElement('td');
				if (req.status === 'signed' || req.status === 'charged' || req.status === 'failed' || req.status === 'paid') {
					var chargeBtn = document.createElement('button');
					chargeBtn.textContent = 'Lastschrift einziehen';
					chargeBtn.className = 'esign-btn-secondary';
					chargeBtn.style.marginRight = '8px';
					chargeBtn.addEventListener('click', function () { chargeRequest(req.id); });
					actionTd.appendChild(chargeBtn);
				}
				if (req.status === 'pending') {
					var revokeBtn = document.createElement('button');
					revokeBtn.textContent = 'Widerrufen';
					revokeBtn.className = 'esign-btn-secondary';
					revokeBtn.addEventListener('click', function () { revokeRequest(req.id); });
					actionTd.appendChild(revokeBtn);
				}
				tr.appendChild(actionTd);

				tbody.appendChild(tr);
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		$('esign-save-config').addEventListener('click', saveConfig);
		$('esign-create-btn').addEventListener('click', createRequest);
		loadConfig();
		loadRequests();
	});
})();
