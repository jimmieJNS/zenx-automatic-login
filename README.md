# zenX Automatic Login v1.0.3
Secure "remember me" automatic login for Zen Cart 2.0.0 through 2.2.3. Encapsulated,
no core edits, no template edits.

When a customer logs in (or creates an account) they can check
**"Remember me on this device"**. On later visits they are logged in
automatically — including on login-to-browse stores — with their saved
cart restored.

## How it is safer than legacy automatic-login mods

Legacy mods stored the customer's password hash in the cookie. This plugin
never puts a password or password hash in a cookie:

- The cookie holds a random **selector + validator** token. Only a SHA-256
  hash of the validator is stored server-side
  (`<prefix>zenx_remember_tokens`), so a database leak does not hand out
  usable cookies, and a cookie leak does not reveal password material.
- The validator **rotates on every automatic login** (with a 60-second
  grace window so parallel page loads do not break each other).
- A known selector presented with a wrong validator is treated as possible
  token theft: **all of that customer's remembered devices are signed out**.
- **Logoff means logoff** — logging out revokes that device's token, so the
  customer is not silently logged back in.
- Changing the account password revokes every remembered device.
- Tokens expire (30 days by default, sliding on use), are capped per
  customer (10 devices by default, oldest dropped), and banned accounts
  are never auto-logged in.
- Cookie flags: `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, host-only
  (no domain attribute). Automatic login only happens on GET/HEAD
  requests, never on a POST, and never for guest-checkout or
  admin-impersonation (EMP) sessions.
- Customers manage their own devices at
  `index.php?main_page=zenx_automatic_login` (linked from My Account):
  see remembered devices and sign out one or all.
- Optional step-up: require the password again before checkout or a
  password change when the session came from automatic login
  (off by default).
- Admin: **Configuration > zenX Automatic Login** — enable/disable, days,
  checkbox defaults, device cap, step-up toggle, cookie name, plus a
  remembered-device list with per-device / per-customer / store-wide
  sign-out and expired-token purge.

The checkbox is injected into login, create-account and login-sidebox
forms automatically (Bootstrap and responsive_classic both work); no
template files are modified. It is unchecked by default — automatic login
is always the customer's explicit choice, and logging in with the box
unchecked forgets that device.

## Install

1. Copy `ZenxAutomaticLogin` into `zc_plugins/` so the plugin lives at
   `zc_plugins/ZenxAutomaticLogin/v1.0.4/`.
2. Admin > Modules > Plugin Manager > install **zenX Automatic Login**.
3. Configuration > zenX Automatic Login: confirm the settings (enabled,
   30 days by default).
4. Test: log in with "Remember me" checked, close the browser (or delete
   only the session cookie), revisit the store — you should be logged in.
   Then log off and revisit — you should stay logged out.

Requires Zen Cart 2.0.0 through 2.2.3, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). HTTPS is strongly recommended
(the cookie is marked `Secure` automatically on HTTPS stores).

## Upgrade

Copy the new `ZenxAutomaticLogin` folder over `zc_plugins/ZenxAutomaticLogin/`,
then Plugin Manager > Upgrade when prompted. Schema and settings creation
is idempotent: the token table and the `ZENX_AUTOLOGIN_*` configuration
keys (under the "zenX Automatic Login" configuration group) are created
only if missing, so remembered devices and settings are preserved.

## Uninstall

Plugin Manager > uninstall. The Configuration menu entry and the
`ZENX_AUTOLOGIN_*` settings are removed; the token table is **kept** so a
reinstall does not silently sign every remembered customer out, and
existing cookies simply stop working while the plugin is uninstalled.
Complete purge:

```sql
DROP TABLE IF EXISTS <prefix>zenx_remember_tokens;
DELETE FROM <prefix>configuration WHERE configuration_key LIKE 'ZENX_AUTOLOGIN_%';
DELETE FROM <prefix>configuration_group WHERE configuration_group_title = 'zenX Automatic Login';
```

Then delete `zc_plugins/ZenxAutomaticLogin`.

## External services

None. This plugin makes no outbound calls and sends no data anywhere.
Tokens, IP addresses and user-agent hashes are stored only in your own
store database.

GPL-2.0. Original zenX implementation.

## Upgrading from v1.0.0 or earlier (plugin renamed in v1.0.1)

Copy the `ZenxAutomaticLogin` folder into `zc_plugins/`, then install **zenX Automatic Login** v1.0.1 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.1 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.

## v1.0.2 (2026-12-21)

admin layout cleanup — How It Works help, sticky save bar with unsaved-changes warning. Layout only — no settings, data or behavior changes.

## Compatibility and changelog

- **v1.0.3 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). No settings, data or feature changes.


## v1.0.4 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
