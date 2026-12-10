<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Service;

use OCP\Mail\IMailer;

class MailService {
	private ?string $fromAddress = null;
	private ?string $fromName = null;

	public function __construct(private IMailer $mailer) {
	}

	public function setFrom(?string $address, ?string $name): void {
		$this->fromAddress = $address;
		$this->fromName = $name;
	}

	public function sendInvite(string $toEmail, string $toName, string $link, string $purpose): void {
		$plain = "Hallo " . $toName . ",\n\n"
			. "bitte prüfen Sie Ihre Daten und erteilen Sie Ihr SEPA-Lastschriftmandat elektronisch:\n\n"
			. $link . "\n\n"
			. "Verwendungszweck: " . $purpose . "\n\n"
			. "Der Link ist persönlich und sollte nicht weitergegeben werden.\n\n"
			. "Mit freundlichen Grüßen\naustit";

		$html = '<p>Hallo ' . htmlspecialchars($toName) . ',</p>'
			. '<p>bitte prüfen Sie Ihre Daten und erteilen Sie Ihr SEPA-Lastschriftmandat elektronisch:</p>'
			. '<p><a href="' . htmlspecialchars($link) . '">Mandat jetzt unterschreiben</a></p>'
			. '<p>Verwendungszweck: ' . htmlspecialchars($purpose) . '</p>'
			. '<p>Der Link ist persönlich und sollte nicht weitergegeben werden.</p>'
			. '<p>Mit freundlichen Grüßen<br>austit</p>';

		$this->send($toEmail, $toName, 'SEPA-Lastschriftmandat – Bitte unterschreiben', $plain, $html);
	}

	public function sendConfirmation(string $toEmail, string $toName, string $pdf, string $mandateRef): void {
		$plain = "Hallo " . $toName . ",\n\n"
			. "vielen Dank! Ihr SEPA-Lastschriftmandat wurde elektronisch erteilt.\n\n"
			. "Mandatsreferenz: " . $mandateRef . "\n\n"
			. "Das unterschriebene Mandat finden Sie im Anhang dieser E-Mail (PDF).\n\n"
			. "Mit freundlichen Grüßen\naustit";

		$html = '<p>Hallo ' . htmlspecialchars($toName) . ',</p>'
			. '<p>vielen Dank! Ihr SEPA-Lastschriftmandat wurde elektronisch erteilt.</p>'
			. '<p>Mandatsreferenz: <strong>' . htmlspecialchars($mandateRef) . '</strong></p>'
			. '<p>Das unterschriebene Mandat finden Sie im Anhang dieser E-Mail (PDF).</p>'
			. '<p>Mit freundlichen Grüßen<br>austit</p>';

		$message = $this->mailer->createMessage();
		$this->applyFrom($message);
		$message->setSubject('Ihr SEPA-Lastschriftmandat (unterschrieben)');
		$message->setTo([$toEmail => $toName]);
		$message->setPlainBody($plain);
		$message->setHtmlBody($html);
		$message->attach($this->mailer->createAttachment($pdf, 'sepa-mandat-' . $mandateRef . '.pdf', 'application/pdf'));
		$this->mailer->send($message);
	}

	private function send(string $toEmail, string $toName, string $subject, string $plain, string $html): void {
		$message = $this->mailer->createMessage();
		$this->applyFrom($message);
		$message->setSubject($subject);
		$message->setTo([$toEmail => $toName]);
		$message->setPlainBody($plain);
		$message->setHtmlBody($html);
		$this->mailer->send($message);
	}

	private function applyFrom(\OCP\Mail\IEMailMessage $message): void {
		if ($this->fromAddress !== null && $this->fromAddress !== '') {
			$message->setFrom([$this->fromAddress => $this->fromName ?: 'austit']);
		}
	}
}
