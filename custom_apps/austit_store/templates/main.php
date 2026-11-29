<?php
/** @var array $_ */ ?>
<link rel="stylesheet" href="<?php p($_['cssUrl']); ?>" />
<script src="<?php p($_['jsUrl']); ?>" defer></script>
<div id="austit-store" class="section">
	<header class="store-kopf">
		<img class="store-logo" src="<?php p($_['storeIcon']); ?>" alt="" />
		<div>
			<h2>Austit Store</h2>
			<p class="store-hint">
				<?php if ($_['isAdmin']): ?>
					Deine Apps verwalten, für Nutzer und Gruppen freigeben oder neue Apps aus dem Nextcloud App Store hinzufügen.
				<?php else: ?>
					Wähle hier die Apps aus, die du nutzen möchtest. Was nicht freigegeben ist, kannst du nicht auswählen.
				<?php endif; ?>
			</p>
		</div>
	</header>

	<p id="store-result" class="store-msg" hidden></p>

	<section class="store-card" id="store-apps-card">
		<h3><?php if ($_['isAdmin']): ?>Deine Apps<?php else: ?>Deine Apps<?php endif; ?></h3>
		<p id="store-apps-msg" class="store-hint">Apps werden geladen …</p>
		<div id="store-app-grid" class="store-grid-cards"></div>
	</section>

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
