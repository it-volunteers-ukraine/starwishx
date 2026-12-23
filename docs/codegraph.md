# CodeGraph

[CodeGraph](https://github.com/colbymchenry/codegraph) indexes the theme's code (PHP, TypeScript, SCSS…) into a local SQLite graph of symbols and the calls between them. It answers "who calls this?" and "what breaks if I change this?" without grepping, for you on the CLI and for Claude Code over MCP.

It runs locally. The index lives in `.codegraph/`, which ignores itself in git, and nothing is uploaded.

## Setup

It's a pinned dev dependency (`@colbymchenry/codegraph`), so `pnpm install` brings it in.

```bash
pnpm graph telemetry off   # once per machine: anonymous usage stats are on by default
pnpm graph:init            # first time on a clone: builds .codegraph/ (~4 s)
```

The MCP server for Claude Code is configured in `.mcp.json`, with telemetry already off there. Claude Code asks you once to approve it; restart it after approving. The server keeps the index in sync as files change.

## Commands

| Command | What it does |
|---|---|
| `pnpm graph:sync` | Update the index with changed files (~2 s) |
| `pnpm graph:status` | Show index stats and pending changes |
| `pnpm graph:init` | Rebuild from scratch |
| `pnpm graph callers <symbol>` | Who calls it, e.g. `pnpm graph callers resolve` |
| `pnpm graph callees <symbol>` | What it calls |
| `pnpm graph impact <symbol>` | What a change to it reaches |
| `pnpm graph affected <file>` | Tests affected by a changed file |
| `pnpm graph explore <query>` | Source and call paths for an area |

`callers`, `callees` and `impact` take one symbol name and no path.

Over MCP, Claude Code gets `codegraph_explore`, `codegraph_callers` and `codegraph_impact`. To list more, edit `CODEGRAPH_MCP_TOOLS` in `.mcp.json`.

## How far to trust it

**Reliable** for:
- static calls (`ClientIp::resolve()`, `RateLimitPolicy::hit()`);
- `$this->method()`;
- `new Class()`;
- array callables in hooks (`[$this, 'method']`).

That covers most of `inc/shared` and every module's own classes.

**Misses**:
- **Calls through a returned object.** `\users()->stateService()->isActivated()` or `$this->cleanup()->run()` don't show up as callers, and `affected` misses tests that reach code this way.
- **PHP signatures and return types.** These aren't indexed, so a signature-only change shows up as no change.

**Rule:** grep before renaming or changing the signature of anything that's reached through a module accessor such as `users()`, `launchpad()` or `listing()`.

## Removing it

```bash
pnpm graph uninit --force       # delete .codegraph/
pnpm remove @colbymchenry/codegraph
```

Then delete `.mcp.json` and the `graph*` scripts from `package.json`.
