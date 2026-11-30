<?php
/**
 * Qoliber Open Source Software
 *
 * @package   Qoliber_AgentReadinessBotAccess
 * @copyright Copyright (c) 2026 Qoliber (https://qoliber.com)
 * @license   MIT, see LICENSE.md
 */

declare(strict_types=1);

namespace Qoliber\AgentReadinessBotAccess\Model;

use Qoliber\AgentReadinessAudit\Api\CheckDefinition;
use Qoliber\AgentReadinessAudit\Api\CheckGroupInterface;
use Qoliber\AgentReadinessAudit\Api\CheckResult;
use Qoliber\AgentReadinessAudit\Api\ProbeInterface;

class Checks implements CheckGroupInterface
{
    private const AI_AGENTS = [
        'amazonbot', 'anthropic-ai', 'applebot-extended', 'bytespider', 'ccbot', 'chatgpt-user',
        'claude-searchbot', 'claude-user', 'claudebot', 'cohere-ai', 'duckassistbot', 'google-extended',
        'googleother', 'gptbot', 'meta-externalagent', 'meta-externalfetcher', 'oai-searchbot',
        'perplexity-user', 'perplexitybot', 'youbot',
    ];
    private const SIGNALS = ['ai-input', 'ai-train', 'search'];
    private const SIGNATURE_PATH = '/.well-known/http-message-signatures-directory';
    private const SIGNATURE_TYPE = 'application/http-message-signatures-directory+json';

    public function getLabel(): string
    {
        return 'Bot access control';
    }

    public function getChecks(): array
    {
        return [
            new CheckDefinition('ai_bot_rules', 'AI bot rules', false, $this->botRules(...)),
            new CheckDefinition('content_signals', 'Content Signals', false, $this->contentSignals(...)),
            new CheckDefinition('web_bot_auth', 'Web Bot Auth', true, $this->webBotAuth(...)),
        ];
    }

    public function botRules(ProbeInterface $probe): CheckResult
    {
        $label = 'AI bot rules';
        $recommendation = 'Publish deliberate wildcard or AI-specific User-agent directives in robots.txt.';
        $robots = $probe->get('/robots.txt');
        if ($robots->inconclusive()) {
            return new CheckResult($label, CheckResult::UNVERIFIED, 'The robots.txt request could not be verified.', false, [$robots->reason()], $recommendation);
        }

        $agents = $robots->ok() ? $this->directiveValues($robots->body, 'User-agent') : [];
        $agents = array_unique(array_map('strtolower', $agents));
        $recognized = array_values(array_intersect(self::AI_AGENTS, $agents));
        if ($recognized !== []) {
            $evidence = ['Explicit crawler groups found for: ' . implode(', ', $recognized) . '.'];
            if (in_array('*', $agents, true)) {
                $evidence[] = 'A wildcard group covers crawlers without a matching specific group.';
            }
            return new CheckResult($label, CheckResult::PASS, 'robots.txt includes AI crawler-specific groups.', false, $evidence);
        }

        if (in_array('*', $agents, true)) {
            return new CheckResult($label, CheckResult::PASS, 'Wildcard robots.txt rules cover AI crawlers.', false, ['No recognized AI crawler has a dedicated group.']);
        }

        return new CheckResult($label, CheckResult::FAIL, 'No wildcard or recognized AI crawler group was found.', false, [], $recommendation);
    }

