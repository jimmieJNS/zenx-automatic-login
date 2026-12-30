<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
// zenX Automatic Login admin language definitions.
$define = [
    'BOX_CONFIGURATION_ZENX_AUTOMATIC_LOGIN' => 'zenX Automatic Login',
];
$define['BOX_CONFIGURATION_JNS_AUTOMATIC_LOGIN'] = 'zenX Automatic Login'; // legacy language-key alias
return $define;
