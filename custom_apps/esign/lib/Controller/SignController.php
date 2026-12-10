<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Controller;

use OCA\Esign\AppInfo\Application;
use OCA\Esign\Db\SignRequest;
use OCA\Esign\Db\SignRequestMapper;
use OCA\Esign\Service\CryptoService;
use OCA\Esign\Service\MailService;
use OCA\Esign\Service\PdfService;
use OCA\Esign\Service\StripeService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Mail\IMailer;

class SignController extends Controller {
	private const MAX_SIGNATURE_BYTES = 300000;

	/**
	 * Liest einen Parameter wahlweise aus den Request-Parametern oder dem
	 * JSON-Body (je nach Content-Type füllt Nextcloud nur einen von beiden).
	 */
	private function jsonParam(string $key, mixed $default = null): mixed {
		$v = $this->request->getParam($key);
		if ($v !== null) {
			return $v;
		}
		$body = json_decode((string)file_get_contents('php://input'), true);
		if (is_array($body) && array_key_exists($key, $body)) {
			return $body[$key];
		}
		return $default;
	}

	public function __construct(
		IRequest $request,
		private SignRequestMapper $mapper,
		private CryptoService $crypto,
		private StripeService $stripe,
		private PdfService $pdf,
		private IConfig $config,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function maskIban(string $iban): string {
		if (strlen($iban) < 8) {
			return str_repeat('*', strlen($iban));
		}
		return substr($iban, 0, 4) . str_repeat('*', max(0, strlen($iban) - 8)) . substr($iban, -4);
	}

	private function stripeConfigured(): bool {
		$encKey = $this->config->getAppValue(Application::APP_ID, 'stripe_api_key_enc', '');
		if ($encKey === '') {
			return false;
		}
		try {
			$this->stripe->setApiKey($this->crypto->decrypt($encKey));
		} catch (\RuntimeException $e) {
			return false;
		}
		return true;
	}

	#[PublicPage]
	public function form(string $token): TemplateResponse {
		$req = $this->mapper->findByTokenHash(hash('sha256', $token));
		if ($req === null) {
			return new TemplateResponse(Application::APP_ID, 'sign', [
				'state' => 'invalid',
				'cssUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'css/style.css'),
				'jsUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'js/sign.js'),
				'req' => null,
			], TemplateResponse::RENDER_AS_GUEST);
		}

		$iban = '';
		if ($req->getIbanEnc() !== null && $req->getIbanEnc() !== '') {
			try {
				$iban = $this->crypto->decrypt($req->getIbanEnc());
			} catch (\RuntimeException $e) {
				$iban = '';
			}
		}

		$state = $req->getStatus() === 'pending' ? 'open' : 'done';

		$response = new TemplateResponse(Application::APP_ID, 'sign', [
			'state' => $state,
			'status' => $req->getStatus(),
			'cssUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'css/style.css'),
			'jsUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'js/sign.js'),
			'req' => [
				'name' => $req->getFullName(),
				'email' => $req->getEmail(),
				'ibanMasked' => $iban !== '' ? $this->maskIban($iban) : '',
				'purpose' => $req->getPurpose(),
				'amount' => $req->getAmountCents() !== null ? number_format($req->getAmountCents() / 100, 2, ',', '.') . ' €' : '',
				'currency' => $req->getCurrency(),
			],
		], TemplateResponse::RENDER_AS_GUEST);

		$csp = new ContentSecurityPolicy();
		$csp->allowInlineStyle(true);
		$response->setContentSecurityPolicy($csp);

		return $response;
	}

	#[PublicPage]
	public function submit(string $token): JSONResponse {
		$req = $this->mapper->findByTokenHash(hash('sha256', $token));
		if ($req === null) {
			return new JSONResponse(['error' => 'Ungültiger Link.'], 404);
		}
		if ($req->getStatus() !== 'pending') {
			return new JSONResponse(['error' => 'Dieses Mandat wurde bereits bearbeitet oder widerrufen.'], 400);
		}

		$accountHolder = trim((string)$this->jsonParam('accountHolder', ''));
		$iban = preg_replace('/\s+/', '', strtoupper((string)$this->jsonParam('iban', '')));
		$consent = $this->jsonParam('consent') === 'true' || $this->jsonParam('consent') === '1';
		$signature = (string)$this->jsonParam('signature', '');

		if ($accountHolder === '' || $req->getFullName() !== $accountHolder) {
			return new JSONResponse(['error' => 'Der Name des Kontoinhabers stimmt nicht mit der Anfrage überein.'], 400);
		}
		if (!preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', (string)$iban)) {
			return new JSONResponse(['error' => 'Bitte geben Sie eine gültige IBAN an.'], 400);
		}
		if (!$consent) {
			return new JSONResponse(['error' => 'Bitte bestätigen Sie das Lastschriftmandat.'], 400);
		}

		if (!preg_match('#^data:image/jpeg;base64,#', $signature)) {
			return new JSONResponse(['error' => 'Bitte zeichnen Sie Ihre Unterschrift.'], 400);
		}
		$jpeg = base64_decode(substr($signature, strpos($signature, ',') + 1), true);
		if ($jpeg === false || strlen($jpeg) < 500 || strlen($jpeg) > self::MAX_SIGNATURE_BYTES) {
			return new JSONResponse(['error' => 'Ungültige Unterschriftsdaten.'], 400);
		}

		$ip = $this->request->getHeader('X-Forwarded-For') ?: ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
		$ip = trim(explode(',', $ip)[0]);
		$userAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

		if (!$this->stripeConfigured()) {
			return new JSONResponse(['error' => 'Server nicht vollständig konfiguriert. Bitte später erneut versuchen.'], 500);
		}

		// 1) Mandat bei Stripe anlegen
		try {
			$customer = $this->stripe->createCustomer($req->getFullName(), $req->getEmail());
			$mandate = $this->stripe->createSepaMandate(
				$customer['id'],
				$accountHolder,
				$req->getEmail(),
				$iban,
				$ip,
				$userAgent
			);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => 'Mandat konnte bei Stripe nicht angelegt werden: ' . $e->getMessage()], 502);
		}

