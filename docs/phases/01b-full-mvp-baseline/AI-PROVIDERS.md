# AI Provider Configuration

ProspectAI supports three selectable analysis backends:

## Claude

```dotenv
PROSPECTAI_AI_PROVIDER=claude
PROSPECTAI_CLAUDE_API_KEY=
PROSPECTAI_CLAUDE_MODEL=claude-sonnet-4-5
```

Uses Anthropic Messages API.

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
