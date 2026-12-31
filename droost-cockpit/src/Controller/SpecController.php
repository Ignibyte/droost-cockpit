<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Domain\Diff;
use Droost\Cockpit\Entity\Spec;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A project's specs: reading, writing, comparing revisions, approving.
 */
#[Route('/p/{project}/specs')]
final class SpecController extends WebController {

  /**
   * The specs, the latest changed first.
   */
  #[Route('', name: 'cockpit_specs', methods: ['GET'])]
  public function index(Request $request, string $project): Response {
    $in = $this->project($project);
    $retired = $request->query->getBoolean('retired');
    return $this->render('spec/index.html.twig', [
      'project' => $in,
      'retired' => $retired,
      'specs' => $this->cockpit->specs->entities($in->id, $retired),
    ]);
  }

  /**
   * Writes a new spec.
   */
  #[Route('/new', name: 'cockpit_spec_new', methods: ['GET', 'POST'], priority: 10)]
  #[Does(tool: 'spec_save')]
  public function new(Request $request, string $project): Response {
    $in = $this->project($project);
    $values = ['title' => '', 'body' => '', 'note' => ''];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'spec');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $slug = NULL;
      $saved = $this->attempt(function () use ($in, $values, &$slug): void {
        $spec = $this->cockpit->specs->save($in->id, '', $values['title'], $values['body'], $this->person(), $values['note']);
        $slug = is_string($spec['spec']) ? $spec['spec'] : '';
      }, 'Spec written, as a draft.');
      if ($saved && is_string($slug)) {
        return $this->redirectToRoute('cockpit_spec', ['project' => $in->slug, 'spec' => $slug], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('spec/form.html.twig', ['project' => $in, 'spec' => NULL, 'values' => $values]);
  }

  /**
   * One spec, as it stands or as it stood at a revision.
   */
  #[Route('/{spec}', name: 'cockpit_spec', methods: ['GET'])]
  public function show(Request $request, string $project, string $spec): Response {
    $in = $this->project($project);
    $entity = $this->found(fn () => $this->cockpit->specs->entity($in->id, $spec));
    $number = $request->query->getInt('revision');
    $shown = $number > 0 && $number !== $entity->revision ? $this->found(fn () => $this->cockpit->specs->revision($entity, $number)) : NULL;
    return $this->render('spec/show.html.twig', [
      'project' => $in,
      'spec' => $entity,
      'shown' => $shown,
      'revisions' => $this->cockpit->specs->revisions($entity),
      'tickets' => $this->cockpit->specs->tickets($entity),
      'kept' => $this->cockpit->specs->keptFor($entity),
      'states' => Spec::STATES,
    ]);
  }

  /**
   * Writes a new revision of a spec.
   */
  #[Route('/{spec}/edit', name: 'cockpit_spec_edit', methods: ['GET', 'POST'])]
  #[Does(tool: 'spec_save')]
  public function edit(Request $request, string $project, string $spec): Response {
    $in = $this->project($project);
    $entity = $this->found(fn () => $this->cockpit->specs->entity($in->id, $spec));
    $values = ['title' => $entity->title, 'body' => $entity->body, 'note' => ''];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'spec');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $saved = $this->attempt(
        fn () => $this->cockpit->specs->save($in->id, $entity->slug, $values['title'], $values['body'], $this->person(), $values['note']),
        'Revision kept. The spec is a draft until it is approved.',
      );
      if ($saved) {
        return $this->redirectToRoute('cockpit_spec', ['project' => $in->slug, 'spec' => $entity->slug], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('spec/form.html.twig', ['project' => $in, 'spec' => $entity, 'values' => $values]);
  }

  /**
   * Approves or retires a spec, or makes it a draft again.
   */
  #[Route('/{spec}/mark', name: 'cockpit_spec_mark', methods: ['POST'])]
  #[Does(tool: 'spec_mark', except: 'deciding')]
  public function mark(Request $request, string $project, string $spec): Response {
    $in = $this->project($project);
    $this->fromOurForm($request, 'spec-act');
    $status = self::field($request, 'status');
    $this->attempt(fn () => $this->cockpit->specs->mark($in->id, $spec, $status, $this->person()), sprintf('The spec is now %s.', $status));
    return $this->redirectToRoute('cockpit_spec', ['project' => $in->slug, 'spec' => $spec], Response::HTTP_SEE_OTHER);
  }

  /**
   * Removes a spec: a page that asks once more, and the form on it.
   */
  #[Route('/{spec}/remove', name: 'cockpit_spec_remove', methods: ['GET', 'POST'])]
  #[Does(except: 'removing')]
  public function remove(Request $request, string $project, string $spec): Response {
    $in = $this->project($project);
    $entity = $this->found(fn () => $this->cockpit->specs->entity($in->id, $spec));
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $removed = $this->attempt(
        fn () => $this->cockpit->specs->remove($in->id, $entity->slug, $this->person(), self::field($request, 'reason')),
        sprintf('The spec %s is removed. The Removed log on the Agents page says so.', $entity->slug),
      );
      return $removed
        ? $this->redirectToRoute('cockpit_specs', ['project' => $in->slug], Response::HTTP_SEE_OTHER)
        : $this->redirectToRoute('cockpit_spec', ['project' => $in->slug, 'spec' => $entity->slug], Response::HTTP_SEE_OTHER);
    }
    $revisions = count($this->cockpit->specs->revisions($entity));
    return $this->askToRemove(sprintf('Remove the spec %s?', $entity->slug), [
      'Spec' => $entity->title,
      'Short name' => $entity->slug,
      'Project' => $in->name,
      'State' => $entity->status,
    ], [
      'It leaves the list of specs, with the retired ones or without, and every search and tool\'s answer. Its page answers "not found".',
      'A spec no longer wanted can be retired instead: it stays on its page, and can be brought back there.',
    ], [
      sprintf('Its %d revision%s, and who wrote each, are kept.', $revisions, $revisions === 1 ? '' : 's'),
      sprintf('Its short name, %s, is free for a new spec, which starts at revision 1.', $entity->slug),
      'Nothing is erased: whoever runs the cockpit can put it back.',
    ], [
      [$in->name, $this->generateUrl('cockpit_project', ['project' => $in->slug])],
      ['Specs', $this->generateUrl('cockpit_specs', ['project' => $in->slug])],
      [$entity->slug, $this->generateUrl('cockpit_spec', ['project' => $in->slug, 'spec' => $entity->slug])],
    ]);
  }

  /**
   * What changed between two revisions.
   */
  #[Route('/{spec}/diff', name: 'cockpit_spec_diff', methods: ['GET'])]
  public function diff(Request $request, string $project, string $spec): Response {
    $in = $this->project($project);
    $entity = $this->found(fn () => $this->cockpit->specs->entity($in->id, $spec));
    $to = $request->query->getInt('to', $entity->revision);
    $from = $request->query->has('from') ? $request->query->getInt('from') : max(0, $to - 1);
    $diff = $this->found(fn () => $this->cockpit->specs->diff($entity, $from, $to));
    return $this->render('spec/diff.html.twig', [
      'project' => $in,
      'spec' => $entity,
      'from' => $from,
      'to' => $to,
      'revisions' => $this->cockpit->specs->revisions($entity),
      'files' => Diff::files($diff),
    ]);
  }

}
