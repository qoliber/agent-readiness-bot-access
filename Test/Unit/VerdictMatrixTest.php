<?php
/**
 * Qoliber Open Source Software
 *
 * @package   Qoliber_AgentReadinessBotAccess
 * @copyright Copyright (c) 2026 Qoliber (https://qoliber.com)
 * @license   MIT, see LICENSE.md
 */

declare(strict_types=1);

namespace Qoliber\AgentReadinessBotAccess\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qoliber\AgentReadinessAudit\Api\CheckDefinition;
use Qoliber\AgentReadinessAudit\Api\CheckGroupInterface;
use Qoliber\AgentReadinessAudit\Api\CheckResult;
use Qoliber\AgentReadinessAudit\Test\Unit\Fixture\FakeProbe;
use Qoliber\AgentReadinessBotAccess\Model\Checks;

/**
 * Every check in the group: PASS on positive evidence, FAIL on a conclusive negative answer, and
 * UNVERIFIED when the storefront could not be asked.
 */
class VerdictMatrixTest extends TestCase
{
    private const CHECKS = ['ai_bot_rules', 'content_signals', 'web_bot_auth'];
    /** Checks whose documented outcome for an absent document is not FAIL. */
    private const ABSENT = ['web_bot_auth' => CheckResult::INFORMATIONAL];

    public function testTheGroupDeclaresEachCheckOnce(): void
    {
        self::assertSame(self::CHECKS, array_map(
            static fn (CheckDefinition $definition): string => $definition->id,
            $this->group()->getChecks(),
        ));
        self::assertSame('Bot access control', $this->group()->getLabel());
    }

    #[DataProvider('verdicts')]
    public function testVerdict(string $check, string $fixture, string $expected): void
    {
        $probe = match ($fixture) {
            'published' => $this->published(),
            'absent' => $this->absent(),
            'invalid' => $this->invalid(),
            default => FakeProbe::unreachable(match ($fixture) {
                'unavailable' => FakeProbe::response(503),
                'rate limited' => FakeProbe::response(429),
                'blocked' => FakeProbe::response(403),
                'timed out' => FakeProbe::response(0, '', [], 'Request timed out.'),
            }),
        };

        self::assertSame($expected, $this->runCheck($check, $probe)->status, $check . ' on the ' . $fixture . ' storefront');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function verdicts(): iterable
    {
        foreach (self::CHECKS as $check) {
            yield $check . ' passes' => [$check, 'published', CheckResult::PASS];
            yield $check . ' without its document' => [$check, 'absent', self::ABSENT[$check] ?? CheckResult::FAIL];
            yield $check . ' fails on an invalid document' => [$check, 'invalid', CheckResult::FAIL];
            foreach (['unavailable', 'rate limited', 'blocked', 'timed out'] as $fixture) {
                yield $check . ' is unverified when ' . $fixture => [$check, $fixture, CheckResult::UNVERIFIED];
            }
        }
    }

    private function runCheck(string $check, FakeProbe $probe): CheckResult
    {
        foreach ($this->group()->getChecks() as $definition) {
            if ($definition->id === $check) {
                return ($definition->check)($probe);
            }
        }
        self::fail('Unknown check ' . $check);
    }

    private function group(): CheckGroupInterface
    {
        return new Checks();
    }

    private function absent(): FakeProbe
    {
        return (new FakeProbe())->on('/', status: 200, body: '<!doctype html><html><head><title>Shop</title></head><body>Shop</body></html>', headers: [
            'Content-Type' => 'text/html',
        ]);
    }

    private function published(): FakeProbe
    {
        return (new FakeProbe())
            ->on('/robots.txt', status: 200, headers: ['Content-Type' => 'text/plain'],
                body: "User-agent: GPTBot\nDisallow: /checkout/\n\nUser-agent: *\nContent-Signal: search=yes, ai-input=yes, ai-train=no\n")
            ->on('/.well-known/http-message-signatures-directory', FakeProbe::json(
                ['keys' => [['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs']]],
                'application/http-message-signatures-directory+json',
            ));
    }

    /** No crawler group, an unknown signal and a directory that leaks a private key. */
    private function invalid(): FakeProbe
    {
        return (new FakeProbe())
            ->on('/robots.txt', status: 200, headers: ['Content-Type' => 'text/plain'],
                body: "Disallow: /checkout/\nContent-Signal: ai-everything=maybe\n")
            ->on('/.well-known/http-message-signatures-directory', FakeProbe::json(
                ['keys' => [['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'QUJD', 'd' => 'c2VjcmV0']]],
                'application/http-message-signatures-directory+json',
            ));
    }
}
