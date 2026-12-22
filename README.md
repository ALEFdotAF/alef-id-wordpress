# ALEF ID WordPress Plugin — `alef-id-login` (0.1.0)

**Package:** `alef-id-login` · **Version:** `0.1.0` · **Runtime:** WordPress 6.4+, PHP 8.2+ · **License:** MIT

> **Status:** Local source and unit-test deliverable. Live ALEF ID interoperability, OIDC certification, and public package-registry publication are not claimed; see the verification and live-integration sections below.

## Package details

| Field | Value |
| --- | --- |
| Package | `alef-id-login` |
| Version | `0.1.0` |
| Runtime | WordPress 6.4+, PHP 8.2+ |
| Product | ALEF ID OAuth 2.0 / OpenID Connect |
| Repository | `https://github.com/ALEFdotAF/alef-id-wordpress` |
| Brand and login elements | [`BRAND.md`](BRAND.md) |
| License | MIT |

## Contents

- [Requirements](#requirements)
- [Install the release ZIP](#install-the-release-zip)
  - [Source/development installation](#sourcedevelopment-installation)
- [Configure ALEF ID](#configure-alef-id)
  - [Settings](#settings)
- [Sign-in and account safety](#sign-in-and-account-safety)
  - [Explicitly link an existing account](#explicitly-link-an-existing-account)
  - [Logout](#logout)
- [Login element design](#login-element-design)
- [Customization and translations](#customization-and-translations)
- [Tests, build, and package verification](#tests-build-and-package-verification)
- [Upgrade](#upgrade)
- [Security and limitations](#security-and-limitations)

## Requirements

- WordPress 6.4 or later.
- PHP 8.2 or later with JSON and OpenSSL.
- HTTPS for WordPress, the callback, and ALEF ID endpoints. The transaction cookie is always `Secure`, `HttpOnly`, and `SameSite=Lax`.
- An ALEF ID confidential client registered for the exact callback URIs below.
- A random 32-byte encryption key stored outside the database.

The release ZIP contains production Composer dependencies. Do not install the development source directory without installing dependencies; the plugin fails closed and shows an admin error if its autoloader is missing.

## Install the release ZIP

1. Download `build/alef-id-login-0.1.0.zip` from the verified build.
2. In WordPress, open **Plugins → Add New → Upload Plugin**, select the ZIP, and activate **ALEF ID Login**. A WP-CLI alternative is `wp plugin install alef-id-login-0.1.0.zip --activate`.
3. Generate a new key on the server without sharing it:

   ```bash
   php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
   ```

4. Add the generated value to `wp-config.php` before the “stop editing” line, or inject it through the server secret/environment manager:

   ```php
   define('ALEF_ID_LOGIN_ENCRYPTION_KEY', 'replace-with-the-generated-base64-key');
   ```

   The environment variable `ALEF_ID_LOGIN_ENCRYPTION_KEY` is also supported. A 64-character hexadecimal key is accepted. Do not store this key in the WordPress database, plugin files, diagnostics, or source control.
5. Open **Settings → ALEF ID Login**.

### Source/development installation

The normal Composer manifest requires the published `alef/alef-id-php` package at exactly `0.1.0`:

```bash
composer install --no-dev --classmap-authoritative
```

For local SDK development, clone `alef-id-php` next to this repository and use `composer.local.json`, which maps that requirement to `../alef-id-php`:

```bash
COMPOSER=composer.local.json composer install
composer test
```

The local manifest and lock file are never included in the release ZIP.

## Configure ALEF ID

Enter the issuer and client ID. Paste the client secret once; it is immediately encrypted with AES-256-GCM and the form always reloads blank. Leaving it blank preserves the existing encrypted value.

Register and retain the exact values shown by WordPress:

- Login redirect: `https://YOUR-SITE/wp-admin/admin-post.php?action=alef_id_callback`
- Post-logout redirect: `https://YOUR-SITE/wp-admin/admin-post.php?action=alef_id_logout_callback`

The redirect setting must exactly match the computed callback, including scheme, host, port, path, query, and trailing slash behavior. The SDK separately enforces its exact allowlists. Wildcards and attacker-controlled redirects are not supported.

If the external key is missing, malformed, changed, or cannot authenticate the ciphertext, sign-in is disabled. Diagnostics report only a boolean failure, never the key, plaintext secret, or ciphertext. To rotate the key, first configure the new external key and then re-enter the client secret so it is re-encrypted. Keep a secure backup of the current key until rotation is verified.

### Settings

- **Requested scopes:** defaults to `openid profile email`; `openid` is mandatory.
- **Automatic registration:** disabled by default. A new user is created only for an unlinked issuer/subject with a verified, valid, unused email and a non-administrator role.
- **Registration role:** defaults to Subscriber; Administrator is rejected.
- **Profile synchronization:** `profile` permits supported name/website fields. `email` permits email updates only when `email_verified` is strictly true and the email is not owned by another account.
- **Provider logout:** uses the SDK’s RP-initiated logout and a one-time state-verifying WordPress callback. Local logout still occurs if provider logout is unavailable.
- **Optional login redirect:** accepts only local WordPress URLs.
- **WordPress login form:** displays a nonce-protected branded link without nesting a form inside WordPress’s login form.
- **Redacted diagnostics:** opt-in; stores at most 20 event names and timestamps. Codes, tokens, claims, secrets, email addresses, and IP addresses are not recorded.

## Sign-in and account safety

Use any of these placements:

```text
[alef_id_login]
[alef_id_login label="Continue with ALEF" class="my-login" redirect="/account"]
```

Or insert the **Continue with ALEF** Gutenberg block. The block is rendered on the server; no client secret or token reaches JavaScript.

The SDK creates state, nonce, and PKCE verifier values. WordPress stores the transaction server-side with autoload disabled, hashes the state for its option name, binds it to an opaque secure browser cookie, and atomically deletes the option when consumed. State cannot be replayed. Tokens are used only during the callback and are not persisted by the plugin.

### Explicitly link an existing account

An authenticated user must place `[alef_id_link]`, enter their current WordPress password, and check the explicit confirmation box. The callback must return in the same browser and same authenticated WordPress session. Only then is the verified issuer/subject stored in user metadata.

There is deliberately no email-only merge. If an unlinked ALEF identity has an email belonging to an existing WordPress account, automatic registration fails and the user must sign in and explicitly link. Accounts without a WordPress password cannot use this proof flow until they establish one.

### Logout

Use `[alef_id_logout]` for a nonce-protected logout button. Without provider logout it performs local WordPress logout. With provider logout it uses an exact post-logout callback and one-time state. Ordinary WordPress logout links remain local-only.

## Login element design

The shortcode, block and login-page link render the ALEF logo mark (inline SVG, no external asset) and follow the shared brand guide:

- **Signed out:** the branded **Continue with ALEF** button with the logo mark. The `alef_id_login_button_label` and `alef_id_login_button_classes` filters still customize the label and classes.
- **Signed in and linked:** when the current WordPress user is linked to ALEF ID (`_alef_id_login_subject` meta), the login element shows a profile card (`role="group"`, aria-label **ALEF ID profile**) with initials avatar, the linked display name, an **ALEF ID** badge, **Signed in with ALEF ID**, and a **Continue as {name}** link honoring the `redirect` attribute (defaults to the site home). Customize the label with the `alef_id_login_continue_label` filter.
- **Signed in but not linked:** the normal sign-in button remains so the user can link their ALEF ID.
- Styles in `assets/alef-id-login.css` use brand green `#4CA36C`, gold focus `#E3AB41`, ink `#17142B` and reduced-motion support.

## Customization and translations

Shortcode/block labels and CSS classes are escaped. Available filters:

```php
add_filter('alef_id_login_button_label', fn (string $label): string => 'Sign in with ALEF');
add_filter('alef_id_login_button_classes', fn (string $classes): string => $classes . ' brand-button');
add_filter('alef_id_login_scopes', fn (array $scopes): array => array_values(array_unique([...$scopes, 'offline_access'])));
```

The SDK validates filtered scopes and still controls all security-sensitive authorization parameters. Override styles using `.alef-id-login-button` and `.alef-id-login-mark`.

The plugin ships five display languages: English (`en`), Pashto (`ps`), Dari (`da`), Russian (`ru`), and Simplified Chinese (`zh-CN`). Pashto and Dari render right-to-left.

Language selection order:

1. An explicit user choice from the language links on the login element, stored in a secure cookie and, for signed-in users, user metadata.
2. The site owner’s **Display language** setting, unless it is left on automatic.
3. The WordPress site language, when it maps to one of the five supported languages.
4. English, when the site language is anything else.

The text domain is `alef-id-login`. Catalogs live in `languages/`, including `alef-id-login.pot` and compiled translations for the five supported languages.

## Tests, build, and package verification

```bash
composer test
composer test:coverage
composer validate --no-check-publish
composer audit --no-interaction
```

With the local manifest, prefix Composer commands with `COMPOSER=composer.local.json`. PHPUnit unit/security tests use WordPress API test doubles and local SDK objects; they contact no identity provider.

WordPress integration configuration is in `phpunit.wordpress.xml.dist`. Install `wordpress-tests-lib`, set `WP_TESTS_DIR` and its database configuration, then run `composer test:wordpress`. **NOT RUN** in the delivered environment because that suite/database is unavailable.

Live acceptance against a deployed ALEF ID environment is **NOT RUN**.

Build and test the installable artifact:

```bash
COMPOSER_BINARY=composer composer build
composer test:package
```

The build performs a separate production-only Composer install, packages `alef-id-login/` at the ZIP root, and excludes tests, development dependencies, local repository configuration, and build files. Package verification extracts the ZIP into the plugin’s build directory, checks paths and required files, lints every packaged PHP file, activates/boots it against isolated WordPress API doubles, and tests the packaged encryption round trip.

See [`docs/testing.md`](docs/testing.md) for evidence and known gaps.

## Upgrade

1. Back up WordPress and securely retain the external encryption key.
2. Read `CHANGELOG.md` and run the new version’s unit/package checks.
3. Replace the plugin through the WordPress upload/update workflow or WP-CLI; activate the replacement.
4. Confirm issuer, exact callbacks, and redacted status. Settings and links remain in WordPress options/user metadata.
5. Test with a disposable account before broad rollout.

Deleting the plugin through WordPress runs `uninstall.php`, which removes plugin options, outstanding transaction/rate-limit options, and ALEF link metadata. This does not delete WordPress users.

## Security and limitations

- Keep TLS and WordPress salts/keys patched and protected. Avoid access/error logs containing callback query strings; the plugin itself never logs codes or tokens.
- One configured issuer is supported. Identity mapping uses issuer + subject, not email.
- No refresh tokens, access tokens, ID tokens, or UserInfo documents are stored. No background refresh or API resource client is provided.
- A browser supports one outstanding ALEF transaction at a time; starting a newer flow invalidates the earlier browser binding.
- Local success is not live certification. Complete live acceptance testing before claiming production interoperability.
