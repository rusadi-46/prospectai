# AI Provider Configuration

ProspectAI supports three selectable analysis backends:

## Claude

Every Claude call goes through `App\Domain\AI\Services\ClaudeClient`, which has two transports.

### CLI (default, no API key)

```dotenv
PROSPECTAI_AI_PROVIDER=claude
PROSPECTAI_CLAUDE_TRANSPORT=cli
PROSPECTAI_CLAUDE_CLI_PROFILE=claude-personal   # or: claude
PROSPECTAI_CLAUDE_CLI_MODEL=sonnet              # haiku is cheaper for short tasks
PROSPECTAI_CLAUDE_CLI_EFFORT=low
```

Runs `claude -p` headless with the subscription login of the chosen profile:

- `claude-personal` uses `~/.claude-personal`, the same as the shell alias `CLAUDE_CONFIG_DIR=$HOME/.claude-personal claude`.
  PHP cannot see shell aliases, so the profile is turned into `CLAUDE_CONFIG_DIR` for the child process.
- `claude` uses the default `~/.claude`.
- `PROSPECTAI_CLAUDE_CLI_CONFIG_DIR` overrides both with an absolute path.

Each call runs with no tools, no MCP servers, no skills and no CLAUDE.md (`--tools "" --strict-mcp-config --safe-mode`),
replaces the Claude Code system prompt with the task prompt, and is limited to one turn. Overhead is about 620 input tokens per call.
Scraped website text is sent through stdin and the process has no tools, so a prompt injection in that text cannot run anything.
Print mode skips the workspace trust dialog, so no folder needs to be trusted first.
An inherited `ANTHROPIC_API_KEY` is removed so the call is never billed to the API by accident.

Check the connection (sends one request of about 620 tokens; AI must be switched on in Settings):

```bash
php artisan prospectai:claude-check
```

If PHP runs as a different user (php-fpm, supervisor) set `PROSPECTAI_CLAUDE_CLI_HOME` to the home directory that holds the login,
and `PROSPECTAI_CLAUDE_CLI_BIN` to the absolute path of `claude` when it is not on that user's PATH.

### API (optional)

```dotenv
PROSPECTAI_CLAUDE_TRANSPORT=api
PROSPECTAI_CLAUDE_API_KEY=
PROSPECTAI_CLAUDE_MODEL=claude-sonnet-5-5
```

Uses the Anthropic Messages API.

### Token limits (both transports)

- AI is off until switched on in Settings; the 5-hour and weekly token caps (defaults 100,000 and 500,000) block calls before they are sent. Each window starts at its first request. These are application limits, separate from the Claude subscription quota. CLI calls are metered too.
- `max_output_tokens` and `max_input_chars` from Settings cap every call (`CLAUDE_CODE_MAX_OUTPUT_TOKENS` for the CLI).
- Lead analysis with identical input is served from the database cache for `cache_days`.

### Where Claude is used

| Feature | Setting |
|---|---|
| Discover "Otomatis" (web search), lead analysis, proposal letter, competitor insight | `PROSPECTAI_AI_PROVIDER=claude` |
| Campaigns: AI e-mail drafts and reply classification | `PROSPECTAI_AI_DRIVER=claude` (default when no OpenAI-compatible key is set) |

The former "Phase 6" skills, humanize and workflows were archived (`_archive/`, see `docs/ALUR-DAN-PERUBAHAN.md`),
so `PROSPECTAI_PHASE6_AI_DRIVER` is no longer read.

## OpenAI API

```dotenv
PROSPECTAI_AI_PROVIDER=openai
OPENAI_API_KEY=
OPENAI_MODEL=gpt-4.1-mini
OPENAI_BASE_URL=https://api.openai.com/v1
```

Uses the OpenAI-compatible Chat Completions endpoint. The API key is separate from a ChatGPT subscription.

## OpenCode Console Inference API

```dotenv
PROSPECTAI_AI_PROVIDER=opencode
OPENCODE_API_KEY=
OPENCODE_MODEL=kimi-k3
OPENCODE_BASE_URL=https://opencode.ai/inference/openai/v1
OPENCODE_SESSION_HEADER=
```

This is the OpenCode Console inference endpoint, not the OpenCode terminal agent. Use a Console personal API key or service account key and a paid/Go model supported for external API clients. Free-tier chat models may be restricted to use inside OpenCode itself.

The OpenCode endpoint above is OpenAI Chat Completions-compatible. Set the base URL to the API family path; the application appends `/chat/completions`.

## Switching providers

Change `PROSPECTAI_AI_PROVIDER` to `claude`, `openai`, or `opencode`, then run:

```bash
php artisan config:clear
php artisan config:cache
```

Do not commit API keys. Never expose keys to the React frontend.

## Notes

- `OpenCode` is not the same product as `OpenAI`.
- OpenCode also provides a separate headless agent server (`opencode serve`) with session, prompt, file and tool APIs. This package does not enable remote code execution through that agent server. If you want ProspectAI to orchestrate coding tasks through OpenCode, add a separate secured integration with explicit permission controls and an isolated workspace.
