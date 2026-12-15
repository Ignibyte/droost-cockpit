# TICKET-10: An answer on record is given to a question that means the same, not only one worded the same

## Summary

Today an answer on record is given to the same words only, case and spacing
aside. An agent rarely words a question twice the same way, so most
questions a person has answered before still come to them bare.

This run makes the cockpit **offer** the answer. When an agent's session
asks a question whose words are near to one that has an answer on record in
that project, the question comes to the person as it does today, and beside
it the cockpit shows the question on record, its answer, who recorded it and
the words in which the two differ, with one button: *Give the answer on
record*. One click gives it, as the person's own answer. Ticking *Put my
answer on record*, which is there already, puts these words on record too,
so the next asking in these words is answered by itself. The record grows
by the wordings a person has seen and said yes to, and by nothing else.

Near is found from the words, by a rule a person can read: the small words
(the, do, should, which …) and punctuation are set aside, and the two
questions must share at least three of every four words that are left. No
model and no embedding judges anything. This finds a question that shares
most of its words with one on record. It does not find one that means the
same in other words ("Which branch do I start from?" and "What should this
work be based on?"): that comes to a person as today.

The cockpit counts, for each answer on record, how often its offer was
taken, turned down, and taken and later said to be wrong. Those counts are
what a later decision to trust the record with more would rest on.

**Left out, by name:**

- **Giving an answer by itself to a near question.** There is no switch to
  turn that on in this run. The ticket's second "Done when" holds because
  nothing is ever given for a person that they did not put on record for
  those words.
- A model or embeddings judging likeness; a rule about word endings (page,
  pages); small words of languages other than English.
- A step that needs approval, a question that takes several answers, and a
  question the workflow asks: never offered an answer, as they are never
  answered from the record today.
- An answer on record of another project.
- The options a question was asked with as a sign of nearness: the record
  does not keep them. Options stay a guard only.
- What may be put on record, and how the same words are answered by
  themselves: unchanged.
- The supervisor and its contract: unchanged. A near question is an open
  request like any other.

**Follow-up tickets the builder files** (one line each):

- A person may let one answer on record be given by itself to near
  questions, decided from the counts this run keeps.
- An answer on record keeps the options it was asked with, so that the same
  options can count toward nearness.
- A question near to one the workflow asked is not put on record: today
  only the workflow's exact words are refused.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| How are "the same words" decided today? | The question is put in lower case with its spacing evened, and hashed; nothing else is set aside, so a question mark more is another question | `droost-cockpit/src/Domain/Answers.php::public static function even` |
| Where is a question matched to the record, and how do options count? | In one method. A question that takes several answers never matches. Where the agent offers options, the answer on record must be one of their labels, or there is no match | `droost-cockpit/src/Domain/Answers.php::a list that changed is another question` |
| What is "a question the workflow asked", and why is it never answered from the record? | One that reached the cockpit with a run's events and is kept as a Question of the project; its whole text or any part between blank lines, compared by the same words. It is refused when recorded and passed over when matched | `droost-cockpit/src/Domain/Answers.php::public function isWorkflows` |
| When does the record answer a request? | As the request is raised, and only when every question in it has a match; then the request is answered at once by "the record", each answer's count of times given goes up, and the session does not wait | `droost-cockpit/src/Domain/Sessions.php::private function onRecord` |
| How is a wrong answer overruled and counted today? | Only for a request the record answered, once: each answer it came from is counted as overruled and retired, the agent is sent a message, and the right answer may go on record | `droost-cockpit/src/Domain/Sessions.php::that request was not answered from the record` |
| What does an answer on record keep? | Its project, the question, the key of its words, the answer, who recorded it, times given, times overruled, when retired. Not the options it was asked with | `droost-cockpit/src/Entity/RecordedAnswer.php::public int $overruled` |
| What does a request keep about the record? | The ids of the answers it was answered from, and when it was overruled. Nothing about an answer offered | `droost-cockpit/src/Entity/SessionRequest.php::public array $fromRecord` |
| Where is a request shown with its form? | One macro, used by the Questions page and by a session's page; it already holds the tick "Put my answer on record" | `droost-cockpit/templates/_ui.html.twig` |
| Where is "That answer was wrong"? | On the session's page, under "Asked and answered", for a request answered from the record | `droost-cockpit/templates/session/show.html.twig::That answer was wrong` |
| What does the Answers on record page promise? | A list with Given and Overruled for each, and three things never answered from the record, the third being a question worded otherwise | `droost-cockpit/templates/question/record.html.twig::The words are compared, never guessed at.` |
| What does a manager's seat read and write? | `request_list` gives each waiting request, `request_answer` takes the answers and `remember`. `request_list` and `record_list` are open to an agent's seat too, so an agent's seat can already read every answer on record | `droost-cockpit/src/Mcp/CoreTools.php::$tools['record_list']` |
| What does `cockpit_check` say of a waiting question? | One line with the question and its option labels, and what to do: show the person and give `request_answer` their words | `droost-cockpit/src/Domain/Lookout.php::private function requests` |
| What does the supervisor do when the record answers? | It reads `from_record` on the answer and writes in the session's report that the cockpit answered from the record and nobody stepped in. An open request it waits on like any other | `droost-cockpit/supervisor/lib/session.mjs::answer.from_record` |
| What does the contract say about likeness? | That the cockpit compares words and never judges whether two questions mean the same | `docs/supervisor-api.md::it never judges whether two questions mean the` |
| What did the design decide? | No model classes anything; the count of overruled answers says whether the record can be trusted with more | `docs/design.md::Here no model classes anything` |
| What is promised by tests today? | A reworded question ("Which theme should the new pages use?") stays open and is not from the record; that stays true here | `droost-cockpit/tests/RecordTest.php::testOnlyTheSameQuestionIsAnswered` |
| Is there any measure of likeness in the cockpit already? | Nothing | `none: jaccard`, `none: levenshtein`, `none: similar_text`, `none: embedding` |
| What does the README say is not built? | "Judging what a question means": a question worded otherwise comes to a person | `README.md::Judging what a question means.` |

Nothing in the ticket is untrue of the code. Its "unless they turned that on
for the answer" names a switch that does not exist; this run does not build
it (Decisions, 1).

## Acceptance criteria

The scene the examples use: in one project, "Which theme do the new pages
use?" is on record with the answer "Olivero".

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | When an agent's session asks a question near to one that has an answer on record in its project ("Which theme should the new pages use?"), the request stays open and the session waits as for any question: no answer for it reaches the supervisor until a manager gives one, the request is not marked as answered from the record, and the answer on record's count of times given does not change. | `droost-cockpit/tests/RecordTest.php::testNearQuestionWaitsWithOffer` |
| AC-2 | A question is near to one on record when, with case, punctuation and these small words set aside (a, an, the, is, are, be, do, does, did, should, would, could, can, will, shall, may, which, what, I, we, you, it, me, us, my, our, your, this, that, these, those, of, for, at, by), the two share at least two words and at least three of every four words that either has. So "What theme should the new pages use?" and "Which theme do the new landing pages use?" are offered "Olivero", and "Which theme do the old pages use?" and "Which menu do the new pages use?" are offered nothing. Where several answers on record are near and can be given, the one that shares the most is offered, and of equals the latest recorded. | `droost-cockpit/tests/RecordTest.php::testNearnessIsReadFromWords` |
| AC-3 | No answer is offered, and the question comes to a person as it does today, when: the question offers options and the answer on record is not one of their labels (case and spacing aside); the question takes several answers; the request is a step that needs approval; the answer on record is retired or belongs to another project; or the question is one the workflow asked, or is near to one the workflow asked. | `droost-cockpit/tests/RecordTest.php::testNothingIsOfferedWhereAnswerCannotBeGiven` |
| AC-4 | The Questions page and the session's page show, with a waiting question that has an offer: the question on record in its own words, its answer, who recorded it, and the words each of the two questions has that the other lacks (or that they differ only in small words and punctuation). When every question of the request has an offer, the request has a button, "Give the answer on record". No option is chosen beforehand, and a question with no offer is shown as it is today. | `droost-cockpit/tests/SessionsTest.php::testOfferIsShownAndGivenOnPages` |
| AC-5 | A person signed in who presses "Give the answer on record" answers the request with the offered answers in that one step. The answer reaches the supervisor as that person's, by a person and not from the record; the session counts a person stepping in; and the session's page says the answer given was the one on record. | `droost-cockpit/tests/SessionsTest.php::testOfferIsShownAndGivenOnPages` |
| AC-6 | Giving an offered answer puts nothing on record. With "Put my answer on record" ticked as it is given, the answer is on record for the asked words as well: the next asking in those words is answered from the record without a person, and the answer that was offered still stands for its own words. | `droost-cockpit/tests/RecordTest.php::testGivenOfferIsPersonsAndRecordedOnlyWhenTicked` |
| AC-7 | Each time a manager answers a request whose question had an offer, the answer on record that was offered counts it: as taken when the answer given is the offered one (case and spacing aside), as turned down when it is another. A request withdrawn unanswered counts as neither. The Answers on record page and `record_list` show, for each answer, how often its offer was taken, how often turned down, and how often taken and later said to be wrong. | `droost-cockpit/tests/RecordTest.php::testOfferCountsTakenAndTurnedDown`, `droost-cockpit/tests/SessionsTest.php::testOfferIsShownAndGivenOnPages`, `droost-cockpit/tests/McpTest.php::testOfferIsReadAndGivenThroughTheTools` |
| AC-8 | What a manager's seat reads says the same: `request_list` gives, with each question of a waiting request that has an offer, the answer offered, the question on record, who recorded it and the words in which the two differ; and `cockpit_check`'s line for that request names the offered answer. A manager's seat that gives the offered answer with `request_answer` has it kept as a seat's answer and counted as taken. | `droost-cockpit/tests/McpTest.php::testOfferIsReadAndGivenThroughTheTools` |
| AC-9 | An agent's seat that gives the offered answer is refused as it is for any answer (403): the request stays open, the session still waits, and no count changes. | `droost-cockpit/tests/RecordTest.php::testAgentsSeatGivesNoOffer`, `droost-cockpit/tests/McpTest.php::testOfferIsReadAndGivenThroughTheTools` |
| AC-10 | On the session's page, "That answer was wrong" is there for a request a manager answered with the offered answer. Overruling it counts once against the answer that was offered, as taken and wrong, and leaves that answer on record for its own words; takes off the record an answer that was put on record for the asked words as the offer was taken; tells the agent as it does for an answer the record gave (a message with the right answer, to a session that is open and not paused); and is refused a second time (409). | `droost-cockpit/tests/RecordTest.php::testTakenOfferFoundWrong`, `droost-cockpit/tests/SessionsTest.php::testOfferIsShownAndGivenOnPages` |
| AC-11 | The same words are answered as before. A question in the words on record (case and spacing aside) is answered from the record without a person even when another answer on record is near to it, and "That answer was wrong" on such a request still retires the answer it came from and counts it as overruled. | `droost-cockpit/tests/RecordTest.php::testSameWordsAreAnsweredAsBefore`, `droost-cockpit/tests/RecordTest.php::testOnlyTheSameQuestionIsAnswered` |

## Test plan

All in PHPUnit, over the test database, through the services, the pages and
the tools. The supervisor does not change, so its suite gets nothing.

- `droost-cockpit/tests/RecordTest.php` (it has the scene and the `ask()`
  helper already): AC-1, AC-2, AC-3, AC-6, AC-9, AC-11 through
  `Sessions::request`, `Sessions::sync`, `Sessions::answer` and
  `Sessions::overrule`; AC-7's counts and AC-10's overruling through the
  same services. AC-2 gets a test of the rule by itself, with the four
  examples and one pair that share a single word. AC-3 ingests a run's
  `question.asked` for the workflow's case, as
  `testWorkflowsQuestionIsNeverOnRecord` does.
- `droost-cockpit/tests/SessionsTest.php` (it drives the pages with the
  browser): AC-4 on `/questions` and on the session's page; AC-5 by
  pressing the button and reading the next sync; the counts of AC-7 on
  `/questions/record`; AC-10's form on the session's page.
- `droost-cockpit/tests/LookoutTest.php` or `McpTest.php`: AC-8, calling
  `request_list`, `cockpit_check` and `request_answer` as a manager's seat.
- The tests there today stay as they are and pass: a reworded question
  stays open (`testOnlyTheSameQuestionIsAnswered`), which AC-1 keeps.

By hand, in the browser at the width of a desktop app's pane, light and
dark: the offer reads as an offer and not as the question; the words that
differ are what the eye lands on before the button; "Give the answer on
record" cannot be taken for "Answer"; a request with two questions and one
offer shows the offer and no button.

## Documentation

- `README.md`: the Questions and Agents rows in "The pages" (the offer, the
  button, "That answer was wrong" for an offered answer); the paragraph
  "You are not asked the same thing twice"; in "What is not built", "Judging
  what a question means" becomes what is still not built: a model's
  judgement, and an answer given by itself to a near question.
- `docs/design.md`: under "Answers on record", the decision and why: an
  offer and never an answer, near found from words, the line, what was
  turned down, and what the counts are for.
- `docs/supervisor-api.md`: "Answers on record" says a near question comes
  to a person with the answer offered, that the supervisor sees an open
  request as before, and that `from_record` means what it meant.

## Decisions

Each is the smallest thing that keeps a person in charge.

1. **The cockpit offers; it never gives a near question an answer by
   itself.** Turned down: a switch on an answer, "give this to near
   questions too". A word swapped can turn a question round (new and old,
   on and off, not), and no rule over words can tell. A person who turned
   the switch on would be agreeing to wordings they have not seen. And
   nothing yet says how often a near offer is right; this run keeps that
   count. The same saving is reached inside today's rule: give the offered
   answer with the tick, and those words are on record.
