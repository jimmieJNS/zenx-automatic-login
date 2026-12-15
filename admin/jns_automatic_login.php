<?php
/** Configuration > Automatic Login: settings + remembered-device tokens. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAutomaticLoginManager.php';
JnsAutomaticLoginManager::ensureSchema();
$t = JnsAutomaticLoginManager::table();
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="' . $e($_SESSION['securityToken'] ?? '') . '">';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_AUTOMATIC_LOGIN));
    }
    $action = (string)($_POST['jns_al_action'] ?? '');
    if ($action === 'settings') {
        foreach (array_keys(JnsAutomaticLoginManager::defaults()) as $key) {
            if (isset($_POST[$key])) {
                $value = trim((string)$_POST[$key]);
                if (in_array($key, ['ZENX_AUTOLOGIN_ENABLED', 'ZENX_AUTOLOGIN_CHECKED_DEFAULT',
                    'ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT', 'ZENX_AUTOLOGIN_REQUIRE_PASSWORD_CHECKOUT'], true)) {
                    $value = $value === '1' ? '1' : '0';
                }
                if ($key === 'ZENX_AUTOLOGIN_DAYS') {
                    $value = (string)max(1, min(365, (int)$value ?: 30));
                }
                if ($key === 'ZENX_AUTOLOGIN_MAX_TOKENS') {
                    $value = (string)max(1, min(50, (int)$value ?: 10));
                }
                if ($key === 'ZENX_AUTOLOGIN_COOKIE_NAME') {
                    $value = preg_replace('/[^A-Za-z0-9_-]/', '', $value) ?: 'zenx_remember';
                }
                JnsAutomaticLoginManager::saveSetting($key, $value);
            }
        }
        $messageStack->add_session('Automatic Login settings saved.', 'success');
    } elseif ($action === 'revoke_one') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $db->Execute("DELETE FROM $t WHERE token_id = $id");
            $messageStack->add_session('Remembered device signed out.', 'success');
        }
    } elseif ($action === 'revoke_customer') {
        $cid = (int)($_POST['customers_id'] ?? 0);
        if ($cid > 0) {
            JnsAutomaticLoginManager::revokeAllForCustomer($cid);
            $messageStack->add_session('All remembered devices for that customer signed out.', 'success');
        }
    } elseif ($action === 'revoke_all') {
        $db->Execute("DELETE FROM $t");
        $messageStack->add_session('All remembered devices signed out store-wide.', 'success');
    } elseif ($action === 'purge_expired') {
        $db->Execute("DELETE FROM $t WHERE expires_at < NOW()");
        $messageStack->add_session('Expired tokens purged.', 'success');
    }
    zen_redirect(zen_href_link(FILENAME_JNS_AUTOMATIC_LOGIN));
}

$labels = [
    'ZENX_AUTOLOGIN_ENABLED' => 'Automatic login enabled (1/0)',
    'ZENX_AUTOLOGIN_DAYS' => 'Remember-me days (1-365)',
    'ZENX_AUTOLOGIN_CHECKED_DEFAULT' => 'Checkbox checked by default (1/0)',
    'ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT' => 'Show checkbox on create account (1/0)',
    'ZENX_AUTOLOGIN_MAX_TOKENS' => 'Max remembered devices per customer',
    'ZENX_AUTOLOGIN_REQUIRE_PASSWORD_CHECKOUT' => 'Require password before checkout if auto-logged in (1/0)',
    'ZENX_AUTOLOGIN_COOKIE_NAME' => 'Cookie name',
];
$active = $db->Execute("SELECT COUNT(*) AS c, COUNT(DISTINCT customers_id) AS customers FROM $t WHERE expires_at >= NOW()");
$rows = $db->Execute(
    "SELECT tok.token_id, tok.customers_id, tok.created_at, tok.last_used_at, tok.expires_at,"
    . " tok.ip_address, c.customers_email_address, c.customers_firstname, c.customers_lastname"
    . " FROM $t tok LEFT JOIN " . TABLE_CUSTOMERS . " c ON c.customers_id = tok.customers_id"
    . " WHERE tok.expires_at >= NOW()"
    . " ORDER BY COALESCE(tok.last_used_at, tok.created_at) DESC LIMIT 200"
);
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>Automatic Login</title>
<link rel="stylesheet" href="includes/stylesheet.css">
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>Automatic Login</h1>
<p>Secure remember-me: the cookie holds a random token, never a password or
password hash. Tokens rotate on every automatic login, die on logoff,
password change and expiry, and a replayed old token signs out all of that
customer's devices.</p>
<p><strong><?php echo (int)$active->fields['c']; ?></strong> active remembered
device(s) for <strong><?php echo (int)$active->fields['customers']; ?></strong> customer(s).</p>

<h2>Settings</h2>
<form method="post">
<?php echo $tokenField; ?>
<input type="hidden" name="jns_al_action" value="settings">
<table class="table">
<?php foreach ($labels as $key => $label) { ?>
<tr><td style="width:45%"><?php echo $e($label); ?></td>
<td><input type="text" name="<?php echo $e($key); ?>"
 value="<?php echo $e(JnsAutomaticLoginManager::setting($key)); ?>"></td></tr>
<?php } ?>
</table>
<button type="submit" class="btn btn-primary">Save settings</button>
</form>

<h2>Remembered devices</h2>
<form method="post" style="display:inline"><?php echo $tokenField; ?>
<input type="hidden" name="jns_al_action" value="purge_expired">
<button type="submit">Purge expired</button></form>
<form method="post" style="display:inline"
 onsubmit="return confirm('Sign out ALL remembered devices store-wide?');">
<?php echo $tokenField; ?>
<input type="hidden" name="jns_al_action" value="revoke_all">
<button type="submit">Sign out all devices</button></form>

<table class="table table-striped">
<thead><tr><th>Customer</th><th>Added</th><th>Last used</th><th>Expires</th><th>IP</th><th>Actions</th></tr></thead>
<tbody>
<?php while (!$rows->EOF) { $r = $rows->fields; ?>
<tr>
<td><?php echo $e(trim(($r['customers_firstname'] ?? '') . ' ' . ($r['customers_lastname'] ?? ''))); ?><br>
<?php echo $e($r['customers_email_address'] ?? ('#' . (int)$r['customers_id'])); ?></td>
<td><?php echo $e($r['created_at']); ?></td>
<td><?php echo $e($r['last_used_at'] ?? '—'); ?></td>
<td><?php echo $e($r['expires_at']); ?></td>
<td><?php echo $e($r['ip_address']); ?></td>
<td>
<form method="post" style="display:inline"><?php echo $tokenField; ?>
<input type="hidden" name="jns_al_action" value="revoke_one">
<input type="hidden" name="id" value="<?php echo (int)$r['token_id']; ?>">
<button type="submit">Sign out device</button></form>
<form method="post" style="display:inline"><?php echo $tokenField; ?>
<input type="hidden" name="jns_al_action" value="revoke_customer">
<input type="hidden" name="customers_id" value="<?php echo (int)$r['customers_id']; ?>">
<button type="submit">Sign out customer</button></form>
</td></tr>
<?php $rows->MoveNext(); } ?>
</tbody></table>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
