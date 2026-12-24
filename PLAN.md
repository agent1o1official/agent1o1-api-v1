# Agent1o1 API v1: the build plan

Agent1o1 is rebuilt as one Laravel 13 app with Orb at the centre. Orb works like Claude Duet: one chat that messages you first, with Tasks, Make, decision cards, rules, memory and its own cloud computer. Agents, Playbooks, Pages and the 66 apps keep their own places, and Orb can use all of them. Every way in (web, mobile, desktop, public API, MCP, WhatsApp and the other channels) goes through one port in and one port out.

This project starts from a fresh Laravel 13 app. Code is ported from `agent1o1-api` area by area, not copied wholesale.

---

## 1. Principles

1. **Plain Laravel 13.** Only the folders `php artisan make:*` creates, plus `app/Ai` (Laravel AI) and `app/Mcp` (Laravel MCP). No packages, no modules, no domain folders.
2. **One list of area names**, used the same way inside every Laravel folder (`Models/Orb`, `Actions/Orb`, `Http/Controllers/Api/Internal/V1/Orb`...).
3. **Shared things are their own areas.** Orb, agents and Playbooks use them; nothing is copied into a product.
4. **One Action per operation.** The web app, mobile app, public API, MCP, Orb's tools, jobs and the admin panel all call the same Action.
5. **One port in, one port out.** Every incoming message becomes an `IncomingMessage` and goes through `ReceiveMessage`. Everything sent to a user goes through `Delivery`.
6. **Swappable parts use Laravel's driver pattern** (`Manager` classes and config), the way Mail, Cache and Queue work.
7. **Events are the hooks** for live updates, delivery, credits, notifications and future plugins.
8. **Direction of use is fixed** and checked by Pest arch tests (section 3).

---

## 2. The product

### What people see

| Place | What it is |
| --- | --- |
| Chat | One continuous main thread with Orb. Text or voice. Orb messages you first when a task has something for you. |
| Topics | Separate chats per subject, sharing one memory. Orb's main thread can read and post in any topic. |
| Tasks | A to-do list shared with Orb: Active, Saved for later, History. Tasks that need your input are highlighted. Each task has its own page. Only you mark a task done. |
| Make | Finished work: briefs, docs, decks, sheets and models, dashboards, sites. Stored as Artifacts. |
| Settings | Account, Your Orb (memory, chat search, writing style), Rules and instructions, Connections, Usage, Privacy and data, Pause all scheduled tasks. |

Agents, Playbooks, Pages, Templates, Knowledge and Skills keep their own screens. People use them directly, or ask Orb to.

### Orb's behaviour (Claude Duet parity)

- **Scheduled tasks.** The morning brief, check-ins, follow-ups and routines are all tasks that repeat on a schedule. There is no separate brief or check-in system.
  - Brief: priorities, quick decisions, meeting prep, overnight updates, calendar clashes. The first one is written as soon as you connect your email or calendar, and ends with things Orb can do for you now.
  - Check-ins: every few hours Orb checks your apps and messages only when something needs you, waiting for a pause in the chat. Everything else, such as a task you asked for or a customer waiting, is posted at once.
- **Decision cards.** Show the action, destination, content, every recipient and Orb's recommendation, with **Allow once**. After three in a row for the same action, place and people, the card also offers **Always allow**, which saves a rule. Orb finishes the other parts of a task while a card waits.
- **Small changes happen without asking** (saving a draft, adding an event with no guests).
- **Rules and instructions.** Tell Orb once what it may do without asking. Rules never cover payments, deletions, purchases or account creation.
- **Never allowed:** trading securities, moving money between bank accounts, using someone else's account.
- **Safety check.** A separate check reviews each important action against what you asked, so a web page can't answer a card.
- **Information tiers.** Never share: logins, full card and bank numbers, ID numbers. Needs consent: health, finances, private details.
- **Memory.** Shared by all chats; asks before learning your writing style; chat search on or off; delete history, reset memory.
- **Cloud computer and browser.** Keeps working with your devices off. Take control to sign in or pay; passwords never reach the model.
- **Off switches.** Stop any scheduled task, or Pause all scheduled tasks.

### Beyond Duet

- Orb on WhatsApp, Telegram, Slack, Teams, Discord, email and SMS.
- Worker agents for your customers that hand work to Orb.
- Model choice and your own AI keys, incognito chats, custom branding.
- A public API and an MCP server.

