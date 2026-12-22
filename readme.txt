=== ALEF ID Login ===
Contributors: alef
Tags: oauth, openid-connect, login, security, alef
Requires at least: 6.4
Requires PHP: 8.2
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Secure ALEF ID OpenID Connect sign-in, explicit account linking, profile sync, and logout.

== Description ==

ALEF ID Login uses authorization code flow with S256 PKCE, server-side token exchange, exact redirect allowlists, encrypted client-secret storage, and one-time browser-bound state.

Includes a Continue with ALEF shortcode and Gutenberg block, configurable automatic registration, explicit password-verified account linking, approved-scope profile synchronization, local/provider logout, and redacted diagnostics.

No email-only account merging is performed. Tokens and authorization codes are never logged or persisted by the plugin.

The plugin displays English, Pashto, Dari, Russian, or Simplified Chinese. It uses the site language when that language is supported, otherwise English. Site owners and users can choose the display language. Pashto and Dari are right-to-left.

Live integration is NOT RUN. Local tests do not establish live interoperability.

== Installation ==

1. Upload and activate the verified release ZIP.
2. Define ALEF_ID_LOGIN_ENCRYPTION_KEY in wp-config.php or the server environment using a random base64-encoded 32-byte key.
3. Configure the issuer and client credentials under Settings > ALEF ID Login.
4. Register the exact login and post-logout callbacks shown by the plugin.
5. Add [alef_id_login] or the Continue with ALEF block.

See README.md for full installation, upgrade, security, and development instructions.

== Frequently Asked Questions ==

= Does the plugin link accounts by email? =

No. An existing user must authenticate with WordPress, provide their current password, explicitly approve linking, and complete the same browser-bound ALEF transaction.

= Where is the client secret stored? =

Only AES-256-GCM ciphertext is stored in a non-autoloaded WordPress option. The encryption key must come from wp-config.php or the server environment. Missing keys fail closed.

= What data is synchronized? =

Only supported profile claims under the granted profile scope and a verified, non-conflicting email under the granted email scope.

== Changelog ==

= 0.1.0 =
* Initial ALEF ID Login release.
* Live acceptance: NOT RUN.
