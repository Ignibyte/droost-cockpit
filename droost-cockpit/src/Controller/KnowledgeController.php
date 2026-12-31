<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Knowledge;
use Droost\Cockpit\Entity\Document;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the cockpit knows about a project: entries and documents.
 */
#[Route('/p/{project}')]
final class KnowledgeController extends WebController {

  /**
   * The entries, or what a search finds.
   */
  #[Route('/knowledge', name: 'cockpit_knowledge', methods: ['GET'])]
  public function index(Request $request, string $project): Response {
    $in = $this->project($project);
    $query = trim((string) $request->query->get('q'));
    $kind = (string) $request->query->get('kind');
    $kind = in_array($kind, array_merge(Knowledge::KINDS, ['document', 'wiki', 'spec']), TRUE) ? $kind : '';
    return $this->render('knowledge/index.html.twig', [
      'project' => $in,
      'q' => $query,
      'kind' => $kind,
      'kinds' => Knowledge::KINDS,
      'found' => $query === '' ? NULL : $this->cockpit->knowledge->search($query, $in->id, $kind === '' ? NULL : $kind, 50),
      'entries' => $query !== '' ? [] : $this->cockpit->knowledge->entries($in->id, in_array($kind, Knowledge::KINDS, TRUE) ? $kind : NULL),
      'wiki' => $this->cockpit->knowledge->wikiPages($in->id),
      'documents' => array_values(array_filter(
        $this->cockpit->knowledge->documentEntities($in->id),
        static fn (Document $document): bool => !Knowledge::isWiki($document->path),
      )),
    ]);
  }

  /**
   * Writes an entry down.
   */
  #[Route('/knowledge/new', name: 'cockpit_knowledge_new', methods: ['GET', 'POST'], priority: 10)]
  #[Does(tool: 'knowledge_add')]
  public function new(Request $request, string $project): Response {
    $in = $this->project($project);
    $supersedes = $request->query->getInt('supersedes');
    $old = $supersedes > 0 ? $this->found(fn () => $this->cockpit->knowledge->entity($supersedes)) : NULL;
    if ($old !== NULL && $old->project !== NULL && $old->project->id !== $in->id) {
      // Another project's entry is not read here, as on the entry's page.
      throw new NotFoundHttpException(sprintf('No entry %d.', $supersedes));
    }
    $values = [
      'kind' => $old === NULL ? 'note' : $old->kind,
      'title' => $old === NULL ? '' : $old->title,
      'body' => $old === NULL ? '' : $old->body,
      'tags' => $old === NULL ? '' : $old->tags,
      'scope' => 'project',
    ];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'knowledge');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $id = NULL;
      $saved = $this->attempt(function () use ($in, $values, $old, &$id): void {
        $entry = $this->cockpit->knowledge->add($values['scope'] === 'all' ? NULL : $in->id, $values['kind'], $values['title'], $values['body'], $values['tags'], $this->person()->actorName(), $old?->id);
        $id = is_int($entry['id']) ? $entry['id'] : 0;
      }, 'Written down.');
      if ($saved && is_int($id)) {
        return $this->redirectToRoute('cockpit_knowledge_entry', ['project' => $in->slug, 'id' => $id], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('knowledge/form.html.twig', [
      'project' => $in,
      'values' => $values,
      'kinds' => Knowledge::KINDS,
      'old' => $old,
    ]);
  }

  /**
   * One entry.
   */
  #[Route('/knowledge/{id}', name: 'cockpit_knowledge_entry', methods: ['GET'], requirements: ['id' => '\d+'])]
  public function show(string $project, int $id): Response {
    $in = $this->project($project);
    $entry = $this->found(fn () => $this->cockpit->knowledge->entity($id));
    if ($entry->project !== NULL && $entry->project->id !== $in->id) {
      throw new NotFoundHttpException(sprintf('No entry %d in this project.', $id));
    }
    return $this->render('knowledge/show.html.twig', ['project' => $in, 'entry' => $entry]);
  }

  /**
   * One of the project's own documents, as it last sent it.
   *
   * A wiki page is drawn by its title and without the block at its head.
   */
  #[Route('/documents/{path}', name: 'cockpit_project_document', methods: ['GET'], requirements: ['path' => '.+'])]
  public function document(string $project, string $path): Response {
    $in = $this->project($project);
    $document = $this->found(fn () => $this->cockpit->knowledge->document($in->id, $path));
    return $this->render('knowledge/document.html.twig', [
      'project' => $in,
      'document' => $document,
      'page' => Knowledge::isWiki($document['path']) ? Knowledge::page($document['path'], $document['body']) : NULL,
    ]);
  }

}
