<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
/** @var array $_ */
$state = $_['state'] ?? 'invalid';
$req = $_['req'] ?? null;
?>
<link rel="stylesheet" href="<?php p($_['cssUrl']); ?>" />
<script src="<?php p($_['jsUrl']); ?>" defer></script>
<div id="esign-sign" class="esign-sign-page">
	<div class="esign-sign-card">
		<?php if ($state === 'invalid'): ?>
			<h1>Ungültiger Link</h1>
			<p>Dieser Link ist nicht gültig oder wurde bereits verwendet. Bitte fordern Sie einen neuen Link an.</p>
		<?php elseif ($state === 'done'): ?>
			<h1>Erledigt</h1>
			<p>Dieses Mandat wurde bereits bearbeitet (Status: <?php p($_['status'] ?? ''); ?>).</p>
		<?php else: ?>
			<h1>SEPA-Lastschriftmandat</h1>

			<section class="esign-review">
				<h2>Bitte prüfen Sie Ihre Daten</h2>
				<dl>
					<dt>Name (Kontoinhaber)</dt>
					<dd id="esign-r-name"><?php p($req['name']); ?></dd>
					<dt>E-Mail</dt>
					<dd id="esign-r-email"><?php p($req['email']); ?></dd>
					<dt>Verwendungszweck</dt>
					<dd id="esign-r-purpose"><?php p($req['purpose']); ?></dd>
					<?php if ($req['amount'] !== ''): ?>
						<dt>Betrag</dt>
						<dd id="esign-r-amount"><?php p($req['amount']); ?></dd>
					<?php endif; ?>
					<?php if ($req['ibanMasked'] !== ''): ?>
						<dt>Hinterlegte IBAN</dt>
						<dd id="esign-r-iban-masked"><?php p($req['ibanMasked']); ?></dd>
					<?php endif; ?>
				</dl>
				<label class="esign-field">IBAN bestätigen oder korrigieren
					<input type="text" id="esign-iban" inputmode="numeric" autocomplete="off"
						placeholder="DE89 3704 0044 0532 0130 00" spellcheck="false" />
				</label>
			</section>

			<section class="esign-mandate">
				<h2>Lastschriftmandat</h2>
				<p class="esign-mandate-text">
					Ich ermächtige austit, Zahlungen von meinem Konto mittels Lastschrift einzuziehen.
					Zugleich weise ich mein Kreditinstitut an, die von austit auf mein Konto gezogenen
					Lastschriften einzulösen. Ich kann innerhalb von acht Wochen, beginnend mit dem
					Belastungsdatum, die Erstattung des belasteten Betrags verlangen. Es gelten die mit
					meinem Kreditinstitut vereinbarten Bedingungen.
				</p>
				<label class="esign-consent">
					<input type="checkbox" id="esign-consent" />
					<span>Ich erteile dieses Lastschriftmandat elektronisch und stimme zu, dass meine Unterschrift und die Mandatsdaten verschlüsselt gespeichert werden.</span>
				</label>
			</section>

			<section class="esign-signature">
				<h2>Unterschrift</h2>
				<canvas id="esign-pad" width="600" height="200"></canvas>
				<div class="esign-pad-actions">
					<button type="button" id="esign-clear" class="esign-btn-secondary">Unterschrift löschen</button>
				</div>
			</section>

			<div class="esign-submit-row">
				<button type="button" id="esign-submit" class="esign-btn-primary">Mandat erteilen &amp; unterschreiben</button>
			</div>
			<p id="esign-error" class="esign-error" hidden></p>
			<p id="esign-success" class="esign-success" hidden></p>
		<?php endif; ?>
	</div>
</div>
