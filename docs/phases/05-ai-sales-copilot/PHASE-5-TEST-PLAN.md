# Phase 5 Test Plan

## Unit / feature checks

- AI provider missing key returns a controlled error and leaves the message draft unchanged.
- AI provider malformed JSON is rejected.
- Draft generation rejects approved/sent messages.
- Draft generation always leaves status `draft`, with approval fields cleared.
- Inbound webhook rejects missing secret, invalid HMAC, oversized body, malformed JSON and missing required fields.
- Replayed `provider_message_id` is idempotently acknowledged as duplicate.
- Unknown sender email is stored as an inbound reply but does not attach to a campaign recipient.
- `unsubscribe` creates/updates suppression and stops the matched recipient.
- `interested`, `question`, and `unknown` do not auto-send any response.
- Analytics are scoped to the active workspace and campaign.

## Manual staging checks

1. Configure AI provider with a low-cost test model.
2. Generate a draft for a test lead; inspect facts, language, subject, tone and length.
3. Confirm no email is sent and the message remains draft.
4. Post a signed normalized inbound webhook payload.
5. Replay the same payload and verify only one reply record exists.
6. Test unsubscribe and confirm suppression prevents future campaign sends.
7. Verify campaign analytics against database counts.
8. Test with AI provider timeout, HTTP 429, invalid JSON and malformed response.

## Before production

- Add provider-native inbound signature verification (e.g. Svix or provider SDK) in a dedicated adapter.
- Add a queue for AI classification and webhook processing; respond 202 after durable enqueue.
- Add tenant/workspace ownership verification for campaign recipient association.
- Add privacy/retention policy, audit logging, rate limiting and monitoring.
- Run PostgreSQL integration tests and mail-provider staging tests.
