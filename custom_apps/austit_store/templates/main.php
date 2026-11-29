<?php
/** @var array $_ */ ?>
<link rel="stylesheet" href="<?php p($_['cssUrl']); ?>" />
<script src="<?php p($_['jsUrl']); ?>" defer></script>
<div id="austit-store" class="section">
	<h2>Austit App Store</h2>
	<p class="store-hint">
		<?php if ($_['isAdmin']): ?>
			Admin-Ansicht: Apps installieren, Gruppenfreigaben und Standard-Apps verwalten.
		<?php elseif ($_['isGroupManager']): ?>
			Gruppenverwaltung: Apps aus dem freigegebenen Katalog für deine Gruppen installieren.
		<?php else: ?>
			Wähle freigegebene Apps für deine Store-Ansicht aus. Die Installation und technische Aktivierung übernimmt die Administration.
		<?php endif; ?>
	</p>

	<?php if ($_['isAdmin']): ?>
	<section class="store-card" id="store-config">
		<h3>Quelle, Tags &amp; Nutzer-Freigabe</h3>
		<div class="store-grid">
			<label>GitHub-Konto / Organisation
				<input type="text" id="store-owner" placeholder="Austitdev" />
			</label>
			<label>GitHub-Token (für private Repos, optional)
				<input type="password" id="store-token" placeholder="ghp_… (nur bei Setzen überschrieben)" autocomplete="off" />
			</label>
		</div>
		<div class="store-grid">
			<label class="store-wide">Eigene Tags pro Repo (JSON: {"RepoName": ["schule", "unternehmen"]})
				<textarea id="store-tags-map" rows="3" placeholder='{"Austit_Esign": ["unternehmen", "privat"]}'></textarea>
			</label>
		</div>
		<div class="store-grid">
			<label class="store-wide">Für Nutzer freigegebene Apps (JSON: {"app_id": ["gruppe1", "gruppe2"]} – leere Liste [] = alle Nutzer)
				<textarea id="store-user-apps" rows="3" placeholder='{"austit_talk": [], "esign": ["unternehmen"]}'></textarea>
			</label>
		</div>
		<div class="store-grid">
			<label class="store-wide">Systemweite Standard-Apps (JSON-Liste mit App-IDs; Nutzer können sie nicht abwählen)
				<textarea id="store-system-apps" rows="2" placeholder='["calendar", "files", "austit_talk"]'></textarea>
			</label>
		</div>
		<div class="store-grid">
			<label class="store-wide">Für Gruppenleitungen freigegebene Repositories (JSON-Liste mit owner/repo)
				<textarea id="store-approved-repos" rows="3" placeholder='["Austitdev/Austit_Esign"]'></textarea>
			</label>
		</div>
		<div class="store-grid">
			<label class="store-wide">Gruppenleitungen und ihre Gruppen (JSON: Benutzer-ID → Gruppen-IDs)
				<textarea id="store-group-managers" rows="3" placeholder='{"lehrkraft1": ["klasse-7a"], "teamlead1": ["team-marketing"]}'></textarea>
			</label>
		</div>
		<p class="store-hint">Gruppenfreigaben steuern, welche installierten Apps Nutzer in ihrer Store-Auswahl sehen. Die persönliche Auswahl ändert nicht den globalen App-Status. Standard-Apps bleiben für alle vorausgewählt.</p>
		<button class="primary" id="store-save-config">Speichern</button>
		<button type="button" class="store-btn-secondary" id="store-remove-token">Token entfernen</button>
		<span id="store-config-msg" class="store-msg"></span>
	</section>
	<?php endif; ?>

	<?php if ($_['isAdmin'] || $_['isGroupManager']): ?>
	<section class="store-card" id="store-repos-card">
		<h3><?php if ($_['isAdmin']): ?>Verfügbare Apps<?php else: ?>Freigegebener App-Katalog<?php endif; ?>
			<select id="store-tag-filter" class="store-filter"></select>
			<button type="button" id="store-refresh" class="store-btn-secondary">Aktualisieren</button>
		</h3>
		<?php if ($_['isGroupManager'] && !$_['isAdmin']): ?>
		<label>Installieren für deine Gruppen
			<select id="store-managed-groups" multiple required>
				<?php foreach ($_['managedGroups'] ?? [] as $group): ?>
				<option value="<?php p($group['id']); ?>"><?php p($group['name']); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<p class="store-hint">Gruppenleitungen können Apps nur aus dem administrativ freigegebenen Katalog und nur für zugewiesene Gruppen installieren.</p>
		<?php endif; ?>
		<p id="store-repos-msg" class="store-hint"></p>
		<table class="store-table">
			<thead>
				<tr><th></th><th>Repo</th><th>Tags</th><th>Beschreibung</th><th>Aktualisiert</th><th>Aktionen</th></tr>
			</thead>
			<tbody id="store-repos-rows"></tbody>
		</table>
		<?php if ($_['isAdmin']): ?>
		<div class="store-script-row">
			<button type="button" id="store-generate-script" class="primary">Installationsskript für Auswahl erzeugen</button>
		</div>
		<div id="store-script-block" hidden>
			<h4>Installationsskript (für Kunden-Server)</h4>
			<textarea id="store-script" rows="12" readonly></textarea>
			<div class="store-script-actions">
				<button type="button" id="store-copy-script" class="store-btn-secondary">Kopieren</button>
				<button type="button" id="store-download-script" class="store-btn-secondary">Download austit-install.sh</button>
			</div>
			<p class="store-hint">Das Skript läuft auf dem Ziel-Server als root/sudo: lädt die gewählten Apps aus GitHub, installiert sie nach custom_apps und aktiviert sie. Pfad zur Nextcloud als Argument übergeben (Default /var/www/cloud).</p>
		</div>
		<?php endif; ?>
	</section>
	<?php elseif (!$_['isGroupManager']): ?>
	<section class="store-card" id="store-available-card">
		<h3>Für dich freigegebene Apps</h3>
		<p id="store-available-msg" class="store-hint">Lade Apps …</p>
		<table class="store-table">
			<thead>
				<tr><th>App</th><th>Version</th><th>Store-Auswahl</th></tr>
			</thead>
			<tbody id="store-available-rows"></tbody>
		</table>
		<p class="store-hint">Deine Auswahl steuert nur die Anzeige im Store. Apps bleiben technisch systemweit aktiv.</p>
	</section>
	<?php endif; ?>

	<?php if ($_['isAdmin']): ?>
	<section class="store-card" id="store-installed-card">
		<h3>Installierte Apps (custom_apps)</h3>
		<table class="store-table">
			<thead>
				<tr><th>ID</th><th>Name</th><th>Version</th><th>Aktionen</th></tr>
			</thead>
			<tbody id="store-installed-rows"></tbody>
		</table>
		<p class="store-hint">Vor jedem Update/Entfernen wird automatisch ein Backup (Zip) im App-Data-Verzeichnis angelegt.</p>
	</section>
	<?php endif; ?>

	<p id="store-result" class="store-msg"></p>
</div>
