<?php
return [
    'pluginVersion' => 'v1.0.2',
    'pluginName' => 'zenX Automatic Login',
    'pluginDescription' => 'Secure remember-me automatic login for Zen Cart. Random selector/validator tokens (only a hash is stored), rotation on every use, theft detection, logoff and password-change revocation, remembered-device management, and an optional password step-up before checkout. No password or password hash is ever stored in a cookie. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.2 2026-12-21: admin layout cleanup — How It Works help, sticky save bar with unsaved-changes warning; v1.0.1 2026-12-17: plugin folder and all internal names renamed to zenX (ZenxAutomaticLogin folder, zenx_* admin page/files/classes/functions, zenx-* CSS/JS ids), with installer migration from the pre-rename registration, admin page, profile grants and stored setting helpers - configuration keys and zenx_ tables unchanged, delete the old plugin folder after installing; v1.0.0 initial release 2026-12-14',
    'github_repo' => '',
    'pluginGroups' => [],
];
