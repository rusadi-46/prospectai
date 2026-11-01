# Phase 9 Frontend Integration

## Shared layout

The package includes `resources/js/layouts/prospectai-layout.tsx`. If your Laravel starter kit uses a global authenticated layout, either:

1. Use this layout directly for ProspectAI pages, or
2. Move its sidebar/header into your existing layout and replace page wrappers with that layout.

## Inertia page resolution

Ensure your `resources/js/app.tsx` resolver can find:

- `./Pages/ProspectAI/Dashboard.tsx`
- `./Pages/ProspectAI/Intelligence.tsx`
- `./Pages/ProspectAI/Workflows.tsx`
- `./Pages/ProspectAI/Approvals.tsx`
- `./Pages/ProspectAI/Governance.tsx`
- `./Pages/ProspectAI/Prompts.tsx`

The standard Vite glob resolver (`import.meta.glob('./Pages/**/*.tsx')`) should discover these automatically.

## Navigation

Routes are grouped under `/app` to avoid collision with existing Phase 3/4 routes. Add a link to `/app` from your existing authenticated navigation if desired.

## Backend authority

Do not rely on hiding buttons as a security control. Controllers call `PermissionGate` on every page request, and the Phase 8 action endpoints continue to enforce permissions.
