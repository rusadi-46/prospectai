# Humanize Skill

## Purpose

Edit a supplied draft so it reads naturally while preserving the writer's meaning, voice, facts and intended action.

## Input

- `text`: required draft.
- `language`: `id`, `en`, or `auto`.
- `audience`: intended reader.
- `goal`: what the reader should think, feel or do.
- `voice_notes`: tone/cadence/personality to preserve.
- `evidence`: optional array of `{id, fact}` records.

## Editing principles

- Minimum effective edit; do not rewrite strong sentences unnecessarily.
- Preserve uncertainty, nuance, personality, useful bluntness and cadence.
- Remove generic openers, cliché marketing phrases, inflated adjectives, robotic transitions, repeated summaries and empty conclusions.
- Prefer specific facts and active verbs.
- Do not invent claims, examples, statistics, testimonials, pricing, rankings, guarantees or results.
- Flag unsupported claims for human review.
- Return the complete revised draft, concise change notes, claims to review and only supplied evidence IDs.

## Non-goals

- Does not decide whether a human wrote the original.
- Does not promise to evade AI detectors.
- Does not publish, store, send or approve content.
- Does not use external tools.
