# ProspectAI AI Skills Registry

Skills are narrow, allow-listed capabilities, not autonomous agents.

| Skill                   | Purpose                          | Inputs                         | Output                                                          |
| ----------------------- | -------------------------------- | ------------------------------ | --------------------------------------------------------------- |
| `lead_research_brief`   | Summarize supplied lead evidence | business_name, facts, evidence | summary, opportunities, missing_information, evidence_ids       |
| `sales_email_review`    | Review existing draft            | subject, body, evidence        | verdict, issues, rewrite_suggestions, unsupported_claims        |
| `reply_next_action`     | Recommend human next step        | reply_text, evidence           | category, summary, recommended_action, confidence, evidence_ids |
| `proposal_scope_review` | Identify scope ambiguity         | scope, deliverables, evidence  | risks, missing_details, unsupported_promises, questions         |

## Capability boundaries

No shell, filesystem, browser, arbitrary URL fetch, SQL execution, direct DB mutation, email delivery, proposal approval, or CRM stage changes are exposed to these skills.

## Adding a skill

1. Add a static entry to `config/prospectai-skills.php`.
2. Define required input keys and fixed output keys.
3. Add a test for prompt injection, malformed JSON, overlong output and unsupported claims.
4. Keep all actions advisory. Any future write action must be a separate authenticated controller with authorization, validation, audit log and explicit human confirmation.

## Evidence contract

Supply evidence as an array of `{ id, fact }` objects. Every skill output must include `evidence_ids`; the backend blocks the response if the field is missing or references an ID not present in the input. This validates references, not truth itself, so human review is still mandatory.
