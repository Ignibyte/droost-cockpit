<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Entity\Todo;
use Droost\Cockpit\Extension\Does;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The to-do list: the list, its forms, crossing off and putting back.
 *
 * It is not under a project: a person is shown the to-dos of the projects
 * they are in and those of every project, and another project's is not
 * found.
 */
#[Route('/todo')]
final class TodoController extends WebController {

  /**
   * The open to-dos, then the ones crossed off: the last days', or all.
   */
  #[Route('', name: 'cockpit_todos', methods: ['GET'])]
  public function index(Request $request): Response {
    $all = $request->query->get('all') === '1';
    return $this->render('todo/index.html.twig', $this->cockpit->todos->listing($this->person(), NULL, NULL, $all) + ['all' => $all]);
  }

  /**
   * Writes a to-do down.
   */
  #[Route('/new', name: 'cockpit_todo_new', methods: ['GET', 'POST'])]
  #[Does(tool: 'todo_add')]
  public function new(Request $request): Response {
    $values = [
      'project' => $this->workbench->project()->slug ?? '',
      'title' => '',
      'description' => '',
      'due' => '',
      'tags' => '',
    ];
    if ($request->isMethod('POST')) {
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      // A project that is not the person's is answered as one that is not
      // there, before anything else is said.
      $in = $values['project'] === '' ? NULL : $this->theirs($values['project']);
      $this->fromOurForm($request, 'todo');
      $saved = $this->attempt(
        fn () => $this->cockpit->todos->add($in?->id, $values['title'], $values['description'], $values['due'], self::tags($values['tags']), $this->person()),
        'Written down.',
      );
      if ($saved) {
        return $this->redirectToRoute('cockpit_todos', [], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('todo/form.html.twig', [
      'todo' => NULL,
      'values' => $values,
      'projects' => $this->workbench->projects(),
    ]);
  }

  /**
   * Changes a to-do's words, its time due and its tags.
   */
  #[Route('/{id}/edit', name: 'cockpit_todo_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'todo_edit')]
  public function edit(Request $request, int $id): Response {
    $todo = $this->todo($id);
    $values = [
      'title' => $todo->title,
      'description' => $todo->description,
      // As due() reads it back: UTC, and to the second only when it has one.
      'due' => $todo->dueAt === NULL ? '' : $todo->dueAt->format($todo->dueAt->format('s') === '00' ? 'Y-m-d H:i' : 'Y-m-d H:i:s'),
      'tags' => implode(', ', $todo->tags),
    ];
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'todo');
      foreach (array_keys($values) as $name) {
        $values[$name] = self::field($request, $name);
      }
      $saved = $this->attempt(
        fn () => $this->cockpit->todos->edit($todo->id, $values['title'], $values['description'], $values['due'], self::tags($values['tags']), $this->person()),
        'Saved.',
      );
      if ($saved) {
        return $this->redirectToRoute('cockpit_todos', [], Response::HTTP_SEE_OTHER);
      }
    }
    return $this->render('todo/form.html.twig', [
      'todo' => $todo,
      'values' => $values,
      'projects' => [],
    ]);
  }

  /**
   * Crosses a to-do off, as the person signed in.
   */
  #[Route('/{id}/done', name: 'cockpit_todo_done', methods: ['POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'todo_done')]
  public function done(Request $request, int $id): Response {
    $todo = $this->todo($id);
    $this->fromOurForm($request, 'todo_done');
    $this->attempt(fn () => $this->cockpit->todos->done($todo->id, $this->person()), sprintf('“%s” is crossed off.', $todo->title));
    return $this->back($request, 'cockpit_todos');
  }

  /**
   * Puts a crossed off to-do back on the list.
   */
  #[Route('/{id}/reopen', name: 'cockpit_todo_reopen', methods: ['POST'], requirements: ['id' => '\d+'])]
  #[Does(tool: 'todo_reopen')]
  public function reopen(Request $request, int $id): Response {
    $todo = $this->todo($id);
    $this->fromOurForm($request, 'todo_reopen');
    $this->attempt(fn () => $this->cockpit->todos->reopen($todo->id, $this->person()), sprintf('“%s” is back on the list.', $todo->title));
    return $this->back($request, 'cockpit_todos');
  }

  /**
   * Removes a to-do: a page that asks once more, and the form on it.
   */
  #[Route('/{id}/remove', name: 'cockpit_todo_remove', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
  #[Does(except: 'removing')]
  public function remove(Request $request, int $id): Response {
    $todo = $this->todo($id);
    if ($request->isMethod('POST')) {
      $this->fromOurForm($request, 'remove');
      $this->attempt(
        fn () => $this->cockpit->todos->remove($todo->id, $this->person(), self::field($request, 'reason')),
        sprintf('The to-do “%s” is removed. The Removed log on the Agents page says so.', $todo->title),
      );
      return $this->redirectToRoute('cockpit_todos', [], Response::HTTP_SEE_OTHER);
    }
    return $this->askToRemove(sprintf('Remove the to-do “%s”?', $todo->title), [
      'To-do' => $todo->title,
      'About' => $todo->project === NULL ? 'Every project' : $todo->project->name,
      'Written by' => $todo->author,
      'It is' => $todo->doneAt === NULL ? 'open' : sprintf('crossed off by %s', $todo->doneBy ?? 'someone'),
    ], [
      'It leaves the To-do page, the dashboard and every tool\'s answer.',
      'Removing it does not cross it off: use that when the thing was done.',
    ], [
      'Its words, who wrote it and whether it was crossed off are kept.',
      'Nothing is erased: whoever runs the cockpit can put it back.',
    ], [
      ['To-do', $this->generateUrl('cockpit_todos')],
      [$todo->title, $this->generateUrl('cockpit_todos') . '#todo-' . $todo->id],
    ]);
  }

  /**
   * A to-do the person reaches, or the page's "not found".
   */
  private function todo(int $id): Todo {
    return $this->found(fn () => $this->cockpit->todos->entity($id, $this->person()));
  }

  /**
   * Tags as a person types them: words between commas.
   *
   * @return list<string>
   *   The tags, for the rule to check.
   */
  private static function tags(string $typed): array {
    return array_values(array_filter(array_map(trim(...), explode(',', $typed)), static fn (string $tag): bool => $tag !== ''));
  }

}
