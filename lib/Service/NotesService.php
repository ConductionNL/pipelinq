<?php

/**
 * Pipelinq NotesService.
 *
 * Service for managing notes (comments) on Pipelinq entities.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/entity-notes/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\NotesServiceInterface;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\IUserManager;
use OCP\IUserSession;
use Override;
use RuntimeException;

/**
 * Service for managing notes on Pipelinq entities.
 *
 * @spec openspec/specs/entity-notes/spec.md#requirement-notes-crud-on-all-entity-types-mvp
 */
class NotesService implements NotesServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param ICommentsManager $commentsManager The comments manager.
	 * @param IUserSession $userSession The user session.
	 * @param IUserManager $userManager The user manager.
	 */
	public function __construct(
		private ICommentsManager $commentsManager,
		private IUserSession $userSession,
		private IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * Get all notes for a given entity.
	 *
	 * @param string $objectType The object type.
	 * @param string $objectId The object ID.
	 *
	 * @return array The notes.
	 *
	 * @spec openspec/specs/entity-notes/spec.md
	 */
	#[Override]
	public function getNotes(string $objectType, string $objectId): array {
		$currentUserId = $this->userSession->getUser()?->getUID();
		$comments = $this->commentsManager->getForObject(objectType: $objectType, objectId: $objectId, limit: 200, offset: 0);

		$notes = [];
		foreach ($comments as $comment) {
			$notes[] = $this->noteOf(comment: $comment, currentUserId: $currentUserId);
		}

		// Reverse to show newest first.
		return array_reverse($notes);
	}//end getNotes()

	/**
	 * One comment as a note, with its author's display name (the id when
	 * the author is no user) and whether it is the current user's own.
	 *
	 * @param IComment    $comment       The comment.
	 * @param string|null $currentUserId The current user, null without a session.
	 *
	 * @return array{id: int, message: string, authorId: string, authorName: string, timestamp: string, isOwn: bool}
	 */
	private function noteOf(IComment $comment, ?string $currentUserId): array {
		$authorId = $comment->getActorId();
		return [
			'id' => (int)$comment->getId(),
			'message' => $comment->getMessage(),
			'authorId' => $authorId,
			'authorName' => ($this->userManager->get($authorId)?->getDisplayName() ?? $authorId),
			'timestamp' => $comment->getCreationDateTime()->format('c'),
			'isOwn' => $authorId === $currentUserId,
		];
	}//end noteOf()

	/**
	 * Add a note to an entity.
	 *
	 * @param string $objectType The object type.
	 * @param string $objectId The object ID.
	 * @param string $message The note message.
	 *
	 * @return array The created note.
	 *
	 * @spec openspec/specs/entity-notes/spec.md
	 */
	#[Override]
	public function addNote(string $objectType, string $objectId, string $message): array {
		$userId = $this->authenticatedUserId();

		$comment = $this->commentsManager->create(
			actorType: 'users',
			actorId: $userId,
			objectType: $objectType,
			objectId: $objectId
		);

		return $this->savedNote(comment: $comment, note: ['message' => $message, 'userId' => $userId]);
	}//end addNote()

	/**
	 * The current user's id.
	 *
	 * @return string The user id.
	 *
	 * @throws RuntimeException When no user is logged in.
	 */
	private function authenticatedUserId(): string {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			throw new RuntimeException('No authenticated user');
		}

		return $userId;
	}//end authenticatedUserId()

	/**
	 * Give a new comment its trimmed message, save it and return it as the author's note.
	 *
	 * @param IComment                                $comment The created comment.
	 * @param array{message: string, userId: string} $note    The note message and its author, the current user.
	 *
	 * @return array{id: int, message: string, authorId: string, authorName: string, timestamp: string, isOwn: bool}
	 */
	private function savedNote(IComment $comment, array $note): array {
		$comment->setMessage(trim($note['message']));
		$comment->setVerb('comment');
		$this->commentsManager->save($comment);

		return $this->ownNoteOf(comment: $comment, userId: $note['userId']);
	}//end savedNote()

	/**
	 * A comment the current user just wrote, as a note.
	 *
	 * @param IComment $comment The saved comment.
	 * @param string   $userId  The author, the current user.
	 *
	 * @return array{id: int, message: string, authorId: string, authorName: string, timestamp: string, isOwn: bool}
	 */
	private function ownNoteOf(IComment $comment, string $userId): array {
		$user = $this->userManager->get($userId);

		return [
			'id' => (int)$comment->getId(),
			'message' => $comment->getMessage(),
			'authorId' => $userId,
			'authorName' => $user?->getDisplayName() ?? $userId,
			'timestamp' => $comment->getCreationDateTime()->format('c'),
			'isOwn' => true,
		];
	}//end ownNoteOf()

	/**
	 * Delete a single note. Only the author may delete their own note.
	 *
	 * @param int $noteId The note ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-notes/spec.md
	 */
	#[Override]
	public function deleteNote(int $noteId): void {
		$userId = $this->authenticatedUserId();

		$comment = $this->commentsManager->get((string)$noteId);
		if ($comment->getActorId() !== $userId) {
			throw new RuntimeException('You can only delete your own notes');
		}

		$this->commentsManager->delete((string)$noteId);
	}//end deleteNote()

	/**
	 * Delete all notes for an entity (used when entity is deleted).
	 *
	 * @param string $objectType The object type.
	 * @param string $objectId The object ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-notes/spec.md
	 */
	#[Override]
	public function deleteAllNotes(string $objectType, string $objectId): void {
		$this->commentsManager->deleteCommentsAtObject(
			objectType: $objectType,
			objectId: $objectId
		);
	}//end deleteAllNotes()
}//end class
