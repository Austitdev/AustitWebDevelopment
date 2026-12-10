<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
/** @var array $_ */ ?>
<div id="austit-store" class="section">
	<header class="store-kopf">
		<img class="store-logo" src="<?php p($_['storeIcon']); ?>" alt="" />
		<div>
			<h2>Austit Store</h2>
			<p class="store-hint">
				<?php if ($_['isAdmin']): ?>
					Deine Apps verwalten, für Nutzer und Gruppen freigeben oder neue Apps aus dem Nextcloud App Store hinzufügen.
				<?php else: ?>
					Apps, die für dich oder deine Gruppe freigegeben sind, stehen automatisch aktiv bereit. Optionale Apps kannst du hier für dich abschalten oder wieder aktivieren.
				<?php endif; ?>
			</p>
		</div>
	</header>

	<p id="store-result" class="store-msg" hidden></p>

	<section class="store-card" id="store-apps-card">
		<div class="store-apps-kopf">
			<h3>Deine Apps</h3>
			<input type="search" id="store-app-suche" placeholder="App suchen …" />
		</div>
		<div id="store-kategorien" class="store-kategorien"></div>
		<p id="store-apps-msg" class="store-hint">Apps werden geladen …</p>
		<div id="store-app-grid" class="store-grid-cards"></div>
		<p id="store-apps-leer" class="store-hint" hidden>Keine App gefunden. Versuche einen anderen Suchbegriff oder wähle „Alle“.</p>
	</section>

	<?php if (!$_['isAdmin']): ?>
	<section class="store-card" id="store-install-card" hidden>
		<h3>Apps hinzufügen</h3>
		<p class="store-hint">Diese Apps kannst du selbst installieren – sie werden nur für dich bzw. deine Gruppen aktiviert, ohne alles andere zu ändern.</p>
		<div id="store-install-grid" class="store-grid-cards"></div>
	</section>
	<?php endif; ?>

	<?php if ($_['isAdmin']): ?>
	<section class="store-card" id="store-upload-card">
		<h3>Eigene App hochladen</h3>
		<p class="store-hint">Du hast eine eigene App als ZIP (Ordner mit appinfo/info.xml)? Hier kannst du sie hochladen – sie wird installiert, aktiviert und erscheint sofort im Store.</p>
		<div class="store-suche">
			<input type="file" id="store-upload-file" accept=".zip,application/zip" />
			<button type="button" class="store-btn-primary" id="store-upload-btn">Hochladen</button>
		</div>
		<p id="store-upload-msg" class="store-hint"></p>
	</section>

	<section class="store-card" id="store-nc-card">
		<h3>Mehr Apps aus dem Nextcloud App Store</h3>
		<div class="store-suche">
			<input type="search" id="store-nc-suche" placeholder="App suchen, z. B. Kalender oder Aufgaben …" />
			<button type="button" class="store-btn-primary" id="store-nc-search-btn">Suchen</button>
		</div>
		<p id="store-nc-msg" class="store-hint"></p>
		<div id="store-nc-grid" class="store-grid-cards"></div>
	</section>
	<?php endif; ?>
</div>
