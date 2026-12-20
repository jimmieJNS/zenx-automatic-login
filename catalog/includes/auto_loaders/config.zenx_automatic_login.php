<?php
/**
 * zenX Automatic Login auto-loader: run at point 132, after session (70),
 * cart (80) and messageStack (130), before init_customer_auth (135).
 * @license GPL-2.0
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
$autoLoadConfig[132][] = [
    'autoType' => 'init_script',
    'loadFile' => 'init_zenx_automatic_login.php',
];