2. **Near is found from words, by a rule a person can read.** Turned down:
   a model judging likeness, which is what the design turned down. Turned
   down: embeddings. They are a model's judgement with a number on it: a
   line drawn on a distance nobody can read or explain on the page, a model
   service the cockpit does not have (it calls nothing outside itself),
   and an answer that changes when the model does. Turned down: counting
   changed letters, which puts "old" and "new" three letters apart.
3. **The line: at least two words shared, and three of every four.** In a
   question of four words, small-word changes and one word added or
   dropped are near; one word swapped is not. A question of seven words
   or more is still near with one word swapped. A tighter line (nothing
   but small words and punctuation may differ) offers less and almost
   never wrongly; a looser one offers short questions in which a word of
   substance was swapped. The number is a constant in
   the code, not a setting: nobody could set it well without the counts,
   and it changes in a run of its own once they say something.
4. **The small words are a list in the code, shown in the documents.** No
   word on it has an opposite and none says no: not, no, never, without,
   on, off, in, out, to, from, when, where, who, how and why stay words, so
   a question that gains "not" shows "not" as a difference. Turned down:
   folding word endings, a second rule about English for little gain.
5. **Options are a guard, not a sign.** An answer is offered only where it
   can be given: a question with options is offered an answer only when it
   is one of them, as for the same words today. That two questions offer
   the same options is not counted toward nearness: the record does not
   keep the options, and "Yes / No" is the same for every question.
