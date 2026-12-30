<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Automatic Login — secure "remember me" for Zen Cart.
 *
 * Original implementation. Unlike legacy automatic-login mods, the cookie
 * never contains the customer's password or password hash. It contains a
 * random selector + validator pair; only a SHA-256 hash of the validator is
 * stored server-side. The validator rotates on every automatic login, a
 * short grace window tolerates parallel requests, and a validator mismatch
 * for a known selector is treated as possible token theft (all of that
 * customer's tokens are revoked). Tokens also die when the account password
 * changes, on logoff (that device), and at expiry.
 *
 * @license GPL-2.0
 */
class ZenxAutomaticLoginManager
{
    public const COOKIE_DEFAULT = 'zenx_remember';

    public static function defaults(): array
    {
        return [
            'ZENX_AUTOLOGIN_ENABLED' => '1',
            'ZENX_AUTOLOGIN_DAYS' => '30',
            'ZENX_AUTOLOGIN_CHECKED_DEFAULT' => '0',
            'ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT' => '1',
            'ZENX_AUTOLOGIN_MAX_TOKENS' => '10',
            'ZENX_AUTOLOGIN_REQUIRE_PASSWORD_CHECKOUT' => '0',
            'ZENX_AUTOLOGIN_COOKIE_NAME' => self::COOKIE_DEFAULT,
        ];
    }

    public static function setting(string $key): string
    {
        if (defined($key)) {
            return (string)constant($key);
        }
        $defaults = self::defaults();
        return $defaults[$key] ?? '';
    }

    public static function enabled(): bool
    {
        return self::setting('ZENX_AUTOLOGIN_ENABLED') === '1';
    }

    public static function days(): int
    {
        $days = (int)self::setting('ZENX_AUTOLOGIN_DAYS');
        return max(1, min(365, $days > 0 ? $days : 30));
    }

    public static function cookieName(): string
    {
        $name = preg_replace('/[^A-Za-z0-9_-]/', '', self::setting('ZENX_AUTOLOGIN_COOKIE_NAME'));
        return $name !== '' ? $name : self::COOKIE_DEFAULT;
    }

    public static function table(): string
    {
        return DB_PREFIX . 'zenx_remember_tokens';
    }

    public static function ensureSchema(): void
    {
        global $db;
        $db->Execute(
            "CREATE TABLE IF NOT EXISTS " . self::table() . " ("
            . "token_id int(11) unsigned NOT NULL AUTO_INCREMENT,"
            . "customers_id int(11) NOT NULL,"
            . "selector varchar(32) NOT NULL,"
            . "validator_hash char(64) NOT NULL,"
            . "prev_validator_hash char(64) NOT NULL DEFAULT '',"
            . "prev_valid_until datetime DEFAULT NULL,"
            . "pwd_fingerprint char(64) NOT NULL DEFAULT '',"
            . "user_agent_hash char(64) NOT NULL DEFAULT '',"
            . "ip_address varchar(45) NOT NULL DEFAULT '',"
            . "created_at datetime NOT NULL,"
            . "last_used_at datetime DEFAULT NULL,"
            . "expires_at datetime NOT NULL,"
            . "PRIMARY KEY (token_id),"
            . "UNIQUE KEY uq_selector (selector),"
            . "KEY idx_customer (customers_id),"
            . "KEY idx_expires (expires_at)"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        );
    }

    public static function saveSetting(string $key, string $value): void
    {
        global $db;
        if (!array_key_exists($key, self::defaults())) {
            return;
        }
        $sql = "UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = :value:"
            . " WHERE configuration_key = :key:";
        $sql = $db->bindVars($sql, ':value:', $value, 'string');
        $sql = $db->bindVars($sql, ':key:', $key, 'string');
        $db->Execute($sql);
    }

    private static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return (($_SERVER['SERVER_PORT'] ?? '') == 443)
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    private static function cookiePath(): string
    {
        $path = defined('DIR_WS_CATALOG') ? (string)DIR_WS_CATALOG : '/';
        return $path !== '' ? $path : '/';
    }

    public static function setCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie(self::cookieName(), $value, [
            'expires' => $expires,
            'path' => self::cookiePath(),
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::cookieName()] = $value;
    }

    public static function clearCookie(): void
    {
        if (!headers_sent()) {
            setcookie(self::cookieName(), '', [
                'expires' => time() - 3600,
                'path' => self::cookiePath(),
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[self::cookieName()]);
    }

    private static function passwordFingerprint(int $customersId): string
    {
        global $db;
        $rs = $db->Execute(
            "SELECT customers_password FROM " . TABLE_CUSTOMERS
            . " WHERE customers_id = " . (int)$customersId . " LIMIT 1"
        );
        if ($rs->EOF) {
            return '';
        }
        // Hash of the stored password hash: lets a password change revoke
        // tokens without ever putting password material in the cookie.
        return hash('sha256', (string)$rs->fields['customers_password']);
    }

    private static function prune(int $customersId): void
    {
        global $db;
        $db->Execute("DELETE FROM " . self::table() . " WHERE expires_at < NOW()");
        $max = max(1, min(50, (int)self::setting('ZENX_AUTOLOGIN_MAX_TOKENS') ?: 10));
        $rs = $db->Execute(
            "SELECT token_id FROM " . self::table()
            . " WHERE customers_id = " . (int)$customersId
            . " ORDER BY COALESCE(last_used_at, created_at) DESC, token_id DESC"
        );
        $keep = 0;
        while (!$rs->EOF) {
            $keep++;
            if ($keep > $max) {
                $db->Execute("DELETE FROM " . self::table()
                    . " WHERE token_id = " . (int)$rs->fields['token_id']);
            }
            $rs->MoveNext();
        }
    }

    /** Issue a fresh token for this device and set the cookie. */
    public static function issue(int $customersId): bool
    {
        global $db;
        if (!self::enabled() || $customersId <= 0) {
            return false;
        }
        self::ensureSchema();
        // Replace any token this browser already holds (same device re-login).
        self::revokeCurrentCookieToken(false);
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $expires = time() + self::days() * 86400;
        $sql = "INSERT INTO " . self::table()
            . " (customers_id, selector, validator_hash, pwd_fingerprint, user_agent_hash,"
            . " ip_address, created_at, expires_at) VALUES (:cid:, :sel:, :hash:, :pwd:, :ua:, :ip:, NOW(), :exp:)";
        $sql = $db->bindVars($sql, ':cid:', $customersId, 'integer');
        $sql = $db->bindVars($sql, ':sel:', $selector, 'string');
        $sql = $db->bindVars($sql, ':hash:', hash('sha256', $validator), 'string');
        $sql = $db->bindVars($sql, ':pwd:', self::passwordFingerprint($customersId), 'string');
        $sql = $db->bindVars($sql, ':ua:', hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 'string');
        $sql = $db->bindVars($sql, ':ip:', function_exists('zen_get_ip_address') ? zen_get_ip_address() : '', 'string');
        $sql = $db->bindVars($sql, ':exp:', date('Y-m-d H:i:s', $expires), 'string');
        $db->Execute($sql);
        self::prune($customersId);
        self::setCookie($selector . '.' . $validator, $expires);
        $_SESSION['zenx_autologin_device'] = $selector;
        return true;
    }

    /** @return array{0:string,1:string}|null [selector, validator] */
    public static function parseCookie(): ?array
    {
        $raw = (string)($_COOKIE[self::cookieName()] ?? '');
        if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $raw, $m)) {
            return null;
        }
        return [$m[1], $m[2]];
    }

    public static function revokeCurrentCookieToken(bool $clearCookie = true): void
    {
        global $db;
        $parsed = self::parseCookie();
        if ($parsed !== null) {
            $sql = "DELETE FROM " . self::table() . " WHERE selector = :sel:";
            $sql = $db->bindVars($sql, ':sel:', $parsed[0], 'string');
            $db->Execute($sql);
        }
        if ($clearCookie) {
            self::clearCookie();
        }
        unset($_SESSION['zenx_autologin_device']);
    }

    public static function revokeAllForCustomer(int $customersId): void
    {
        global $db;
        $db->Execute("DELETE FROM " . self::table()
            . " WHERE customers_id = " . (int)$customersId);
    }

    /**
     * Try to log the visitor in from the remember-me cookie.
     * Called early (auto-load point 132, before customer-auth redirects).
     */
    public static function attemptAutoLogin(): void
    {
        global $db;
        if (!self::enabled()) {
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'
            && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            return; // never authenticate a POST from a cookie alone
        }
        $page = (string)($_GET['main_page'] ?? 'index');
        if (in_array($page, ['logoff'], true) || isset($_GET['hmac'])) {
            return;
        }
        if (!empty($_SESSION['customer_id']) || !empty($_SESSION['customer_guest_id'])
            || !empty($_SESSION['emp_admin_id'])) {
            return;
        }
        $parsed = self::parseCookie();
        if ($parsed === null) {
            if (isset($_COOKIE[self::cookieName()])) {
                self::clearCookie();
            }
            return;
        }
        [$selector, $validator] = $parsed;
        self::ensureSchema();
        $sql = "SELECT * FROM " . self::table() . " WHERE selector = :sel: LIMIT 1";
        $sql = $db->bindVars($sql, ':sel:', $selector, 'string');
        $rs = $db->Execute($sql);
        if ($rs->EOF) {
            self::clearCookie();
            return;
        }
        $row = $rs->fields;
        $customersId = (int)$row['customers_id'];
        if (strtotime((string)$row['expires_at']) < time()) {
            self::revokeCurrentCookieToken();
            return;
        }
        $presented = hash('sha256', $validator);
        $isCurrent = hash_equals((string)$row['validator_hash'], $presented);
        $isPrevious = !$isCurrent
            && (string)$row['prev_validator_hash'] !== ''
            && hash_equals((string)$row['prev_validator_hash'], $presented)
            && !empty($row['prev_valid_until'])
            && strtotime((string)$row['prev_valid_until']) >= time();
        if (!$isCurrent && !$isPrevious) {
            // Known selector, wrong validator: possible stolen-cookie replay.
            self::revokeAllForCustomer($customersId);
            self::clearCookie();
            return;
        }
        // Password changed since the token was issued -> token dies.
        $fingerprint = self::passwordFingerprint($customersId);
        if ($fingerprint === ''
            || ((string)$row['pwd_fingerprint'] !== ''
                && !hash_equals((string)$row['pwd_fingerprint'], $fingerprint))) {
            self::revokeAllForCustomer($customersId);
            self::clearCookie();
            return;
        }
        $check = $db->Execute(
            "SELECT customers_authorization FROM " . TABLE_CUSTOMERS
            . " WHERE customers_id = " . $customersId . " LIMIT 1"
        );
        if ($check->EOF || (int)$check->fields['customers_authorization'] === 4) {
            self::revokeAllForCustomer($customersId);
            self::clearCookie();
            return;
        }
        if (!class_exists('Customer') || empty($_SESSION['cart'])) {
            return;
        }
        $customer = new Customer();
        if (!$customer->login($customersId, true)) {
            self::revokeCurrentCookieToken();
            return;
        }
        if (defined('SESSION_RECREATE') && SESSION_RECREATE === 'True') {
            if (function_exists('whos_online_session_recreate')
                && function_exists('zen_session_recreate')) {
                zen_session_recreate();
            } elseif (session_status() === PHP_SESSION_ACTIVE) {
                // Early auto-load point: whos_online helpers are not loaded
                // yet, so regenerate the session id directly (fixation
                // protection) and preserve the session data.
                $saveSession = $_SESSION;
                session_regenerate_id(true);
                $_SESSION = $saveSession;
            }
        }
        $_SESSION['zenx_autologin'] = 1;
        $_SESSION['zenx_autologin_device'] = $selector;
        unset($_SESSION['zenx_autologin_confirmed']);
        if ($isCurrent) {
            // Rotate the validator; keep the old one valid briefly so a
            // parallel request with the pre-rotation cookie still works.
            $newValidator = bin2hex(random_bytes(32));
            $expires = time() + self::days() * 86400;
            $sql = "UPDATE " . self::table()
                . " SET prev_validator_hash = validator_hash,"
                . " prev_valid_until = DATE_ADD(NOW(), INTERVAL 60 SECOND),"
                . " validator_hash = :hash:, last_used_at = NOW(), expires_at = :exp:,"
                . " ip_address = :ip:, user_agent_hash = :ua:"
                . " WHERE token_id = " . (int)$row['token_id'];
            $sql = $db->bindVars($sql, ':hash:', hash('sha256', $newValidator), 'string');
            $sql = $db->bindVars($sql, ':exp:', date('Y-m-d H:i:s', $expires), 'string');
            $sql = $db->bindVars($sql, ':ip:', function_exists('zen_get_ip_address') ? zen_get_ip_address() : '', 'string');
            $sql = $db->bindVars($sql, ':ua:', hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 'string');
            $db->Execute($sql);
            self::setCookie($selector . '.' . $newValidator, $expires);
        } else {
            $db->Execute("UPDATE " . self::table()
                . " SET last_used_at = NOW() WHERE token_id = " . (int)$row['token_id']);
        }
        global $zco_notifier;
        if (isset($zco_notifier)) {
            $zco_notifier->notify('NOTIFY_ZENX_AUTOLOGIN_SUCCESS', $customersId);
        }
    }

    /** Optional step-up: require password before checkout / password change. */
    public static function enforceStepUp(): void
    {
        if (self::setting('ZENX_AUTOLOGIN_REQUIRE_PASSWORD_CHECKOUT') !== '1') {
            return;
        }
        if (empty($_SESSION['zenx_autologin']) || !empty($_SESSION['zenx_autologin_confirmed'])) {
            return;
        }
        $page = (string)($_GET['main_page'] ?? 'index');
        $guarded = ['checkout_shipping', 'checkout_payment', 'checkout_confirmation',
            'checkout_process', 'account_password'];
        if (!in_array($page, $guarded, true)) {
            return;
        }
        $_SESSION['zenx_autologin_return'] = $page;
        zen_redirect(zen_href_link('zenx_automatic_login', 'action=confirm', 'SSL'));
    }
}

// Legacy class-name alias so companion plugins/templates that
// still reference the pre-rename name keep working.
if (!class_exists('JnsAutomaticLoginManager', false)) {
    class_alias('ZenxAutomaticLoginManager', 'JnsAutomaticLoginManager');
}
