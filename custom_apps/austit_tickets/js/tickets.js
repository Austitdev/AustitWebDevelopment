/*
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 */
/**
 * austit_tickets – UI.
 */
(function () {
	'use strict';

	var base = OC.generateUrl('/apps/austit_tickets');
	var currentTicket = null;

	var statusLabels = {
		new: 'Neu',
		in_progress: 'In Arbeit',
		waiting: 'Wartend',
		done: 'Erledigt',
		closed: 'Geschlossen'
	};
	var priorityLabels = {
		low: 'Niedrig',
		normal: 'Normal',
		high: 'Hoch',
		urgent: 'Dringend'
	};

	function $(id) { return document.getElementById(id); }

	function fetchJson(url, options) {
		return fetch(url, options).then(function (res) {
			return res.json().then(function (data) { return { ok: res.ok, data: data }; });
		});
	}

	function post(url, body, method) {
		return fetchJson(url, {
			method: method || 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body)
		});
	}

	function fmtDate(ts) {
		return new Date(ts * 1000).toLocaleString('de-DE');
	}

	function loadTickets() {
		var status = $('tk-filter-status').value;
		fetchJson(base + '/api/tickets' + (status ? '?status=' + encodeURIComponent(status) : '')).then(function (r) {
			var tbody = $('tk-rows');
			tbody.innerHTML = '';
			if (!r.ok) { return; }
			r.data.forEach(function (t) {
				var tr = document.createElement('tr');

				var tdId = document.createElement('td');
				tdId.textContent = t.id;
				tr.appendChild(tdId);

				var tdTitle = document.createElement('td');
				var link = document.createElement('a');
				link.href = '#';
				link.textContent = t.title;
				link.addEventListener('click', function (e) {
					e.preventDefault();
					openDetail(t.id);
				});
				tdTitle.appendChild(link);
				tr.appendChild(tdTitle);

				var tdStatus = document.createElement('td');
				var badge = document.createElement('span');
				badge.className = 'tk-badge tk-status-' + t.status;
				badge.textContent = statusLabels[t.status] || t.status;
				tdStatus.appendChild(badge);
				tr.appendChild(tdStatus);

				var tdPrio = document.createElement('td');
				var pb = document.createElement('span');
				pb.className = 'tk-badge tk-prio-' + t.priority;
				pb.textContent = priorityLabels[t.priority] || t.priority;
				tdPrio.appendChild(pb);
				tr.appendChild(tdPrio);

				function td(text) {
					var el = document.createElement('td');
					el.textContent = text || '–';
					tr.appendChild(el);
				}
				td(t.customerName);
				td(t.assignedTo);
				td(fmtDate(t.updatedAt));

				tbody.appendChild(tr);
			});
		});
	}

	function createTicket() {
		var body = {
			title: $('tk-title').value.trim(),
			description: $('tk-description').value.trim(),
			customerName: $('tk-customer-name').value.trim(),
			customerEmail: $('tk-customer-email').value.trim(),
			priority: $('tk-priority').value,
			assignedTo: $('tk-assigned').value.trim()
		};
		if (!body.title) {
			$('tk-msg').textContent = 'Bitte einen Titel angeben.';
			return;
		}
		post(base + '/api/tickets', body).then(function (r) {
			if (!r.ok) {
				$('tk-msg').textContent = r.data.error || 'Fehler';
				return;
			}
			$('tk-msg').textContent = 'Ticket #' + r.data.id + ' angelegt.';
			['tk-title', 'tk-description', 'tk-customer-name', 'tk-customer-email', 'tk-assigned'].forEach(function (id) {
				$(id).value = '';
			});
			loadTickets();
		});
	}

	function openDetail(id) {
		currentTicket = id;
		fetchJson(base + '/api/tickets').then(function (r) {
			if (!r.ok) { return; }
			var t = r.data.find(function (x) { return x.id === id; });
			if (!t) { return; }
			$('tk-detail').hidden = false;
			$('tk-detail-id').textContent = t.id;
			$('tk-detail-title').textContent = t.title;
			$('tk-detail-status').value = t.status;
			$('tk-detail-meta').innerHTML = '';
			var meta = [
				['Beschreibung', t.description || '–'],
				['Kunde', (t.customerName || '–') + (t.customerEmail ? ' <' + t.customerEmail + '>' : '')],
				['Priorität', priorityLabels[t.priority] || t.priority],
				['Zugewiesen', t.assignedTo || '–'],
				['Erstellt von', t.createdBy + ' am ' + fmtDate(t.createdAt)]
			];
			meta.forEach(function (m) {
				var p = document.createElement('p');
				var strong = document.createElement('strong');
				strong.textContent = m[0] + ': ';
				p.appendChild(strong);
				p.appendChild(document.createTextNode(m[1]));
				$('tk-detail-meta').appendChild(p);
			});
			loadComments(id);
		});
	}

	function loadComments(id) {
		fetchJson(base + '/api/tickets/' + id + '/comments').then(function (r) {
			var box = $('tk-comments');
			box.innerHTML = '';
			if (!r.ok) { return; }
			r.data.forEach(function (c) {
				var div = document.createElement('div');
				div.className = 'tk-comment';
				var head = document.createElement('div');
				head.className = 'tk-comment-head';
				head.textContent = c.author + ' · ' + fmtDate(c.createdAt);
				var body = document.createElement('div');
				body.textContent = c.message;
				div.appendChild(head);
				div.appendChild(body);
				box.appendChild(div);
			});
		});
	}

	function sendComment() {
		if (!currentTicket) { return; }
		var text = $('tk-comment-text').value.trim();
		if (!text) { return; }
		post(base + '/api/tickets/' + currentTicket + '/comments', { message: text }).then(function (r) {
			if (!r.ok) { return; }
			$('tk-comment-text').value = '';
			loadComments(currentTicket);
		});
	}

	function changeStatus() {
		if (!currentTicket) { return; }
		post(base + '/api/tickets/' + currentTicket, { status: $('tk-detail-status').value }, 'PUT').then(function (r) {
			if (r.ok) { loadTickets(); }
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		$('tk-create').addEventListener('click', createTicket);
		$('tk-filter-status').addEventListener('change', loadTickets);
		$('tk-detail-status').addEventListener('change', changeStatus);
		$('tk-detail-close').addEventListener('click', function () {
			$('tk-detail').hidden = true;
			currentTicket = null;
		});
		$('tk-comment-send').addEventListener('click', sendComment);
		loadTickets();
	});
})();
