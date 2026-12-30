<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Automatic Login installer. Idempotent: schema and settings are
 * created only if missing, so upgrades preserve tokens and settings.
 * Uninstall removes the admin menu entry and settings; the token table is
 * kept (documented purge SQL in README) so a reinstall does not silently
 * sign every remembered customer out.
 */
class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys)
     *  arrived in Zen Cart 2.0.1; on 2.0.0 do the same work directly. */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $exists = $db->Execute("SELECT configuration_id FROM " . $configTable
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform($configTable, $data);
    }

    private function zenxDeleteConfigurationKeys(array $keys): void
    {
        if (method_exists($this, 'deleteConfigurationKeys')) {
            $this->deleteConfigurationKeys($keys);
            return;
        }
        if (empty($keys)) return;
        global $db;
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION
            : (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'configuration';
        $list = implode("','", array_map(static fn ($v) => $db->prepare_input((string)$v), $keys));
        $db->Execute("DELETE FROM " . $configTable
            . " WHERE configuration_key IN ('" . $list . "')");
    }
    public static function settingDefs(): array
    {
        return [
            'ZENX_AUTOLOGIN_ENABLED' => ['Automatic Login Enabled (1/0)', '1'],
            'ZENX_AUTOLOGIN_DAYS' => ['Remember-Me Days', '30'],
            'ZENX_AUTOLOGIN_CHECKED_DEFAULT' => ['Remember-Me Checkbox Checked by Default (1/0)', '0'],
            'ZENX_AUTOLOGIN_SHOW_CREATE_ACCOUNT' => ['Show Checkbox on Create Account (1/0)', '1'],
            'ZENX_AUTOLOGIN_MAX_TOKENS' => ['Max Remembered Devices per Customer', '10'],
            'ZENX_AUTOLOGIN_REQUIRE_PASSWORD_CHECKOUT' => ['Require Password Before Checkout if Auto-Logged In (1/0)', '0'],
            'ZENX_AUTOLOGIN_COOKIE_NAME' => ['Remember-Me Cookie Name', 'zenx_remember'],
        ];
    }

    /**
     * v1.0.1 rename migration. Releases up to v1.0.0 shipped under
     * the legacy plugin folder/identity named in $legacy below;
     * v1.0.1 ships as ZenxAutomaticLogin with zenx_* names throughout.
     * Configuration keys and zenx_ tables did not change, so all
     * merchant settings and data carry over untouched. This moves
     * the legacy plugin registration history and admin-profile
     * access to the new names, removes the legacy registration and
     * admin page, and rewrites stored set_function/use_function
     * references that named legacy helpers. The legacy strings in
     * this one method are kept solely to find and migrate them.
     * After installing v1.0.1 the old plugin folder can be
     * deleted.
     */
    private function migrateRenamedPlugin(): void
    {
        global $db;
        $legacy = [
            'unique_key' => 'JnsAutomaticLogin',
            'page_keys' => ['configJnsAutomaticLogin' => 'configZenxAutomaticLogin'],
            'stored_refs' => ['jns_automatic_login' => 'zenx_automatic_login', 'JnsAutomaticLogin' => 'ZenxAutomaticLogin'],
        ];
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $tableExists = static function (string $table) use ($db): bool {
            $check = $db->Execute("SHOW TABLES LIKE '" . str_replace('_', '\\_', $table) . "'");
            return !$check->EOF;
        };
        $versionsTable = $prefix . 'plugin_control_versions';
        if ($tableExists($versionsTable)) {
            $db->Execute("UPDATE `" . $versionsTable . "` SET unique_key = 'ZenxAutomaticLogin'"
                . " WHERE unique_key = '" . zen_db_input($legacy['unique_key']) . "'");
        }
        $pluginTable = defined('TABLE_PLUGIN_CONTROL')
            ? TABLE_PLUGIN_CONTROL
            : $prefix . 'plugin_control';
        if ($tableExists($pluginTable)) {
            $db->Execute("DELETE FROM `" . $pluginTable . "` WHERE unique_key = '"
                . zen_db_input($legacy['unique_key']) . "'");
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES
            : $prefix . 'admin_pages_to_profiles';
        if ($tableExists($profilesTable)) {
            foreach ($legacy['page_keys'] as $oldKey => $newKey) {
                $db->Execute("INSERT IGNORE INTO `" . $profilesTable . "` (profile_id, page_key)"
                    . " SELECT profile_id, '" . zen_db_input($newKey) . "' FROM `" . $profilesTable . "`"
                    . " WHERE page_key = '" . zen_db_input($oldKey) . "'");
                $db->Execute("DELETE FROM `" . $profilesTable . "` WHERE page_key = '"
                    . zen_db_input($oldKey) . "'");
            }
        }
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(array_keys($legacy['page_keys']));
        }
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION
            : $prefix . 'configuration';
        if ($tableExists($configTable) && !empty($legacy['stored_refs'])) {
            $where = [];
            foreach (array_keys($legacy['stored_refs']) as $oldRef) {
                $where[] = "INSTR(set_function, '" . zen_db_input($oldRef) . "') > 0";
                $where[] = "INSTR(use_function, '" . zen_db_input($oldRef) . "') > 0";
            }
            $rows = $db->Execute("SELECT configuration_id, set_function, use_function FROM `"
                . $configTable . "` WHERE " . implode(' OR ', $where));
            while (!$rows->EOF) {
                $setFunction = str_replace(array_keys($legacy['stored_refs']),
                    array_values($legacy['stored_refs']), (string)($rows->fields['set_function'] ?? ''));
                $useFunction = str_replace(array_keys($legacy['stored_refs']),
                    array_values($legacy['stored_refs']), (string)($rows->fields['use_function'] ?? ''));
                $db->Execute("UPDATE `" . $configTable . "` SET set_function = '"
                    . zen_db_input($setFunction) . "', use_function = '"
                    . zen_db_input($useFunction) . "' WHERE configuration_id = "
                    . (int)$rows->fields['configuration_id']);
                $rows->MoveNext();
            }
        }
    }

    protected function executeInstall()
    {
        $this->migrateRenamedPlugin();
        global $db;
        require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxAutomaticLoginManager.php';
        ZenxAutomaticLoginManager::ensureSchema();

        // Resolve the configuration group by title so a group id already
        // used by another plugin on a vanilla store is never hijacked.
        $groupId = 0;
        $check = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Automatic Login' LIMIT 1");
        if (!$check->EOF) {
            $groupId = (int)$check->fields['configuration_group_id'];
        } else {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                . " (configuration_group_title, configuration_group_description, sort_order, visible)"
                . " VALUES ('zenX Automatic Login', 'Secure remember-me settings (Configuration > Automatic Login)', 910, 0)");
            $groupId = (int)$db->Insert_ID();
        }
        $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP
            . " SET visible = 0 WHERE configuration_group_id = " . $groupId);
        $sort = 10;
        foreach (self::settingDefs() as $key => [$title, $default]) {
            $this->zenxAddConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed in Configuration > Automatic Login.',
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ]);
        }
        zen_deregister_admin_pages(['configZenxAutomaticLogin']);
        zen_register_admin_page('configZenxAutomaticLogin', 'BOX_CONFIGURATION_ZENX_AUTOMATIC_LOGIN',
            'FILENAME_ZENX_AUTOMATIC_LOGIN', '', 'configuration', 'Y', 91);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'configZenxAutomaticLogin')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null)
    {
        $this->migrateRenamedPlugin();
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }
    /** Remove this plugin's Configuration section once its keys are
     *  gone. Only deletes the group row when no configuration rows
     *  remain in it, so a shared group (e.g. the common "zenX"
     *  group) survives while another plugin still uses it. */
    private function zenxDeleteEmptyConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        $db->Execute("DELETE FROM " . $groupTable
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'"
            . " AND NOT EXISTS (SELECT 1 FROM " . $configTable
            . " WHERE " . $configTable . ".configuration_group_id = "
            . $groupTable . ".configuration_group_id)");
    }

    /** Hide this plugin's Configuration section on uninstall while
     *  keeping its setting values for a reinstall (documented in
     *  README/INSTRUCTIONS, with purge SQL there). */
    private function zenxHideConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $db->Execute("UPDATE " . $groupTable . " SET visible = 0"
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'");
    }



    protected function executeUninstall()
    {
        // Token table kept on uninstall (see README purge SQL); settings and
        // the admin menu entry are removed.
        zen_deregister_admin_pages(['configZenxAutomaticLogin']);
        $this->zenxDeleteConfigurationKeys(array_keys(self::settingDefs()));
        $this->zenxDeleteEmptyConfigurationGroup('zenX Automatic Login');
        parent::executeUninstall();
    }
}
