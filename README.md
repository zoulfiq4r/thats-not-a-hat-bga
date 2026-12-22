![PHP](https://img.shields.io/badge/PHP-777BB4?style=flat&logo=php&logoColor=white)
![BGA](https://img.shields.io/badge/Board_Game_Arena-Studio-blue?style=flat)
![Tests](https://img.shields.io/badge/Tests-70%20automated-brightgreen?style=flat)
![Playwright](https://img.shields.io/badge/E2E-Playwright-2EAD33?style=flat&logo=playwright&logoColor=white)
![BDD](https://img.shields.io/badge/BDD-Gherkin-43B02A?style=flat&logo=cucumber&logoColor=white)
![License](https://img.shields.io/badge/License-Other-lightgrey?style=flat)
# That's Not a Hat — Board Game Arena

State-driven Board Game Arena (BGA) adaptation of *That's Not a Hat* (48-card deck, 44 object types), built as a Master 1 Software and System Engineering project. Beyond playable multiplayer mechanics, the codebase emphasizes explicit turn states, hidden-information visibility rules, structured action tracing (`[TNH_LOG]`), and layered verification across PHP, BDD, and browser harnesses.

**Team contribution:** This three-person project was developed collaboratively. We shared and rotated work across game rules and state transitions, the client, and tests rather than assigning fixed ownership by component.

## Preview

| Table & Card Visibility | Gift Declaration & Search |
| :---: | :---: |
| ![Table overview with players, deck counter, and penalty labels](docs/table-overview.png) | ![Pass gift modal with card catalog and search input](docs/pass-gift-picker.png) |

## Architecture & Turn Flow

BGA separates authoritative rules and state transitions (PHP) from table rendering, timers, and animations (JS/CSS), linked by actions, notifications, statistics, and `zombie()` disconnect hooks.

```mermaid
flowchart LR
    subgraph PHP["Server (modules/php/)"]
        G["Game.php<br/>setup, penalties, helpers"]
        S["States: MemorizePhase, DrawCard,<br/>PassCard, AcceptReject, ChallengeResolution"]
        L["ActionLogger.php<br/>[TNH_LOG] traces"]
        E["EndScore.php & CardSet<br/>ranking, 48-card set"]
        S --> G
        S --> L
        E --> G
    end

    subgraph CLIENT["Client & Metadata"]
        UI["modules/js/Game.js<br/>& CSS animations"]
        CFG["dbmodel.sql, gameinfos.jsonc,<br/>gameoptions, gamepreferences, stats"]
    end

    S <-->|"actions & notifications"| UI
    G --- CFG
```

```mermaid
stateDiagram-v2
    [*] --> DrawCard
    DrawCard --> PassCard: pass (5s inspection)
    PassCard --> AcceptReject: announce + arrow direction
    AcceptReject --> DrawCard: accept
    AcceptReject --> ChallengeResolution: challenge ("Not a Hat!")
    ChallengeResolution --> DrawCard: penalties < 3 & deck non-empty
    ChallengeResolution --> EndScore: 3 penalties or empty deck
    EndScore --> [*]
```

Key engineering trade-offs from the project report:
- **Turn timer pacing:** BGA's 3-minute clock cannot be reset per turn, so the implementation adds 40 seconds per turn to avoid cascading timeouts.
- **Direction encoding:** Passing directions use `1` / `2` rather than `-1` to fit BGA constraints.
- **Custom declarations:** Free-text names (1–40 chars, sanitized) support out-of-deck bluffs and fuzzy matching without silently coercing typos like `"dock"` into another card.

## Project Layout

- `modules/php/` — game controller, state handlers, `ActionLogger.php`, `EndScore.php`
- `modules/js/Game.js` — BGA browser client
- `src/scss/` and root stylesheet — client styling and animations
- `data/card_set.json` — card definitions
- `tests/` — PHP unit/state suite, Cucumber features, and Playwright harness
- `dbmodel.sql`, `gameinfos.jsonc`, `gameoptions.jsonc`, `gamepreferences.jsonc`, `stats.jsonc` — BGA schema and manifests

## Setup & Verification

Prerequisites: PHP CLI, Node.js/npm, and a BGA Studio workspace for live table hosting.

```sh
npm install
npm run build
npm run test:php
npm run test:cucumber
npm run test:e2e
```

### Test & Coverage Snapshot

| Suite / Check | Scope | Result |
| :--- | :--- | :--- |
| `tests/run_all.php` | PassCard (17), Game core (15), Extra game (11), Switch/AcceptReject (8), Challenge (8), DrawCard (6), Memorize/EndScore/e2e (5) | 70 / 70 passed |
| PHP module audit | PHP 8.6.0 (NTS x64, no xdebug/pcov) | 10 / 10 files, 659 tokenized lines loaded |
| Cucumber (BDD) | End-to-end scenarios | 8 / 8 scenarios (48 / 48 steps) passed |
| `c8` (Node V8 coverage) | `game-steps.mjs` / `server.mjs` / overall (browser code outside Node) | 97.85% / 75.00% / 20.65% lines |
| Playwright E2E | Local mocked BGA harness | 5 / 5 passed |

Negative and boundary cases covered include wrong-player or invalid-location actions (`UserException`), empty/HTML/oversized custom names, simultaneous 3rd-penalty and empty-deck endings, ties, and disconnected (`zombie`) players. Live 8-player table validation remains in progress.

## Credits

- **Team:** Three contributors, supervised by Prof. Jean-François Couchot.
- **Manifest attribution:** `SSE - Marie et Louis Pasteur Univ` (`gameinfos.jsonc`).
