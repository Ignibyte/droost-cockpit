<?php

declare(strict_types=1);

namespace Droost\Cockpit\Domain;

use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Document;
use Droost\Cockpit\Entity\DocumentEdit;
use Droost\Cockpit\Entity\Project;

/**
 * A person's edits of what an agent is told in a project.
 *
 * The two files at a project's root that an agent reads first, AGENTS.md and
 * CLAUDE.md, are the project's own: the cockpit has them as the project last
 * sent them and writes to no checkout. A person writes an edit of one on the
 * project's Skills page, and the cockpit keeps it: the whole text, who saved
 * it, when, and which text of the file it was written against. It waits
 * until the project sends the file with exactly that text (Knowledge marks
 * it then), until a person withdraws it, or until a later edit replaces it.
 * A person puts it into the checkout themselves, with
 * `cockpit project:edited`.
 *
 * Only a person writes or withdraws an edit: what an agent is told is not an
 * agent's to change.
 */
final class DocumentEdits {

  /**
   * The files an edit may be of: the two at a project's root.
   */
  public const PATHS = ['AGENTS.md', 'CLAUDE.md'];

  /**
   * The most bytes of an edit: what a document may be, 1 MiB.
   */
  public const MAX_BYTES = 1048576;

  /**
   * What a seat is told when it reaches the rule.
   */
  public const A_PERSONS = 'what an agent is told is a person\'s to change, on the project\'s Skills page: a seat does not write or withdraw an edit.';

  public function __construct(private readonly Unit $unit) {}

  /**
   * Keeps a person's edit of one of the two files.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project.
   * @param string $path
   *   AGENTS.md or CLAUDE.md.
   * @param string $body
   *   The whole file as the person wants it.
   * @param \Droost\Cockpit\Domain\ActorInterface $by
   *   Who saves it: a person in the project.
   * @param int $seen
   *   The newest edit of the file the person had before them when they
   *   began, by its id; 0 for none.
   *
   * @return \Droost\Cockpit\Entity\DocumentEdit
   *   The edit, waiting.
   */
  public function save(Project $project, string $path, string $body, ActorInterface $by, int $seen = 0): DocumentEdit {
    $document = $this->file($project, $path, $by);
    if (strlen($body) > self::MAX_BYTES) {
      throw CockpitError::tooLarge(sprintf('an edit of %s is at most 1 MiB, and this one is over it.', $path));
    }
    if (!mb_check_encoding($body, 'UTF-8')) {
      throw CockpitError::invalid(sprintf('an edit of %s is UTF-8 text.', $path));
    }
    if (hash('sha256', $body) === $document->sha) {
      throw CockpitError::invalid(sprintf('that is %s as the project has it: there is nothing to keep.', $path));
    }
    $newest = $this->of($project, $path)[0] ?? NULL;
    if ($newest !== NULL && $newest->id !== $seen) {
      throw CockpitError::conflict(sprintf('%s saved an edit of %s after this form was opened. Theirs is shown below; what you typed is still in the box, and saving again replaces theirs.', $newest->author, $path));
    }
    $edit = new DocumentEdit($project, $path, $body, $document->sha, mb_substr($by->actorName(), 0, 190));
    $this->unit->atomic(function () use ($project, $path, $edit): void {
      $this->waiting($project, $path)?->end(DocumentEdit::REPLACED);
      $this->unit->em->persist($edit);
    });
    return $edit;
  }

  /**
   * Withdraws the edit that waits for a file.
   *
   * @return \Droost\Cockpit\Entity\DocumentEdit
   *   The edit, withdrawn.
   */
  public function withdraw(Project $project, string $path, ActorInterface $by): DocumentEdit {
    self::byPerson($project, $by);
    $edit = $this->waiting($project, $path);
    if ($edit === NULL) {
      throw CockpitError::notFound(sprintf('no edit of %s waits.', $path));
    }
    $this->unit->atomic(static fn () => $edit->end(DocumentEdit::WITHDRAWN, mb_substr($by->actorName(), 0, 190)));
    return $edit;
  }

  /**
   * The edit that waits for a file, or NULL.
   */
  public function waiting(Project $project, string $path): ?DocumentEdit {
    return $this->unit->em->getRepository(DocumentEdit::class)->findOneBy(
      ['project' => $project, 'path' => $path, 'state' => DocumentEdit::WAITING],
      ['id' => 'DESC'],
    );
  }