---

## 3. Areas and layers

```
Products   Orb · Agents · Pages · Templates
   ↓ use
Engines    Runtime (Orb + Agents) · Workflows (Playbooks)
   ↓ use
Shared     Integrations · Channels · Ai · Knowledge · Skills · Triggers · Runs · Approvals · Artifacts
   ↓ use
Platform   Auth · Workspaces · Billing · Notifications

Outside    Admin (reads everything, used by nothing)
```

Nothing lower uses something higher. Upward news (an approval resolved, a run finished) travels by events.

| Layer | Area | Holds |
| --- | --- | --- |
| Product | `Orb` | Threads and topics, tasks and schedules, decisions and rules, capabilities, delivery, settings |
| Product | `Agents` | Worker agents: definitions, versions, evaluations, reflection, deployments, handoff to Orb |
| Product | `Pages` | Hosted pages, sections, versions, submissions, comments |
| Product | `Templates` | Agent, Playbook and page templates, collections, blueprints (later the Marketplace) |
| Engine | `Runtime` | Agent engine: turn loop, tool registry, context, memory, safety, sub-agents, devices |
| Engine | `Workflows` | Playbook engine: graph, validation, runner, expressions, loops, builder, versions, publishing |
| Shared | `Integrations` | The 66 apps (client, nodes, event watches), data and flow nodes, node registry, connections, OAuth, credentials, MCP client |
| Shared | `Channels` | Messaging adapters, conversations, identities, routing, devices and push, buttons and cards |
| Shared | `Ai` | Model catalog, provider keys (including your own), routing, prices, limits, usage |
| Shared | `Knowledge` | Sources, readers, embeddings, search, citations |
| Shared | `Skills` | Skills, references, scripts, sources and sync |
| Shared | `Triggers` | Schedules, webhooks, app event watches, starting a Playbook or agent |
| Shared | `Runs` | Runs and steps for both engines, sharing, cost per run |
| Shared | `Approvals` | One approval system: workflow steps, agent actions, Orb decisions |
| Shared | `Artifacts` | Make: files, versions, sharing, source links |
| Platform | `Auth` | Login, social login, 2FA, sessions, API keys, OAuth server |
| Platform | `Workspaces` | Workspaces, members, roles and permissions, invitations, audit log, data export |
| Platform | `Billing` | Plans, subscriptions, credits ledger, credit packs, gateways, usage limits |
| Platform | `Notifications` | In-app inbox, email, webhook alerts, preferences |
| Outside | `Admin` | Super admin, customers, revenue, alerts, intelligence, system, backups, growth (referrals, broadcasts, changelog, onboarding) |

---

## 4. Folder structure

```
app/
  Actions/<Area>/                    business operations; the only place logic lives
  Ai/
    Agents/<Area>/                   Laravel AI agents (Orb, judges, builders)
    Tools/<Area>/                    tools the AI can call (Orb's capabilities: Ai/Tools/Orb)
  Broadcasting/                      realtime channel authorization (Reverb)
  Casts/  Rules/  Observers/
  Console/Commands/<Area>/
  Contracts/<Area>/                  interfaces for swappable drivers only
  Data/<Area>/                       small readonly data objects (IncomingMessage, Card...)
  Enums/<Area>/
  Events/<Area>/
  Exceptions/<Area>/
  Http/
    Controllers/Api/Internal/V1/<Area>/   web, mobile and desktop apps
    Controllers/Api/Public/V1/<Area>/     public developer API
    Controllers/Api/SuperAdmin/V1/<Area>/ super admin panel
    Controllers/Webhooks/<Provider>/ WhatsApp, Telegram, Slack, Stripe, Razorpay...
    Middleware/
    Requests/<Area>/
    Resources/<Area>/
  Jobs/<Area>/
  Listeners/<Area>/
  Mail/<Area>/
  Mcp/
    Servers/                         Agent1o1Server
    Tools/<Area>/                    AskOrb, RunPlaybook, SearchKnowledge...
  Models/<Area>/
  Notifications/<Area>/
  Policies/<Area>/
  Providers/                         AppServiceProvider + one per big area (Orb, Runtime, Integrations, Billing)
  Services/<Area>/<Feature>/         engines, managers, drivers, bigger logic

config/       <area>.php where an area has settings (orb.php, channels.php, ai.php, billing.php...)
database/     migrations/, factories/<Area>/ (mirrors Models), seeders/
routes/
  web.php  console.php  channels.php  ai.php (MCP)
  api/internal/<area>.php     → /api/v1/...
  api/public/<area>.php       → /api/public/v1/...
  api/super_admin/<area>.php  → /api/super-admin/v1/...
  webhooks.php                → /api/hooks/...
tests/        Feature/<Area>/, Unit/<Area>/, Arch/
```

