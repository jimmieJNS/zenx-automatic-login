<?php
/**
 * zenX Automatic Login early init (auto-load point 132: session + cart are
 * ready, customer-auth redirects at 135 have not run yet, so remembered
 * customers also work on login-to-browse stores).
 * @license GPL-2.0
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
require_once dirname(__DIR__) . '/classes/ZenxAutomaticLoginManager.php';
ZenxAutomaticLoginManager::attemptAutoLogin();
ZenxAutomaticLoginManager::enforceStepUp();