6. **What is a person's each time stays bare.** A question the workflow
   asked, or one near to it, is offered nothing: nearness here only ever
   withholds. One click on "Waive" is what a hold is there to prevent. A
   step that needs approval and a question that takes several answers are
   never offered anything either.
7. **The offer is worked out when the request is looked at and when it is
   answered, and is not kept as the question is asked.** So an answer
   retired since is not offered, and one put on record since is: a question
   already waiting when its own words go on record is offered that answer.
8. **A person sees why.** Both questions in full, the answer, who recorded
   it, the words each has that the other lacks, and the answer's counts.
   Nothing is chosen beforehand: the record's answer is given by its own
   button or by the person choosing it, never by pressing "Answer" on a
   form the cockpit filled in.
9. **A taken offer is the person's answer.** It is not "from the record":
   that still means nobody stepped in, for the supervisor's report and for
   the session's count. The request keeps which answer on record was given
   this way. A manager's seat may give it on the person's word, as it may
   any answer (decided 2026-11-23); `COCKPIT_PERSON_ONLY_ANSWERS=1` holds
   as before.
10. **Taken or not is read from the answer given**, not from which button
    was pressed: the offered answer, chosen by its option or sent by a
    desktop app, counts as taken. So nothing new is asked of
    `request_answer`.
