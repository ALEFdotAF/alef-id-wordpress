# Test and verification evidence

## Scope and journeys

The assignment supplied the acceptance requirements directly; no external plan file was used. The implemented journeys are: an administrator securely configures the plugin; a visitor signs in with a new or linked identity; an existing user explicitly links an ALEF identity; a user logs out; an operator installs a clean release ZIP and reviews redacted status.

## TDD evidence

The initial tests were run before production classes existed:

```text
PHPUnit 11.5.58 / PHP 8.4.26
Tests: 26, Assertions: 0, Errors: 26
Cause: intended production classes not found (valid RED)
```

After the initial implementation:

```text
OK (26 tests, 72 assertions)
```

Authentication was separately driven RED with seven tests against missing `Authentication`, then verified:

```text
OK (7 tests, 28 assertions)
```

The expanded local suite, including admin, bootstrap, logout, and transport regression cases:

```text
OK (44 tests, 129 assertions)
```

After the security and language fixes:

```text
OK (59 tests, 188 assertions)
```

Final command results and any later totals are reported in the delivery handoff.

## Guarantees

| Area | Executable coverage | Type |
| --- | --- | --- |
| Secret encryption, authentication tag tampering, wrong/missing/malformed keys | `tests/Security/SecretStoreTest.php` | unit/security |
| One-time state, browser binding, rotation of a previous flow, expired-state deletion, atomic-delete race rejection, invalid state | `tests/Security/StateStoreTest.php` | security |
| Non-autoloaded defaults, capability checks, exact callback, encrypted settings, scopes | `tests/Unit/SettingsTest.php` | unit/security |
| Issuer+subject mapping, no duplicate links, verified/unused registration email, approved-scope sync | `tests/Unit/AccountRepositoryTest.php` | unit/security |
| PKCE flow orchestration, fresh-password linking, no email merge, registration control, token non-persistence | `tests/Security/AuthenticationTest.php` | security |
| Escaped branded forms, explicit confirmation, login-form nesting prevention | `tests/Unit/ButtonTest.php` | unit |
| Capability-protected/redacted admin page | `tests/Security/AdminTest.php` | security |
| Opt-in bounded event-only diagnostics | `tests/Security/DiagnosticsTest.php` | security |
| Bounded WordPress HTTP, flattened PSR-7 headers, HTTPS-only provider URLs, no redirects, TLS verification, sanitized errors | `tests/Unit/WordPressHttpClientTest.php` | unit/security |
| Five-language resolution, owner/user choice, English fallback, RTL Pashto rendering | `tests/Unit/LanguageTest.php`, `tests/Unit/ButtonTest.php` | unit |
| SDK client fails closed when decryption fails | `tests/Unit/ClientFactoryTest.php` | security |
| Shortcode/block and real entry-point registration | `tests/Unit/PluginTest.php`, `tests/Unit/BootstrapTest.php` | unit |
| Clean installable release | `bin/verify-package.php` | package |

## Separate integration and acceptance gates

- WordPress integration: `composer test:wordpress` with `WP_TESTS_DIR`. **NOT RUN**; no WordPress test library/database is installed.
- Live acceptance against a deployed ALEF ID environment: **NOT RUN**.
- `composer test:coverage` executed all 44 tests/129 assertions but exited 1 with `No code coverage driver available`. Xdebug/PCOV is unavailable, so no numeric coverage percentage is claimed.

These are intentional environment gaps, not passing tests. The package verifier uses isolated WordPress API test doubles and does not replace a real WordPress integration run.
