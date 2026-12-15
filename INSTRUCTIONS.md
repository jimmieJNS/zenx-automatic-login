# zenX Automatic Login — Instructions

## Install

1. Copy `JnsAutomaticLogin` into `zc_plugins/` so the plugin lives at
   `zc_plugins/JnsAutomaticLogin/v1.0.0/`.
2. Admin > Modules > Plugin Manager > install **zenX Automatic Login**.
3. Configuration > Automatic Login: set enabled, remember-me days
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
  Configuration > Automatic Login.
- Changing a customer's password signs out all of their devices.
- To disable automatic login store-wide without uninstalling, set
  "Automatic login enabled" to 0. Existing cookies stop working
  immediately; tokens remain for when it is re-enabled.

## Upgrade

Copy the new `JnsAutomaticLogin` folder over `zc_plugins/JnsAutomaticLogin/`,
then Plugin Manager > Upgrade when prompted. Tokens and settings are
preserved (schema/settings creation is idempotent).

## Uninstall

Plugin Manager > uninstall removes the menu entry and settings and keeps
the token table. For a complete purge run the SQL in README.md
(drop `<prefix>zenx_remember_tokens`, delete `ZENX_AUTOLOGIN_%`
configuration keys and the "zenX Automatic Login" configuration group),
then delete `zc_plugins/JnsAutomaticLogin`.

## External services

None — no outbound calls, no third-party services.
