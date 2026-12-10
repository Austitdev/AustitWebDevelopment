<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
/** @var array $_ */ ?>
<link rel="stylesheet" href="<?php p($_['cssUrl']); ?>" />
<script src="<?php p($_['jsUrl']); ?>" defer></script>
<div id="austit-tickets" class="section">
	<h2>Austit Tickets</h2>

	<section class="tk-card" id="tk-new">
		<h3>Neues Ticket</h3>
		<div class="tk-grid">
			<label class="tk-wide">Titel *
				<input type="text" id="tk-title" placeholder="Kurzbeschreibung" maxlength="255" />
			</label>
			<label class="tk-wide">Beschreibung
				<textarea id="tk-description" rows="3" placeholder="Details zum Anliegen"></textarea>
			</label>
			<label>Kunde (Name)
				<input type="text" id="tk-customer-name" placeholder="Max Mustermann" />
			</label>
			<label>Kunden-E-Mail
				<input type="email" id="tk-customer-email" placeholder="max@example.de" />
			</label>
			<label>Priorität
				<select id="tk-priority">
					<option value="low">Niedrig</option>
					<option value="normal" selected>Normal</option>
					<option value="high">Hoch</option>
					<option value="urgent">Dringend</option>
				</select>
			</label>
			<label>Zugewiesen an (Nextcloud-User)
				<input type="text" id="tk-assigned" placeholder="user-id" />
			</label>
		</div>
		<button class="primary" id="tk-create">Ticket anlegen</button>
		<span id="tk-msg" class="tk-msg"></span>
	</section>

	<section class="tk-card" id="tk-list-card">
		<h3>Tickets
			<select id="tk-filter-status" class="tk-filter">
				<option value="">Alle Status</option>
				<option value="new">Neu</option>
				<option value="in_progress">In Arbeit</option>
				<option value="waiting">Wartend</option>
				<option value="done">Erledigt</option>
				<option value="closed">Geschlossen</option>
			</select>
		</h3>
		<table class="tk-table">
			<thead>
				<tr><th>#</th><th>Titel</th><th>Status</th><th>Priorität</th><th>Kunde</th><th>Zugewiesen</th><th>Aktualisiert</th></tr>
			</thead>
			<tbody id="tk-rows"></tbody>
		</table>
	</section>

	<section class="tk-card" id="tk-detail" hidden>
		<h3>Ticket <span id="tk-detail-id"></span>: <span id="tk-detail-title"></span></h3>
		<div class="tk-detail-controls">
			<label>Status
				<select id="tk-detail-status">
					<option value="new">Neu</option>
					<option value="in_progress">In Arbeit</option>
					<option value="waiting">Wartend</option>
					<option value="done">Erledigt</option>
					<option value="closed">Geschlossen</option>
				</select>
			</label>
			<button type="button" id="tk-detail-close" class="tk-btn-secondary">Ansicht schließen</button>
		</div>
		<div class="tk-detail-meta" id="tk-detail-meta"></div>
		<div class="tk-comments" id="tk-comments"></div>
		<div class="tk-comment-form">
			<textarea id="tk-comment-text" rows="2" placeholder="Kommentar hinzufügen …"></textarea>
			<button type="button" id="tk-comment-send" class="primary">Kommentar speichern</button>
		</div>
	</section>
</div>