### Feature folders inside `Services/<Area>/`

```
Services/Orb/          Threads/ Tasks/ Scheduling/ Decisions/ Memory/ Capabilities/ Safety/ Delivery/ Settings/
Services/Runtime/      Loop/ Tools/ Context/ Safety/ SubAgents/ Sandbox/ Browser/ Devices/
Services/Workflows/    Engine/ Validation/ Builder/ Publishing/
Services/Agents/       Versions/ Evaluations/ Reflection/ Deployments/ Handoff/
Services/Integrations/ Apps/<App>/ Nodes/ Registry/ OAuth/ Mcp/
Services/Channels/     Drivers/<Channel>/ Routing/ Identities/ Cards/ Push/
Services/Ai/           Providers/ Catalog/ Routing/ Usage/
Services/Knowledge/    Readers/ Embeddings/ Search/
Services/Triggers/     Schedules/ Webhooks/ Watches/
Services/Billing/      Gateways/ Credits/ Plans/ Limits/
Services/Admin/        Customers/ Revenue/ Alerts/ Intelligence/ System/ Growth/
```

### What each folder is for

- **Controllers** are thin: validate with a Request, call one Action, return a Resource.
- **Actions** do the work. One public `handle()` each, named as verbs (`CreateTask`, `PublishAgentVersion`).
- **Services** hold engines, managers, drivers and anything bigger than one Action.
- **Jobs** are thin: they run an Action on the queue.
- **Events and Listeners** handle everything that happens after: deliver, notify, record usage, update Orb.
- **Policies** hold every permission check. Laravel finds them by mirroring the model's folder.
- **Contracts** exist only where a driver can be swapped.
- **Data** holds small readonly objects passed between layers.

---

## 5. One port in, one port out

### In: `Actions/Orb/ReceiveMessage`

Every door checks who you are, converts its format into one `IncomingMessage`, and calls the same Action.

```php
final readonly class IncomingMessage
{
    public function __construct(
        public User $user,
        public Workspace $workspace,
        public string $text,
        public array $attachments,
        public string $source,     // web, mobile, desktop, api, mcp, whatsapp, telegram...
        public ?string $topicId,
        public ?string $replyTo,   // where the answer should also go
    ) {}
}

app(ReceiveMessage::class)->handle($incoming);
```

`ReceiveMessage` saves the message to the thread or topic, starts Orb's turn on the queue, charges credits and fires events. There is no per-door version of this logic.

```
Web · Mobile · Desktop · Public API · MCP · WhatsApp · Telegram · Slack · Teams · Discord · Email · SMS
        └── tiny adapters: who is this + turn it into IncomingMessage ──┐
                                                                         ▼
                                                     Actions/Orb/ReceiveMessage
```

Customer messages use the same idea with their own port: `Actions/Agents/ReceiveCustomerMessage`.

### Out: `Services/Orb/Delivery`

Replies, decision cards, task updates and the brief all go through one service:

```php
app(Delivery::class)->send($user, $card);
```

Delivery picks the route: live in an app → Reverb; app closed → push; came from WhatsApp or the user chose WhatsApp for this kind of card → WhatsApp; asked over MCP → the tool result. `ChannelManager` then uses the right driver.

---

## 6. Doors and flows

### Every flow uses the same backbone

```
Door (route) → Middleware (who, which workspace)
             → Controller or Tool (thin) → Request validation → Policy
             → Action → Services (Runtime, Workflows) → Models / database
             → Events → Listeners (live updates, delivery, credits, notifications)
Slow work    → Jobs on Horizon → the same Actions
Back to you  → Reverb · push · channel
```

### Web app

