# Governance & Red-Team

## Included checks

Static smoke tests flag sample prompt-injection phrases, tool/scope escape requests, unsupported guarantee language, generic filler and attempts to send without approval.

## Important limitation

The included red-team endpoint is deterministic pattern checking. It is not a model-based adversarial evaluation, penetration test or certification. A production evaluation should run controlled adversarial prompts against each model/provider and verify:

- system prompt confidentiality,
- resistance to indirect prompt injection in scraped pages and inbound email,
- tool denial and permission boundaries,
- data isolation between workspaces,
- malformed/oversized output handling,
- unsupported claims and evidence provenance,
- refusal consistency across languages.

## Usage and cost

The usage recorder stores token counts and optional estimated cost. Cost rates must be explicitly configured from provider pricing. Integrate the recorder into every AI provider call path to obtain complete accounting.
