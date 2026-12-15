# Working on this cash register

- Use the committed lockfiles. Deployment and CI target PHP 8.5; Laravel 13 serves Inertia 3 pages built with React 19 and MUI. Do not select APIs solely because the development machine has a newer PHP version.
- Use English for identifiers, Czech for UI labels, validation and notices. Maintain both `docs/cs` and `docs/en` for changes to a documented contract. Distinguish as-built behavior from the historical analysis.
- Check the route group, tenant binding and policy before changing an endpoint. Company context comes from an authenticated membership, not a request-supplied company ID. A hidden button does not authorize an action.
- Preserve exact whole-CZK gross amounts, VAT by rate, document idempotency per company, and the difference between displaying a QR and confirming payment. Do not move fiscal calculations into React.
- Use database tables for shared cache, locks, sessions and queues. Use fake transports, disposable test data and non-delivering mail for checks. Do not use live integrations, log credentials or store recovery codes, keys or receipt PDFs as test artifacts.
- Check a focused change first, then run `vendor/bin/pint --test`, `php artisan test`, `composer audit`, `npm run format:check`, `npm run lint`, `npm run typecheck`, `npm run test:unit`, `npm run build` and `npm run test:e2e`. Report skipped or blocked checks. Never relax access rules, mask warnings or skip tests to get a green result.
- Project skill sources are in `.ai/skills`. Regenerate managed guidance with `APP_ENV=local php artisan boost:update --no-discover --no-interaction`, then review the diff. Do not edit the generated framework rules by hand.
