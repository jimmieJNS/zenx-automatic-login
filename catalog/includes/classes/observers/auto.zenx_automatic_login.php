<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Automatic Login observer: remember-me checkbox injection, token
 * issue on password login / account creation, revoke on logoff.
 * @license GPL-2.0
 */
class zcObserverZenxAutomaticLogin extends base
{
    public function __construct()
    {
        $this->attach($this, [
            'NOTIFY_LOGIN_SUCCESS',
            'NOTIFY_MODULE_END_CREATE_ACCOUNT',
            'NOTIFY_HEADER_START_LOGOFF',
            'NOTIFY_FOOTER_END',
        ]);
    }

    private function manager(): ?string
    {
        $file = dirname(__DIR__) . '/ZenxAutomaticLoginManager.php';
        if (!file_exists($file)) {
            return null;
        }
        require_once $file;
        return 'ZenxAutomaticLoginManager';
    }

    public function updateNotifyLoginSuccess(&$class, $eventID, $paramsArray = [])
    {
        $mgr = $this->manager();
        if ($mgr === null || !$mgr::enabled()) {
            return;
        }
        // A fresh password login is a confirmed session, not an auto-login.
        unset($_SESSION['zenx_autologin']);
        $_SESSION['zenx_autologin_confirmed'] = 1;
        $customersId = (int)($_SESSION['customer_id'] ?? 0);
        if ($customersId <= 0 || !empty($_SESSION['emp_admin_id'])) {
            return;
        }
        if (($_POST['zenx_remember_me'] ?? '') === '1') {
            $mgr::issue($customersId);
        } elseif (($_POST['zenx_remember_me_present'] ?? '') === '1') {
            // Checkbox was shown and left unchecked: forget this device.
            $mgr::revokeCurrentCookieToken();
        }
    }

    public function updateNotifyModuleEndCreateAccount(&$class, $eventID, $paramsArray = [])
    {
        $mgr = $this->manager();
        if ($mgr === null || !$mgr::enabled()) {
            return;
        }
        if ($mgr::setting('ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT') !== '1') {
            return;
        }
        $customersId = (int)($_SESSION['customer_id'] ?? 0);
        if ($customersId > 0 && ($_POST['zenx_remember_me'] ?? '') === '1') {
            $_SESSION['zenx_autologin_confirmed'] = 1;
            $mgr::issue($customersId);
        }
    }

    public function updateNotifyHeaderStartLogoff(&$class, $eventID, $paramsArray = [])
    {
        $mgr = $this->manager();
        if ($mgr === null) {
            return;
        }
        // Logoff means logoff: this device's token is revoked, so the
        // customer is not silently logged back in on the next visit.
        $mgr::revokeCurrentCookieToken();
    }

    public function updateNotifyFooterEnd(&$class, $eventID, $paramsArray = [])
    {
        $mgr = $this->manager();
        if ($mgr === null || !$mgr::enabled()) {
            return;
        }
        $page = (string)($_GET['main_page'] ?? 'index');
        if ($page === 'account' && !empty($_SESSION['customer_id'])) {
            $url = zen_href_link('zenx_automatic_login', '', 'SSL');
            $label = defined('ZENX_AUTOLOGIN_ACCOUNT_LINK')
                ? ZENX_AUTOLOGIN_ACCOUNT_LINK : 'Remembered devices / automatic login';
            echo '<script>(function(){var a=document.createElement("a");a.href='
                . json_encode($url) . ';a.textContent=' . json_encode($label) . ';'
                . 'a.className="zenx-autologin-account-link";'
                . 'var t=document.querySelector("#accountDefault .content,#accountDefault,main,.centerColumn");'
                . 'if(t){var p=document.createElement("p");p.appendChild(a);t.appendChild(p);}})();</script>' . "\n";
            return;
        }
        // Login forms (page, sidebox, header) always get the checkbox;
        // create-account forms only when that setting is on.
        $allowCreate = $mgr::setting('ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT') === '1'
            ? 'true' : 'false';
        if (!empty($_SESSION['customer_id'])) {
            return;
        }
        $checked = $mgr::setting('ZENX_AUTOLOGIN_CHECKED_DEFAULT') === '1' ? ' checked' : '';
        $label = defined('ZENX_AUTOLOGIN_REMEMBER_ME')
            ? ZENX_AUTOLOGIN_REMEMBER_ME : 'Remember me on this device';
        $html = '<div class="zenx-remember-me" style="margin:.6rem 0">'
            . '<input type="hidden" name="zenx_remember_me_present" value="1">'
            . '<label><input type="checkbox" name="zenx_remember_me" value="1"' . $checked . '> '
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</label></div>';
        echo '<script>(function(){var h=' . json_encode($html) . ';var allowCreate=' . $allowCreate . ';'
            . 'document.querySelectorAll("form").forEach(function(f){'
            . 'if(f.querySelector(".zenx-remember-me"))return;'
            . 'var action=f.getAttribute("action")||"";'
            . 'var isLoginForm=action.indexOf("main_page=login")>-1||f.name==="login";'
            . 'var isCreateForm=action.indexOf("main_page=create_account")>-1;'
            . 'if(isCreateForm&&!allowCreate)return;'
            . 'if(!isLoginForm&&!isCreateForm)return;'
            . 'if(!f.querySelector("input[type=password]"))return;'
            . 'var wrap=document.createElement("div");wrap.innerHTML=h;var node=wrap.firstChild;'
            . 'var btn=f.querySelector("button[type=submit],input[type=submit]");'
            . 'if(btn&&btn.parentNode){btn.parentNode.insertBefore(node,btn);}else{f.appendChild(node);}'
            . '});})();</script>' . "\n";
    }
}

// Legacy class-name alias so companion plugins/templates that
// still reference the pre-rename name keep working.
if (!class_exists('zcObserverJnsAutomaticLogin', false)) {
    class_alias('zcObserverZenxAutomaticLogin', 'zcObserverJnsAutomaticLogin');
}
