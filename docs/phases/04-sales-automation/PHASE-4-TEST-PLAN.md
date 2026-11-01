# Phase 4 Test Plan

1. Migration up/down against a disposable PostgreSQL database.
2. Verify workspace isolation for campaign, recipient, message and reply reads/writes.
3. Campaign creation must not send mail.
4. Adding leads creates `draft` messages only.
5. Approval endpoint must reject messages outside campaign/workspace.
6. Approval endpoint queues only one message and records approved_by/approved_at.
7. Sender rejects draft, rejected, sent, sending, paused campaign, replied recipient and suppressed email.
8. Mail fake confirms approved eligible message sends once and updates recipient step.
9. Transport exception marks message failed and does not auto-retry.
10. Reply classification tests include unsubscribe, interested, not interested, question, out of office and unknown.
11. Unsubscribe creates suppression and stops recipient.
12. Next sequence step cannot be drafted before delay or after reply/opt-out.
13. `npm run build`; manually verify campaign list, campaign details, review and reply forms.
