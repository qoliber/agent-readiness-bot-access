# AI Readiness Audit: Bot access control

[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE.md) [![Packagist](https://img.shields.io/packagist/v/qoliber/agent-readiness-bot-access.svg)](https://packagist.org/packages/qoliber/agent-readiness-bot-access)

Adds the **Bot access control** group to the audit: whether robots.txt addresses AI crawlers, whether it declares Content Signals, and whether the site publishes a Web Bot Auth key directory. Its results appear in [Read the report](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/usage.md#read-the-report).

## Installation

```bash
composer require qoliber/agent-readiness-bot-access
bin/magento setup:upgrade
```

This package adds one group of checks to [`qoliber/agent-readiness-audit`](https://github.com/qoliber/agent-readiness-audit), which Composer installs with it. To install all five check groups at once, require [`qoliber/ai-readiness-audit`](https://github.com/qoliber/ai-readiness-audit) instead.

## Configuration

This module has no configuration fields. Who can run audits is set by a role permission: see [Configuration](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/configuration.md).

## Checks

| Check | Core or optional | What it looks for |
|---|---|---|
| AI bot rules | Core | A `User-agent: *` group, or groups for named AI crawlers such as GPTBot, ClaudeBot, OAI-SearchBot, PerplexityBot or Google-Extended, in `/robots.txt` |
| Content Signals | Core | `Content-Signal` lines in robots.txt that set `search`, `ai-input` and `ai-train` to `yes` or `no`. Valid and invalid lines together give a warning |
| Web Bot Auth | Optional | A JSON Web Key Set of public keys at `/.well-known/http-message-signatures-directory`, served as `application/http-message-signatures-directory+json`. No directory (HTTP 404 or 410) is informational; a key with private material needs attention |

## Verified by tests

- Unit tests: 25 tests in 2 classes. `VerdictMatrixTest` proves every check of this module three ways: it passes on a storefront that publishes what it looks for, needs attention on one that conclusively does not or serves an invalid document, and stays unverified when the storefront answers 503, 429 or 403 or times out.
- Playwright: `Test/Playwright/verdicts.json` declares what each check reports on the six test storefronts of the [audit package's suite](https://github.com/qoliber/agent-readiness-audit/tree/main/Test/Playwright), which runs every check through Magento's scanner and asserts each result exactly; the admin report tests confirm each result row.
- Real Magento storefront: the integration suite of [`qoliber/ai-readiness-suite`](https://github.com/qoliber/ai-readiness-suite) audits a Magento storefront running Qoliber's storefront modules ([Agent Readiness](https://github.com/qoliber/agent-readiness) with its Markdown and UCP companions, [Markdown Content](https://github.com/qoliber/markdown-content), [UCP](https://github.com/qoliber/ucp) and [UCP MCP](https://github.com/qoliber/ucp-mcp)), with robots.txt rules set in Magento's own configuration, and asserts that AI bot rules and Content Signals, from Magento's robots.txt alone, pass. With all of them enabled the storefront reaches Verified level 4, Agent-Integrated.

## Documentation

The full documentation lives in [qoliber/ai-readiness-audit](https://github.com/qoliber/ai-readiness-audit): [installation](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/installation.md), [configuration](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/configuration.md), [usage](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/usage.md), [troubleshooting](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/troubleshooting.md) and the [developer guide](https://github.com/qoliber/ai-readiness-audit/blob/main/docs/developer.md).

## Contributing

Issues and pull requests are welcome at [github.com/qoliber/agent-readiness-bot-access](https://github.com/qoliber/agent-readiness-bot-access). See [CONTRIBUTING.md](CONTRIBUTING.md); [AGENTS.md](AGENTS.md) has the same guidance for AI coding agents.

## Security

Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md), never in a public issue.

## License

[MIT](LICENSE.md) © Qoliber. Commercial support and custom work: [qoliber.com](https://qoliber.com).