1. Login: `POST /api/v1/auth/login` → `Controllers/Api/Internal/V1/Auth/LoginController` → `Actions/Auth/LogIn` → Passport token.
2. Send to Orb: `POST /api/v1/orb/messages` → `Controllers/Api/Internal/V1/Orb/MessageController` → `SendMessageRequest` → `ThreadPolicy` → builds `IncomingMessage` → `ReceiveMessage` → answers with the message id.
3. `Jobs/Orb/RunOrbTurn` → `Services/Runtime` turn loop → `Services/Ai` → tools in `Ai/Tools/Orb/*`, each calling a normal Action.
4. Each step fires `Events/Orb/TurnDelta`, broadcast on `orb.{user}` through Reverb, so the reply streams.
5. Each AI call fires `Events/Ai/ModelCalled` → `Listeners/Billing/RecordUsage`.
6. A risky tool → `Actions/Approvals/RequestApproval` → `ApprovalRequested` → `Listeners/Orb/CreateDecisionCard` → card in chat.
7. **Allow once** → `POST /api/v1/orb/decisions/{id}/allow` → `Actions/Approvals/ResolveApproval` → `ApprovalResolved` → the turn resumes.

### Mobile app

Same API, same Actions, same Reverb channels as the web app. Only these differ:

1. Token in secure storage, refreshed with Passport refresh tokens.
2. `POST /api/v1/devices` → `Actions/Channels/RegisterDevice` → `Models/Channels/Device` (push token, platform, app version).
3. When the app is closed, Delivery uses the `Push` driver (FCM for Android, APNs for iPhone) with a deep link (`agent1o1://orb/tasks/{id}`) and buttons.
4. Buttons call the same decision endpoint as the web app.
5. Old app versions keep calling `v1`; breaking changes go to `v2` next to it.

### Desktop app

The web app in a window plus a local helper.

1. Registers as a device (`kind = desktop`) and listens on the private channel `device.{id}`.
2. Computer use (opt-in): `Ai/Tools/Orb/UseComputer` → `Services/Runtime/Devices/DeviceManager` → `Desktop` driver → `Events/Runtime/DeviceCommand` on `device.{id}`.
3. The desktop app checks permission, acts locally, and posts the result to `POST /api/v1/devices/{id}/results` → `Actions/Runtime/ReceiveDeviceResult` → the turn continues.
4. Allowed folders: only the files you pick are uploaded as read-only Artifacts.
5. Quick bar: the same `POST /orb/messages`.

### Public API

1. `POST /api/public/v1/<area>/...` with a workspace API key → `Controllers/Api/Public/V1/<Area>` → the same Actions.
2. Resources here are a stable public shape; they never break within a version.
3. Results also go out as your workspace webhooks.

### MCP server (other AI apps use Agent1o1)

1. The AI app adds `https://api.agent1o1.io/mcp`.
2. `routes/ai.php`: `Mcp::web('/mcp', Agent1o1Server::class)` plus `Mcp::oauthRoutes()` over Passport. You log in, pick a workspace and approve.
3. `tools/list` → `Mcp/Servers/Agent1o1Server` lists `Mcp/Tools/*`.
4. `tools/call run_playbook` → `Mcp/Tools/Workflows/RunPlaybookTool` → `Actions/Workflows/RunWorkflow`, same Policy and credits.
5. `tools/call ask_orb` → `Mcp/Tools/Orb/AskOrbTool` → `IncomingMessage` (source `mcp`) → `ReceiveMessage`; waits for the answer, or returns the task id for long jobs.
6. A risky action raises a decision card in Orb; the tool answers "waiting for approval in Agent1o1" with a link.

### MCP client (Orb and agents use outside MCP servers)

1. Settings → `POST /api/v1/connections/mcp` → `Actions/Integrations/AddMcpConnection`: SSRF check, the server's OAuth, save `Models/Integrations/McpConnection`, cache its tools.
2. During a turn, `Services/Runtime/Tools/ToolRegistry` collects tools from built-in apps, Playbooks, skills and `McpToolSource`.
3. A call goes through `Services/Integrations/Mcp/McpClient`. Results are marked untrusted.
4. Tools marked write or destructive go through Approvals.
5. Playbooks get one generic step: `CallMcpToolNode`.

### WhatsApp and the other channels

1. `POST /api/hooks/whatsapp` → `routes/webhooks.php` → `Controllers/Webhooks/WhatsAppController` (verifies the signature).
2. `Services/Channels/Drivers/WhatsApp` parses it → `Services/Channels/Routing`:
   - linked identity of a user → `IncomingMessage` → `ReceiveMessage` (Orb);
   - number deployed for an agent → `ReceiveCustomerMessage` (that agent).
