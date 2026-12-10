<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitTickets\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Ticket>
 */
class TicketMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'austit_tickets', Ticket::class);
	}

	/**
	 * @return Ticket[]
	 */
	public function findAll(?string $status = null, int $limit = 200): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName());
		if ($status !== null && $status !== '') {
			$qb->where($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
		$qb->orderBy('updated_at', 'DESC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	public function find(int $id): ?Ticket {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}
}
