# ProspectAI Phase 2 — Intelligence Engine

## Product decision

- Operating mode: hybrid. The first deployment is a single internal workspace (`workspace_key=internal`).
- Future direction: multiple organizations/tenants, but Phase 2 does **not** claim production multi-tenancy. Phase 5 must add tenant ownership, policies, tenant-scoped queries, roles, billing, and isolation tests.
- Email policy: approval remains mandatory. Phase 2 does not add a campaign sender or bypass the existing `ApprovedEmailSender` approval/suppression checks.

## Goals

1. Turn a successful website crawl into structured technology fingerprints.
2. Create a repeatable, explainable technical/content audit.
3. Map observed evidence to service opportunities (SEO/GEO, website improvement, maintenance, analytics, chatbot).
4. Keep long-running tasks on Redis queues and expose the results in an Inertia page.
5. Make Lighthouse an optional local capability; the default is disabled so ordinary builds and crawls do not depend on external font or audit services.

## Data flow

```text
Lead with public website URL
  -> CrawlLeadJob (crawling queue)
  -> SafeWebsiteCrawler (same-origin pages, response size/time limits)
  -> CrawlRun + CrawlPage + technology_signals
  -> AuditLeadJob (auditing queue)
  -> RunIntelligencePipelineJob (intelligence queue)
       -> TechnologyDetector -> lead_technology_profiles
       -> AdvancedWebsiteAuditService -> website_audits + audit_findings
       -> OpportunityRecommendationService -> opportunity_recommendations
       -> optional RunLighthouseAuditJob (auditing queue)
  -> /intelligence (React + Inertia)
```

`CrawlLeadJob` dispatches an ordered Laravel Bus chain so the Phase 1 audit completes before Phase 2 recommendations are generated. The Phase 2 pipeline reuses the audit for that crawl run and only creates a Phase 2 audit if no audit exists.

## Laravel 13 structure

```text
app/
  Domain/
    Crawling/
      Jobs/CrawlLeadJob.php                 # ordered pipeline hand-off
      Models/CrawlPage.php                  # technology_signals cast
      Services/SafeWebsiteCrawler.php       # stores technology fingerprints
    Intelligence/
      Jobs/RunIntelligencePipelineJob.php
      Jobs/RunLighthouseAuditJob.php
      Models/
        LeadTechnologyProfile.php
        LighthouseReport.php
        OpportunityRecommendation.php
        CompetitorSite.php
        CompetitorSnapshot.php
      Services/
        TechnologyDetector.php
        AdvancedWebsiteAuditService.php
        OpportunityRecommendationService.php
  Http/Controllers/IntelligenceController.php
config/prospectai-intelligence.php
database/migrations/*extend_prospectai_intelligence.php
resources/js/pages/Intelligence/Index.tsx
routes/phase2.php
```

## Database additions

- `leads.workspace_key`: internal workspace partition key; all existing leads migrate to `internal`.
- `crawl_pages.technology_signals`: JSONB evidence detected from fetched HTML.
- `lead_technology_profiles`: aggregated CMS, framework, analytics, and marketing tool signals plus confidence/evidence.
- `lighthouse_reports`: per-lead mobile/desktop category scores and selected Core Web Vitals metrics.
- `opportunity_recommendations`: explainable service recommendation, score, priority, evidence, and workflow status.
- `competitor_sites` and `competitor_snapshots`: reserved storage foundation for competitor tracking. Automated competitor discovery/capture is a Phase 2B follow-up and is not exposed as complete in this package.

## Detection coverage

The initial fingerprint rules identify common signals for WordPress, Shopify, Wix, Squarespace, Webflow, Next.js, Nuxt, React, Vue, Laravel, Angular, Google Analytics/Tag Manager, Meta Pixel, Hotjar, HubSpot, Intercom, Crisp, and Tawk.to. These are heuristic HTML fingerprints, not proof of the complete production stack. A missing signal must be shown as "not detected", never "not installed".

## Audit coverage

The rules-based audit checks HTTP status, page title, meta description, H1 presence/duplication, canonical URL, image alt attributes, and low visible text volume. It is a lead qualification signal, not a replacement for a full browser-based accessibility, rendering, security, or Lighthouse assessment. Scores are heuristic and must be presented with findings/evidence.

## Opportunity mapping

Rules map evidence to likely service areas. Every recommendation carries a reason, evidence payload, score, and priority. It is a sales hypothesis, not an assertion that the business needs the service. A human should validate before outreach. Provider-backed AI enrichment can be added behind the existing `BusinessAnalysisManager` in a subsequent iteration.

## Queue topology

Recommended local worker:

```bash
php artisan queue:work redis --queue=crawling,auditing,intelligence,default --tries=2 --timeout=360
```

For separate workers, use one worker per queue and tune concurrency. Horizon is optional; Redis queue workers are sufficient for local validation.

## Lighthouse (optional)

- Disabled by default: `PROSPECTAI_LIGHTHOUSE_ENABLED=false`.
- Install in the project: `npm install --save-dev lighthouse`.
- Set `PROSPECTAI_LIGHTHOUSE_BINARY` to the absolute path of `node_modules/.bin/lighthouse`.
- Run Chrome as a dedicated unprivileged user with sandbox enabled. Do not expose this job to arbitrary anonymous URLs. For production, run browser audits in a restricted container/network namespace with outbound allow-listing and deny private/link-local/metadata IP ranges, including redirect destinations.
- The current optional job executes a locally installed CLI and stores the raw JSON under Laravel's private local storage. Do not serve this raw report publicly without authorization.

## Security boundaries

- Crawling must only target public HTTP/HTTPS websites with permission/legitimate interest.
- Existing crawler validates public DNS answers, restricts same-origin page discovery, limits response bytes, and disables automatic HTTP redirects. This is a baseline, not a complete SSRF guarantee; DNS rebinding, redirect validation, IPv6 edge cases, unusual ports, and network egress controls need a dedicated hardening pass before production.
- The optional Lighthouse browser process is more powerful than the HTML crawler; keep it disabled until isolated.
- Do not crawl login-protected pages, private intranets, admin panels, or pages requiring bypassing access controls.
- Store only business contact data necessary for legitimate outreach. Respect privacy, opt-outs, suppression lists, and applicable Indonesian and destination-country requirements.
- Email sending remains a separate approved action; no job in Phase 2 sends email.

## Acceptance criteria

1. Existing Phase 1 migrations/data remain intact; Phase 2 migration is additive.
2. A crawl creates pages with JSONB technology signals.
3. The ordered queue chain creates/updates a technology profile, audit findings, and opportunity recommendations.
4. `/intelligence` only lists the active workspace's leads and provides a manual re-run action.
5. Lighthouse stays disabled unless explicitly configured with a local binary.
6. `php artisan route:list`, `php artisan migrate`, PHP lint, `npm run build`, and feature tests pass on the target Laravel 13 starter-kit install.
7. Existing outreach still requires approval and suppression checks.
