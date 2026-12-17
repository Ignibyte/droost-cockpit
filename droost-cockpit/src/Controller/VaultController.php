<?php

declare(strict_types=1);

namespace Droost\Cockpit\Controller;

use Droost\Cockpit\Cockpit;
use Droost\Cockpit\CockpitError;
use Droost\Cockpit\Domain\Vaults;
use Droost\Cockpit\Web\Workbench;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The Vault: the one page of a person's own sealed secrets, and its forms.
 *
 * Every change is a POST with its page's token. A vault password or a value
 * is read from the form, handed to the rule, and put nowhere else: never in
 * an address, a redirect, a flash the session keeps, or a log line. A value
 * is drawn in the answer to the one POST that carried the vault password,
 * and the next request asks for the password again. Http\PageHeaders sends
 * every answer under /vault with Cache-Control: no-store.
 *
 * This is the only caller of Domain\Vaults.
 */
#[Route('/vault')]
final class VaultController extends WebController {

  public function __construct(
    Cockpit $cockpit,
    Workbench $workbench,
    private readonly Vaults $vaults,
  ) {
    parent::__construct($cockpit, $workbench);
  }

  /**
   * The form that sets the vault password, or the person's items by name.
   */
  #[Route('', name: 'cockpit_vault', methods: ['GET'])]
  public function index(): Response {
    return $this->page();
  }

  /**
   * Sets the vault password, which makes the person's vault.
   */
  #[Route('/setup', name: 'cockpit_vault_setup', methods: ['POST'])]
  public function setUp(Request $request): Response {
    $this->fromOurForm($request, 'vault_setup');
    try {
      $this->vaults->setUp($this->person(), self::field($request, 'password'), self::field($request, 'again'));
    }
    catch (CockpitError $refused) {
      return $this->refused($refused);
    }
    $this->addFlash('success', 'Your vault password is set. It is kept nowhere: lose it and what the vault holds is gone.');
    return $this->redirectToRoute('cockpit_vault', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Adds an item, sealed. It needs no vault password.
   */
  #[Route('/add', name: 'cockpit_vault_add', methods: ['POST'])]
  public function add(Request $request): Response {
    $this->fromOurForm($request, 'vault_add');
    $name = self::field($request, 'name');
    try {
      $this->vaults->add($this->person(), $name, self::field($request, 'value'));
    }
    catch (CockpitError $refused) {
      // The name is shown again. The value is not: it is typed again.
      return $this->refused($refused, ['typed' => mb_check_encoding($name, 'UTF-8') ? mb_substr(trim($name), 0, Vaults::NAME) : '']);
    }
    $this->addFlash('success', 'Added, sealed. Showing it asks for your vault password.');
    return $this->redirectToRoute('cockpit_vault', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Changes the vault password, for the one it has.
   */
  #[Route('/password', name: 'cockpit_vault_password', methods: ['POST'])]
  public function password(Request $request): Response {
    $this->fromOurForm($request, 'vault_password');
    try {
      $this->vaults->changePassword($this->person(), self::field($request, 'password'), self::field($request, 'new'), self::field($request, 'again'));
    }
    catch (CockpitError $refused) {
      return $this->refused($refused);
    }
    $this->addFlash('success', 'Your vault password is changed. The items are as they were.');
    return $this->redirectToRoute('cockpit_vault', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * Shows one item's value, in the answer to this request and no other.
   */
  #[Route('/{id}/show', name: 'cockpit_vault_show', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function show(Request $request, int $id): Response {
    $this->fromOurForm($request, 'vault_show');
    try {
      $shown = $this->vaults->show($this->person(), $id, self::field($request, 'password'));
    }
    catch (CockpitError $refused) {
      return $this->refused($refused, ['open' => $id]);
    }
    return $this->page(['shown' => $shown]);
  }

  /**
   * Removes one item for good, for the vault password.
   */
  #[Route('/{id}/remove', name: 'cockpit_vault_remove', methods: ['POST'], requirements: ['id' => '\d+'])]
  public function remove(Request $request, int $id): Response {
    $this->fromOurForm($request, 'vault_remove');
    try {
      $name = $this->vaults->remove($this->person(), $id, self::field($request, 'password'));
    }
    catch (CockpitError $refused) {
      return $this->refused($refused, ['open' => $id]);
    }
    $this->addFlash('success', sprintf('“%s” is removed from your vault, for good.', $name));
    return $this->redirectToRoute('cockpit_vault', [], Response::HTTP_SEE_OTHER);
  }

  /**
   * The page, as it is for the person signed in.
   *
   * @param array<string, mixed> $with
   *   What this answer adds: `shown`, an item's name and value for this
   *   answer only; `refusal`, a rule's line; `typed`, the name of an add
   *   that was refused; `open`, the item whose form was refused.
   * @param int $status
   *   The answer's status.
   */
  private function page(array $with = [], int $status = Response::HTTP_OK): Response {
    $person = $this->person();
    return $this->render('vault/index.html.twig', $with + [
      'ready' => $this->vaults->has($person),
      'items' => $this->vaults->names($person),
      'shown' => NULL,
      'refusal' => NULL,
      'typed' => '',
      'open' => 0,
      'limits' => [
        'password' => Vaults::MIN_PASSWORD,
        'name' => Vaults::NAME,
        'value' => Vaults::VALUE,
        'tries' => Vaults::TRIES,
        'wait' => Vaults::WAIT,
      ],
    ], new Response('', $status));
  }

  /**
   * The page again, with a rule's refusal: its one line, and its status.
   *
   * The line is shown in this answer and is not left in the session. An
   * item that is not there, or is another person's, is the page's "not
   * found".
   *
   * @param \Droost\Cockpit\CockpitError $refused
   *   The refusal.
   * @param array<string, mixed> $with
   *   What the page adds, as page() takes it.
   */
  private function refused(CockpitError $refused, array $with = []): Response {
    if ($refused->status === Response::HTTP_NOT_FOUND) {
      throw new NotFoundHttpException(ucfirst($refused->getMessage()), $refused);
    }
    return $this->page($with + ['refusal' => ucfirst($refused->getMessage())], $refused->status);
  }

}
