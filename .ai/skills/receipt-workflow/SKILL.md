---
name: receipt-workflow
description: Change or review receipt issuance, payment confirmation, EET submission, QR, PDF, storno or export behavior in this cash register.
---

1. Find the route in `routes/web.php`. Trace the middleware, authorization, controller, action, persisted fields, job/transport, then the page or download. Read the corresponding flow in `docs/en/process-flows.md` or `docs/cs/process-flows.md`; code and tests take precedence over a historical design.
2. Before editing, identify the actor/company, request contract, allowed state transition and side effects. Keep preview separate from issuance, QR presentation separate from payment confirmation, and idempotent repeats separate from new sales. Do not change fiscal amounts, payment codes, 2FA or role policy without an explicit decision.
3. Use the existing PHPUnit company fixtures and fake EET transport. Cover the changed business decision and a relevant denial or failure; assert persistent state and whether a submission was sent, rather than only the response status. If dispatch changes, exercise the database worker, not just synchronous tests.
4. Run `php artisan test --filter=DocumentFlowTest` and the affected export/access/receipt suite. For UI changes also run the `inertia-screen` workflow. Update both editions of any changed flow or HTTP contract. Finish with the full checks in `AGENTS.md`.