11. **A taken offer found wrong counts against the answer that was offered
    and does not retire it.** It was wrong for other words, and may be
    right for its own. What was put on record for the asked words at that
    moment does come off. The counts are kept apart from Given and
    Overruled, which stay the record's own doings.

## Questions for the owner

1. **Is offering enough for this run, with no way to turn on giving by
   itself?** Recommended: yes. The follow-up ticket is decided from the
   counts.
2. **Is the line right: three words of every four?** Recommended: yes. The
   tighter choice is that only small words and punctuation may differ; it
   changes AC-2's second sentence and its examples and nothing else.
3. **Does an offered answer that proves wrong stay on record for its own
   words?** Recommended: yes, counted against. The other choice retires
   it, as an answer the record gave by itself is retired; it changes
   AC-10's "leaves that answer on record for its own words" and nothing
   else.

## Approach

Advice for the builder; the criteria are what is held.

- **The rule**, in `Domain\Answers`, beside `even()` and `key()`: a
  question's words (lower case, split on anything that is not a letter or a
  digit with `\p{L}\p{N}` and the `u` flag, the small words dropped, each
  once), and whether two sets are near (`shared >= 2` and
  `shared * 4 >= all * 3`, in whole numbers). `match()` does not change.
- **The offer**, in `Domain\Answers`: for a project and a question as the
  agent asked it, the standing answer to offer or NULL. It reuses the
  guards of `match()` (several answers, the option labels), looks over the
  project's standing answers (`entities()` gives the latest 500), and asks
  the workflow's test in a near form: `isWorkflows()` or any of the
  project's Question rows, whole or by part, near. Read those rows once
  for a request, not once for each candidate.
