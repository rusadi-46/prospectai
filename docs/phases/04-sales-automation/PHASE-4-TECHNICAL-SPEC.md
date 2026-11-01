# Phase 4 — Technical Specification

## Components

- Campaign: workspace-scoped container for outbound sequence.
- Campaign steps: subject/body templates and delay between touches.
- Campaign recipients: lead + destination email + sequence state.
- Outreach messages: reuses MVP outreach table, with campaign relations and approval lifecycle.
- Replies: manually logged inbound replies with deterministic classification.
- Send job: queue only after a human approves a single draft.
- Sender: row-locks message, checks approval, campaign state, recipient state and suppression list before sending.

## Message lifecycle

`draft -> approved -> sending -> sent`
`draft -> rejected`
`approved -> failed` when mail transport reports failure.

Messages in `sending` are treated as uncertain and are not automatically retried. This avoids duplicate mail when SMTP accepted a message but the worker lost the response. Operators must reconcile such cases manually.

## Sequence behavior

- Step 1 draft is generated when leads are added.
- A later step is drafted only by a user action.
- The configured delay is checked server-side.
- Any reply or opt-out stops recipient follow-ups.
- Each step remains a draft until separately approved.
- No timer silently sends future follow-ups.

## Personalization

Tokens:

- `{{business_name}}`
- `{{website_url}}`
- `{{city}}`
- `{{opportunity_summary}}`
- `{{audit_evidence}}`

Opportunity summary uses the latest stored analysis if available. Audit evidence uses up to four saved findings. This is deterministic template substitution, not AI-generated prose. A future AI draft provider can sit behind this service but must preserve evidence provenance and human review.

## Reply classification

Rules detect `unsubscribe`, `out_of_office`, `not_interested`, `interested`, `question`, or `unknown`. This is a triage hint, not a definitive interpretation. Human review remains necessary. Unsubscribe classification adds the address to the global suppression list.

## Security / compliance

- Authenticated workspace-scoped routes.
- Per-message explicit approval.
- Suppression check immediately before send.
- Queue job attempts=1; uncertain sends are not blindly retried.
- Manual inbound reply logging only; no unauthenticated webhook endpoint.
- Ensure sender identity, SPF/DKIM/DMARC, lawful basis, opt-out processing, privacy notice, and provider rate limits before production.

## Operational note

Campaign activation is explicit (draft → active). Pausing prevents queued jobs that have not yet claimed a message from sending. Once a message is in `sending`, delivery may be uncertain; reconcile with the mail provider before manual intervention.
