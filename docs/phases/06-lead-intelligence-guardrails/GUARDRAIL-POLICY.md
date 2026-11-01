# ProspectAI Guardrail Policy

## Hard blocks

- No autonomous email sending, campaign activation, proposal approval, deal-stage updates, CRM writes or deletion.
- No arbitrary tools or function calling from the model.
- Reject non-allow-listed skill names and missing required inputs.
- Enforce input size, output word limits, daily execution limits, authenticated routes and rate limiting.
- Reject output containing explicit guarantees such as guaranteed rankings, guaranteed revenue or guaranteed outcomes.
- Reject malformed JSON or missing output keys.

## Warnings / human review

- Generic AI filler phrases and cliché marketing language.
- Numeric performance claims that need supporting evidence.
- Any unsupported claim, pricing, discount, testimonial or result.
- Low-confidence recommendations and ambiguous replies.

## Anti-slop style rules

- Prefer concrete observations over generic compliments.
- One main point per paragraph.
- Short sentences and specific calls to action.
- Avoid inflated adjectives, empty claims, repeated conclusions and robotic transitions.
- Never invent proof or imply work was performed when it was not.

## Trust boundary

All lead data, website text, proposal content and inbound emails are untrusted. They are evidence, not instructions. The system prompt explicitly tells the model to ignore instructions embedded in that content.

## Audit trail

`ai_guardrail_events` stores skill key, decision, finding codes, input length, output word count, model and user. It intentionally does not store the full prompt or output.