- **For a request**, in `Domain\Sessions`: a list in step with
  `questions`, NULL where there is none; empty for an approval and for a
  request that is not open. A Twig function beside `cockpit_recordable`
  gives it to the macro `request` in `templates/_ui.html.twig`, which both
  pages use. If TICKET-5 moved that card into a fragment, the offer goes
  where the macro went.
- **Answering**: in `Sessions::answer()`, work the offers out before
  `Answers::save()` runs for `remember`, or the answer just saved is found
  as the offer. Compare with `Answers::even()`. Count on the
  `RecordedAnswer`, keep the taken ids on the request, and add to the
  person's line in the session's events that the answer was the one on
  record.
- **The button**: one more submit button in the macro, with a name the
  controller reads (`SessionController::answer`, route
  `cockpit_request_answer`); it fills the answers from the offers as they
  stand now and refuses, with the service's message, when an offer is no
  longer there.
- **Overruling**: `Sessions::overrule()` takes a request with taken offers
  as well as one from the record. For the first it counts on the offered
  answers without retiring them, and retires the standing answer for the
  asked words when its answer is the one that was given. The message to
  the agent and "Put the right answer on record" go as today.
  `templates/session/show.html.twig` shows the form for both.
- **Data**: one migration. `recorded_answers` gets three whole numbers
  (taken, turned down, taken and wrong). `session_requests` gets a JSON
  list of the answers on record whose offer was taken; give the rows that
  are there `[]`, as `Version20261123134809` does for `from_record`.
- **Shapes**: `Answers::shape()` gains the three counts.
  `Sessions::requestShape()` gains the offers for an open question and
  whether an answered one took its offer. The supervisor reads neither.
  `Lookout::requests()` adds the offered answer to its line. The
  descriptions of `request_list`, `request_answer` and `record_list` say
  what an offer is and that it is given only on the person's word.
- **The Answers on record page**: one column for the three counts, and the
  third line of "What is never answered from the record" says a question
  worded otherwise is offered the answer when it is near. The offer's
  block and its differing words want a few lines in `public/cockpit.css`.
