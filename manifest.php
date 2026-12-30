<?php
return [
    'pluginVersion' => 'v1.0.4',
    'pluginName' => 'zenX Automatic Login',
    'pluginDescription' => 'Secure remember-me automatic login for Zen Cart. Random selector/validator tokens (only a hash is stored), rotation on every use, theft detection, logoff and password-change revocation, remembered-device management, and an optional password step-up before checkout. No password or password hash is ever stored in a cookie. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.4 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.3 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility (PHP 8.0 or later; Zen Cart 2.2.x itself requires PHP 8.2+). Installer no longer requires the ScriptedInstallHelpers added in 2.0.1 / changed in 2.1.0, and executeUpgrade signature matches the 2.0.x parent class. No settings, data or feature changes. v1.0.2 2026-12-21: admin layout cleanup — How It Works help, sticky save bar with unsaved-changes warning; v1.0.1 2026-12-17: plugin folder and all internal names renamed to zenX (ZenxAutomaticLogin folder, zenx_* admin page/files/classes/functions, zenx-* CSS/JS ids), with installer migration from the pre-rename registration, admin page, profile grants and stored setting helpers - configuration keys and zenx_ tables unchanged, delete the old plugin folder after installing; v1.0.0 initial release 2026-12-14',
    'github_repo' => '',
    'pluginGroups' => [],
];
