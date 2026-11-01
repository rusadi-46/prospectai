# Phase 8 Permissions

## Default-deny model

No permission is granted automatically. After migration, explicitly grant permission keys to selected users and workspace.

Example SQL (replace user_id/workspace_key with intended values):

```sql
INSERT INTO prospectai_user_permissions
(user_id, permission_id, workspace_key, granted_by, created_at, updated_at)
SELECT 1, id, 'internal', 1, NOW(), NOW()
FROM prospectai_permissions
WHERE permission_key IN ('workflow.view', 'workflow.manage', 'workflow.execute',
                         'workflow.review', 'workflow.approve', 'prompt.manage',
                         'budget.manage');
```

Do not grant every permission to ordinary users. Separate workflow author, operator, reviewer and budget administrator roles in your access policy.

## Security note

This implementation stores permission grants as direct user-permission rows. If the application already uses Spatie Permission or a custom RBAC, adapt `PermissionGate` to that system rather than maintaining duplicate role stores.
