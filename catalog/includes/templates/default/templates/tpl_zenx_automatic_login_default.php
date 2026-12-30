<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Automatic Login customer page template. @license GPL-2.0 */
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="'
    . $e($_SESSION['securityToken'] ?? '') . '">';
?>
<div class="centerColumn" id="zenxAutomaticLogin">
<h1>Remembered devices</h1>
<?php if (!empty($zenxAutologinError)) { ?>
<p class="alert alert-danger"><?php echo $e($zenxAutologinError); ?></p>
<?php } ?>
<?php if (($zenxAutologinAction ?? '') === 'confirm' && !empty($_SESSION['zenx_autologin'])) { ?>
<p>For your security, please enter your password to continue.</p>
<form method="post" action="<?php echo zen_href_link('zenx_automatic_login', 'action=confirm', 'SSL'); ?>">
<?php echo $tokenField; ?>
<label>Password <input type="password" name="password" autocomplete="current-password" required></label>
<button type="submit">Continue</button>
</form>
<?php } ?>
<p>These devices can sign in automatically. Signing a device out here takes
effect the next time it visits. Changing your password also signs out every
remembered device.</p>
<?php if (empty($zenxAutologinTokens)) { ?>
<p>No remembered devices. Check “Remember me on this device” the next time
you log in to add one.</p>
<?php } else { ?>
<table class="table">
<thead><tr><th>Device</th><th>Added</th><th>Last used</th><th>Expires</th><th></th></tr></thead>
<tbody>
<?php foreach ($zenxAutologinTokens as $t) {
    $isThis = !empty($_SESSION['zenx_autologin_device'])
        && hash_equals((string)$_SESSION['zenx_autologin_device'], (string)$t['selector']);
?>
<tr>
<td><?php echo $isThis ? 'This device' : 'Remembered device'; ?></td>
<td><?php echo $e($t['created_at']); ?></td>
<td><?php echo $e($t['last_used_at'] ?? '—'); ?></td>
<td><?php echo $e($t['expires_at']); ?></td>
<td>
<form method="post" action="<?php echo zen_href_link('zenx_automatic_login', 'action=revoke_one', 'SSL'); ?>">
<?php echo $tokenField; ?>
<input type="hidden" name="token_id" value="<?php echo (int)$t['token_id']; ?>">
<button type="submit">Sign out</button>
</form>
</td>
</tr>
<?php } ?>
</tbody>
</table>
<form method="post" action="<?php echo zen_href_link('zenx_automatic_login', 'action=revoke_all', 'SSL'); ?>"
      onsubmit="return confirm('Sign out all remembered devices?');">
<?php echo $tokenField; ?>
<button type="submit">Sign out all remembered devices</button>
</form>
<?php } ?>
</div>
