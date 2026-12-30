<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
// zenX Automatic Login catalog filenames.
define('FILENAME_ZENX_AUTOMATIC_LOGIN', 'zenx_automatic_login');
// Legacy constant alias (pre-rename name) for companion plugins/templates.
if (!defined('FILENAME_JNS_AUTOMATIC_LOGIN')) define('FILENAME_JNS_AUTOMATIC_LOGIN', 'zenx_automatic_login');
