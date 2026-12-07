<?php

declare(strict_types=1);

namespace App\Services\Accounts;

interface SocialOAuthClientInterface
{
    /** @return array{url:string,code_verifier:string} */
    public function authorizationRequest(string $provider, string $state, string $nonce): array;

    /** @return array{subject:string,email_verified:bool|null} */
    public function resolveIdentity(string $provider, string $code, string $codeVerifier, string $nonce): array;
}
