<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use League\OAuth2\Client\Provider\GenericProvider;

/** Google is OpenID Connect; remove the legacy OAuth approval_prompt parameter. */
final class GoogleOAuthProvider extends GenericProvider
{
    protected function getAuthorizationParameters(array $options)
    {
        $parameters = parent::getAuthorizationParameters($options);
        unset($parameters['approval_prompt']);
        return $parameters;
    }
}
