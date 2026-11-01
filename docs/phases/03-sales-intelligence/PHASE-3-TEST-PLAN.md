# Phase 3 Test Plan

1. Run migrations against a disposable PostgreSQL test database.
2. Assert one deal per lead/workspace; test two workspace keys do not leak.
3. Assert unauthorized workspace cannot view or mutate a deal.
4. Test all stage transitions and probability defaults.
5. Verify weighted forecast excludes won/lost deals.
6. Verify proposal line item subtotal, discount cap, tax, and total server-side.
7. Verify proposal creation is draft and never dispatches email.
8. Verify invalid proposal status transitions return 422.
9. Verify print route requires auth and matching workspace.
10. Run `npm run build` and manually test Pipeline, Services, Proposal Builder, Print view.
