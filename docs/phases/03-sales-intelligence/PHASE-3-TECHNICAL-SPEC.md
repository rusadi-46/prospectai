# Phase 3 Technical Specification

## Objective

Turn ProspectAI's lead and intelligence records into a managed sales process: deal stages, weighted forecast, reusable services, proposals, and sales activities.

## Domain boundaries

- `Domain/Sales/Models`: SalesDeal, ServiceCatalogItem, SalesTask.
- `Domain/Sales/Services`: workspace resolution, forecast calculation, proposal pricing.
- `SalesPipelineController`: pipeline and sales activity endpoints.
- `ServiceCatalogController`: workspace-scoped catalog CRUD.
- `SalesProposalController`: draft proposal builder, print view, explicit status transitions.

## Data model

- `sales_deals`: one deal per lead/workspace, current pipeline stage, amount, probability, expected close, owner.
- `service_catalog`: reusable services and default price per workspace.
- `sales_tasks`: reminders and follow-up tasks.
- `proposals`: existing MVP table extended with workspace, pricing breakdown, validity, scope, timeline, and status timestamps.
- `proposal_items`: existing MVP table extended with optional service catalog reference.
- `crm_activities`: existing activity timeline reused.

## Pipeline

Stages and default probabilities:

- qualified: 10%
- discovery: 25%
- proposal: 50%
- negotiation: 75%
- won: 100%
- lost: 0%

Weighted forecast = sum(open deal value × probability / 100). It is a planning estimate, not recognized revenue.

## Proposal pricing

Subtotal = sum(quantity × unit price).
Discount is capped at subtotal.
Tax = (subtotal − discount) × tax rate.
Total = subtotal − discount + tax.

Server-side pricing is authoritative; browser totals are only a preview. Proposal starts as `draft`. Status transitions are explicit and constrained. No email is sent from this module.

## Workspace isolation

All Phase 3 queries are scoped to `workspace_key`. Workspace resolution uses `user.current_workspace_key` when available, otherwise `prospectai-sales.default_workspace`. This is a compatibility boundary, not a complete tenant architecture. Production SaaS requires tenant membership, policies, per-tenant authorization, and isolation tests.

## Security / operations

- Auth middleware on all routes.
- Workspace ownership checked before mutation or rendering.
- Request validation on all user-controlled values.
- Proposal print view is authenticated.
- No arbitrary file upload or remote URL fetching.
- No external email send.
- Add role/policy authorization before enabling multiple staff roles.
