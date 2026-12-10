<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Service;

/**
 * Minimaler PDF-Generator (keine externe Abhängigkeit): A4-Seite mit
 * Text in Helvetica und eingebetteter JPEG-Unterschrift (DCTDecode).
 */
class PdfService {
	private const PAGE_W = 595.28; // A4 in pt
	private const PAGE_H = 841.89;

	/**
	 * @param array{name: string, iban: string, mandateRef: string, purpose: string, amount: string, signDate: string, ip: string} $data
	 */
	public function generateMandatePdf(array $data, string $signatureJpeg): string {
		$lines = [
			['SEPA-Lastschriftmandat', 16],
			['', 11],
			['Zahlungsempfänger: austit', 11],
			['Gläubiger-ID: ' . ($data['creditorId'] ?? ''), 11],
			['Mandatsreferenz: ' . $data['mandateRef'], 11],
			['', 11],
			['Kontoinhaber: ' . $data['name'], 11],
			['IBAN: ' . $data['iban'], 11],
			['Verwendungszweck: ' . $data['purpose'], 11],
			['Betrag: ' . $data['amount'], 11],
			['', 11],
			['Ich ermächtige austit, Zahlungen von meinem Konto mittels', 11],
			['Lastschrift einzuziehen. Zugleich weise ich mein Kreditinstitut', 11],
			['an, die von austit auf mein Konto gezogenen Lastschriften', 11],
			['einzulösen. Ich kann innerhalb von acht Wochen, beginnend', 11],
			['mit dem Belastungsdatum, die Erstattung des belasteten', 11],
			['Betrags verlangen. Es gelten die mit meinem Kreditinstitut', 11],
			['vereinbarten Bedingungen.', 11],
			['', 11],
			['Elektronisch erteilt am ' . $data['signDate'] . ' (IP: ' . $data['ip'] . ')', 10],
		];

		[$imgW, $imgH] = $this->jpegSize($signatureJpeg);
		$drawW = 220.0;
		$drawH = $imgW > 0 ? $drawW * ($imgH / $imgW) : 70.0;
		if ($drawH > 90) {
			$drawH = 90;
			$drawW = $imgH > 0 ? $drawH * ($imgW / $imgH) : $drawW;
		}

		$yCursor = self::PAGE_H - 56;
		$contentOps = [];
		foreach ($lines as [$text, $size]) {
			if ($text !== '') {
				$contentOps[] = sprintf('BT /F1 %d Tf 1 0 0 1 56 %.2f Tm (%s) Tj ET', $size, $yCursor, $this->escapePdfText($text));
			}
			$yCursor -= $size + 5;
		}

		$imgY = $yCursor - $drawH - 16;
		$contentOps[] = sprintf('q %.2f 0 0 %.2f 56 %.2f cm /Im1 Do Q', $drawW, $drawH, $imgY);
		$contentOps[] = sprintf('BT /F1 9 Tf 1 0 0 1 290 %.2f Tm (%s) Tj ET', $imgY - 12, $this->escapePdfText('Unterschrift: ' . $data['name']));

		// Objekt-Struktur
		$objects = [];
		$objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
		$objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
		$objects[3] = sprintf(
			"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 4 0 R >> /XObject << /Im1 5 0 R >> >> /Contents 6 0 R >>",
			self::PAGE_W,
			self::PAGE_H
		);
		$objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
		$objects[5] = sprintf(
			"<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
			$imgW,
			$imgH,
			strlen($signatureJpeg),
			$signatureJpeg
		);
		$stream = implode("\n", $contentOps) . "\n";
		$objects[6] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";

		return $this->assemblePdf($objects);
	}

	/**
	 * @return array{0: int, 1: int}
	 */
	private function jpegSize(string $jpeg): array {
		$pos = 0;
		$len = strlen($jpeg);
		while ($pos < $len - 1) {
			if ($jpeg[$pos] !== "\xFF") {
				$pos++;
				continue;
			}
			$marker = ord($jpeg[$pos + 1]);
			// SOF0-SOF15 (ohne DHT = 0xC4, DAC = 0xCC, RST, TEM)
			if ($marker >= 0xC0 && $marker <= 0xCF && $marker !== 0xC4 && $marker !== 0xC8 && $marker !== 0xCC) {
				$height = (ord($jpeg[$pos + 5]) << 8) | ord($jpeg[$pos + 6]);
				$width = (ord($jpeg[$pos + 7]) << 8) | ord($jpeg[$pos + 8]);
				return [$width, $height];
			}
			if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) {
				$pos += 2;
				continue;
			}
			if ($pos + 4 > $len) {
				break;
			}
			$segLen = (ord($jpeg[$pos + 2]) << 8) | ord($jpeg[$pos + 3]);
			$pos += 2 + $segLen;
		}
		return [0, 0];
	}

	private function escapePdfText(string $text): string {
		$win = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $text);
		if ($win === false) {
			$win = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
		}
		return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $win);
	}

	/**
	 * @param array<int, string> $objects
	 */
	private function assemblePdf(array $objects): string {
		$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $num => $body) {
			$offsets[$num] = strlen($pdf);
			$pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
		}

		$maxObj = max(array_keys($objects));
		$xrefPos = strlen($pdf);
		$pdf .= "xref\n0 " . ($maxObj + 1) . "\n";
		$pdf .= "0000000000 65535 f \n";
		for ($i = 1; $i <= $maxObj; $i++) {
			$pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
		}
		$pdf .= "trailer\n<< /Size " . ($maxObj + 1) . " /Root 1 0 R >>\n";
		$pdf .= "startxref\n" . $xrefPos . "\n%%EOF";
		return $pdf;
	}
}
