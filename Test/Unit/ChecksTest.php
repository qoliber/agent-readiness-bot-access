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

use PHPUnit\Framework\TestCase;
use Qoliber\AgentReadinessAudit\Api\CheckResult;
use Qoliber\AgentReadinessAudit\Api\ProbeInterface;
use Qoliber\AgentReadinessAudit\Model\Response;
use Qoliber\AgentReadinessBotAccess\Model\Checks;

class ChecksTest extends TestCase
{
    public function testAnAbsentWebBotAuthDirectoryIsInformationalAndAnUnavailableOneUnverified(): void
    {
        $url = 'https://store.test/.well-known/http-message-signatures-directory';
        $probe = $this->createStub(ProbeInterface::class);
        $probe->method('get')->willReturn(
            new Response(404, '', $url),
            new Response(503, '', $url),
            new Response(200, '{"keys":[]}', $url, '', ['content-type' => 'application/json']),
        );
        $checks = new Checks();

        $missing = $checks->webBotAuth($probe);
        self::assertSame(CheckResult::INFORMATIONAL, $missing->status);
        self::assertTrue($missing->optional);
        self::assertSame(CheckResult::UNVERIFIED, $checks->webBotAuth($probe)->status, 'A 503 says nothing about the directory.');
        self::assertSame(CheckResult::FAIL, $checks->webBotAuth($probe)->status);
    }

    public function testWildcardPolicyAndMixedContentSignalsAreReportedSeparately(): void
    {
        $probe = $this->createStub(ProbeInterface::class);
        $probe->method('get')->willReturn(new Response(
            200,
            "User-agent: *\nDisallow: /checkout/\nContent-Signal: search=yes, ai-train=no\nContent-Signal: ai-input=maybe\n",
            '',
        ));
        $checks = new Checks();

        self::assertSame(CheckResult::PASS, $checks->botRules($probe)->status);
        self::assertSame(CheckResult::WARNING, $checks->contentSignals($probe)->status);
    }

    public function testSignatureDirectoryFailsIfAKeyAdvertisesPrivateMaterial(): void
    {
        $probe = $this->createStub(ProbeInterface::class);
        $headers = ['content-type' => 'application/http-message-signatures-directory+json'];
        $probe->method('get')->willReturn(
            new Response(200, '{"keys":[{"kty":"OKP","crv":"Ed25519","x":"QUJD"}]}', '', '', $headers),
            new Response(200, '{"keys":[{"kty":"OKP","crv":"Ed25519","x":"QUJD","d":"REVG"}]}', '', '', $headers),
        );
        $checks = new Checks();

        self::assertSame(CheckResult::PASS, $checks->webBotAuth($probe)->status);
        self::assertSame(CheckResult::FAIL, $checks->webBotAuth($probe)->status);
    }
}
