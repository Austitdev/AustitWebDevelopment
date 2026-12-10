<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Service;

/**
 * Dünner Wrapper für die Stripe-REST-API (SEPA-Lastschrift).
 * Nutzt bewusst cURL statt der stripe-php-Bibliothek, damit die App
 * keine Composer-Abhängigkeiten mitbringt.
 */
class StripeService {
	private const API_BASE = 'https://api.stripe.com/v1';
	private const TIMEOUT = 20;

	private ?string $apiKey = null;

	public function setApiKey(string $key): void {
		$this->apiKey = $key;
	}

	public function hasApiKey(): bool {
		return $this->apiKey !== null && $this->apiKey !== '';
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array{code: int, body: array}
	 */
	public function request(string $method, string $path, array $params = []): array {
		if (!$this->hasApiKey()) {
			throw new \RuntimeException('Kein Stripe-API-Key konfiguriert.');
		}

		$ch = curl_init();
		$url = self::API_BASE . $path;
		$postFields = null;
		if (strtoupper($method) === 'GET') {
			if ($params !== []) {
				$url .= '?' . $this->buildQuery($params);
			}
		} else {
			$postFields = $this->buildQuery($params);
		}

		curl_setopt_array($ch, [
			CURLOPT_URL => $url,
			CURLOPT_CUSTOMREQUEST => strtoupper($method),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_HTTPHEADER => [
				'Authorization: Bearer ' . $this->apiKey,
				'Content-Type: application/x-www-form-urlencoded',
				'Stripe-Version: 2024-06-20',
			],
		]);
		if ($postFields !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
		}

		$response = curl_exec($ch);
		$httpCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$curlError = curl_error($ch);
		curl_close($ch);

		if ($response === false) {
			throw new \RuntimeException('Stripe-Anfrage fehlgeschlagen: ' . $curlError);
		}

		$body = json_decode((string)$response, true);
		if (!is_array($body)) {
			throw new \RuntimeException('Ungültige Stripe-Antwort.');
		}
		if ($httpCode >= 400) {
			$errMsg = $body['error']['message'] ?? 'unbekannter Fehler';
			throw new \RuntimeException('Stripe-Fehler (' . $httpCode . '): ' . $errMsg);
		}

		return ['code' => $httpCode, 'body' => $body];
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function buildQuery(array $params, string $prefix = ''): string {
		$pairs = [];
		foreach ($params as $key => $value) {
			$fullKey = $prefix === '' ? (string)$key : $prefix . '[' . $key . ']';
			if (is_array($value)) {
				$pairs[] = $this->buildQuery($value, $fullKey);
			} elseif (is_bool($value)) {
				$pairs[] = $fullKey . '=' . rawurlencode($value ? 'true' : 'false');
			} elseif ($value === null) {
				continue;
			} else {
				$pairs[] = $fullKey . '=' . rawurlencode((string)$value);
			}
		}
		return implode('&', $pairs);
	}

	/**
	 * Legt einen Kunden an (oder gibt einen bestehenden zurück, wenn
	 * die E-Mail-Adresse schon verwendet wird – hier bewusst immer neu).
	 *
	 * @return array{id: string}
	 */
	public function createCustomer(string $name, string $email): array {
		$res = $this->request('POST', '/customers', [
			'name' => $name,
			'email' => $email,
			'metadata[created_by]' => 'esign',
		]);
		return ['id' => (string)$res['body']['id']];
	}

	/**
	 * Bestätigt ein SEPA-SetupIntent serverseitig und erzeugt damit
	 * Mandat + PaymentMethod in einem Schritt.
	 *
	 * @return array{setupIntentId: string, paymentMethodId: string, mandateId: string, status: string, last4: string}
	 */
	public function createSepaMandate(
		string $customerId,
		string $accountHolder,
		string $email,
		string $iban,
		string $ipAddress,
		string $userAgent
	): array {
		$res = $this->request('POST', '/setup_intents', [
			'confirm' => 'true',
			'customer' => $customerId,
			'payment_method_types[]' => 'sepa_debit',
			'usage' => 'off_session',
			'payment_method_data[type]' => 'sepa_debit',
			'payment_method_data[sepa_debit][iban]' => $iban,
			'payment_method_data[billing_details][name]' => $accountHolder,
			'payment_method_data[billing_details][email]' => $email,
			'mandate_data[customer_acceptance][type]' => 'online',
			'mandate_data[customer_acceptance][accepted_at]' => (string)time(),
			'mandate_data[customer_acceptance][online][ip_address]' => $ipAddress,
			'mandate_data[customer_acceptance][online][user_agent]' => $userAgent,
			'metadata[created_by]' => 'esign',
		]);

		$body = $res['body'];
		$pmId = (string)($body['latest_payment_method'] ?? '');
		if ($pmId === '' && isset($body['payment_method'])) {
			$pmId = (string)$body['payment_method'];
		}
		if ($pmId === '') {
			// Bei confirm=true ist das PaymentMethod im SetupIntent enthalten.
			$pmId = (string)($body['payment_method'] ?? '');
		}

		$mandateId = '';
		$last4 = '';
		if ($pmId !== '') {
			$pm = $this->request('GET', '/payment_methods/' . rawurlencode($pmId));
			$mandateId = (string)($pm['body']['sepa_debit']['mandate'] ?? '');
			$last4 = (string)($pm['body']['sepa_debit']['last4'] ?? '');
		}

		return [
			'setupIntentId' => (string)$body['id'],
			'paymentMethodId' => $pmId,
			'mandateId' => $mandateId,
			'status' => (string)($body['status'] ?? ''),
			'last4' => $last4,
		];
	}

	/**
	 * Löst eine SEPA-Lastschrift aus (off_session, ohne Kunde).
	 *
	 * @param array<string, string> $metadata
	 * @return array{intentId: string, status: string}
	 */
	public function createCharge(
		string $customerId,
		string $paymentMethodId,
		string $mandateId,
		int $amountCents,
		string $currency,
		string $description,
		array $metadata
	): array {
		$params = [
			'amount' => (string)$amountCents,
			'currency' => $currency,
			'customer' => $customerId,
			'payment_method' => $paymentMethodId,
			'mandate' => $mandateId,
			'confirm' => 'true',
			'off_session' => 'true',
			'description' => $description,
		];
		foreach ($metadata as $k => $v) {
			$params['metadata[' . $k . ']'] = $v;
		}

		$res = $this->request('POST', '/payment_intents', $params);
		$body = $res['body'];
		return [
			'intentId' => (string)$body['id'],
			'status' => (string)($body['status'] ?? ''),
		];
	}

	/**
	 * Verifiziert die Signatur eines Stripe-Webhooks.
	 * Header-Format: t=<ts>,v1=<sig>,v1=<sig>,...
	 */
	public function verifyWebhookSignature(string $payload, string $sigHeader, string $secret, int $tolerance = 300): bool {
		$timestamp = '';
		$signatures = [];
		foreach (explode(',', $sigHeader) as $part) {
			$kv = explode('=', trim($part), 2);
			if (count($kv) !== 2) {
				continue;
			}
			if ($kv[0] === 't') {
				$timestamp = $kv[1];
			} elseif ($kv[0] === 'v1') {
				$signatures[] = $kv[1];
			}
		}

		if ($timestamp === '' || $signatures === []) {
			return false;
		}
		if (abs(time() - (int)$timestamp) > $tolerance) {
			return false;
		}

		$expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
		foreach ($signatures as $sig) {
			if (hash_equals($expected, $sig)) {
				return true;
			}
		}
		return false;
	}
}
