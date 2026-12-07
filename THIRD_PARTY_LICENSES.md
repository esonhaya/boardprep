# Third-party runtime dependencies

The social authentication integration uses Composer-managed libraries. The
release archive includes `composer.json`, `composer.lock`, the complete runtime
`vendor/` tree, and each package's license file.

| Package | Locked version | License | License file in release |
|---|---:|---|---|
| `league/oauth2-client` | 2.9.1 | MIT | `vendor/league/oauth2-client/LICENSE` |
| `firebase/php-jwt` | 7.2.2 | BSD-3-Clause | `vendor/firebase/php-jwt/LICENSE` |
| `guzzlehttp/guzzle` | 8.6.4 | MIT | `vendor/guzzlehttp/guzzle/LICENSE` |
| `guzzlehttp/promises` | 3.2.0 | MIT | `vendor/guzzlehttp/promises/LICENSE` |
| `guzzlehttp/psr7` | 3.6.1 | MIT | `vendor/guzzlehttp/psr7/LICENSE` |
| `psr/http-client` | 1.0.3 | MIT | `vendor/psr/http-client/LICENSE` |
| `psr/http-factory` | 1.1.0 | MIT | `vendor/psr/http-factory/LICENSE` |
| `psr/http-message` | 2.0 | MIT | `vendor/psr/http-message/LICENSE` |
| `symfony/deprecation-contracts` | 3.8.1 | MIT | `vendor/symfony/deprecation-contracts/LICENSE` |
| `symfony/polyfill-php80` | 1.43.0 | MIT | `vendor/symfony/polyfill-php80/LICENSE` |
| `symfony/polyfill-php82` | 1.43.0 | MIT | `vendor/symfony/polyfill-php82/LICENSE` |

The direct packages are `league/oauth2-client` and `firebase/php-jwt`; the
remaining packages are locked transitive dependencies. The OAuth client 2.9.1
release added Guzzle 8 compatibility. The JWT library provides OIDC token
signature verification and key-set parsing; application-specific issuer,
audience, nonce, expiry, and verified-email checks remain in BoardPrep.
BoardPrep does not implement cryptographic primitives. The Composer platform
is pinned to PHP 8.1 for dependency resolution and the runtime constraint is
PHP `^8.1`.

Review the included license texts and `composer.lock` whenever dependencies are
updated. Do not replace the lockfile with unpinned dependency ranges in a
release package.
