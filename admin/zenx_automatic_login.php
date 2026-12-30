<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/** Configuration > Automatic Login: settings + remembered-device tokens. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxAutomaticLoginManager.php';
ZenxAutomaticLoginManager::ensureSchema();
$t = ZenxAutomaticLoginManager::table();
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="' . $e($_SESSION['securityToken'] ?? '') . '">';
$boolKeys = ['ZENX_AUTOLOGIN_ENABLED', 'ZENX_AUTOLOGIN_CHECKED_DEFAULT',
    'ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT', 'ZENX_AUTOLOGIN_REQUIRE_PASSWORD_CHECKOUT'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_AUTOMATIC_LOGIN));
    }
    $action = (string)($_POST['zenx_al_action'] ?? '');
    if ($action === 'settings') {
        foreach (array_keys(ZenxAutomaticLoginManager::defaults()) as $key) {
            // Checkbox settings submit nothing when unchecked: absent = 0.
            if (in_array($key, $boolKeys, true)) {
                ZenxAutomaticLoginManager::saveSetting($key, ($_POST[$key] ?? '') === '1' ? '1' : '0');
                continue;
            }
            if (isset($_POST[$key])) {
                $value = trim((string)$_POST[$key]);
                if ($key === 'ZENX_AUTOLOGIN_DAYS') {
                    $value = (string)max(1, min(365, (int)$value ?: 30));
                }
                if ($key === 'ZENX_AUTOLOGIN_MAX_TOKENS') {
                    $value = (string)max(1, min(50, (int)$value ?: 10));
                }
                if ($key === 'ZENX_AUTOLOGIN_COOKIE_NAME') {
                    $value = preg_replace('/[^A-Za-z0-9_-]/', '', $value) ?: 'zenx_remember';
                }
                ZenxAutomaticLoginManager::saveSetting($key, $value);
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
            ZenxAutomaticLoginManager::revokeAllForCustomer($cid);
            $messageStack->add_session('All remembered devices for that customer signed out.', 'success');
        }
    } elseif ($action === 'revoke_all') {
        $db->Execute("DELETE FROM $t");
        $messageStack->add_session('All remembered devices signed out store-wide.', 'success');
    } elseif ($action === 'purge_expired') {
        $db->Execute("DELETE FROM $t WHERE expires_at < NOW()");
        $messageStack->add_session('Expired tokens purged.', 'success');
    }
    zen_redirect(zen_href_link(FILENAME_ZENX_AUTOMATIC_LOGIN));
}

$checkboxes = [
    'ZENX_AUTOLOGIN_ENABLED' => ['Automatic login enabled',
        'Master switch. Off stops every remembered cookie immediately; tokens are kept.'],
    'ZENX_AUTOLOGIN_CHECKED_DEFAULT' => ['"Remember me" checkbox checked by default',
        'Off is safer: customers opt in on purpose.'],
    'ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT' => ['Show checkbox on create account',
        'New customers can remember their first device right away.'],
    'ZENX_AUTOLOGIN_REQUIRE_PASSWORD_CHECKOUT' => ['Require password before checkout if auto-logged in',
        'Step-up check before an auto-logged-in session can check out.'],
];
$active = $db->Execute("SELECT COUNT(*) AS c, COUNT(DISTINCT customers_id) AS customers FROM $t WHERE expires_at >= NOW()");
$rows = $db->Execute(
    "SELECT tok.token_id, tok.customers_id, tok.created_at, tok.last_used_at, tok.expires_at,"
    . " tok.ip_address, c.customers_email_address, c.customers_firstname, c.customers_lastname"
    . " FROM $t tok LEFT JOIN " . TABLE_CUSTOMERS . " c ON c.customers_id = tok.customers_id"
    . " WHERE tok.expires_at >= NOW()"
    . " ORDER BY COALESCE(tok.last_used_at, tok.created_at) DESC LIMIT 200"
);
$deviceCount = (int)$active->fields['c'];
$customerCount = (int)$active->fields['customers'];
$enabled = ZenxAutomaticLoginManager::setting('ZENX_AUTOLOGIN_ENABLED') === '1';
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Automatic Login</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-autologin-admin{padding:18px 22px 28px}
.zenx-autologin-admin h1{color:var(--zenx-primary,#1b3a5c);font-weight:700;margin-top:0}
body.zenx-admin-skin.zenx-dark .zenx-autologin-admin h1{color:#fff}
.zenx-autologin-admin .card{background:#fff;border:1px solid #e1e8f0;border-radius:10px;padding:16px 18px;margin:14px 0;box-shadow:0 1px 4px rgba(0,0,0,.06)}
body.zenx-admin-skin.zenx-dark .zenx-autologin-admin .card{background:#1e242e;border-color:#333c48;color:#dde3ea}
.zenx-autologin-admin .card h3{margin-top:0}
.zenx-autologin-admin .stats{display:flex;flex-wrap:wrap;gap:10px;margin:12px 0 2px}
.zenx-autologin-admin .stat{border:1px solid #e1e8f0;border-radius:8px;padding:8px 14px;font-size:13px}
body.zenx-admin-skin.zenx-dark .zenx-autologin-admin .stat{border-color:#333c48;background:#232b36}
.zenx-autologin-admin .stat strong{font-size:18px;display:block;line-height:1.2}
.zenx-autologin-admin .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px 18px}
.zenx-autologin-admin label{display:block;margin:10px 0 4px;font-weight:600}
.zenx-autologin-admin label.check{font-weight:600;margin:12px 0 2px}
.zenx-autologin-admin .hint{font-size:12px;opacity:.75;margin:2px 0 0 22px}
.zenx-autologin-admin .form-control{width:100%;max-width:280px}
body.zenx-admin-skin.zenx-dark .zenx-autologin-admin .form-control{background:#232b36;color:#dde3ea;border-color:#3a4452}
.zenx-autologin-admin .table>tbody>tr>td{vertical-align:middle;padding:8px 12px}
.zenx-autologin-admin .actions{white-space:nowrap;text-align:right}
.zenx-autologin-admin .actions .btn{min-height:34px;padding:6px 12px;margin-left:4px}
.zenx-autologin-admin .toolbar{margin:0 0 12px}
.zenx-autologin-admin .toolbar form{display:inline-block;margin-right:6px}
.zenx-autologin-admin .empty{padding:18px 4px;opacity:.8}
.zxmg-help{border:1px solid #dbe3ec;border-radius:12px;background:#fff;color:#1c2733;padding:12px 16px;margin:14px 0}
.zxmg-help>summary{cursor:pointer;font-weight:700;font-size:16px;list-style:none}
.zxmg-help>summary::-webkit-details-marker{display:none}
.zxmg-help>summary:before{content:"\25B8 ";color:#2b6cb0}
.zxmg-help[open]>summary:before{content:"\25BE "}
.zxmg-help div{margin-top:8px}
.zxmg-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;white-space:nowrap}
.zxmg-badge.good{background:#dff2e2;color:#14532d}
.zxmg-badge.warn{background:#fdf0d3;color:#713f12}
.zxmg-badge.bad{background:#fbe0e0;color:#7f1d1d}
.zxmg-badge.muted{background:#e5e7eb;color:#374151}
.zxmg-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:13px 16px;margin-top:16px;box-shadow:0 -2px 10px rgba(0,0,0,.08);color:#1c2733}
.zxmg-unsaved{display:none;font-weight:700;color:#92400e;background:#fef3c7;border-radius:999px;padding:5px 13px}
.zxmg-unsaved.on{display:inline-block}
body.zenx-admin-skin.zenx-dark .zxmg-help{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-badge{background:#31435a;color:#d6e7f8}
body.zenx-admin-skin.zenx-dark .zxmg-badge.good{background:#1d4028;color:#b7e4c7}
body.zenx-admin-skin.zenx-dark .zxmg-badge.warn{background:#4a3a17;color:#f5dfae}
body.zenx-admin-skin.zenx-dark .zxmg-badge.bad{background:#4a2222;color:#f3c2c2}
body.zenx-admin-skin.zenx-dark .zxmg-badge.muted{background:#374151;color:#e5e7eb}
body.zenx-admin-skin.zenx-dark .zxmg-savebar{background:#232b36;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-unsaved{color:#fde68a;background:#4a3a17}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zenx-autologin-admin">
<h1>zenX Automatic Login</h1>
<p>Secure remember-me: the cookie holds a random token, never a password or
password hash. Tokens rotate on every automatic login, die on logoff,
password change and expiry, and a replayed old token signs out all of that
customer's devices.</p>
<details class="zxmg-help"><summary>How It Works</summary><div>
<p>Customers tick &ldquo;Remember me on this device&rdquo; at login (or create account, if enabled below) and are logged back in automatically on later visits, cart restored. They can sign out individual devices from My Account; you can sign out a device, a customer, or every device store-wide below.</p>
<p>Changing a customer's password signs out all of their devices. To disable automatic login store-wide without uninstalling, turn <strong>Automatic login enabled</strong> off &mdash; existing cookies stop working immediately and tokens remain for when it is re-enabled. Test it: log in with the box checked, end the session, revisit (you should be logged in); log off and revisit (you should stay logged out).</p>
</div></details>
<div class="stats">
<div class="stat"><strong><?php echo $deviceCount; ?></strong> active remembered device(s)</div>
<div class="stat"><strong><?php echo $customerCount; ?></strong> customer(s)</div>
<div class="stat"><strong><?php echo $enabled ? 'On' : 'Off'; ?></strong> automatic login</div>
</div>

<div class="card"><h3>Settings</h3>
<form method="post" data-zxmg-dirty action="<?php echo zen_href_link(FILENAME_ZENX_AUTOMATIC_LOGIN); ?>">
<?php echo $tokenField; ?>
<input type="hidden" name="zenx_al_action" value="settings">
<div class="grid">
<div>
<?php foreach ($checkboxes as $key => [$label, $hint]) { ?>
<label class="check"><input type="checkbox" name="<?php echo $e($key); ?>" value="1"<?php
    echo ZenxAutomaticLoginManager::setting($key) === '1' ? ' checked' : ''; ?>>
<?php echo $e($label); ?></label>
<p class="hint"><?php echo $e($hint); ?></p>
<?php } ?>
</div>
<div>
<label for="al-days">Remember-me days (1-365)</label>
<input class="form-control" type="number" id="al-days" name="ZENX_AUTOLOGIN_DAYS"
 min="1" max="365" value="<?php echo $e(ZenxAutomaticLoginManager::setting('ZENX_AUTOLOGIN_DAYS')); ?>">
<label for="al-max">Max remembered devices per customer</label>
<input class="form-control" type="number" id="al-max" name="ZENX_AUTOLOGIN_MAX_TOKENS"
 min="1" max="50" value="<?php echo $e(ZenxAutomaticLoginManager::setting('ZENX_AUTOLOGIN_MAX_TOKENS')); ?>">
<label for="al-cookie">Cookie name</label>
<input class="form-control" type="text" id="al-cookie" name="ZENX_AUTOLOGIN_COOKIE_NAME"
 value="<?php echo $e(ZenxAutomaticLoginManager::setting('ZENX_AUTOLOGIN_COOKIE_NAME')); ?>">
</div>
</div>
<div class="zxmg-savebar"><button type="submit" class="btn btn-primary">Save settings</button><span class="zxmg-unsaved">Unsaved changes</span></div>
</form></div>

<div class="card"><h3>Remembered devices (<?php echo $deviceCount; ?>)</h3>
<div class="toolbar">
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_AUTOMATIC_LOGIN); ?>"><?php echo $tokenField; ?>
<input type="hidden" name="zenx_al_action" value="purge_expired">
<button type="submit" class="btn btn-default">Purge expired</button></form>
<form method="post" action="<?php echo zen_href_link(FILENAME_ZENX_AUTOMATIC_LOGIN); ?>"
 onsubmit="return confirm('Sign out ALL remembered devices store-wide?');">
<?php echo $tokenField; ?>
<input type="hidden" name="zenx_al_action" value="revoke_all">
<button type="submit" class="btn btn-danger">Sign out all devices</button></form>
</div>
<?php if ($deviceCount === 0) { ?>
<p class="empty">No remembered devices yet. When a customer logs in with
"Remember me on this device" checked, their device shows up here.</p>
<?php } else { ?>
<div class="table-responsive">
<table class="table table-striped table-hover">
<thead><tr><th>Customer</th><th>Added</th><th>Last used</th><th>Expires</th><th>IP</th><th class="text-right">Actions</th></tr></thead>
<tbody>
<?php while (!$rows->EOF) { $r = $rows->fields; ?>
<tr>
<td><?php echo $e(trim(($r['customers_firstname'] ?? '') . ' ' . ($r['customers_lastname'] ?? ''))); ?><br>
<?php echo $e($r['customers_email_address'] ?? ('#' . (int)$r['customers_id'])); ?></td>
<td><?php echo $e($r['created_at']); ?></td>
<td><?php echo $e($r['last_used_at'] ?? '—'); ?></td>
<td><?php echo $e($r['expires_at']); ?></td>
<td><?php echo $e($r['ip_address']); ?></td>
<td class="actions">
<form method="post" style="display:inline" action="<?php echo zen_href_link(FILENAME_ZENX_AUTOMATIC_LOGIN); ?>"><?php echo $tokenField; ?>
<input type="hidden" name="zenx_al_action" value="revoke_one">
<input type="hidden" name="id" value="<?php echo (int)$r['token_id']; ?>">
<button type="submit" class="btn btn-default">Sign out device</button></form>
<form method="post" style="display:inline" action="<?php echo zen_href_link(FILENAME_ZENX_AUTOMATIC_LOGIN); ?>"><?php echo $tokenField; ?>
<input type="hidden" name="zenx_al_action" value="revoke_customer">
<input type="hidden" name="customers_id" value="<?php echo (int)$r['customers_id']; ?>">
<button type="submit" class="btn btn-default">Sign out customer</button></form>
</td></tr>
<?php $rows->MoveNext(); } ?>
</tbody></table>
</div>
<?php } ?>
</div>
</div>
<script>
(function(){var dirty=false;
document.querySelectorAll('form[data-zxmg-dirty]').forEach(function(f){
  function mark(){dirty=true;var u=f.querySelector('.zxmg-unsaved');if(u)u.classList.add('on');}
  f.addEventListener('input',mark);f.addEventListener('change',mark);
  f.addEventListener('submit',function(){dirty=false;});
});
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
