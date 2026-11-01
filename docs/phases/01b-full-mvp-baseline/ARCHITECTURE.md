# Architecture

## Modular monolith

Laravel owns business rules, persistence, authorization, workflow orchestration and queue dispatch. React/Inertia is the internal UI. PostgreSQL is the system of record. Redis is used for queues/cache. Provider integrations are behind services.

## Bounded contexts

- Leads: prospect records and business contacts
- Discovery: public business listing search
- Crawling: bounded public website extraction
- Auditing: technical findings and scorecards
- AI: business/opportunity analysis
- Proposals: structured proposal documents
- Outreach: drafts, approval, delivery and suppression
- CRM: lifecycle status and activities

## Workflow

Discovery/import -> crawl -> audit -> AI analysis -> lead score -> proposal draft -> human approval -> email draft -> human approval -> send -> CRM activity.

## Theme

Use the React starter kit's theme provider and `dark` class strategy. Tailwind semantic tokens (`bg-background`, `bg-card`, `text-foreground`, `border`) should be used by pages so light/dark themes inherit consistently.
