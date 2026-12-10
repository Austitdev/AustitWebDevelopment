<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
/** @var array $_ */ ?>
<link rel="stylesheet" href="<?php p($_['cssUrl']); ?>" />
<script src="<?php p($_['jsUrl']); ?>" defer></script>
<div id="esign-admin" class="section">
	<h2>ESign – Unterschriften &amp; Lastschriften</h2>

	<section class="esign-card" id="esign-config">
		<h3>Einstellungen</h3>
		<div class="esign-grid">
			<label>Stripe-API-Key (sk_…)
				<input type="password" id="esign-stripe-key" placeholder="sk_live_… oder sk_test_…" autocomplete="off" />
			</label>
			<label>Stripe-Webhook-Secret (whsec_…)
				<input type="password" id="esign-webhook-secret" placeholder="whsec_…" autocomplete="off" />
			</label>
			<label>Absender-E-Mail
				<input type="email" id="esign-mail-from" placeholder="noreply@austit.de" />
			</label>
			<label>Absender-Name
				<input type="text" id="esign-mail-name" placeholder="austit" />
			</label>
			<label>Gläubiger-ID
				<input type="text" id="esign-creditor-id" placeholder="DE98ZZZ09999999999" />
			</label>
		</div>
		<p class="esign-hint">Webhook-URL für Stripe: <code id="esign-webhook-url"></code></p>
		<button class="primary" id="esign-save-config">Speichern</button>
		<span id="esign-config-msg" class="esign-msg"></span>
	</section>

	<section class="esign-card" id="esign-create">
		<h3>Neue Unterschrifts-Anfrage</h3>
		<div class="esign-grid">
			<label>Name (Kontoinhaber)
				<input type="text" id="esign-name" placeholder="Max Mustermann" />
			</label>
			<label>E-Mail des Kunden
				<input type="email" id="esign-email" placeholder="max@example.de" />
			</label>
			<label>IBAN (optional, kann der Kunde selbst eingeben)
				<input type="text" id="esign-iban" placeholder="DE89370400440532013000" autocomplete="off" />
			</label>
			<label>Betrag in Cent (optional, 0 = nur Mandat)
				<input type="number" id="esign-amount" min="0" step="1" placeholder="0" />
			</label>
			<label class="esign-wide">Verwendungszweck
				<input type="text" id="esign-purpose" placeholder="z. B. Mitgliedsbeitrag 2025" />
			</label>
		</div>
		<button class="primary" id="esign-create-btn">Anfrage erstellen &amp; E-Mail senden</button>
		<span id="esign-create-msg" class="esign-msg"></span>
		<p id="esign-created-link" class="esign-hint"></p>
	</section>

	<section class="esign-card" id="esign-list">
		<h3>Anfragen</h3>
		<table class="esign-table">
			<thead>
				<tr>
					<th>Datum</th>
					<th>Name</th>
					<th>E-Mail</th>
					<th>Zweck</th>
					<th>Betrag</th>
					<th>Status</th>
					<th>Aktionen</th>
				</tr>
			</thead>
			<tbody id="esign-rows"></tbody>
		</table>
	</section>
</div>
