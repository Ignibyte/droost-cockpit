<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Entity\Project;
use Droost\Cockpit\Entity\User;
use Droost\Cockpit\Web\Workbench;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * What every page controller of the cockpit shares.
 *
 * A page's controller reads through the cockpit's services and changes
 * things only through them, as the person signed in: the rules that hold
 * for an agent's tool hold for a click.
 *
 * A person sees the projects they are in. A page reaches a project through
 * project(), by its slug, or through within(), for a thing reached by its
 * number; both answer "not found" for a project that is not the person's,
 * in the words they have for one that is not there. No page checks
 * otherwise.
 */
abstract class WebController extends AbstractController {

  public function __construct(
    protected readonly Cockpit $cockpit,
    protected readonly Workbench $workbench,
  ) {}

  /**
   * The person signed in.
   */
  protected function person(): User {
    $user = $this->getUser();
    if (!$user instanceof User) {
      throw new AccessDeniedException('Sign in to use the cockpit.');
    }
    return $user;
  }

  /**
   * The project a page is under, remembered as the one being looked at.
   *
   * A project the person is not in is answered as one that is not there.
   */
  protected function project(string $slug): Project {
    $project = $this->theirs($slug);
    $this->workbench->remember($project);
    return $project;
  }

  /**
   * A project of the person's by its slug, or the page's "not found".
   *
   * For a form that names a project in a field: what the person is looking
   * at stays as it was.
   */
  protected function theirs(string $slug): Project {
    $project = $this->cockpit->projects->find($slug);
    if ($project === NULL || !$this->person()->mayUse($project->id)) {
      throw new NotFoundHttpException(sprintf('No project %s.', $slug));
    }
    return $project;
  }

  /**
   * Answers "not found" for a thing of a project that is not the person's.
   *
   * For a thing reached by its number: a session, a request, a question, an
   * entry, an answer on record. Called before anything is done to it. A
   * removed project's things are not there for anyone, an admin included.
   *
   * @param \Droost\Cockpit\Entity\Project $project
   *   The project the thing is in.
   * @param string $missing
   *   What the page says of such a thing that is not there.
   */
  protected function within(Project $project, string $missing): void {
    if ($project->removedAt !== NULL || !$this->person()->mayUse($project->id)) {
      throw new NotFoundHttpException($missing);
    }
  }

  /**
   * Refuses a form that was not sent from the cockpit's own page.
   */
  protected function fromOurForm(Request $request, string $form): void {
    $token = $request->request->get('_token');
    if (!$this->isCsrfTokenValid($form, is_string($token) ? $token : NULL)) {
      throw new AccessDeniedException('That form has expired: go back, reload the page and send it again.');
    }
  }

  /**
   * The page that asks a person once more before something is removed.
   *
   * A plain page with its own form and token, so it asks with scripts off
   * as well. The form is always there: whether the removal may be done is
   * the rule's to say when it is sent.
   *
   * @param string $title
   *   The page's title: "Remove TICKET-3?".
   * @param array<string, string> $about
   *   What is to be removed, as label => value.
   * @param list<string> $goes
   *   What removing it does.
   * @param list<string> $stays
   *   What is kept.
   * @param list<array{0: string, 1: string}> $crumbs
   *   The way back to it: label and address, the thing's page last.
   */
  protected function askToRemove(string $title, array $about, array $goes, array $stays, array $crumbs): Response {
    return $this->render('remove/ask.html.twig', [
      'title' => $title,
      'about' => $about,
      'goes' => $goes,
      'stays' => $stays,
      'crumbs' => $crumbs,
    ]);
  }

  /**
   * A field of a posted form, as a string.
   */
  protected static function field(Request $request, string $name, string $default = ''): string {
    $value = $request->request->get($name);
    return is_string($value) ? $value : $default;
  }

  /**
   * A whole number a person typed; what is no number is given as typed.
   *
   * Nothing is 0. The rule the number goes to says what is allowed.
   */
  protected static function whole(string $typed): int|string {
    $typed = trim($typed);
    return $typed === '' ? 0 : (preg_match('/^\d{1,4}$/', $typed) === 1 ? (int) $typed : $typed);
  }

  /**
   * An amount a person typed, NULL for none; what is no amount as typed.
   *
   * A dollar sign before it is let be. The rule the amount goes to says
   * what is allowed.
   */
  protected static function amount(string $typed): float|string|null {
    $typed = trim(ltrim(trim($typed), '$'));
    return $typed === '' ? NULL : (is_numeric($typed) ? (float) $typed : $typed);
  }

  /**
   * Does something a person asked for, and says how it went.
   *
   * A refusal from the cockpit's rules is shown as its one line; nothing
   * was changed then.
   *
   * @param callable(): mixed $work
   *   What to do.
   * @param string $done
   *   What to say when it is done; '' to say nothing.
   *
   * @return bool
   *   Whether it was done.
   */
  protected function attempt(callable $work, string $done = ''): bool {
    try {
      $work();
    }
    catch (CockpitError $refused) {
      $this->addFlash('error', ucfirst($refused->getMessage()));
      return FALSE;
    }
    if ($done !== '') {
      $this->addFlash('success', $done);
    }
    return TRUE;
  }

  /**
   * The cockpit's "not found" for something a rule says is not there.
   *
   * @param callable(): T $read
   *   What to read.
   *
   * @return T
   *   What it read.
   *
   * @template T
   */
  protected function found(callable $read): mixed {
    try {
      return $read();
    }
    catch (CockpitError $error) {
      if ($error->status === 404) {
        throw new NotFoundHttpException(ucfirst($error->getMessage()), $error);
      }
      throw $error;
    }
  }

  /**
   * Back to where a form was sent from, or to a route.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param string $route
   *   The route to go to when the form names no page of the cockpit.
   * @param array<string, scalar> $parameters
   *   Its parameters.
   */
  protected function back(Request $request, string $route, array $parameters = []): Response {
    $to = $request->request->get('_back');
    // Only a path of the cockpit's own: never another site. It starts with
    // one slash and has no backslash and no control character: a browser
    // takes a tab or a newline out of an address before it reads it, which
    // makes `/<tab>/host` into `//host`. None of those written with a
    // percent sign either, whatever stands in front of the cockpit.
    if (
      is_string($to)
      && preg_match('#\A/(?!/)[^\\\\\x00-\x1f\x7f]*\z#', $to) === 1
      && preg_match('/%(?:2f|5c|[01][0-9a-f]|7f)/i', $to) !== 1
    ) {
      return $this->redirect($to, Response::HTTP_SEE_OTHER);
    }
    return $this->redirectToRoute($route, $parameters, Response::HTTP_SEE_OTHER);
  }

}
