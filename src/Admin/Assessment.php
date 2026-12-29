<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Admin;

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Security\SecurityNegotiator;
use Sritterkh\WordPressOidcAuthentication\Configuration\Provider;
use Sritterkh\WordPressOidcAuthentication\Environment\RelyingPartyFactory;

\defined('ABSPATH') || exit;

/**
 * Connects to a provider (discovery, metadata validation) and assesses the resulting configuration for the settings
 * page.
 */
final class Assessment
{
    public function __construct(private readonly RelyingPartyFactory $relyingParties) {}

    /**
     * @return array{ok: bool, error: string|null, grade: string|null, score: int|null, severity: string|null, negotiated: array<string, mixed>|null, findings: list<array{rating: string, severity: string, message: string, recommendation: string|null, reference: string|null}>, endpoints: array<string, string|null>, jwks: string|null}
     */
    public function assess(Provider $provider): array
    {
        $result = ['ok' => false, 'error' => null, 'grade' => null, 'score' => null, 'severity' => null, 'negotiated' => null, 'findings' => [], 'endpoints' => [], 'jwks' => null];
        try {
            $relyingParty = $this->relyingParties->create($provider);
            $metadata = $relyingParty->oauth->metadata();
            $providerMetadata = $relyingParty->providerMetadata();
            $result['endpoints'] = [
                'issuer' => $metadata->issuer,
                'authorization' => $metadata->authorizationEndpoint(),
                'token' => $metadata->tokenEndpoint(),
                'pushed_authorization_request' => $metadata->pushedAuthorizationRequestEndpoint(),
                'userinfo' => $providerMetadata->userInfoEndpoint(),
                'end_session' => $providerMetadata->endSessionEndpoint(),
                'jwks' => $metadata->jwksUri(),
            ];
            $result['negotiated'] = new SecurityNegotiator($this->relyingParties->environment())->negotiate($relyingParty->oauth->configuration(), $metadata)->describe();
            $report = $relyingParty->assessSecurity();
            $result['grade'] = $report->grade();
            $result['score'] = $report->score;
            $result['severity'] = self::severity($report->rating->value);
            foreach ($report->findings as $finding) {
                $result['findings'][] = FindingTexts::of($finding) + ['severity' => self::severity($finding->rating->value), 'reference' => $finding->reference];
            }
            $jwks = $relyingParty->publicJwks();
            $result['jwks'] = ($jwks['keys'] ?? []) !== [] ? json_encode($jwks, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) : null;
            $result['ok'] = true;
        } catch (OAuthException $exception) {
            $result['error'] = $exception->getMessage();
        }

        return $result;
    }

    private static function severity(string $rating): string
    {
        return match ($rating) {
            'excellent', 'good' => 'success',
            'acceptable' => 'info',
            'weak' => 'warning',
            default => 'error',
        };
    }
}
