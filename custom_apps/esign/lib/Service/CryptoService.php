<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Service;

use OCP\Files\AppData\AppDataNotFoundException;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;

/**
 * Verschlüsselung ruhender Daten (AES-256-GCM).
 *
 * Der Schlüssel liegt als 32-Byte-Datei im App-Data-Verzeichnis der
 * Nextcloud-Instanz (außerhalb des Webroots) und wird beim ersten
 * Zugriff erzeugt. Verschlüsselte Werte haben das Format
 * base64(iv || tag || ciphertext).
 */
class CryptoService {
	private const CIPHER = 'aes-256-gcm';
	private const IV_LEN = 12;
	private const TAG_LEN = 16;

	private ?string $key = null;

	public function __construct(private IAppData $appData) {
	}

	private function getKey(): string {
		if ($this->key !== null) {
			return $this->key;
		}

		try {
			$folder = $this->appData->getFolder('keys');
		} catch (AppDataNotFoundException $e) {
			try {
				$folder = $this->appData->newFolder('keys');
			} catch (NotPermittedException $e) {
				throw new \RuntimeException('App-Data-Ordner für esign konnte nicht angelegt werden: ' . $e->getMessage());
			}
		}

		try {
			$file = $folder->getFile('secret.key');
			$key = $file->getContent();
			if (strlen($key) === 32) {
				return $this->key = $key;
			}
		} catch (NotFoundException $e) {
			// Key existiert noch nicht, wird unten erzeugt.
		}

		$key = random_bytes(32);
		try {
			$folder->newFile('secret.key', $key);
		} catch (NotPermittedException $e) {
			throw new \RuntimeException('Schlüssel für esign konnte nicht gespeichert werden: ' . $e->getMessage());
		}
		return $this->key = $key;
	}

	public function encrypt(string $plaintext): string {
		$iv = random_bytes(self::IV_LEN);
		$tag = '';
		$ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->getKey(), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LEN);
		if ($ciphertext === false) {
			throw new \RuntimeException('Verschlüsselung fehlgeschlagen.');
		}
		return base64_encode($iv . $tag . $ciphertext);
	}

	public function decrypt(string $encoded): string {
		$raw = base64_decode($encoded, true);
		if ($raw === false || strlen($raw) < self::IV_LEN + self::TAG_LEN + 1) {
			throw new \RuntimeException('Ungültiger verschlüsselter Wert.');
		}
		$iv = substr($raw, 0, self::IV_LEN);
		$tag = substr($raw, self::IV_LEN, self::TAG_LEN);
		$ciphertext = substr($raw, self::IV_LEN + self::TAG_LEN);
		$plaintext = openssl_decrypt($ciphertext, self::CIPHER, $this->getKey(), OPENSSL_RAW_DATA, $iv, $tag);
		if ($plaintext === false) {
			throw new \RuntimeException('Entschlüsselung fehlgeschlagen.');
		}
		return $plaintext;
	}
}
