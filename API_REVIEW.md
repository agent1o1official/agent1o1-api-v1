# Agent1o1 dev API review

**20 December 2026** · Branch `dev` · Commit `dd51ab6` · **Request changes**

The review identified **63 findings** on the dev API. Five findings from earlier drafts (31, 39, 54, 55 and 61) were checked against the code and removed because they cannot happen in the current configuration. Remaining IDs are unchanged, so numbering has gaps. Findings 1–9 come from the original feature review, 10–32 from the first ten review assignments, 33–43 from the first follow-up and 44–68 from the latest review (with the removed IDs left out). All fixes and regression checks below are proposals.

## Where to start

| Priority | Findings | Recommended action |
| --- | ---: | --- |
| P0 · Critical | 1 | Resolve sender attribution in shared conversations first. |
| P1 · Major | 38 | Prioritize delivery after unlinking, private file expiry, billing correctness and lost or repeated work. |
| P2 · Moderate | 24 | Address workflow, reporting and usability problems with focused tests. |

Start with findings **1, 2 and 11** for member identity and data retention, then **21** for credit accounting, followed by **45 and 46** for billing state. Review **10 and 12** together because they share chat deletion logic. Cover **29 and 30** with queued workers before changing the shared runtime.

## Latest review

Ten additional reviewers identified **17 findings** that remain after verification. A separate review of the Data Store and CSV parser added **five more**. Start with [canceled plans becoming active again](#issue-45) and [billing after workspace deletion](#issue-46). For Playbooks, prioritize [skipped delays](#issue-51).

| Area | New findings |
| --- | --- |
| Billing and workspace deletion | [44](#issue-44) through [46](#issue-46) |
| Channel delivery | [47](#issue-47) and [48](#issue-48) |
| Playbook publishing and retries | [49](#issue-49) through [52](#issue-52) |
| Connected accounts and AI routing | [53](#issue-53) and [56](#issue-56) |
| Agent evaluations and Orb | [57](#issue-57) through [60](#issue-60) |
| Admin metrics | [62](#issue-62) and [63](#issue-63) |
| Data Store and CSV imports | [64](#issue-64) through [68](#issue-68) |

## First follow-up review

The follow-up identified **10 additional findings** that remain after verification. Start with [duplicate Playbook runs after recovery](#issue-42), [work starting after a pause](#issue-41) and [broken file versions](#issue-36). Findings [33](#issue-33) and [34](#issue-34) describe two independent reasons an approval email can go missing.

| Area | New findings |
| --- | --- |
| Notifications | [33](#issue-33) and [34](#issue-34) |
| Artifacts | [35](#issue-35) and [36](#issue-36) |
| Templates and Skills | [37](#issue-37) and [38](#issue-38) |
| Triggers and Orb | [40](#issue-40) through [43](#issue-43) |

## Evidence and limits

- The review covered the Laravel API on dev. It excluded the companion frontend, marketing site and production systems. The latest review reproduced findings [65](#issue-65) through [68](#issue-68) by calling the CSV parser locally with sample text. Findings 44–63 come from code inspection. The proposed regression checks have not been added to the test suite.
- Both targeted Pest runs in the latest review passed. The first ran **533 tests with 5,951 assertions**. The second ran **164 tests with 4,475 assertions** across billing, integrations and data exports. These runs overlap and do not establish coverage of the new failure scenarios.
- The follow-up reran the existing Notifications, Triggers, Artifacts, Templates and Skills feature tests. All **79 tests passed with 878 assertions**. These tests are a subset of the full suite. New failure scenarios below still need dedicated coverage.
- The existing Pest suite passed **1,013 tests with 13,065 assertions**. One Orb web-tool test needed DNS access despite mocked HTTP responses. PHPStan passed and type coverage was **100%**.
- The full `composer check` command stopped at the Rector dry run over two redundant sets of parentheses in [AgentAbilitiesTest.php, lines 313–314](tests/Feature/Agents/AgentAbilitiesTest.php#L313). The analysis, type coverage and test results above came from separate runs.
- Local hostname resolution timed out. Requests through Herd on loopback returned HTTP 200 for `GET /up` and `GET /api/v1/app-config`. Those checks establish basic availability only. Authenticated flows, provider behavior and concurrent workers were not exercised end to end.
- For race conditions, use independent database connections and asynchronous jobs in an isolated test environment. The default SQLite in-memory suite with synchronous jobs cannot establish production concurrency behavior.

## Finding index

| ID | Priority | Area | Finding |
| ---: | --- | --- | --- |
| 1 | P0 | Channels | [Shared chats can attribute a decision to the wrong person](#issue-1) |
| 2 | P1 | Channels | [Orb can keep sending to an unlinked conversation](#issue-2) |
| 3 | P1 | Agents | [A rejected edit hides the original conversation](#issue-3) |
| 4 | P1 | Orb | [Failed briefs can skip unread updates](#issue-4) |
| 5 | P2 | Playbooks | [Recovery can mark a failed retry as successful](#issue-5) |
| 6 | P2 | Pages | [Simultaneous saves can overwrite a draft](#issue-6) |
| 7 | P2 | Orb | [First messages can start two sessions for one thread](#issue-7) |
| 8 | P2 | Agents | [A deployment limit interrupts a human handoff](#issue-8) |
| 9 | P2 | Orb | [A refused message can look successfully sent](#issue-9) |
| 10 | P1 | Orb | [Deleting history can stall scheduled tasks](#issue-10) |
| 11 | P1 | Orb | [Private chat uploads can survive expiry](#issue-11) |
| 12 | P1 | Approvals | [Deleted chats can leave actionable-looking decisions](#issue-12) |
| 13 | P1 | Agents | [Removing a scoped deployment clears the default](#issue-13) |
| 14 | P1 | Agents | [Returning customers can lose replies after redeployment](#issue-14) |
| 15 | P1 | Agents | [A refused permanent deletion can withdraw approvals](#issue-15) |
| 16 | P1 | Playbooks | [One loop can execute multiple published versions](#issue-16) |
| 17 | P1 | Playbooks | [Joins can include branches that never reached them](#issue-17) |
| 18 | P2 | Playbooks | [Replacing a trigger can fail at the plan limit](#issue-18) |
| 19 | P1 | Pages | [Historical submissions can show different outputs after a page edit](#issue-19) |
| 20 | P2 | Pages | [Waiting submissions can appear to be running](#issue-20) |
| 21 | P1 | Billing | [Repeated plan changes can erase the available allowance](#issue-21) |
| 22 | P2 | Billing | [Concurrent deductions can exceed the overage cap](#issue-22) |
| 23 | P1 | Knowledge | [Gmail and Drive imports can stay on the first batch](#issue-23) |
| 24 | P1 | Knowledge | [Reading one document can combine multiple documents](#issue-24) |
| 25 | P2 | Workspaces | [Duplicate invitations can reserve extra seats](#issue-25) |
| 26 | P2 | Onboarding | [Skipping a later step can mark plan selection complete](#issue-26) |
| 27 | P1 | Integrations | [Zoho Books and Typeform lists can repeat and omit records](#issue-27) |
| 28 | P2 | Integrations | [Date formatting can ignore the selected timezone](#issue-28) |
| 29 | P1 | Runtime | [Queued questions can be paired with the wrong replies](#issue-29) |
| 30 | P1 | Runtime | [A follow-up can discard an approved action](#issue-30) |
| 32 | P2 | Internal API | [Agent and Page lists can skip tied timestamps](#issue-32) |
| 33 | P1 | Notifications | [Changing one preference can silence both approval alerts](#issue-33) |
| 34 | P1 | Notifications | [A failed approval email can suppress its own retry](#issue-34) |
| 35 | P1 | Artifacts | [A queued reply can resend the previous turn’s file](#issue-35) |
| 36 | P1 | Artifacts | [A failed storage move can leave a broken latest version](#issue-36) |
| 37 | P1 | Templates | [Deleting a template can break its entire collection](#issue-37) |
| 38 | P2 | Skills | [Synced reference edits leave the skill version unchanged](#issue-38) |
| 40 | P2 | Triggers | [Parallel events can exceed the configured run limits](#issue-40) |
| 41 | P1 | Triggers | [Queued work can start after a recurring task is paused](#issue-41) |
| 42 | P2 | Triggers | [Recovering an interrupted event can start a Playbook twice](#issue-42) |
| 43 | P1 | Orb | [Renaming a task can restart a trigger disabled after failures](#issue-43) |
| 44 | P2 | Billing | [A refund arriving before checkout confirmation can leave credits spendable](#issue-44) |
| 45 | P1 | Billing | [An older subscription update can restore a canceled plan](#issue-45) |
| 46 | P1 | Workspaces | [Deleting a workspace can leave its subscription renewing](#issue-46) |
| 47 | P2 | Channels | [Retrying a multipart SMS can resend billable texts](#issue-47) |
| 48 | P1 | Channels | [A queued preview can reach a customer after cancellation](#issue-48) |
| 49 | P2 | Workflows | [A reviewer can approve a different graph from the one that runs](#issue-49) |
| 50 | P2 | Workflows | [Approval can hide newer pinned step data](#issue-50) |
| 51 | P1 | Workflows | [Retrying one branch can skip a delay on another](#issue-51) |
| 52 | P2 | Workflows | [Retrying a loop item directly loses its parent data](#issue-52) |
| 53 | P1 | Integrations | [Replacing an account can break live polling triggers](#issue-53) |
| 56 | P1 | AI | [Unused fallback providers consume request capacity](#issue-56) |
| 57 | P1 | Agents | [An evaluation can finish before all cases start](#issue-57) |
| 58 | P1 | Agents | [Editing or deleting an evaluation case can change a run’s results](#issue-58) |
| 59 | P1 | Orb | [Failed meeting preparation can block every retry](#issue-59) |
| 60 | P1 | Orb | [Smart Inbox can skip older messages during a burst](#issue-60) |
| 62 | P2 | Admin | [Canceled trials can inflate paid cohorts and lifetime value](#issue-62) |
| 63 | P2 | Admin | [Activation metrics use run creation time for completed work](#issue-63) |
| 64 | P2 | Integrations | [Simultaneous first writes can lose a counter or list update](#issue-64) |
| 65 | P1 | Integrations | [Generated CSV headings can overwrite a column](#issue-65) |
| 66 | P1 | Integrations | [Blank CSV rows can cause silent truncation](#issue-66) |
| 67 | P2 | Integrations | [Quoted punctuation can mislead CSV separator detection](#issue-67) |
| 68 | P1 | Integrations | [Imports silently discard columns beyond the 200th](#issue-68) |

## Findings and proposed fixes

<a id="issue-1"></a>

### 1. Shared chats can attribute a decision to the wrong person

**P0 · Channels** · [ChannelInbox.php L57](app/Services/Channels/ChannelInbox.php#L57) · [OrbChannelDestination.php L69](app/Services/Orb/OrbChannelDestination.php#L69) · [PlaceCommands.php L169](app/Services/Agents/PlaceCommands.php#L169)

The inbox resolves each sender but saves the conversation identity only on creation. Orb and agent approval paths can therefore evaluate a later participant’s message or decision as the first participant.

**Proposed fix** — Pass the verified sender through routing, linking, stop commands and approval checks. Keep the conversation as the destination only.

- [ ] **Regression check** — Use two members in one thread. Assert that each decision uses the actual sender, and that an unlinked participant cannot act for either member.

<a id="issue-2"></a>

### 2. Orb can keep sending to an unlinked conversation

**P1 · Channels** · [DeliveryRoutes.php L38](app/Services/Orb/Delivery/DeliveryRoutes.php#L38) · [ChannelIdentityController.php L43](app/Http/Controllers/Api/Internal/V1/Channels/ChannelIdentityController.php#L43) · [SendChannelMessageJob.php L43](app/Jobs/Channels/SendChannelMessageJob.php#L43)

Unlinking clears the identity’s user. The fallback route still returns the saved conversation, and queued sends only check account activity. Replies, files and task updates can reach an old destination.

**Proposed fix** — Check the current link for the fallback route, clear stale selections on unlink and carry the intended member on queued Orb sends for a final check.

- [ ] **Regression check** — Unlink after queuing a reply and file. Neither should leave the app, even if the identity is later linked to another user.

<a id="issue-3"></a>

### 3. A rejected edit hides the original conversation

**P1 · Agents** · [SendAgentMessage.php L46](app/Actions/Agents/SendAgentMessage.php#L46) · [TurnLoop.php L54](app/Services/Runtime/Loop/TurnLoop.php#L54) · [Message.php L54](app/Models/Runtime/Message.php#L54)

Editing marks the original message and all later messages as replaced before the runtime checks credits. A rejected replacement leaves those rows out of the active transcript.

**Proposed fix** — Validate spending first. Under the session lock, commit replacement and turn creation together. Dispatch after commit.

- [ ] **Regression check** — Reject an edit for insufficient credits. Verify the original messages remain current and no new turn exists.

<a id="issue-4"></a>

### 4. Failed briefs can skip unread updates

**P1 · Orb** · [RunTask.php L53](app/Actions/Orb/RunTask.php#L53) · [RunTask.php L85](app/Actions/Orb/RunTask.php#L85) · [SettleTurnRun.php L44](app/Actions/Runtime/SettleTurnRun.php#L44)

Task start advances last_run_at and per-app cursors before work succeeds. The next brief can skip the entire interval the failed attempt was supposed to read.

**Proposed fix** — Track attempts separately. On successful completion, advance only the sources covered, using the run start time. Preserve any newer checkpoint.

- [ ] **Regression check** — Run a successful Monday brief, fail Tuesday and retry Wednesday. Both scoped and unscoped briefs should still cover everything since Monday.

<a id="issue-5"></a>

### 5. Recovery can mark a failed retry as successful

**P2 · Playbooks** · [StalledRuns.php L72](app/Services/Workflows/Engine/StalledRuns.php#L72) · [StalledRuns.php L105](app/Services/Workflows/Engine/StalledRuns.php#L105) · [RetryWorkflowRun.php L122](app/Actions/Workflows/RetryWorkflowRun.php#L122)

Recovery exempts all failures in a retried run from normal fatal-error handling. An interruption after a fresh failure is saved can make recovery advance the run to completion.

**Proposed fix** — Record which steps were copied from an earlier run. Exempt only those historical failures in both recovery paths.

- [ ] **Regression check** — Interrupt a retry after a new fatal step fails and before the run settles. Recovery must fail it while still allowing intentionally copied failures.

<a id="issue-6"></a>

### 6. Simultaneous saves can overwrite a draft

**P2 · Pages** · [UpdatePage.php L94](app/Actions/Pages/UpdatePage.php#L94) · [Page.php L70](app/Models/Pages/Page.php#L70)

Two requests can both validate revision 5 on their loaded page and save different content as revision 6. The second writer silently replaces the first edit.

**Proposed fix** — Reload and lock the page inside the save transaction before comparing revisions, or condition the update on the expected revision.

- [ ] **Regression check** — Use two database connections with the same base revision. Expect one save, one HTTP 409 and a single revision increment.

<a id="issue-7"></a>

### 7. First messages can start two sessions for one thread

**P2 · Orb** · [Threads.php L19](app/Services/Orb/Threads.php#L19) · [Threads.php L31](app/Services/Orb/Threads.php#L31)

The main-thread lock ends before session creation. Two requests can create sessions independently, splitting the model’s context while only one session stays linked.

**Proposed fix** — Lock and reload the thread, recheck the association, then create and associate a session only when still needed.

- [ ] **Regression check** — Send two first messages concurrently. Both turns should share one session, with no orphaned session.

<a id="issue-8"></a>

### 8. A deployment limit interrupts a human handoff

**P2 · Agents** · [ReceiveCustomerMessage.php L51](app/Actions/Agents/ReceiveCustomerMessage.php#L51) · [ReceiveCustomerMessage.php L75](app/Actions/Agents/ReceiveCustomerMessage.php#L75)

The deployment credit check sends a fallback before looking for an existing handoff. The owner misses the customer’s follow-up even when no model reply is needed.

**Proposed fix** — Find the active handoff before gating AI work. Preserve separate limits for paid operations such as transcription.

- [ ] **Regression check** — Reach the deployment limit during a handoff. A text follow-up should reach the owner exactly once without creating an AI turn.

<a id="issue-9"></a>

### 9. A refused message can look successfully sent

**P2 · Orb** · [ReceiveMessage.php L51](app/Actions/Orb/ReceiveMessage.php#L51) · [TurnLoop.php L54](app/Services/Runtime/Loop/TurnLoop.php#L54)

Orb commits and broadcasts a message and changes the reply destination before the runtime accepts it. A credit refusal leaves an unanswered message with no turn.

**Proposed fix** — Commit the accepted message, route and turn together before broadcasting. Alternatively expose an explicit retryable failure and retain the prior route.

- [ ] **Regression check** — Refuse a message on a new channel. Check that it never appears successfully sent and the existing reply route stays intact.

<a id="issue-10"></a>

### 10. Deleting history can stall scheduled tasks

**P1 · Orb** · [DeleteChatHistory.php L26](app/Actions/Orb/DeleteChatHistory.php#L26) · [RunTurnJob.php L32](app/Jobs/Runtime/RunTurnJob.php#L32) · [TriggerIntake.php L77](app/Services/Triggers/TriggerIntake.php#L77)

Deleting the session removes its queued turns while the associated run can stay active. A worker that cannot find the turn returns. The schedule skips new work while that run is active.

**Proposed fix** — Cancel and settle affected in-flight runs before removing their turns. Preserve the task and its schedule.

- [ ] **Regression check** — Delete history while a scheduled task is queued. The old run should be cancelled and the next scheduled slot should start.

<a id="issue-11"></a>

### 11. Private chat uploads can survive expiry

**P1 · Orb** · [OrbHost.php L85](app/Services/Orb/OrbHost.php#L85) · [StoreMessageFiles.php L27](app/Services/Artifacts/StoreMessageFiles.php#L27) · [ForgetPrivateChatsCommand.php L23](app/Console/Commands/Orb/ForgetPrivateChatsCommand.php#L23)

Private chat promises deletion, yet newly uploaded files become standalone artifacts without a private thread or expiry. Removing the thread and session leaves those files behind.

**Proposed fix** — Associate new private uploads with their chat. Clean up their metadata and stored bytes on expiry or deletion. Preserve pre-existing files referenced from the chat.

- [ ] **Regression check** — Attach one new file and one existing file. After expiry and after manual deletion, only the pre-existing file should remain.

<a id="issue-12"></a>

### 12. Deleted chats can leave actionable-looking decisions

**P1 · Approvals** · [ThreadController.php L89](app/Http/Controllers/Api/Internal/V1/Orb/ThreadController.php#L89) · [DeleteChatHistory.php L26](app/Actions/Orb/DeleteChatHistory.php#L26) · [ActionResumer.php L47](app/Services/Runtime/Safety/ActionResumer.php#L47)

Session deletion removes the tool call. A pending approval can remain, record an approval decision and then have no call to resume.

**Proposed fix** — Withdraw pending decisions while their subjects still exist, including individual deletion, bulk deletion and expiry.

- [ ] **Regression check** — Delete a chat with a pending decision. It should leave the pending list and refuse a later approval. Other chats must be unaffected.

<a id="issue-13"></a>

### 13. Removing a scoped deployment clears the default

**P1 · Agents** · [DeployAgent.php L106](app/Actions/Agents/DeployAgent.php#L106)

Removing an agent assigned to specific channels clears the account’s agent destination without checking the deployment ID. New threads elsewhere on the account can lose their default agent.

**Proposed fix** — Clear the account route only when its destination ID matches the removed deployment.

- [ ] **Regression check** — Keep a default agent, remove a scoped one and start a new thread elsewhere. The default agent should still respond.

<a id="issue-14"></a>

### 14. Returning customers can lose replies after redeployment

**P1 · Agents** · [ChannelInbox.php L67](app/Services/Channels/ChannelInbox.php#L67) · [AgentChannelDestination.php L75](app/Services/Agents/AgentChannelDestination.php#L75)

A conversation retains the old default deployment ID. Once that deployment is deleted, looking up the old ID returns nothing and the current account default is never selected.

**Proposed fix** — Distinguish inherited routes from explicit assignments. Clear stale inherited IDs on removal or resolve the current default when appropriate.

- [ ] **Regression check** — Replace default agent A with B. Existing customer threads and new threads should both reach B, while explicit overrides stay intact.

<a id="issue-15"></a>

### 15. A refused permanent deletion can withdraw approvals

**P1 · Agents** · [ForceDeleteAgent.php L39](app/Actions/Agents/ForceDeleteAgent.php#L39) · [DeployAgent.php L101](app/Actions/Agents/DeployAgent.php#L101)

Approvals are withdrawn before the deletion transaction. Removal of a default agent with scoped deployments can then be refused, leaving the agent in place with its decisions closed.

**Proposed fix** — Validate dependencies under lock, include withdrawal in the deletion transaction and deliver resolution events only after commit.

- [ ] **Regression check** — Refuse deletion of a default agent that still has scoped deployments. Its approvals must stay pending and emit no resolution events.

<a id="issue-16"></a>

### 16. One loop can execute multiple published versions

**P1 · Playbooks** · [LoopModeCompiler.php L117](app/Services/Workflows/LoopModeCompiler.php#L117) · [LoopCoordinator.php L207](app/Services/Workflows/Engine/LoopCoordinator.php#L207) · [StartWorkflowRun.php L54](app/Actions/Workflows/StartWorkflowRun.php#L54)

Loop mode republishes a shared hidden child. Each item reloads its latest version, so publishing an edit mid-run can change later items or retries of the original graph.

**Proposed fix** — Record the child version in the published parent graph. Use that version for every item and retry. Publish both within one transaction.

- [ ] **Regression check** — Republish between serial loop items. All items and a retry should use the initial child version. A new run should use the new version.

<a id="issue-17"></a>

### 17. Joins can include branches that never reached them

**P1 · Playbooks** · [GraphAdvancer.php L212](app/Services/Workflows/Engine/GraphAdvancer.php#L212) · [JoinResults.php L59](app/Services/Workflows/Engine/JoinResults.php#L59)

The engine matches edge conditions when deciding readiness. The join aggregates completed sources without checking those same conditions. A false filter can contribute a result when a different path opens the join.

**Proposed fix** — Reuse the edge matcher and include a source only if an applicable edge reached the join.

- [ ] **Regression check** — Connect a false filter and a successful branch directly to a join. Only the successful branch should appear in arrived, results and count.

<a id="issue-18"></a>

### 18. Replacing a trigger can fail at the plan limit

**P2 · Playbooks** · [TriggerNodeSync.php L83](app/Services/Workflows/TriggerNodeSync.php#L83) · [TriggerNodeSync.php L171](app/Services/Workflows/TriggerNodeSync.php#L171) · [AppServiceProvider.php L268](app/Providers/AppServiceProvider.php#L268)

Publishing checks capacity for new triggers before removing obsolete ones. A one-for-one replacement temporarily counts both triggers and can be refused.

**Proposed fix** — Compute the final active set under lock. Apply removals and deactivations before additions in one transaction.

- [ ] **Regression check** — At a limit of one, replace A with B successfully. Publishing two active triggers should fail without changing the live set.

<a id="issue-19"></a>

### 19. Historical submissions can show different outputs after a page edit

**P1 · Pages** · [SubmitPage.php L57](app/Actions/Pages/SubmitPage.php#L57) · [PublicPageSubmissionController.php L66](app/Http/Controllers/Pages/PublicPageSubmissionController.php#L66) · [PageSubmissions.php L42](app/Services/Pages/PageSubmissions.php#L42)

Submissions store a variant letter. Polling uses the current variant’s output selection and falls back to the unpublished draft A if B is removed (`contentFor($variant) ?? $page->content`). This can change which fields a previous visitor sees, including fields selected only in a draft.

**Proposed fix** — Snapshot the published output keys or pin an immutable published version on each submission. Never use draft content to select public results.

- [ ] **Regression check** — Submit variant B, remove it and edit draft A. Polling the old result should return only the originally published keys.

<a id="issue-20"></a>

### 20. Waiting submissions can appear to be running

**P2 · Pages** · [WorkflowRunner.php L286](app/Services/Workflows/Engine/WorkflowRunner.php#L286) · [PageSubmissions.php L69](app/Services/Pages/PageSubmissions.php#L69) · [PageInsights.php L39](app/Services/Pages/PageInsights.php#L39)

Approval and callback nodes can wait while the parent run remains running. The page result and waiting filter consult only the parent status.

**Proposed fix** — Share a state calculation between polling and filtering. Show waiting when only blocked branches remain, accounting for child runs.

- [ ] **Regression check** — Pause a submission on approval or callback. Check polling and filters before and after resolution, including a parallel branch still working.

<a id="issue-21"></a>

### 21. Repeated plan changes can erase the available allowance

**P1 · Billing** · [UsagePeriods.php L153](app/Services/Billing/Credits/UsagePeriods.php#L153) · [UsagePeriods.php L187](app/Services/Billing/Credits/UsagePeriods.php#L187) · [CreditWallet.php L37](app/Services/Billing/Credits/CreditWallet.php#L37)

The allowance version counts active grants only. A second resize in one period can reuse v2 after revoking it. The wallet finds the revoked grant by its existing key and returns it without issuing a spendable replacement.

**Proposed fix** — Allocate a unique sequence from full grant history under lock, including revoked grants. Preserve previously spent credits.

- [ ] **Regression check** — Start with 100, spend 20, resize to 200 and then 300 in one period. Expect 280 spendable credits and one active allowance.

<a id="issue-22"></a>

### 22. Concurrent deductions can exceed the overage cap

**P2 · Billing** · [DeductCredits.php L35](app/Actions/Billing/DeductCredits.php#L35) · [CreditOverage.php L61](app/Services/Billing/Credits/CreditOverage.php#L61)

The usage period is read before acquiring the workspace lock. A waiting deduction can calculate remaining overage using a stale counter even after the preceding transaction commits.

**Proposed fix** — Read and lock the current period within the deduction transaction. Use a consistent lock order across deductions and plan changes.

- [ ] **Regression check** — With no wallet balance and 100 overage credits left, run two independent 80-credit charges concurrently. Expect 100 overage and 60 debt in total.

<a id="issue-23"></a>

### 23. Gmail and Drive imports can stay on the first batch

**P1 · Knowledge** · [GmailReader.php L34](app/Services/Knowledge/Sources/Readers/GmailReader.php#L34) · [GoogleDriveReader.php L41](app/Services/Knowledge/Sources/Readers/GoogleDriveReader.php#L41) · [KnowledgeSync.php L58](app/Services/Knowledge/Sources/KnowledgeSync.php#L58)

A full batch returns no new cursor. Sync keeps the old cursor and reports ready. The next identical query can return the same first 50 items indefinitely.

**Proposed fix** — Persist continuation tokens across batches and advance the time checkpoint only when the complete window has been read.

- [ ] **Regression check** — Use a stable set of 51 items and a batch size of 50. Verify all 51 are indexed once. Check exactly 50 items as well.

<a id="issue-24"></a>

### 24. Reading one document can combine multiple documents

**P1 · Knowledge** · [KnowledgeDocumentController.php L31](app/Http/Controllers/Api/Internal/V1/Knowledge/KnowledgeDocumentController.php#L31) · [KnowledgeBase.php L187](app/Services/Knowledge/KnowledgeBase.php#L187)

The read action ignores the private selector. Chunks are selected by visible title and collection, so same-subject emails or a member’s private and shared copies can be interleaved.

**Proposed fix** — Resolve a single document using its owner scope, collection and stable document or external ID before fetching chunks.

- [ ] **Regression check** — Read same-name private and shared documents, then two emails with identical subjects. Each response should contain only the selected document.

<a id="issue-25"></a>

### 25. Duplicate invitations can reserve extra seats

**P2 · Workspaces** · [InviteMember.php L41](app/Actions/Workspaces/InviteMember.php#L41) · [BillingServiceProvider.php L40](app/Providers/BillingServiceProvider.php#L40) · [AcceptInvitation.php L50](app/Actions/Workspaces/AcceptInvitation.php#L50)

Inviting checks existing members but creates a new invitation for each resend. Each live invitation consumes a seat. Accepting one can leave another reservation for the same person.

**Proposed fix** — Reuse a pending invitation by workspace and normalized email under lock. Rotate the token on resend and check capacity only for a new reservation.

- [ ] **Regression check** — Invite the same email twice with different casing. Accept the newest link. Expect one member, no duplicate reservation and an invalid older link.

<a id="issue-26"></a>

### 26. Skipping a later step can mark plan selection complete

**P2 · Onboarding** · [Onboarding.php L156](app/Services/Auth/Onboarding.php#L156) · [Onboarding.php L224](app/Services/Auth/Onboarding.php#L224) · [Onboarding.php L243](app/Services/Auth/Onboarding.php#L243)

Skipping a later optional step advances progress. Completion treats progress beyond ChoosePlan as evidence of a choice, even for an owner without a subscription or grant.

**Proposed fix** — Persist explicit plan confirmation, including free selection, or prevent progress across outstanding mandatory steps.

- [ ] **Regression check** — An owner with no selected plan skips Connect AI. Completion must still request a plan, then succeed after explicit free-plan selection.

<a id="issue-27"></a>

### 27. Zoho Books and Typeform lists can repeat and omit records

**P1 · Integrations** · [AbstractZohoBooksNode.php L115](app/Services/Integrations/Apps/ZohoBooks/Nodes/AbstractZohoBooksNode.php#L115) · [TypeformListFormsNode.php L53](app/Services/Integrations/Apps/Typeform/Nodes/TypeformListFormsNode.php#L53)

Numbered pages shrink to the remaining result count. Asking for 250 records can request page 1 at size 200 followed by page 2 at size 50, which overlaps the first page.

**Proposed fix** — Keep the page size fixed for the entire request. Trim the combined results locally.

- [ ] **Regression check** — Fake 300 ordered records. Request 250 and verify IDs 1 through 250 in order, each exactly once.

<a id="issue-28"></a>

### 28. Date formatting can ignore the selected timezone

**P2 · Integrations** · [DateTimeNode.php L72](app/Services/Integrations/Nodes/DataTransform/DateTimeNode.php#L72) · [DateTimeNode.php L143](app/Services/Integrations/Nodes/DataTransform/DateTimeNode.php#L143)

Numeric timestamps are converted to the selected timezone. ISO strings with their own offset retain that offset when parsed and can display a different local time for the same instant.

**Proposed fix** — Convert the parsed date to the selected timezone before formatting or applying local calendar operations.

- [ ] **Regression check** — Format 2026-03-01T14:30:00Z in Asia/Kolkata. Expect 20:00, the same timestamp and the same result as equivalent numeric input.

<a id="issue-29"></a>

### 29. Queued questions can be paired with the wrong replies

**P1 · Runtime** · [TurnLoop.php L61](app/Services/Runtime/Loop/TurnLoop.php#L61) · [Transcript.php L41](app/Services/Runtime/Context/Transcript.php#L41) · [Transcript.php L69](app/Services/Runtime/Context/Transcript.php#L69)

Waiting messages are saved immediately. History pairs adjacent messages by creation order. If B and C arrive while A runs, B’s history can pair question C with answer A and drop question A.

**Proposed fix** — Build history from completed question and reply pairs grouped by turn ID in execution order. Exclude waiting inputs and preserve decision messages.

- [ ] **Regression check** — Queue B and C while A runs. B should see A with its answer and no C. C should see both completed pairs in order.

<a id="issue-30"></a>

### 30. A follow-up can discard an approved action

**P1 · Runtime** · [ResolveToolCallApproval.php L28](app/Listeners/Runtime/ResolveToolCallApproval.php#L28) · [TurnLoop.php L183](app/Services/Runtime/Loop/TurnLoop.php#L183) · [ActionResumer.php L121](app/Services/Runtime/Safety/ActionResumer.php#L121)

Final approval queues a resume job. A follow-up arriving first can close the paused turn as completed. The job then exits because the turn is no longer awaiting approval, leaving the approved call unexecuted.

**Proposed fix** — Atomically reserve decided turns for resumption. Queue later messages behind them and abandon only actions still awaiting a decision.

- [ ] **Regression check** — Delay the resume worker, approve an action and send a follow-up. Release the worker. The action must execute exactly once before the follow-up.

<a id="issue-32"></a>

### 32. Agent and Page lists can skip tied timestamps

**P2 · Internal API** · [AgentController.php L43](app/Http/Controllers/Api/Internal/V1/Agents/AgentController.php#L43) · [PageController.php L44](app/Http/Controllers/Api/Internal/V1/Pages/PageController.php#L44)

The cursor uses updated_at alone. When a page boundary falls within a group of equal timestamps, subsequent requests can skip the remaining rows in that group.

**Proposed fix** — Sort by updated_at descending and then id descending so the cursor identifies a unique position.

- [ ] **Regression check** — Create 51 records with the same timestamp for each list. Traverse two pages and verify every ID appears once.

<a id="issue-33"></a>

### 33. Changing one preference can silence both approval alerts

**P1 · Notifications** · [UpdateNotificationPreferences.php L23](app/Actions/Notifications/UpdateNotificationPreferences.php#L23) · [PreferenceResolver.php L37](app/Services/Notifications/PreferenceResolver.php#L37) · [NotificationType.php L208](app/Enums/Notifications/NotificationType.php#L208) · [Notification migration L43](database/migrations/2026_12_12_102457_create_notifications_tables.php#L43)

Agent approval requests default to both inbox and email. On the first preference update, setting only `in_app` to false creates a row whose database default for `email` is also false. The resolver uses that entire row, so the member loses both alerts.

**Proposed fix** — Preserve inheritance separately for each omitted field. Resolve explicit event values first, then category choices, then event defaults.

- [ ] **Regression check** — For a member with no saved preferences, disable only inbox delivery for an agent approval. Verify that email still arrives. Repeat with a category override and confirm it is preserved.

<a id="issue-34"></a>

### 34. A failed approval email can suppress its own retry

**P1 · Notifications** · [AppNotification.php L63](app/Notifications/AppNotification.php#L63) · [DeliveryGate.php L19](app/Services/Notifications/DeliveryGate.php#L19) · [ApprovalNeeded.php L53](app/Notifications/Approvals/ApprovalNeeded.php#L53) · [RecordFailedMail.php L19](app/Listeners/Notifications/RecordFailedMail.php#L19)

The mail delivery check reserves an approval’s deduplication key for a day before the transport runs. A transport exception is recorded, but the key remains. A retry during that window can finish without sending the email.

**Proposed fix** — Use a short claim for the active attempt. Finalize deduplication after delivery or durable digest storage, and release the owning attempt’s claim on a definitive failure.

- [ ] **Regression check** — Make the mail transport reject the first attempt. Retry the same queued notification and expect one successful email. A later duplicate should still be suppressed.

<a id="issue-35"></a>

### 35. A queued reply can resend the previous turn’s file

**P1 · Artifacts** · [TurnLoop.php L62](app/Services/Runtime/Loop/TurnLoop.php#L62) · [TurnFiles.php L29](app/Services/Runtime/TurnFiles.php#L29) · [Delivery.php L62](app/Services/Orb/Delivery.php#L62) · [AnswerCustomer.php L52](app/Listeners/Agents/AnswerCustomer.php#L52)

File lookup uses the session ID and the turn’s creation time. A waiting turn already exists when the earlier turn generates a file. Both replies can pick up that file, and each reply uses a different outbox key.

**Proposed fix** — Store the producing turn ID on generated artifacts. Filter by that turn before choosing the newest version in each group.

- [ ] **Regression check** — Queue question B while A runs. Create a file for A, then complete B without generating files. Verify that only A sends the file in both Orb and agent conversations.

<a id="issue-36"></a>

### 36. A failed storage move can leave a broken latest version

**P1 · Artifacts** · [StoreArtifact.php L68](app/Actions/Artifacts/StoreArtifact.php#L68) · [StoreArtifact.php L103](app/Actions/Artifacts/StoreArtifact.php#L103) · [filesystems.php L61](config/filesystems.php#L61)

The version row commits before the staged file moves to its final location. A false return removes the row, but a thrown exception only triggers staging cleanup. The S3 disk is configured to throw. The latest version can point to missing bytes.

**Proposed fix** — Publish the version only after storage succeeds. Handle exceptions and false returns consistently, compensate for orphaned objects and preserve the group’s previous state on failure.

- [ ] **Regression check** — Store version 1, then make the storage move throw during the version 2 upload. Version 1 must remain the latest downloadable file, with no broken row or staged object.

<a id="issue-37"></a>

### 37. Deleting a template can break its entire collection

**P1 · Templates** · [TemplateController.php L95](app/Http/Controllers/Api/Internal/V1/Templates/TemplateController.php#L95) · [TemplateCollectionItem.php L41](app/Models/Templates/TemplateCollectionItem.php#L41) · [TemplateCollectionUseController.php L34](app/Http/Controllers/Api/Internal/V1/Templates/TemplateCollectionUseController.php#L34) · [UseCollection.php L44](app/Actions/Templates/UseCollection.php#L44)

Deleting a template soft-deletes its row and leaves collection items in place. Their template relationship then returns null. Both the permission check and installation dereference the missing template, so a collection with valid remaining items can fail to install.

**Proposed fix** — Detach deleted templates or filter unavailable items consistently before both authorization and installation. Handle existing orphaned collection items as well.

- [ ] **Regression check** — Add two workspace templates to a collection and delete one. Installing the collection should create the remaining item and return a defined response for the unavailable item.

<a id="issue-38"></a>

### 38. Synced reference edits leave the skill version unchanged

**P2 · Skills** · [SkillSync.php L62](app/Services/Skills/Sources/SkillSync.php#L62) · [Skill.php L121](app/Models/Skills/Skill.php#L121) · [SkillReferenceController.php L51](app/Http/Controllers/Api/Internal/V1/Skills/SkillReferenceController.php#L51)

Repository sync bumps the skill version only when instructions change. It can replace, reorder or delete reference material while keeping the same version, even though the agent’s prompt has changed. Editing a reference through the API does bump the version.

**Proposed fix** — Compare the ordered prompt content before and after sync. Increment the version once when an existing skill’s effective content changes.

- [ ] **Regression check** — Sync a reference-only edit, a removal and an unchanged package. Check that the first two changes advance the version and the unchanged sync does not.

<a id="issue-40"></a>

### 40. Parallel events can exceed the configured run limits

**P2 · Triggers** · [FireTriggerEventJob.php L53](app/Jobs/Triggers/FireTriggerEventJob.php#L53) · [FireTriggerEventJob.php L80](app/Jobs/Triggers/FireTriggerEventJob.php#L80) · [FireTriggerEventJob.php L100](app/Jobs/Triggers/FireTriggerEventJob.php#L100) · [TriggerIntake.php L183](app/Services/Triggers/TriggerIntake.php#L183)

The worker lock is specific to an event. Two different events on one trigger can both pass the concurrency count or minute check before either worker starts a run or records a rate-limit hit. Claiming the individual events does not reserve shared capacity.

**Proposed fix** — Reserve capacity atomically at the scope of each limit. Let excess events wait, release unused reservations on failure and keep duplicate event handling idempotent.

- [ ] **Regression check** — Run two workers against separate events on the same trigger with a limit of one. Test the concurrency cap and minute limit independently. Only one event should start immediately.

<a id="issue-41"></a>

### 41. Queued work can start after a recurring task is paused

**P1 · Triggers** · [OrbTaskTriggerTarget.php L51](app/Services/Orb/Tasks/OrbTaskTriggerTarget.php#L51) · [OrbTaskTriggerTarget.php L80](app/Services/Orb/Tasks/OrbTaskTriggerTarget.php#L80) · [FireTriggerEventJob.php L77](app/Jobs/Triggers/FireTriggerEventJob.php#L77) · [RunDueTriggersCommand.php L58](app/Console/Commands/Triggers/RunDueTriggersCommand.php#L58)

Intake checks whether the task can run. A delayed worker can later start the task without repeating that check after the member pauses schedules or stops the task. A blanket check on trigger activity would also discard legitimate one-time reminders that switch off automatically after enqueueing.

**Proposed fix** — Recheck current target eligibility immediately before launch. Distinguish an explicit stop from the automatic deactivation of a one-time schedule, and record skipped work with a reason.

- [ ] **Regression check** — Hold a recurring event in the queue, pause schedules, then run the worker. Expect no run. Separately verify that a valid one-time reminder still fires exactly once.

<a id="issue-42"></a>

### 42. Recovering an interrupted event can start a Playbook twice

**P2 · Triggers** · [FireTriggerEventJob.php L106](app/Jobs/Triggers/FireTriggerEventJob.php#L106) · [WorkflowTriggerTarget.php L68](app/Services/Workflows/WorkflowTriggerTarget.php#L68) · [StartWorkflowRun.php L65](app/Actions/Workflows/StartWorkflowRun.php#L65) · [RetryStuckTriggerEventsCommand.php L43](app/Console/Commands/Triggers/RetryStuckTriggerEventsCommand.php#L43)

The worker creates and dispatches the Playbook run before recording its ID on the event. If the worker stops between these operations, recovery requeues the running event. The next attempt has no durable event-to-run link to reuse and can repeat external actions.

**Proposed fix** — Carry the triggering event ID into run creation. Enforce a unique association, persist the claim and run together, and dispatch after commit. Recovery should reuse any run already associated with the event.

- [ ] **Regression check** — Interrupt the worker after creating the run and before marking the event fired. Invoke recovery twice and verify one run, one set of downstream actions and one linked event.

<a id="issue-43"></a>

### 43. Renaming a task can restart a trigger disabled after failures

**P1 · Orb** · [UpdateTask.php L64](app/Actions/Orb/UpdateTask.php#L64) · [TaskSchedules.php L149](app/Services/Orb/Tasks/TaskSchedules.php#L149) · [TriggerBreaker.php L64](app/Services/Triggers/TriggerBreaker.php#L64)

The failure handler switches a trigger off while its task remains active. Every task edit then copies the task’s active status back onto the trigger. A title-only edit can restart the failing automation while leaving the old disabled reason in place.

**Proposed fix** — Keep the failure state independent of ordinary task edits. Require an explicit reactivation that checks capacity and clears the failure counters and reason together.

- [ ] **Regression check** — Disable a trigger after repeated failures. Change the task title and quiet setting. It should remain disabled until explicitly reactivated, then show a consistent active state.

<a id="issue-44"></a>

### 44. A refund arriving before checkout confirmation can leave credits spendable

**P2 · Billing** · [CheckoutCreditPack.php L72](app/Actions/Billing/CheckoutCreditPack.php#L72) · [ReversePayment.php L36](app/Actions/Billing/ReversePayment.php#L36) · [IngestBillingWebhook.php L47](app/Actions/Billing/IngestBillingWebhook.php#L47) · [FulfilOneTimePayment.php L43](app/Actions/Billing/FulfilOneTimePayment.php#L43)

The pending pack has a checkout reference. A refund that arrives before payment confirmation looks up the payment reference, finds no pack and leaves no reversal for fulfillment to check. The event is already recorded as processed. Later confirmation attaches the payment reference and activates the pack.

**Proposed fix** — Persist unresolved reversals by gateway and payment reference. Reconcile them under the same lock as fulfillment before granting credits or changing a referral.

- [ ] **Regression check** — Deliver a full refund before the checkout confirmation, then replay both. The pack should remain refunded, the credit balance unchanged and any unrelated referral intact.

<a id="issue-45"></a>

### 45. An older subscription update can restore a canceled plan

**P1 · Billing** · [StripeWebhookHandler.php L93](app/Services/Billing/Payments/Stripe/StripeWebhookHandler.php#L93) · [ApplySubscriptionUpdate.php L59](app/Actions/Billing/ApplySubscriptionUpdate.php#L59) · [Subscription.php L86](app/Models/Billing/Subscription.php#L86)

Stripe deletion marks the subscription as ended. A delayed active snapshot with another event ID can overwrite that same subscription’s status and clear its end date. The workspace can regain paid entitlements and the API resynchronizes its usage period.

**Proposed fix** — Keep the final cancellation for that gateway subscription ID. Compare event order under the subscription lock and reconcile ambiguous updates with the provider before updating entitlements.

- [ ] **Regression check** — Deliver a deletion followed by an earlier active update. Verify cancellation, allowance and notifications stay unchanged. Confirm a genuinely new subscription ID still activates.

<a id="issue-46"></a>

### 46. Deleting a workspace can leave its subscription renewing

**P1 · Workspaces** · [WorkspaceController.php L59](app/Http/Controllers/Api/Internal/V1/Workspaces/WorkspaceController.php#L59) · [DeleteWorkspace.php L22](app/Actions/Workspaces/DeleteWorkspace.php#L22) · [AccountDeletion.php L35](app/Services/Auth/AccountDeletion.php#L35) · [CancelSubscription.php L37](app/Actions/Billing/CancelSubscription.php#L37)

Workspace deletion removes members and soft-deletes the workspace without checking for renewal or calling the payment gateway. The owner can lose access while billing continues. The account deletion check also skips the deleted workspace.

**Proposed fix** — Reuse the existing subscription check before removing members. Require confirmed cancellation or a scheduled end for renewing subscriptions and explain the blocking subscription to the owner.

- [ ] **Regression check** — Attempt deletion with active, trialing and past-due subscriptions with no end date. Check that membership and workspace selection survive. Schedule cancellation and verify deletion can proceed.

<a id="issue-47"></a>

### 47. Retrying a multipart SMS can resend billable texts

**P2 · Channels** · [SmsDriver.php L189](app/Services/Channels/Drivers/SmsDriver.php#L189) · [SendChannelMessageJob.php L27](app/Jobs/Channels/SendChannelMessageJob.php#L27) · [SendChannelMessageJob.php L66](app/Jobs/Channels/SendChannelMessageJob.php#L66)

The driver sends each part separately but records the message as sent only after all parts succeed. If Twilio accepts part one and temporarily refuses part two, the next job attempt starts again at part one. The recipient can receive duplicates and the sender can pay twice.

**Proposed fix** — Record the ordered parts and each accepted provider message ID as delivery progresses. Resume at the first unfinished part.

- [ ] **Regression check** — Fake acceptance, a rate limit response and then acceptance. Expect the submission order 1, 2, 2 and retain both accepted message IDs.

<a id="issue-48"></a>

### 48. A queued preview can reach a customer after cancellation

**P1 · Channels** · [AnswerCustomer.php L31](app/Listeners/Agents/AnswerCustomer.php#L31) · [LiveReplies.php L60](app/Services/Channels/LiveReplies.php#L60) · [LiveReplies.php L91](app/Services/Channels/LiveReplies.php#L91) · [ShowLiveReplyJob.php L33](app/Jobs/Channels/ShowLiveReplyJob.php#L33)

The agent listener returns on cancellation before closing the live reply. A queued preview still has cached text and no completion marker. It can publish a partial answer after cancellation or leave an existing stream open.

**Proposed fix** — Close canceled replies under the same lock as preview delivery. Mark the reply closed, clear pending text and stop an active stream once. Check the turn state when the job runs.

- [ ] **Regression check** — Queue a preview and cancel the turn before the worker starts. Expect no preview. Repeat with an open stream and verify it closes exactly once.

<a id="issue-49"></a>

### 49. A reviewer can approve a different graph from the one that runs

**P2 · Workflows** · [PublishRequests.php L53](app/Services/Workflows/PublishRequests.php#L53) · [PublishRequests.php L69](app/Services/Workflows/PublishRequests.php#L69) · [WorkflowPublishRequestResource.php L41](app/Http/Resources/Workflows/WorkflowPublishRequestResource.php#L41) · [PublishRequests.php L93](app/Services/Workflows/PublishRequests.php#L93) · [PublishWorkflow.php L43](app/Actions/Workflows/PublishWorkflow.php#L43)

The request reads and validates executable graph A, then reads the editor graph and fingerprint separately. If autosave writes B in between, the reviewer sees B while approval publishes A. The fingerprint can also make the newer draft appear published. Direct publication also reads both graphs separately before locking.

**Proposed fix** — Capture a single revision under the lock shared with saves. Derive validation, the displayed graph, the executable graph and the fingerprint from that revision. Preserve the draft flag when a newer revision exists.

- [ ] **Regression check** — Interleave a review request with an autosave on a second connection. Compare the reviewed node settings with those actually published. Any later edit must still appear as unpublished.

<a id="issue-50"></a>

### 50. Approval can hide newer pinned step data

**P2 · Workflows** · [Workflow.php L189](app/Models/Workflows/Workflow.php#L189) · [PublishRequests.php L95](app/Services/Workflows/PublishRequests.php#L95) · [WorkflowNodePinController.php L35](app/Http/Controllers/Api/Internal/V1/Workflows/WorkflowNodePinController.php#L35) · [WorkflowRunner.php L238](app/Services/Workflows/Engine/WorkflowRunner.php#L238)

The published graph includes pinned data used by manual runs. The change check hashes the editor graph, which omits pins. Changing only a pin while review is pending can leave the older pin live and the newer draft marked clean, blocking another review.

**Proposed fix** — Include pinned values in the revision comparison used for publication. Keep the editor’s separate comparison if it needs to ignore pins.

- [ ] **Regression check** — Request review with pin A, change only the pin to B and approve. A should stay in the reviewed version. The draft should allow another request containing B.

<a id="issue-51"></a>

### 51. Retrying one branch can skip a delay on another

**P1 · Workflows** · [RetryWorkflowRun.php L95](app/Actions/Workflows/RetryWorkflowRun.php#L95) · [RetryWorkflowRun.php L115](app/Actions/Workflows/RetryWorkflowRun.php#L115) · [WorkflowRunner.php L327](app/Services/Workflows/Engine/WorkflowRunner.php#L327) · [GraphAdvancer.php L93](app/Services/Workflows/Engine/GraphAdvancer.php#L93)

A Delay step completes immediately and the queue holds its continuation until the due time. A retry from a failed parallel step copies the completed Delay and dispatches its continuation immediately. A message scheduled for an hour later could go out after one minute.

**Proposed fix** — For carried delays, compute the original due time from the step finish time and the recorded delay. Schedule the continuation for the remaining time, advancing immediately only once it is due.

- [ ] **Regression check** — Retry a parallel failure one minute into an hour-long delay. Verify a single downstream action at the original deadline. Repeat after the deadline and verify prompt delivery.

<a id="issue-52"></a>

### 52. Retrying a loop item directly loses its parent data

**P2 · Workflows** · [RunRetryController.php L24](app/Http/Controllers/Api/Internal/V1/Workflows/RunRetryController.php#L24) · [RetryWorkflowRun.php L64](app/Actions/Workflows/RetryWorkflowRun.php#L64) · [LoopCoordinator.php L208](app/Services/Workflows/Engine/LoopCoordinator.php#L208) · [WorkflowRunner.php L367](app/Services/Workflows/Engine/WorkflowRunner.php#L367)

The retry endpoint accepts a completed internal loop item. It copies the item and index into a standalone run and drops the parent link. Templates that originally read outer inputs and earlier step outputs can render different values.

**Proposed fix** — Reject standalone retries for internal loop items and direct the caller to retry the parent loop. If standalone retries are required, snapshot the inherited context separately from the parent’s completion tracking.

- [ ] **Regression check** — Retry a child whose template reads the parent’s mood and a prior step’s output. Expect a clear rejection with no jobs, or the identical rendered text and no changes to the finished parent.

<a id="issue-53"></a>

### 53. Replacing an account can break live polling triggers

**P1 · Integrations** · [DisconnectAccount.php L34](app/Actions/Integrations/DisconnectAccount.php#L34) · [WorkflowCredentialUse.php L45](app/Services/Workflows/WorkflowCredentialUse.php#L45) · [TriggerNodeSync.php L163](app/Services/Workflows/TriggerNodeSync.php#L163) · [PollReader.php L142](app/Services/Triggers/PollReader.php#L142)

Replacing account A with B rewrites the Playbook graphs. A live polling trigger stores its own credential ID, which the replacement skips. The next poll still looks for soft-deleted A and fails even though the Playbook shows B.

**Proposed fix** — Include live trigger references in account usage and update them in the replacement transaction. Check that the acting user can use the replacement.

- [ ] **Regression check** — Publish a URL poll using A, disconnect A with B as its replacement and poll again without republishing. Verify the live trigger and outgoing request both use B.

<a id="issue-56"></a>

### 56. Unused fallback providers consume request capacity

**P1 · AI** · [AiRouter.php L112](app/Services/Ai/Routing/AiRouter.php#L112) · [EndpointRateLimiter.php L42](app/Services/Ai/Routing/EndpointRateLimiter.php#L42) · [TryModel.php L63](app/Actions/Ai/TryModel.php#L63)

Building the provider list increments rate limits for every eligible platform route before the provider call. Even when the primary succeeds, a backup can exhaust its requests per minute without handling a prompt. It can then be unavailable during a real failure.

**Proposed fix** — Check and consume each endpoint’s allowance immediately before attempting that endpoint. Keep planning free of usage charges.

- [ ] **Regression check** — Give the backup one request per minute. Let the primary succeed once and fail on the next call in the same minute. Verify the backup handles the second prompt and consumes exactly one request.

<a id="issue-57"></a>

### 57. An evaluation can finish before all cases start

**P1 · Agents** · [EvalRuns.php L73](app/Services/Agents/Evaluations/EvalRuns.php#L73) · [EvalRuns.php L134](app/Services/Agents/Evaluations/EvalRuns.php#L134) · [EvalRuns.php L146](app/Services/Agents/Evaluations/EvalRuns.php#L146) · [EvalRuns.php L165](app/Services/Agents/Evaluations/EvalRuns.php#L165)

Each result row is created immediately before its case starts. A fast first answer or a startup exception can leave no running rows while later cases still have no row. Finalization counts unstarted cases as failures and the terminal status prevents later corrections.

**Proposed fix** — Create the full set of pending results before dispatching any case. Finalize under a lock only after the settled result count matches the expected total.

- [ ] **Regression check** — Run two passing cases synchronously and verify a single completion with two passes. Repeat with the first case failing to start and the second passing. Expect one failure and one pass.

<a id="issue-58"></a>

### 58. Editing or deleting an evaluation case can change a run’s results

**P1 · Agents** · [EvalRuns.php L98](app/Services/Agents/Evaluations/EvalRuns.php#L98) · [AgentEvalCaseController.php L44](app/Http/Controllers/Api/Internal/V1/Agents/AgentEvalCaseController.php#L44) · [Evaluation migration L63](database/migrations/2026_12_13_140000_create_agent_evals_tables.php#L63)

Grading reads the current input and assertions from the editable case. A queued answer can be graded against rules changed after it was produced. Deleting the case cascades to result rows, leaving historical totals without the supporting detail.

**Proposed fix** — Snapshot the input and assertions when starting the run. Grade that copy and preserve result history when the editable case is removed.

- [ ] **Regression check** — Pause grading, edit the assertions and resume. Check grading uses the original expectations. Delete the case and confirm the completed run still shows all results and matching totals.

<a id="issue-59"></a>

### 59. Failed meeting preparation can block every retry

**P1 · Orb** · [MeetingPreparer.php L62](app/Services/Orb/Meetings/MeetingPreparer.php#L62) · [RunTask.php L55](app/Actions/Orb/RunTask.php#L55) · [MeetingController.php L49](app/Http/Controllers/Api/Internal/V1/Orb/MeetingController.php#L49) · [MeetingController.php L73](app/Http/Controllers/Api/Internal/V1/Orb/MeetingController.php#L73)

Preparation reserves a record before starting the task. A send exception leaves that record without a linked run. The calendar counts the record as prepared and both scheduled and manual attempts skip it, so a temporary failure can leave the user without a brief.

**Proposed fix** — Track pending, failed and completed preparation separately. Allow a safe retry after failure, reclaim abandoned reservations and preserve duplicate protection for active work.

- [ ] **Regression check** — Make the first send fail. The meeting should remain unprepared. Retry manually while the scheduler also runs and verify exactly one successful brief.

<a id="issue-60"></a>

### 60. Smart Inbox can skip older messages during a burst

**P1 · Orb** · [InboxSorter.php L65](app/Services/Orb/Inbox/InboxSorter.php#L65) · [InboxSorter.php L72](app/Services/Orb/Inbox/InboxSorter.php#L72) · [OutlookMailbox.php L45](app/Services/Orb/Inbox/OutlookMailbox.php#L45) · [GmailMailbox.php L163](app/Services/Orb/Inbox/GmailMailbox.php#L163)

Each check fetches the newest 100 IDs and handles up to 25 unknown messages. With 101 messages that stay in the inbox, four passes can exhaust the visible 100 and advance the checkpoint. The oldest message then falls outside the one-minute overlap without ever being read.

**Proposed fix** — Page through a bounded time window and save progress between jobs. Advance the checkpoint only when every page in that window is accounted for.

- [ ] **Regression check** — Return 101 messages older than the overlap, keep them in the inbox and run repeated checks. Verify all 101 are sorted once, including the last page.

<a id="issue-62"></a>

### 62. Canceled trials can inflate paid cohorts and lifetime value

**P2 · Admin** · [SubscriptionLedger.php L25](app/Services/Admin/Revenue/SubscriptionLedger.php#L25) · [SubscriptionLedger.php L53](app/Services/Admin/Revenue/SubscriptionLedger.php#L53) · [RevenueInsights.php L66](app/Services/Admin/Revenue/RevenueInsights.php#L66) · [RevenueInsights.php L106](app/Services/Admin/Revenue/RevenueInsights.php#L106)

The ledger includes canceled trials. Once the planned trial cutoff passes, the cohort calculation can count a workspace that left before paying. An absolute month difference converts that reversed interval into positive revenue. A scheduled future end can also add unearned months.

**Proposed fix** — Use a shared billable interval ending at the earlier of today and the actual end. Exclude empty or reversed intervals before counting paying customers or earned revenue.

- [ ] **Regression check** — Cancel on January 5 before a January 15 trial cutoff. On February 1 expect no paying cohort entry or lifetime revenue. Verify a future cancellation accrues value only through today.

<a id="issue-63"></a>

### 63. Activation metrics use run creation time for completed work

**P2 · Admin** · [RevenueInsights.php L167](app/Services/Admin/Revenue/RevenueInsights.php#L167) · [RevenueInsights.php L172](app/Services/Admin/Revenue/RevenueInsights.php#L172)

The report measures people who completed a run within a time window. It selects the earliest creation time among completed runs, so a long-running job can count toward activation before the user received a result.

**Proposed fix** — Use the earliest valid completion timestamp for each user and define how to handle completed rows with no finish time.

- [ ] **Regression check** — For a user who signed up eight days ago, start a run after 23 hours and complete it after 25 hours. Include the user in seven-day activation and exclude them from 24-hour activation.

<a id="issue-64"></a>

### 64. Simultaneous first writes can lose a counter or list update

**P2 · Integrations** · [DataStoreNode.php L221](app/Services/Integrations/Nodes/DataTransform/DataStoreNode.php#L221) · [DataStoreNode.php L238](app/Services/Integrations/Nodes/DataTransform/DataStoreNode.php#L238) · [DataStoreNode.php L257](app/Services/Integrations/Nodes/DataTransform/DataStoreNode.php#L257) · [DataStoreNode.php L280](app/Services/Integrations/Nodes/DataTransform/DataStoreNode.php#L280)

On a database where a missing row takes no row lock, two workers can both read the same absent key. Both calculate from zero or an empty list. If the first commits before the second saves its computed value, the second overwrites the first. This depends on the database and transaction timing.

**Proposed fix** — Create the initial key atomically, then lock and reread it before calculating the new value. Preserve expiry and size limits.

- [ ] **Regression check** — Use two PostgreSQL connections to increment a missing key concurrently. Expect a final value of two. Repeat with distinct list items and verify both survive exactly once.

<a id="issue-65"></a>

### 65. Generated CSV headings can overwrite a column

**P1 · Integrations** · [CsvParseNode.php L198](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L198) · [CsvParseNode.php L95](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L95)

Reproduced locally. With headings `name,name,name_2` and row `a,b,c`, the parser emitted `name,name_2,name_2`. Combining keys with cells retained `a` and `c` and lost `b`. A literal `0` heading was also renamed to `column_1`.

**Proposed fix** — Reserve explicit headings before generating unique suffixes and check every generated key for collisions. Treat only an empty string as an absent heading.

- [ ] **Regression check** — Parse the example, blank headings beside explicit `column_1` and a literal `0`. Verify unique keys, preserved explicit names and a value for every column.

<a id="issue-66"></a>

### 66. Blank CSV rows can cause silent truncation

**P1 · Integrations** · [CsvParseNode.php L121](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L121) · [CsvParseNode.php L83](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L83) · [CsvParseNode.php L91](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L91)

Reproduced locally. The reader stops after a fixed number of records before removing empty rows. With header `a,b`, row `1,2`, 20,001 blank lines and row `3,4`, the parser returned only the first data row and raised no error.

**Proposed fix** — Skip blank rows while reading when configured to do so. Count retained data rows against the limit and explicitly reject overflow.

- [ ] **Regression check** — The example should return both data rows. A file with 20,001 nonempty data rows should report the limit without returning partial success.

<a id="issue-67"></a>

### 67. Quoted punctuation can mislead CSV separator detection

**P2 · Integrations** · [CsvParseNode.php L111](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L111) · [CsvParseNode.php L134](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L134)

Reproduced locally. A file with header `name;comment` and row `Ann;"apples,pears,plums,oranges"` produced four malformed columns. The detector counted commas inside quotes and selected comma over semicolon.

**Proposed fix** — Parse the sample with each candidate separator using CSV quoting rules. Prefer consistent field counts across the header and records, and honor a user-selected separator.

- [ ] **Regression check** — Expect two columns and the complete fruit list in one field. Repeat with an explicit separator and with quoted multiline text.

<a id="issue-68"></a>

### 68. Imports silently discard columns beyond the 200th

**P1 · Integrations** · [CsvParseNode.php L87](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L87) · [CsvParseNode.php L95](app/Services/Integrations/Nodes/DataTransform/CsvParseNode.php#L95)

Reproduced locally. A 201-column CSV ending in `total` returned 200 headings and omitted the last field. The parser clamps the width and slices every row, so a downstream action receives incomplete data with a successful import.

**Proposed fix** — Check the widest record before slicing. Return an explicit column-limit error when the supported width is exceeded.

- [ ] **Regression check** — Accept exactly 200 columns. Reject 201 columns before returning any rows, including when only a later row exceeds the limit.
