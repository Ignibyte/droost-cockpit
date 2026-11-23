<?php

/**
 * @file
 * Stands in for a cockpit's /work-items/v1, for the runner's own script.
 *
 * PHP's built-in server runs it. Every request is written to the file
 * COCKPIT_FAKE_LOG names, one JSON object a line, and answered as a cockpit
 * with one ready ticket handed to the seat `agent` would answer it, and two
 * answers waiting: one a person gave, one a seat did.
 */

declare(strict_types=1);

$method = is_string($_SERVER['REQUEST_METHOD'] ?? NULL) ? $_SERVER['REQUEST_METHOD'] : '';
$uri = is_string($_SERVER['REQUEST_URI'] ?? NULL) ? $_SERVER['REQUEST_URI'] : '';
$log = getenv('COCKPIT_FAKE_LOG');
if (is_string($log) && $log !== '') {
  file_put_contents($log, json_encode([
    'method' => $method,
    'uri' => $uri,
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? '',
    'body' => json_decode((string) file_get_contents('php://input'), TRUE),
  ]) . "\n", FILE_APPEND | LOCK_EX);
}

$answers = [
  'GET /work-items/v1/seat' => ['seat' => ['name' => 'agent', 'role' => 'agent', 'project' => 'demo']],
  'GET /work-items/v1/items?status=ready' => [
    'items' => [
      ['id' => 'TICKET-1', 'title' => 'Mine', 'status' => 'ready', 'assignee' => 'agent'],
      ['id' => 'TICKET-2', 'title' => 'Nobody\'s', 'status' => 'ready', 'assignee' => NULL],
    ],
  ],
  'GET /work-items/v1/items/TICKET-1' => ['item' => ['id' => 'TICKET-1', 'status' => 'in_progress']],
  'POST /work-items/v1/items/TICKET-1/comments' => ['ok' => TRUE],
  'POST /work-items/v1/heartbeat' => ['ok' => TRUE, 'holding' => ['TICKET-1']],
  'PUT /work-items/v1/items/TICKET-1/diff' => ['files' => 1, 'additions' => 1, 'deletions' => 0, 'truncated' => FALSE],
  'GET /work-items/v1/answers' => [
    'answers' => [
      [
        'id' => 5,
        'run_id' => 'run-1',
        'ticket' => NULL,
        'question' => 'Which menu?',
        'answer' => "The main one; $(touch broke-out) `touch broke-out`\nit's \"fine\"",
        'by_person' => TRUE,
      ],
      [
        'id' => 6,
        'run_id' => 'run-1',
        'ticket' => NULL,
        'question' => 'And?',
        'answer' => 'A seat said so',
        'by_person' => FALSE,
      ],
    ],
  ],
  'POST /work-items/v1/answers/5/delivered' => ['ok' => TRUE],
  'POST /work-items/v1/answers/6/delivered' => ['ok' => TRUE],
];
$answer = $answers[$method . ' ' . $uri] ?? NULL;
http_response_code($answer === NULL ? 404 : 200);
header('Content-Type: application/json');
echo json_encode($answer ?? ['error' => 'no such route']);
