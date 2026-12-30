<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
// zenX Automatic Login language definitions (array format, Zen Cart 2.x).
$define = [
    'ZENX_AUTOLOGIN_REMEMBER_ME' => 'Remember me on this device',
    'ZENX_AUTOLOGIN_ACCOUNT_LINK' => 'Remembered devices / automatic login',
];
return $define;
