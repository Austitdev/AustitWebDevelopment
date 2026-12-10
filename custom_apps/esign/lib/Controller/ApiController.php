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
use OCA\Esign\Service\StripeService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCA\Esign\Service\MailService;

class ApiController extends Controller {
	private const STATUS_PUBLIC = ['pending', 'signed', 'charged', 'paid', 'failed', 'revoked'];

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
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private SignRequestMapper $mapper,
		private CryptoService $crypto,
		private StripeService $stripe,
		private IURLGenerator $urlGenerator,
		private IConfig $config,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function assertAdmin(): void {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->groupManager->isAdmin($user->getUID())) {
			throw new \OCP\AppFramework\Http\Exception\ForbiddenException('Admin-Rechte erforderlich.');
		}
	}

	private function stripeConfigured(): bool {
		$encKey = $this->config->getAppValue(Application::APP_ID, 'stripe_api_key_enc', '');
		if ($encKey === '') {
			return false;
		}
		try {
			$key = $this->crypto->decrypt($encKey);
		} catch (\RuntimeException $e) {
			return false;
		}
		$this->stripe->setApiKey($key);
		return true;
	}

	public function listRequests(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		$result = [];
		foreach ($this->mapper->findAll() as $req) {
			$iban = '';
			if ($req->getIbanEnc() !== null && $req->getIbanEnc() !== '') {
				try {
					$iban = $this->crypto->decrypt($req->getIbanEnc());
				} catch (\RuntimeException $e) {
					$iban = '';
				}
			}
			$result[] = [
				'id' => $req->getId(),
				'fullName' => $req->getFullName(),
				'email' => $req->getEmail(),
				'iban' => $iban,
				'purpose' => $req->getPurpose(),
				'amountCents' => $req->getAmountCents(),
				'currency' => $req->getCurrency(),
				'status' => $req->getStatus(),
				'mandateId' => $req->getStripeMandateId(),
				'createdAt' => $req->getCreatedAt(),
				'signedAt' => $req->getSignedAt(),
			];
		}
		return new DataResponse($result);
	}

	public function createRequest(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		$fullName = trim((string)$this->jsonParam('fullName', ''));
		$email = trim((string)$this->jsonParam('email', ''));
		$iban = preg_replace('/\s+/', '', strtoupper((string)$this->jsonParam('iban', '')));
		$purpose = trim((string)$this->jsonParam('purpose', ''));
		$amountCents = (int)$this->jsonParam('amountCents', 0);

		if ($fullName === '' || $email === '' || $purpose === '') {
			return new DataResponse(['error' => 'Name, E-Mail und Verwendungszweck sind erforderlich.'], 400);
		}
		if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			return new DataResponse(['error' => 'Ungültige E-Mail-Adresse.'], 400);
		}
		if ($iban !== '' && !preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban)) {
			return new DataResponse(['error' => 'Ungültige IBAN.'], 400);
		}
		if ($amountCents < 0) {
			return new DataResponse(['error' => 'Ungültiger Betrag.'], 400);
		}

		$token = bin2hex(random_bytes(32));
		$req = new SignRequest();
		$req->setTokenHash(hash('sha256', $token));
		$req->setFullName($fullName);
		$req->setEmail($email);
		$req->setIbanEnc($iban !== '' ? $this->crypto->encrypt($iban) : null);
		$req->setPurpose($purpose);
		$req->setAmountCents($amountCents > 0 ? $amountCents : null);
		$req->setCurrency('eur');
		$req->setStatus('pending');
		$req->setCreatedAt(time());
		$this->mapper->insert($req);

		$link = $this->urlGenerator->linkToRouteAbsolute('esign.sign.form', ['token' => $token]);

		$mailer = \OCP\Server::get(MailService::class);
		$fromAddr = $this->config->getAppValue(Application::APP_ID, 'mail_from', '');
		$fromName = $this->config->getAppValue(Application::APP_ID, 'mail_from_name', 'austit');
		$mailer->setFrom($fromAddr !== '' ? $fromAddr : null, $fromName);
		try {
			$mailer->sendInvite($email, $fullName, $link, $purpose);
		} catch (\Throwable $e) {
			return new DataResponse([
				'id' => $req->getId(),
				'link' => $link,
				'warning' => 'Anfrage gespeichert, aber E-Mail konnte nicht versendet werden: ' . $e->getMessage(),
			]);
		}

		return new DataResponse(['id' => $req->getId(), 'link' => $link]);
	}

	public function charge(int $id): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		if (!$this->stripeConfigured()) {
			return new DataResponse(['error' => 'Kein Stripe-API-Key konfiguriert.'], 400);
		}

		try {
			$req = $this->mapper->find($id);
		} catch (DoesNotExistException $e) {
			return new DataResponse(['error' => 'Anfrage nicht gefunden.'], 404);
		}

		if (!in_array($req->getStatus(), ['signed', 'charged', 'paid'], true)) {
			return new DataResponse(['error' => 'Für diese Anfrage liegt kein unterschriebenes Mandat vor.'], 400);
		}
		if ($req->getStripeCustomerId() === null || $req->getStripePaymentMethodId() === null || $req->getStripeMandateId() === null) {
			return new DataResponse(['error' => 'Stripe-Referenzen fehlen.'], 400);
		}

		$amountCents = (int)$this->jsonParam('amountCents', $req->getAmountCents() ?? 0);
		if ($amountCents <= 0) {
			return new DataResponse(['error' => 'Kein Betrag angegeben.'], 400);
		}

		try {
			$charge = $this->stripe->createCharge(
				$req->getStripeCustomerId(),
				$req->getStripePaymentMethodId(),
				$req->getStripeMandateId(),
				$amountCents,
				$req->getCurrency(),
				$req->getPurpose(),
				['request_id' => (string)$req->getId()]
			);
		} catch (\RuntimeException $e) {
			$req->setStatus('failed');
			$this->mapper->update($req);
			return new DataResponse(['error' => $e->getMessage()], 502);
		}

		$req->setStripeLastIntentId($charge['intentId']);
		$req->setStatus($charge['status'] === 'processing' ? 'charged' : $charge['status']);
		$this->mapper->update($req);

		return new DataResponse(['intentId' => $charge['intentId'], 'status' => $req->getStatus()]);
	}

	public function revoke(int $id): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		try {
			$req = $this->mapper->find($id);
		} catch (DoesNotExistException $e) {
			return new DataResponse(['error' => 'Anfrage nicht gefunden.'], 404);
		}

		$req->setStatus('revoked');
		$this->mapper->update($req);
		return new DataResponse(['status' => 'revoked']);
	}

	public function getConfig(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		return new DataResponse([
			'stripeKeySet' => $this->config->getAppValue(Application::APP_ID, 'stripe_api_key_enc', '') !== '',
			'webhookSecretSet' => $this->config->getAppValue(Application::APP_ID, 'stripe_webhook_secret', '') !== '',
			'mailFrom' => $this->config->getAppValue(Application::APP_ID, 'mail_from', ''),
			'mailFromName' => $this->config->getAppValue(Application::APP_ID, 'mail_from_name', 'austit'),
			'creditorId' => $this->config->getAppValue(Application::APP_ID, 'creditor_id', ''),
			'webhookUrl' => $this->urlGenerator->linkToRouteAbsolute('esign.sign.webhook'),
		]);
	}

	public function setConfig(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		$stripeKey = trim((string)$this->jsonParam('stripeApiKey', ''));
		if ($stripeKey !== '') {
			$this->config->setAppValue(Application::APP_ID, 'stripe_api_key_enc', $this->crypto->encrypt($stripeKey));
		}

		$webhookSecret = trim((string)$this->jsonParam('stripeWebhookSecret', ''));
		if ($webhookSecret !== '') {
			$this->config->setAppValue(Application::APP_ID, 'stripe_webhook_secret', $webhookSecret);
		}

		$mailFrom = trim((string)$this->jsonParam('mailFrom', ''));
		if ($mailFrom !== '') {
			if (!filter_var($mailFrom, FILTER_VALIDATE_EMAIL)) {
				return new DataResponse(['error' => 'Ungültige Absender-Adresse.'], 400);
			}
			$this->config->setAppValue(Application::APP_ID, 'mail_from', $mailFrom);
		}

		$mailFromName = trim((string)$this->jsonParam('mailFromName', ''));
		if ($mailFromName !== '') {
			$this->config->setAppValue(Application::APP_ID, 'mail_from_name', $mailFromName);
		}

		$creditorId = trim((string)$this->jsonParam('creditorId', ''));
		$this->config->setAppValue(Application::APP_ID, 'creditor_id', $creditorId);

		return new DataResponse(['ok' => true]);
	}
}
