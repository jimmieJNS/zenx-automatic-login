<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Automatic Login customer page: remembered devices, revoke, and
 * optional password step-up confirmation.
 * @license GPL-2.0
 */
$zco_notifier->notify('NOTIFY_HEADER_START_ZENX_AUTOMATIC_LOGIN');
require DIR_WS_MODULES . zen_get_module_directory('require_languages.php');
require_once dirname(__DIR__, 3) . '/classes/ZenxAutomaticLoginManager.php';

if (!zen_is_logged_in() || zen_in_guest_checkout()) {
    $_SESSION['navigation']->set_snapshot();
    zen_redirect(zen_href_link(FILENAME_LOGIN, '', 'SSL'));
}
ZenxAutomaticLoginManager::ensureSchema();
$zenxAutologinAction = (string)($_REQUEST['action'] ?? '');
$zenxAutologinError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $zenxAutologinError = 'Security token mismatch. Please try again.';
    } elseif ($zenxAutologinAction === 'revoke_all') {
        ZenxAutomaticLoginManager::revokeAllForCustomer((int)$_SESSION['customer_id']);
        ZenxAutomaticLoginManager::clearCookie();
        unset($_SESSION['zenx_autologin_device']);
        $messageStack->add_session('header', 'All remembered devices have been signed out.', 'success');
        zen_redirect(zen_href_link('zenx_automatic_login', '', 'SSL'));
    } elseif ($zenxAutologinAction === 'revoke_one') {
        $tokenId = (int)($_POST['token_id'] ?? 0);
        if ($tokenId > 0) {
            $db->Execute("DELETE FROM " . ZenxAutomaticLoginManager::table()
                . " WHERE token_id = " . $tokenId
                . " AND customers_id = " . (int)$_SESSION['customer_id']);
        }
        $messageStack->add_session('header', 'That device has been signed out.', 'success');
        zen_redirect(zen_href_link('zenx_automatic_login', '', 'SSL'));
    } elseif ($zenxAutologinAction === 'confirm') {
        $password = (string)($_POST['password'] ?? '');
        $rs = $db->Execute("SELECT customers_password FROM " . TABLE_CUSTOMERS
            . " WHERE customers_id = " . (int)$_SESSION['customer_id'] . " LIMIT 1");
        if (!$rs->EOF && zen_validate_password($password, (string)$rs->fields['customers_password'])) {
            $_SESSION['zenx_autologin_confirmed'] = 1;
            unset($_SESSION['zenx_autologin']);
            $return = (string)($_SESSION['zenx_autologin_return'] ?? 'account');
            unset($_SESSION['zenx_autologin_return']);
            if (!preg_match('/^[a-z0-9_]+$/', $return)) {
                $return = 'account';
            }
            zen_redirect(zen_href_link($return, '', 'SSL'));
        }
        $zenxAutologinError = 'That password did not match. Please try again.';
    }
}

$zenxAutologinTokens = [];
$rs = $db->Execute("SELECT token_id, selector, created_at, last_used_at, expires_at, ip_address"
    . " FROM " . ZenxAutomaticLoginManager::table()
    . " WHERE customers_id = " . (int)$_SESSION['customer_id']
    . " AND expires_at >= NOW() ORDER BY COALESCE(last_used_at, created_at) DESC");
while (!$rs->EOF) {
    $zenxAutologinTokens[] = $rs->fields;
    $rs->MoveNext();
}
$breadcrumb->add('Remembered devices');
$zco_notifier->notify('NOTIFY_HEADER_END_ZENX_AUTOMATIC_LOGIN');
