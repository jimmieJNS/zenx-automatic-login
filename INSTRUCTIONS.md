# zenX Automatic Login — Instructions

## Install

1. Copy `ZenxAutomaticLogin` into `zc_plugins/` so the plugin lives at
   `zc_plugins/ZenxAutomaticLogin/v1.0.4/`.
2. Admin > Modules > Plugin Manager > install **zenX Automatic Login**.
3. Configuration > zenX Automatic Login: set enabled, remember-me days
   (default 30), whether the checkbox starts checked (default: no),
   whether it shows on create account, the per-customer device cap,
   and the optional password-before-checkout step-up.
4. Test on the storefront: log in with "Remember me on this device"
   checked, end the session, revisit — you should be logged in with your
   cart restored. Log off and revisit — you should stay logged out.

## Day to day

- Customers sign out individual remembered devices from My Account >
  "Remembered devices / automatic login".
- Admins sign out a device, a customer, or every device store-wide from
  Configuration > zenX Automatic Login.
- Changing a customer's password signs out all of their devices.
- To disable automatic login store-wide without uninstalling, set
  "Automatic login enabled" to 0. Existing cookies stop working
  immediately; tokens remain for when it is re-enabled.

## Upgrade

Copy the new `ZenxAutomaticLogin` folder over `zc_plugins/ZenxAutomaticLogin/`,
then Plugin Manager > Upgrade when prompted. Tokens and settings are
preserved (schema/settings creation is idempotent).

## Uninstall

Plugin Manager > uninstall removes the menu entry and settings and keeps
the token table. For a complete purge run the SQL in README.md
(drop `<prefix>zenx_remember_tokens`, delete `ZENX_AUTOLOGIN_%`
configuration keys and the "zenX Automatic Login" configuration group),
then delete `zc_plugins/ZenxAutomaticLogin`.

## External services

None — no outbound calls, no third-party services.

## Upgrading from v1.0.0 or earlier (plugin renamed in v1.0.1)

Copy the `ZenxAutomaticLogin` folder into `zc_plugins/`, then install **zenX Automatic Login** v1.0.1 from Admin > Plugins > Plugin Manager. Do not uninstall the old plugin first. The installer migrates the old registration, admin page and profile grants; configuration keys, settings and data are unchanged. Once v1.0.1 shows installed and enabled, delete the old plugin folder from `zc_plugins/`.

## v1.0.2 (2026-12-21)

admin layout cleanup — How It Works help, sticky save bar with unsaved-changes warning. Layout only — no settings, data or behavior changes.

## Compatibility and changelog

- **v1.0.3 (2026-12-23):** Zen Cart **2.0.0 through 2.2.3**, PHP 8.0 or later (Zen Cart 2.2.x itself requires PHP 8.2+). Installer compatibility for Zen Cart 2.0.0/2.0.1 (ScriptedInstallHelpers arrived in 2.0.1 and the configuration-group signature changed in 2.1.0). No settings, data or feature changes.


## v1.0.4 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.
