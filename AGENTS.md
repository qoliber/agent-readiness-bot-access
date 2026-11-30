# AGENTS.md

Guidance for AI coding agents and assistants working on this repository.

`qoliber/agent-readiness-bot-access` is one of the six packages of AI Readiness Audit, a Magento 2 / Mage-OS admin audit of what AI agents find on a store view. The documentation for all six lives in [qoliber/ai-readiness-audit](https://github.com/qoliber/ai-readiness-audit/tree/main/docs); read its [developer guide](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/developer.md) before changing code.

## Rules

- **The verdict rule.** A check returns PASS only on positive evidence, FAIL only on a conclusive negative answer (a 404, another 4xx, an invalid document), and UNVERIFIED for a timeout, a blocked or rate-limited request (401, 403, 407, 408, 425, 429, 451), a 5xx or discovery that could not be completed. Use `Response::inconclusive()`; never fail on an inconclusive response.
- Checks receive `Qoliber\AgentReadinessAudit\Api\ProbeInterface` and are declared with `CheckDefinition` in a `CheckGroupInterface`; the scanner owns their labels and scoring.
- Requests go through the probe only: never open your own HTTP connection, never leave the storefront's origin, never add a request outside the audit's time budget.
- PHP 8.3+, `declare(strict_types=1);`, `private readonly` constructor properties, no `final` classes. Each PHP file keeps the header block naming the MIT licence.
- Behaviour changes need an entry in `CHANGELOG.md` and, where users see them, in the docs repository.

## Tests

- `Test/Unit` runs from a Magento root with `vendor/bin/phpunit --bootstrap dev/tests/unit/framework/bootstrap.php vendor/qoliber/agent-readiness-bot-access/Test/Unit`.
- A check package's `Test/Unit/VerdictMatrixTest.php` must prove every check passing, failing and unverified (503, 429, 403, timeout); add your fixtures there when you add or change a check. `Qoliber\AgentReadinessAudit\Test\Unit\Fixture\FakeProbe` answers from fixtures.
- A check package's `Test/Playwright/verdicts.json` declares each check's result on the audit suite's test storefronts (`complete`, `partial`, `empty`, `incomplete`, `slow`); the suite in `qoliber/agent-readiness-audit` asserts it. Update it with any change to what a check reports.
- The audit package's Playwright suite changes the database it runs on: run it only on a test installation named by `AUDIT_QA_DATABASE`.
