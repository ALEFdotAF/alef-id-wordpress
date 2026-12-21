# Changelog

All notable changes to ALEF ID Login are documented here. The project follows Semantic Versioning.

## Unreleased

### Changed

- Login buttons and links render the new inline ALEF logo mark; profile and button styles follow the ALEF brand guide.
- Linked signed-in users see an ALEF ID profile card with avatar initials, display name and a **Continue as {name}** link (`alef_id_login_continue_label` filter).

## 0.1.0 - 2026-11-29

### Added

- Confidential ALEF ID OpenID Connect authorization-code flow using `alef/alef-id-php` 0.1.0, S256 PKCE, nonce validation, server-side exchange, and exact callback allowlists.
- WordPress settings screen protected by `manage_options` and Settings API nonces.
- AES-256-GCM client-secret encryption using an external wp-config/server key; non-autoloaded settings and fail-closed missing-key behavior.
- Branded **Continue with ALEF** shortcode, dynamic Gutenberg block, and standard login-form link.
- Explicit account linking with a fresh WordPress password, confirmation, one-time browser-bound state, and same-user callback verification. No email-only merging.
- Configurable automatic registration, safe registration roles, approved-scope profile synchronization, and local-only post-login redirects.
- Local and RP-initiated logout with one-time logout state.
- Opt-in bounded diagnostics containing only event names and timestamps.
- Translation catalog, customization filters, PHPUnit unit/security tests, WordPress integration configuration, and release ZIP verification.

### Verification status

- Live integration: **NOT RUN**.
- Local passing tests do not establish live ALEF ID interoperability.
