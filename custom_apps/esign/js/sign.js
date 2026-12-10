/*
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 */
/**
 * esign – Signatur-Seite (öffentlich).
 * Signature-Pad ohne externe Bibliothek (Pointer Events).
 */
(function () {
	'use strict';

	var canvas = document.getElementById('esign-pad');
	if (!canvas) {
		return;
	}
	var ctx = canvas.getContext('2d');
	var drawing = false;
	var lastX = null;
	var lastY = null;
	var hasInk = false;

	var submitBtn = document.getElementById('esign-submit');
	var clearBtn = document.getElementById('esign-clear');
	var errorEl = document.getElementById('esign-error');
	var successEl = document.getElementById('esign-success');
	var consentEl = document.getElementById('esign-consent');
	var ibanEl = document.getElementById('esign-iban');
	var nameEl = document.getElementById('esign-r-name');

	function pos(e) {
		var rect = canvas.getBoundingClientRect();
		return {
			x: (e.clientX - rect.left) * (canvas.width / rect.width),
			y: (e.clientY - rect.top) * (canvas.height / rect.height)
		};
	}

	function start(e) {
		drawing = true;
		var p = pos(e);
		lastX = p.x;
		lastY = p.y;
	}

	function move(e) {
		if (!drawing) {
			return;
		}
		var p = pos(e);
		ctx.strokeStyle = '#111';
		ctx.lineWidth = 2.5;
		ctx.lineCap = 'round';
		ctx.lineJoin = 'round';
		ctx.beginPath();
		ctx.moveTo(lastX, lastY);
		ctx.lineTo(p.x, p.y);
		ctx.stroke();
		lastX = p.x;
		lastY = p.y;
		hasInk = true;
		e.preventDefault();
	}

	function end() {
		drawing = false;
	}

	canvas.addEventListener('pointerdown', start);
	canvas.addEventListener('pointermove', move);
	window.addEventListener('pointerup', end);
	canvas.addEventListener('pointercancel', end);

	function clearPad() {
		ctx.clearRect(0, 0, canvas.width, canvas.height);
		hasInk = false;
	}

	clearBtn.addEventListener('click', clearPad);

	function showError(msg) {
		errorEl.textContent = msg;
		errorEl.hidden = false;
		successEl.hidden = true;
		submitBtn.disabled = false;
		submitBtn.textContent = 'Mandat erteilen & unterschreiben';
	}

	submitBtn.addEventListener('click', function () {
		errorEl.hidden = true;
		if (!hasInk) {
			showError('Bitte zeichnen Sie Ihre Unterschrift in das Feld.');
			return;
		}
		if (!consentEl.checked) {
			showError('Bitte bestätigen Sie das Lastschriftmandat mit dem Häkchen.');
			return;
		}
		var iban = ibanEl.value.replace(/\s+/g, '').toUpperCase();
		if (!/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/.test(iban)) {
			showError('Bitte geben Sie eine gültige IBAN an.');
			return;
		}

		// JPEG mit weißem Hintergrund (für die PDF-Einbettung)
		var exportCanvas = document.createElement('canvas');
		exportCanvas.width = canvas.width;
		exportCanvas.height = canvas.height;
		var ectx = exportCanvas.getContext('2d');
		ectx.fillStyle = '#ffffff';
		ectx.fillRect(0, 0, exportCanvas.width, exportCanvas.height);
		ectx.drawImage(canvas, 0, 0);

		submitBtn.disabled = true;
		submitBtn.textContent = 'Bitte warten …';

		fetch(window.location.pathname + '/submit', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({
				accountHolder: nameEl ? nameEl.textContent.trim() : '',
				iban: iban,
				consent: 'true',
				signature: exportCanvas.toDataURL('image/jpeg', 0.92)
			})
		}).then(function (res) {
			return res.json().then(function (data) { return { ok: res.ok, data: data }; });
		}).then(function (result) {
			if (!result.ok) {
				showError(result.data.error || 'Es ist ein Fehler aufgetreten.');
				return;
			}
			successEl.textContent = 'Vielen Dank! Ihr Mandat wurde erteilt. Die Bestätigung mit dem unterschriebenen Dokument wurde an Ihre E-Mail-Adresse gesendet.';
			successEl.hidden = false;
			submitBtn.hidden = true;
			clearBtn.disabled = true;
			ibanEl.disabled = true;
			consentEl.disabled = true;
		}).catch(function () {
			showError('Netzwerkfehler. Bitte versuchen Sie es erneut.');
		});
	});
})();