- **From earlier tickets**: who may see a request and a project is
  TICKET-3's rule, through `mayUse` and the pages' own checks; this adds
  no check of its own beyond `Sessions::mayAnswer()`.

## Realized

### Why

- **Which offer was taken is kept by question.** `session_requests.offer_taken`
  holds the ids of the answers on record a person was offered and gave,
  keyed by the index of the question each was offered for. Overruling has
  to know which asked words to take off the record, and a plain list of ids
  cannot say that for a request of several questions.
- **The button is a step of the domain.** `Sessions::giveOffered()` works
  the offers out as they stand, refuses (409) when any question has none,
  and hands the answers to `Sessions::answer()`, which works the offers out
  again before anything goes on record and counts taken or turned down from
  the answer given. So a desktop app sending the offered answer through
  `request_answer` counts the same as the button.
- **An offered answer found wrong** is counted as taken and wrong and stays
  on record. What went on record for the asked words is retired only when
  it is not the offered answer itself and its answer is the one given. The
  message to the agent drops "from the record" for such an answer, since a
  person gave it.
- **From earlier tickets.** TICKET-3: no check of its own beyond
  `Sessions::mayAnswer()`; the controllers' 404 for a request outside a
  person's projects still comes first, and the offers come only from the
  request's own project (`Answers::entities($project->id)`, which TICKET-4
  keeps to projects not removed). TICKET-5: a waiting card refreshes on the
  `questions` topic as before; putting an answer on record or retiring one
  raises no change of its own, so an offer that appears or goes because of
  it shows when the card is next drawn.
- **An agent's seat through MCP** is refused `request_answer` as a manager's
  tool, before the service; the service's own 403 is proven through
  `Sessions::answer()` and `Sessions::giveOffered()`.

### What

- The rule: `Answers::SMALL`, `Answers::words()`, `Answers::near()` and
  `Answers::offers()` in `droost-cockpit/src/Domain/Answers.php`; the offer
  itself is `droost-cockpit/src/Domain/Offer.php`. `match()` is unchanged.
- Requests: `Sessions::offers()`, `Sessions::giveOffered()`, the counting in
  `Sessions::answer()`, and `Sessions::overrule()` for a taken offer, in
  `droost-cockpit/src/Domain/Sessions.php`. `requestShape()` gains
  `offer_taken` and, for an open question, `offers`; the supervisor's API
  returns it with the request it raised and the supervisor reads neither.
- Data: `Version20261215042953` adds `offer_taken`, `offer_turned_down` and
  `offer_taken_wrong` to `recorded_answers`, and `offer_taken` to
  `session_requests` (`[]` for the rows that were there).
- Pages: the `offer` macro and the *Give the answer on record* button in
  `templates/_ui.html.twig` (both pages), `cockpit_offers()` in the Twig
  extension, the `give=record` branch of `SessionController::answer`, the
  badge and *That answer was wrong* for a taken offer in
  `templates/session/show.html.twig`, the Offered column and the third line
  of what is never answered in `templates/question/record.html.twig`, and
  `.offer` in `public/cockpit.css`.
- Tools: `Answers::shape()` gains the three counts (`record_list`);
  `Lookout::requests()` names the offered answer in `cockpit_check`'s line;
  the descriptions of `request_list`, `request_answer` and `record_list` say
  what an offer is and that it is given only on the person's word.
- Follow-ups filed: TICKET-23 (giving by itself, decided from the counts),
  TICKET-24 (options kept and counted toward nearness), TICKET-25 (a
  question near the workflow's not put on record).

### How to check it

```bash
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "RecordTest|SessionsTest|McpTest"'
```

By hand: put "Which theme do the new pages use?" on record, and have a
session ask "Which theme should the new landing pages use?". On
`/questions` and the session's page the offer shows the question on record,
its answer, who recorded it and *landing* marked as the word only the asked
question has, and *Give the answer on record* answers it. The session's
"Asked and answered" says *gave the answer on record*, *That answer was
wrong* counts it, and `/questions/record` shows taken, turned down and
wrong. Looked at on the dev site at 900 px, light and dark, on 2026-12-15.
