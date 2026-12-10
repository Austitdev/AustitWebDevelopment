<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitTickets\Db;

use OCP\AppFramework\Db\Attribute\Column;
use OCP\AppFramework\Db\Entity;

/**
 * @method int getId()
 * @method void setId(int $v)
 * @method string getTitle()
 * @method void setTitle(string $v)
 * @method string getDescription()
 * @method void setDescription(string $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 * @method string getPriority()
 * @method void setPriority(string $v)
 * @method string getCustomerName()
 * @method void setCustomerName(string $v)
 * @method string getCustomerEmail()
 * @method void setCustomerEmail(string $v)
 * @method string getAssignedTo()
 * @method void setAssignedTo(string $v)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class Ticket extends Entity {
	#[Column()]
	public $id;
	#[Column()]
	public $title;
	#[Column()]
	public $description;
	#[Column()]
	public $status;
	#[Column()]
	public $priority;
	#[Column()]
	public $customerName;
	#[Column()]
	public $customerEmail;
	#[Column()]
	public $assignedTo;
	#[Column()]
	public $createdBy;
	#[Column()]
	public $createdAt;
	#[Column()]
	public $updatedAt;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}
}
