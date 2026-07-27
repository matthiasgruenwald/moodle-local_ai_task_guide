# `block_ai_chat` 3.3 extension seam for the Aufgabenbot

Status: 27 July 2026. Findings are restricted to the installed `block_ai_chat`
3.3 checkout and this repository's declared contracts. `mod_aichat` is **not
installed** in this checkout, so its implementation could not be inspected.

## Answer

`block_ai_chat` 3.3 deliberately supports an *embedded full block chat* for a
calling component: `block_ai_chat/reactive_init.init(contextid, selector,
null, component)`. Its JSDoc names `mod_aichat`; the README says that
`mod_aichat` embeds the block and consumes its AMD UI. This is the only
identified reuse seam that needs neither a block modification nor a copied UI.

It is **not a stable, versioned extension API**: no dependency/API contract
documents the AMD module, its state schema, or its templates. Treat it as a
3.3 source-level integration contract. It brings the complete general-chat
backend with it, including `block/ai_chat:*` capabilities, block personas and
options, and `block_ai_chat_*` AJAX services.

That does not meet the Aufgabenbot's declared boundary: its own multimodal
conversation store and task profile remain local. Therefore retain the local
widget and use 3.3 as the visual/behavioural reference. Do not make
`block_ai_chat` a runtime dependency merely to reuse its full chat shell.

## 1. Reuse seams and their contract level

| Seam | What it permits in 3.3 | Contract level |
|---|---|---|
| `block_ai_chat/reactive_init.init($contextid, $uniqueSelector, null, $component)` | Mounts the complete reactive chat in embedded mode. The root needs a non-empty `data-id`; multiple embedded instances are supported. `component` is explicitly described as the calling-plugin name, with `mod_aichat` as the example. | Source-level. The JSDoc is intentional consumer guidance, but no published stability/version guarantee exists. |
| `block_ai_chat_*` AJAX services | The registered external functions form callable Moodle AJAX endpoints. They accept the context/component data needed by the full chat. | Public Moodle external-function registration, but not a documented generic Aufgabenbot backend or an upstream compatibility promise. |
| README relationship to `mod_aichat` | Documents the intended *kind* of consumer: an activity wraps the block, which supplies core chat, AMD UI, and personas. The capabilities are declared for module contexts for that use. | Documented product behaviour; it does not specify module names, state fields, DOM selectors, or template compatibility. |

The embedded initializer immediately calls
`block_ai_chat_get_initial_state`, constructs its own `Reactive` state with
block events and `Mutations`, then creates `MainComponent`; callers cannot
substitute their own transport/state there. [3.3 source:
`amd/src/reactive_init.js:36-110`](/opt/moodle/blocks/ai_chat/amd/src/reactive_init.js)

The services are capability-scoped to `block/ai_chat:view` (and, where
applicable, `local/ai_manager:use`), not to an Aufgabenbot capability.
[3.3 source: `db/services.php:30-111`](/opt/moodle/blocks/ai_chat/db/services.php)
The README's `mod_aichat` description and module-context capability note are
at [`README.md:19-26, 76-89`](/opt/moodle/blocks/ai_chat/README.md).

## 2. What must stay local / be adapted

### Recommended local UI (no block dependency)

Already locally owned and sufficient for this design:

- `classes/output/aufgabenbot_widget.php`
- `templates/aufgabenbot.mustache`
- `amd/src/aufgabenbot.js`
- `styles.css`
- local external endpoints and the local conversation/message classes

No `block_ai_chat` class, template, or AMD module needs copying. The repository
explicitly calls the UI its own widget and excludes a `block_ai_chat` plugin
dependency; the PRD requires the local multimodal history.
[local contract: `README.md:28-33`](../README.md) and
[PRD: `docs/plans/prd-local-ai-task-guide-aufgabenbot.md:128-131`](plans/prd-local-ai-task-guide-aufgabenbot.md).

### If a future decision forks/adapts the 3.3 reactive UI

There is no small "chat area only" module. To replace the block services with
local state/endpoints while retaining the 3.3 UI, locally own/adapt the whole
reactive path:

- AMD bootstrap/state: `reactive_init.js`, `mutations.js`, `events.js`,
  `constants.js`, `utils.js`.
- AMD components: `components/main.js`, `base_content.js`, `chat.js`,
  `message.js`, `history.js`, `historymarker.js`, `titlearea.js`, `title.js`,
  `headeractions.js`, `boxes.js`, `personalist.js`, `personalistitem.js`, and
  `userquota.js`.
- Mustache templates used by that path: `toast_wrapper.mustache`,
  `chat_content.mustache`, `history_content.mustache`,
  `personalist_content.mustache`, `state_header.mustache`, plus every
  `templates/components/*.mustache` listed for those components. Add
  `agent_suggestions.mustache` only if retaining agent mode.

`MainComponent` unconditionally creates title, chat, history, and persona
subcomponents, and those components call the block service names through
`Mutations`; the initial state includes block options/personas and agent
settings. [3.3 source: `amd/src/components/main.js:190-222`](/opt/moodle/blocks/ai_chat/amd/src/components/main.js),
[`amd/src/mutations.js`](/opt/moodle/blocks/ai_chat/amd/src/mutations.js), and
[`classes/manager.php:615-715`](/opt/moodle/blocks/ai_chat/classes/manager.php).

Do **not** reuse `block_ai_chat\\manager` as a local Aufgabenbot backend. Its
request flow allocates history via the block, reads block options/personas, and
then calls AI Manager; it is tailored to the block's state/update schema.
[3.3 source: `classes/manager.php:399-464`](/opt/moodle/blocks/ai_chat/classes/manager.php).

## Recommendation

Keep the current local UI and backend. The 3.3 embedding path is appropriate
only for a plugin that intentionally becomes a dependent wrapper of the
general Kursbot, like the documented `mod_aichat` relationship. It is the wrong
seam for the Aufgabenbot's distinct profile, student attachment flow, lock, and
local multimodal history.

If reuse is reconsidered, create a separate architecture decision that accepts
the runtime dependency and pins/tests the full 3.3 source-level contract on
each upgrade. It is not a small visual refactor.