  /**
   * The text of the edit that waits for a file.
   *
   * For the command and the link that give it to a person: the bytes that
   * were saved, and nothing else.
   */
  public function text(Project $project, string $path): string {
    if (!in_array($path, self::PATHS, TRUE)) {
      throw CockpitError::invalid(sprintf('an edit is of %s at the project\'s root, not of %s.', implode(' or ', self::PATHS), $path));
    }
    $edit = $this->waiting($project, $path);
    if ($edit === NULL) {
      throw CockpitError::notFound(sprintf('no edit of %s waits in %s.', $path, $project->slug));
    }
    return $edit->body;
  }

  /**
   * Every edit a file had, the newest first.
   *
   * @return list<\Droost\Cockpit\Entity\DocumentEdit>
   *   The edits.
   */
  public function of(Project $project, string $path): array {
    return $this->unit->em->getRepository(DocumentEdit::class)->findBy(['project' => $project, 'path' => $path], ['id' => 'DESC']);
  }

  /**
   * The two files as the Skills page shows them, AGENTS.md first.
   *
   * @return list<array{path: string, document: \Droost\Cockpit\Entity\Document, waiting: \Droost\Cockpit\Entity\DocumentEdit|null, moved: bool, landed: \Droost\Cockpit\Entity\DocumentEdit|null, diff: string, edits: list<\Droost\Cockpit\Entity\DocumentEdit>, newest: int}>
   *   Each file the project sent: its document; the edit that waits, whether
   *   the project's file changed after it was written, and its diff against
   *   the file as it is now; the edit whose text the file now has; and every
   *   edit it had, the newest first, with the newest one's id.
   */
  public function files(Project $project): array {
    $files = [];
    foreach (self::PATHS as $path) {
      $document = $this->document($project, $path);
      if ($document === NULL) {
        continue;
      }
      $edits = $this->of($project, $path);
      $waiting = NULL;
      $landed = NULL;
      foreach ($edits as $edit) {
        if ($edit->state === DocumentEdit::WAITING) {
          $waiting ??= $edit;
        }
        elseif ($edit->state === DocumentEdit::LANDED && $edit->sha === $document->sha) {
          $landed ??= $edit;
        }
      }
      $files[] = [
        'path' => $path,
        'document' => $document,
        'waiting' => $waiting,
        'moved' => $waiting !== NULL && $waiting->baseSha !== $document->sha,
        'landed' => $waiting === NULL ? $landed : NULL,
        'diff' => $waiting === NULL ? '' : Diff::between($document->body, $waiting->body, $path),
        'edits' => $edits,
        'newest' => $edits === [] ? 0 : $edits[0]->id,
      ];
    }
    return $files;
  }

  /**
   * What a person typed in a page's box, with the file's own line endings.
   *
   * A browser sends each line of a box with a carriage return and a line
   * feed. Where the project's file has none of those, they are line feeds
   * again, so an edit changes the lines the person changed and no other.
   */
  public static function typed(string $typed, string $file): string {
    return str_contains($file, "\r\n") ? $typed : str_replace("\r\n", "\n", $typed);
  }

  /**
   * The project's file an edit is of, or the refusal.
   */
  private function file(Project $project, string $path, ActorInterface $by): Document {
    self::byPerson($project, $by);
    if (!in_array($path, self::PATHS, TRUE)) {
      throw CockpitError::invalid(sprintf('an edit is of %s at the project\'s root, not of %s.', implode(' or ', self::PATHS), $path));
    }
    $document = $this->document($project, $path);
    if ($document === NULL) {
      throw CockpitError::notFound(sprintf('the project has not sent %s: there is no file to edit. cockpit project:sync sends it.', $path));
    }
    return $document;
  }

  /**
   * Refuses whoever is not a person in the project.
   */
  private static function byPerson(Project $project, ActorInterface $by): void {
    if (!$by->isPerson()) {
      throw CockpitError::forbidden(self::A_PERSONS);
    }
    if ($project->removedAt !== NULL || !$by->mayUse($project->id)) {
      throw CockpitError::notFound('no such project.');
    }
  }

  /**
   * One of the project's documents, or NULL when it sent none.
   */
  private function document(Project $project, string $path): ?Document {
    return $this->unit->em->getRepository(Document::class)->findOneBy(['project' => $project, 'path' => $path]);
  }

}
