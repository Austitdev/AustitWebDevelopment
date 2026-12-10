<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Db;

use OCP\AppFramework\Db\Attribute\Column;
use OCP\AppFramework\Db\Entity;

/**
 * @method int getId()
 * @method void setId(int $id)
 * @method string getTokenHash()
 * @method void setTokenHash(string $v)
 * @method string getFullName()
 * @method void setFullName(string $v)
 * @method string getEmail()
 * @method void setEmail(string $v)
 * @method string getIbanEnc()
 * @method void setIbanEnc(string $v)
 * @method string getPurpose()
 * @method void setPurpose(string $v)
 * @method int getAmountCents()
 * @method void setAmountCents(int $v)
 * @method string getCurrency()
 * @method void setCurrency(string $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 * @method string getStripeCustomerId()
 * @method void setStripeCustomerId(string $v)
 * @method string getStripePaymentMethodId()
 * @method void setStripePaymentMethodId(string $v)
 * @method string getStripeMandateId()
 * @method void setStripeMandateId(string $v)
 * @method string getStripeLastIntentId()
 * @method void setStripeLastIntentId(string $v)
 * @method string getSignatureEnc()
 * @method void setSignatureEnc(string $v)
 * @method string getSignatureMetaEnc()
 * @method void setSignatureMetaEnc(string $v)
 * @method string getIpAddress()
 * @method void setIpAddress(string $v)
 * @method string getUserAgent()
 * @method void setUserAgent(string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getSignedAt()
 * @method void setSignedAt(int $v)
 */
class SignRequest extends Entity {
	#[Column()]
	public $id;
	#[Column()]
	public $tokenHash;
	#[Column()]
	public $fullName;
	#[Column()]
	public $email;
	#[Column()]
	public $ibanEnc;
	#[Column()]
	public $purpose;
	#[Column()]
	public $amountCents;
	#[Column()]
	public $currency;
	#[Column()]
	public $status;
	#[Column()]
	public $stripeCustomerId;
	#[Column()]
	public $stripePaymentMethodId;
	#[Column()]
	public $stripeMandateId;
	#[Column()]
	public $stripeLastIntentId;
	#[Column()]
	public $signatureEnc;
	#[Column()]
	public $signatureMetaEnc;
	#[Column()]
	public $ipAddress;
	#[Column()]
	public $userAgent;
	#[Column()]
	public $createdAt;
	#[Column()]
	public $signedAt;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('amountCents', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('signedAt', 'integer');
	}
}
