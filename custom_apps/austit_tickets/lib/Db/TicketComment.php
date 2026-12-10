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
 * @method int getTicketId()
 * @method void setTicketId(int $v)
 * @method string getAuthor()
 * @method void setAuthor(string $v)
 * @method string getMessage()
 * @method void setMessage(string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 */
class TicketComment extends Entity {
	#[Column()]
	public $id;
	#[Column()]
	public $ticketId;
	#[Column()]
	public $author;
	#[Column()]
	public $message;
	#[Column()]
	public $createdAt;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('ticketId', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
