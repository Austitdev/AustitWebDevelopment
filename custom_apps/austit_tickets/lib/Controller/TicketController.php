<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitTickets\Controller;

use OCA\AustitTickets\AppInfo\Application;
use OCA\AustitTickets\Db\Ticket;
use OCA\AustitTickets\Db\TicketComment;
use OCA\AustitTickets\Db\TicketCommentMapper;
use OCA\AustitTickets\Db\TicketMapper;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

class TicketController extends Controller {
	public const STATUSES = ['new', 'in_progress', 'waiting', 'done', 'closed'];
	public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

	public function __construct(
		IRequest $request,
		private TicketMapper $ticketMapper,
		private TicketCommentMapper $commentMapper,
		private IUserSession $userSession,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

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

	private function userId(): string {
		$user = $this->userSession->getUser();
		return $user !== null ? $user->getUID() : 'guest';
	}

	private function serialize(Ticket $t): array {
		return [
			'id' => $t->getId(),
			'title' => $t->getTitle(),
			'description' => $t->getDescription() ?? '',
			'status' => $t->getStatus(),
			'priority' => $t->getPriority(),
			'customerName' => $t->getCustomerName() ?? '',
			'customerEmail' => $t->getCustomerEmail() ?? '',
			'assignedTo' => $t->getAssignedTo() ?? '',
			'createdBy' => $t->getCreatedBy(),
			'createdAt' => $t->getCreatedAt(),
			'updatedAt' => $t->getUpdatedAt(),
		];
	}

	public function list(): DataResponse {
		$status = (string)$this->request->getParam('status', '');
		if (!in_array($status, self::STATUSES, true)) {
			$status = null;
		}
		$result = array_map(fn(Ticket $t) => $this->serialize($t), $this->ticketMapper->findAll($status));
		return new DataResponse($result);
	}

	public function create(): DataResponse {
		$title = trim((string)$this->jsonParam('title', ''));
		$description = trim((string)$this->jsonParam('description', ''));
		$priority = (string)$this->jsonParam('priority', 'normal');
		$customerName = trim((string)$this->jsonParam('customerName', ''));
		$customerEmail = trim((string)$this->jsonParam('customerEmail', ''));
		$assignedTo = trim((string)$this->jsonParam('assignedTo', ''));

		if ($title === '' || mb_strlen($title) > 255) {
			return new DataResponse(['error' => 'Titel fehlt oder zu lang.'], 400);
		}
		if (!in_array($priority, self::PRIORITIES, true)) {
			$priority = 'normal';
		}
		if ($customerEmail !== '' && !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
			return new DataResponse(['error' => 'Ungültige Kunden-E-Mail.'], 400);
		}

		$now = time();
		$ticket = new Ticket();
		$ticket->setTitle($title);
		$ticket->setDescription($description !== '' ? $description : null);
		$ticket->setStatus('new');
		$ticket->setPriority($priority);
		$ticket->setCustomerName($customerName !== '' ? $customerName : null);
		$ticket->setCustomerEmail($customerEmail !== '' ? $customerEmail : null);
		$ticket->setAssignedTo($assignedTo !== '' ? $assignedTo : null);
		$ticket->setCreatedBy($this->userId());
		$ticket->setCreatedAt($now);
		$ticket->setUpdatedAt($now);
		$this->ticketMapper->insert($ticket);

		return new DataResponse($this->serialize($ticket));
	}

	public function update(int $id): DataResponse {
		try {
			$ticket = $this->ticketMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new DataResponse(['error' => 'Ticket nicht gefunden.'], 404);
		}

		foreach (['title', 'description', 'customerName', 'customerEmail', 'assignedTo'] as $field) {
			$v = $this->jsonParam($field, null);
			if ($v === null) {
				continue;
			}
			$v = trim((string)$v);
			$setter = 'set' . ucfirst($field);
			$ticket->$setter($v !== '' ? $v : null);
		}

		$priority = $this->jsonParam('priority', null);
		if ($priority !== null && in_array((string)$priority, self::PRIORITIES, true)) {
			$ticket->setPriority((string)$priority);
		}
		$status = $this->jsonParam('status', null);
		if ($status !== null && in_array((string)$status, self::STATUSES, true)) {
			$ticket->setStatus((string)$status);
		}

		$ticket->setUpdatedAt(time());
		$this->ticketMapper->update($ticket);

		return new DataResponse($this->serialize($ticket));
	}

	public function comments(int $id): DataResponse {
		try {
			$this->ticketMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new DataResponse(['error' => 'Ticket nicht gefunden.'], 404);
		}
		$result = [];
		foreach ($this->commentMapper->findByTicket($id) as $c) {
			$result[] = [
				'id' => $c->getId(),
				'author' => $c->getAuthor(),
				'message' => $c->getMessage(),
				'createdAt' => $c->getCreatedAt(),
			];
		}
		return new DataResponse($result);
	}

	public function comment(int $id): DataResponse {
		try {
			$this->ticketMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new DataResponse(['error' => 'Ticket nicht gefunden.'], 404);
		}

		$message = trim((string)$this->jsonParam('message', ''));
		if ($message === '' || mb_strlen($message) > 5000) {
			return new DataResponse(['error' => 'Kommentar fehlt oder zu lang.'], 400);
		}

		$comment = new TicketComment();
		$comment->setTicketId($id);
		$comment->setAuthor($this->userId());
		$comment->setMessage($message);
		$comment->setCreatedAt(time());
		$this->commentMapper->insert($comment);

		$ticket = $this->ticketMapper->find($id);
		if ($ticket !== null) {
			$ticket->setUpdatedAt(time());
			$this->ticketMapper->update($ticket);
		}

		return new DataResponse([
			'id' => $comment->getId(),
			'author' => $comment->getAuthor(),
			'message' => $comment->getMessage(),
			'createdAt' => $comment->getCreatedAt(),
		]);
	}
}