		// 2) Verschlüsselt speichern
		$req->setIbanEnc($this->crypto->encrypt($iban));
		$req->setSignatureEnc($this->crypto->encrypt(base64_encode($jpeg)));
		$req->setSignatureMetaEnc($this->crypto->encrypt(json_encode([
			'accountHolder' => $accountHolder,
			'ip' => $ip,
			'userAgent' => $userAgent,
			'signedAt' => time(),
		])));
		$req->setIpAddress($ip);
		$req->setUserAgent($userAgent);
		$req->setStripeCustomerId($customer['id']);
		$req->setStripePaymentMethodId($mandate['paymentMethodId']);
		$req->setStripeMandateId($mandate['mandateId']);
		$req->setSignedAt(time());
		$req->setStatus('signed');

		// 3) Optional: vereinbarter Betrag sofort einziehen
		if ($req->getAmountCents() !== null && $req->getAmountCents() > 0 && $mandate['mandateId'] !== '') {
			try {
				$charge = $this->stripe->createCharge(
					$customer['id'],
					$mandate['paymentMethodId'],
					$mandate['mandateId'],
					$req->getAmountCents(),
					$req->getCurrency(),
					$req->getPurpose(),
					['request_id' => (string)$req->getId()]
				);
				$req->setStripeLastIntentId($charge['intentId']);
				$req->setStatus($charge['status'] === 'processing' ? 'charged' : $req->getStatus());
			} catch (\RuntimeException $e) {
				// Mandat steht, Abbuchung schlug fehl – Admin kann erneut auslösen.
				$req->setStatus('failed');
			}
		}

		$this->mapper->update($req);

		// 4) Bestätigungsmail mit PDF (Mandat + Unterschrift)
		$mandateRef = $mandate['mandateId'] !== '' ? $mandate['mandateId'] : 'pending-' . $req->getId();
		try {
			$pdfBytes = $this->pdf->generateMandatePdf([
				'name' => $accountHolder,
				'iban' => $iban,
				'mandateRef' => $mandateRef,
				'purpose' => $req->getPurpose(),
				'amount' => $req->getAmountCents() !== null ? number_format($req->getAmountCents() / 100, 2, ',', '.') . ' EUR' : '–',
				'signDate' => date('d.m.Y H:i', time()) . ' Uhr',
				'ip' => $ip,
				'creditorId' => $this->config->getAppValue(Application::APP_ID, 'creditor_id', ''),
			], $jpeg);

			$mailer = \OCP\Server::get(MailService::class);
			$fromAddr = $this->config->getAppValue(Application::APP_ID, 'mail_from', '');
			$mailer->setFrom($fromAddr !== '' ? $fromAddr : null, $this->config->getAppValue(Application::APP_ID, 'mail_from_name', 'austit'));
			$mailer->sendConfirmation($req->getEmail(), $accountHolder, $pdfBytes, $mandateRef);
		} catch (\Throwable $e) {
			// Bestätigungsmail fehlgeschlagen – Mandat ist trotzdem erteilt.
			\OC::$server->getLogger()->warning('esign: Bestätigungsmail fehlgeschlagen: ' . $e->getMessage());
		}

		return new JSONResponse(['ok' => true, 'status' => $req->getStatus(), 'mandateId' => $mandate['mandateId']]);
	}

	#[PublicPage]
	public function webhook(): JSONResponse {
		$payload = file_get_contents('php://input') ?: '';
		$sigHeader = $this->request->getHeader('Stripe-Signature');
		$secret = $this->config->getAppValue(Application::APP_ID, 'stripe_webhook_secret', '');

		if ($secret === '' || !$this->stripe->verifyWebhookSignature($payload, $sigHeader, $secret)) {
			return new JSONResponse(['error' => 'Invalid signature'], 400);
		}

		$event = json_decode($payload, true);
		if (!is_array($event)) {
			return new JSONResponse(['error' => 'Invalid payload'], 400);
		}

		$type = (string)($event['type'] ?? '');
		$object = $event['data']['object'] ?? [];

		if ($type === 'charge.succeeded' || $type === 'payment_intent.succeeded') {
			$intentId = (string)($object['payment_intent'] ?? $object['id'] ?? '');
			$req = $this->mapper->findByStripeIntent($intentId);
			if ($req !== null) {
				$req->setStatus('paid');
				$this->mapper->update($req);
			}
		} elseif ($type === 'payment_intent.payment_failed' || $type === 'charge.failed') {
			$intentId = (string)($object['payment_intent'] ?? $object['id'] ?? '');
			$req = $this->mapper->findByStripeIntent($intentId);
			if ($req !== null) {
				$req->setStatus('failed');
				$this->mapper->update($req);
			}
		} elseif ($type === 'mandate.revoked' || $type === 'mandate.voided') {
			$mandateId = (string)($object['id'] ?? '');
			// Mandat ungültig – betroffene Anfragen markieren (über Metadata nur
			// indirekt auflösbar; hier über den Intent nicht möglich, Admin prüft).
		}

		return new JSONResponse(['received' => true]);
	}
}