3. Replies go back through Delivery or the agent → `ChannelManager` → the WhatsApp driver. Decision cards become buttons; outside WhatsApp's 24-hour window they use approved templates.

### Customer handoff

1. A worker agent calls its `HandOffToOwner` tool → `Actions/Agents/HandOff` → `Events/Agents/HandedOff`.
2. `Listeners/Orb/CreateHandoffTask` → a task marked needs-your-input, with a decision card.
3. Your answer in that task → `Actions/Agents/ReplyToCustomer` → back to the same customer on the same channel.

### Doors at a glance

| Door | Enters at | Identity | Code that receives it | Answer by |
| --- | --- | --- | --- | --- |
| Web app | `/api/v1/*` | Passport token | `Controllers/Api/Internal/V1/<Area>` | JSON + Reverb |
| Mobile app | same | Passport token | same | JSON + Reverb + push |
| Desktop app | same + `device.{id}` | Passport token | same + `Devices` | JSON + Reverb + device commands |
| Public API | `/api/public/v1/*` | API key | `Controllers/Api/Public/V1/<Area>` | JSON + webhooks |
| MCP server | `/mcp` | OAuth | `Mcp/Tools/<Area>` | Tool result |
| Channels | `/api/hooks/<channel>` | Linked identity | `Controllers/Webhooks` → `Channels` | The same channel |
| Schedules | Scheduler | System | `Jobs/<Area>` | Delivery |

---

## 7. How the areas share

- Orb and Agents run on `Services/Runtime`. Orb is an agent with Duet features on top.
- Integrations nodes become Playbook steps (`Workflows`) and agent tools (`Runtime`) through one registry.
- Ai, Knowledge and Skills serve both engines.
- Both engines write to `Runs` and send approvals to `Approvals`; Orb turns them into decision cards.
- Channels is the one door for messages: customers to agents, you to Orb, Playbooks send through it.
- Artifacts is Make for Orb, agents and Playbook runs.

---

## 8. Data model

| Area | Main models |
| --- | --- |
| Orb | `Thread` (main or topic, notes), `Message` (kind: text, decision, task_update, result; card payload), `Task` (status: active, saved, done, stopped; needs_input; origin: ask, suggestion, schedule, handoff; optional schedule; its own thread), `TaskStep`, `Rule`, `Memory`, `StyleProfile`, `OrbSettings` |
| Runtime | `Session`, `Turn`, `ToolCall`, `SubAgentTask`, `Sandbox`, `Device` command log |
| Agents | `Agent`, `AgentVersion`, `EvalSuite`, `EvalCase`, `EvalRun`, `Reflection`, `Deployment` |
| Workflows | `Workflow`, `WorkflowVersion`, `WorkflowNode`, `WorkflowEdge`, `BuilderSession` |
| Runs | `Run`, `NodeRun`, `RunShare` |
| Approvals | `Approval` (source, destination, recipients, content preview, recommendation, safety verdict, status, expires_at) |
| Artifacts | `Artifact` (kind, title, origin: made or uploaded, task, sources, version group), `ArtifactShare` |
| Channels | `Conversation`, `Identity` (linked to a user or a customer), `Device`, `ChannelMessage` |
| Integrations | `Connection`, `Credential`, `McpConnection`, `ProviderWatch` |
| Others | Ported as they are from `agent1o1-api` |

Rules: `Relation::enforceMorphMap()` from day one, so stored data never depends on class names. Node types and broadcast event names are always explicit (`type()`, `broadcastAs()`).

---

## 9. Drivers for growth

| Manager | Now | Later |
| --- | --- | --- |
| `Channels\ChannelManager` | WhatsApp, Telegram, Slack, Teams, Discord, email, SMS, web, push | iMessage, MCP |
| `Ai\AiManager` | Current providers | New providers, effort levels |
| `Runtime\SandboxManager` | E2B | Others |
| `Runtime\BrowserManager` | Off | Cloud browser with Take control |
| `Runtime\DeviceManager` | Off | Desktop computer use |
| `Billing\PaymentManager` | Stripe, Razorpay | More gateways |
| `Orb\WalletManager` | Off | Link by Stripe, Shop Pay |
| `Knowledge\EmbeddingManager` | Current | Other vector stores |

A future feature is one driver class plus one line in config. A driver that is off answers "not available yet" and Orb doesn't offer it.