    public function contentSignals(ProbeInterface $probe): CheckResult
    {
        $label = 'Content Signals';
        $recommendation = 'Declare your chosen search, ai-input and ai-train preferences with valid Content-Signal directives in robots.txt.';
        $robots = $probe->get('/robots.txt');
        if ($robots->inconclusive()) {
            return new CheckResult($label, CheckResult::UNVERIFIED, 'The robots.txt request could not be verified.', false, [$robots->reason()], $recommendation);
        }

        $lines = $robots->ok() ? $this->directiveValues($robots->body, 'Content-Signal') : [];
        if ($lines === []) {
            return new CheckResult($label, CheckResult::FAIL, 'No Content-Signal directive was found in robots.txt.', false, [], $recommendation);
        }

        $valid = [];
        $invalid = false;
        foreach ($lines as $line) {
            $values = [];
            foreach (explode(',', strtolower($line)) as $signal) {
                if (preg_match('/^\s*([a-z-]+)\s*=\s*(yes|no)\s*$/D', $signal, $match) !== 1
                    || !in_array($match[1], self::SIGNALS, true)
                    || isset($values[$match[1]])
                ) {
                    $invalid = true;
                    continue 2;
                }
                $values[$match[1]] = $match[1] . '=' . $match[2];
            }
            $valid[] = implode(', ', $values);
        }

        $evidence = array_map(static fn (string $value): string => 'Content-Signal: ' . $value, array_slice(array_unique($valid), 0, 6));
        if ($valid === []) {
            return new CheckResult($label, CheckResult::FAIL, 'Content-Signal directives were present but invalid.', false, [], $recommendation);
        }
        if ($invalid) {
            return new CheckResult($label, CheckResult::WARNING, 'robots.txt contains valid and invalid Content-Signal directives.', false, $evidence, $recommendation);
        }

        return new CheckResult($label, CheckResult::PASS, 'robots.txt declares valid Content Signals.', false, $evidence);
    }

    public function webBotAuth(ProbeInterface $probe): CheckResult
    {
        $label = 'Web Bot Auth';
        $recommendation = 'If the site operates a signing bot, publish its public verification key directory at ' . self::SIGNATURE_PATH . '.';
        $response = $probe->get(self::SIGNATURE_PATH, ['Accept' => self::SIGNATURE_TYPE . ', application/json']);
        if ($response->inconclusive()) {
            return new CheckResult($label, CheckResult::UNVERIFIED, 'The public signing-key directory could not be verified.', true, [$response->reason()], $recommendation);
        }
        $evidence = ['The directory request returned HTTP ' . $response->status . '.'];
        if (in_array($response->status, [404, 410], true)) {
            return new CheckResult(
                $label,
                CheckResult::INFORMATIONAL,
                'No public signing-key directory was found.',
                true,
                $evidence,
                $recommendation,
            );
        }
        if (!$response->ok()) {
            return new CheckResult($label, CheckResult::FAIL, 'The public signing-key directory was inaccessible.', true, $evidence, $recommendation);
        }

        $keys = $response->json()['keys'] ?? null;
        if (!is_array($keys) || !array_is_list($keys) || $keys === []) {
            return new CheckResult($label, CheckResult::FAIL, 'The directory lacks a nonempty JWK Set.', true, $evidence, $recommendation);
        }

        foreach ($keys as $key) {
            if (!is_array($key) || !$this->publicKey($key)) {
                return new CheckResult($label, CheckResult::FAIL, 'The directory contains an unusable or nonpublic key entry.', true, $evidence, $recommendation);
            }
        }
        $evidence[] = count($keys) . ' public key entry or entries have the expected public parameters.';

        $mediaType = strtolower(trim(explode(';', $response->header('Content-Type'), 2)[0]));
        if ($mediaType !== self::SIGNATURE_TYPE) {
            return new CheckResult($label, CheckResult::WARNING, 'A public JWK Set was found with an unexpected directory media type.', true, $evidence, $recommendation);
        }

        return new CheckResult($label, CheckResult::PASS, 'A Web Bot Auth public signing-key directory is available.', true, $evidence);
    }

    private function directiveValues(string $robots, string $name): array
    {
        $robots = preg_replace('/^\xEF\xBB\xBF/', '', $robots) ?? $robots;
        preg_match_all('/^[\t ]*' . preg_quote($name, '/') . '[\t ]*:[\t ]*([^#\r\n]*)/mi', $robots, $matches);
        return array_map('trim', $matches[1]);
    }

    private function publicKey(array $key): bool
    {
        if (array_intersect(['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'k'], array_keys($key)) !== []) {
            return false;
        }
        $members = match ($key['kty'] ?? null) {
            'RSA' => ['n', 'e'],
            'EC' => ['crv', 'x', 'y'],
            'OKP' => ['crv', 'x'],
            default => [],
        };
        if ($members === []) {
            return false;
        }
        foreach ($members as $member) {
            if (!is_string($key[$member] ?? null) || preg_match('/^[A-Za-z0-9_-]+$/D', $key[$member]) !== 1) {
                return false;
            }
        }

        return true;
    }
}
