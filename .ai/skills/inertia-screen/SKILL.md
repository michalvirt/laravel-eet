---
name: inertia-screen
description: Refactor or add a Czech Inertia/React screen, extract a component, or change its forms, errors, request lifecycle or browser coverage.
---

1. Map the route/controller props and shared props from `HandleInertiaRequests` to `resources/js/Pages`. Identify which data belongs to the page form, which is derived and which comes from the server. Keep identifiers English and visible text Czech.
2. Keep the page in charge of submission, navigation and permissions supplied by the backend. Extract a feature component for a cohesive workflow (line editor, template selection, receipt sharing), not for each MUI control. Shared controls must preserve labels, keyboard access, errors and mobile layout.
3. Use Inertia for visits/forms and the existing same-origin helpers for JSON or files. Preserve CSRF, distinguish validation from network errors, cancel stale reads and never treat an error page as a PDF. Do not move tax logic or authorization to the client.
4. Assert user-observable behavior with a focused unit/component test and a Playwright flow when the change crosses the browser/server boundary. Use real labels/roles, deterministic fixtures and non-delivering integrations. Run `npm run test:unit`, `npm run typecheck`, `npm run lint`, `npm run format:check`, `npm run build` and `npm run test:e2e`.
5. Update the matching frontend/HTTP guides in `docs/cs` and `docs/en` if the page contract changed. Report what actually ran and any remaining failures.