| Future plan | Goes in |
| --- | --- |
| MCP server | `app/Mcp`, `routes/ai.php` |
| MCP client | `Integrations` + `Runtime` tools |
| Mobile and desktop apps | `Controllers/Api/Internal` + `Push` and `Desktop` drivers |
| Marketplace, plugins, creator payouts | `Templates` grows into it; plugins listen to events; payouts in `Billing` |
| Public API v2 | `Controllers/Api/Public/V2`, a `public/v2` group |
| Agencies and white-label | `Workspaces` (parent workspaces) + Orb branding |
| Payments, browser, desktop control | Drivers only |
| A new product (Academy) | One new area name, same folders |

---

## 10. Rules kept by tests (`tests/Arch`)

- Controllers, MCP tools, AI tools and jobs contain no business logic: they call Actions.
- Actions never touch `Illuminate\Http`.
- Lower layers never use higher ones (Shared never uses Engines or Products; Engines never use Products; Platform uses nothing above it).
- `Runtime` never uses `Orb` or `Agents`.
- Only `Services/Channels` talks to messaging providers; only `Services/Ai` talks to model providers.
- Every model is in the morph map.
- Strict types, final readonly data objects, enums for every status.

---

## 11. Build order

Each step is one pull request with tests. Code is ported from `agent1o1-api` where it exists.

### Phase 0: foundation
1. Install the stack: Passport, Reverb, Horizon, Pulse, Socialite, Laravel AI, Pest, Larastan, Pint. Stripe and Razorpay SDKs when Billing arrives.
2. Arch tests, morph map, Action and `Data` rules, UUIDv7 keys, API route groups (`internal`, `public`, `super_admin`, `webhooks`) and the JSON envelope.
3. CI: Pint, PHPStan at the highest level with an empty baseline, Pest.

### Phase 1: platform
4. Auth: login, social login, 2FA, sessions, API keys, Passport.
5. Workspaces: members, roles, permissions, invitations, audit.
6. Billing: plans, subscriptions, credits ledger, gateways, limits.
7. Notifications.

### Phase 2: shared
8. Integrations: node registry and framework, connections, OAuth, credentials; then the 66 apps in batches.
9. Ai: catalog, keys, routing, prices, usage.
10. Knowledge and Skills.
11. Runs and Approvals.
12. Triggers.
13. Channels: drivers, conversations, identities, routing, devices.
14. Artifacts.

### Phase 3: engines
15. Runtime: turn loop, tool registry, context, memory, safety, sub-agents, sandbox.
16. Workflows: graph, validation, runner, builder, versions, publishing.

### Phase 4: products
17. Agents: versions, evaluations, reflection, deployments, handoff.
18. Pages and Templates.
19. Orb core: threads and topics, `ReceiveMessage`, Delivery, Orb on Runtime.
20. Orb tasks: tasks, steps, schedules, the task page; brief, check-ins, follow-ups and routines as scheduled tasks.
21. Orb decisions: decision cards, Allow once, rules, never-allowed list, work continues while waiting.
22. Orb capabilities: tools over every area, calling the same Actions.
23. Orb on channels: identity linking, cards as buttons, delivery per kind.
24. Make: Artifacts with kinds, sources and the task link.
25. Safety and privacy: safety check, information tiers, credential proxy, chat search switch, delete and reset.

### Phase 5: doors and growth
26. Public API v1.
27. Mobile app support: devices, push, deep links.
28. MCP server.
29. MCP client.
30. Cloud browser with Take control.
31. Desktop app: devices, computer use, folders.
32. Payments (wallets), password manager, plugins.
33. Admin: customers, revenue, alerts, intelligence, system, growth.

---

## 12. Decisions still open

- [ ] Duet-style chats are called Topics; confirm the name.
- [ ] Orb on WhatsApp and Telegram: one shared Agent1o1 number and bot, each user's own, or both.
- [ ] Each team member gets their own Orb (as in Duet), or one per workspace.
- [ ] Which plans get Orb, how often it checks in, and which get model choice.
- [x] Data from `agent1o1-api` production: not migrated; everyone starts fresh on v1.
- [x] API URL prefixes: kept from `agent1o1-api`: `/api/v1` (our apps), `/api/public/v1`, `/api/super-admin/v1`, `/api/hooks`.
- [x] IDs: UUIDv7 (`HasUuids`) on every model.
