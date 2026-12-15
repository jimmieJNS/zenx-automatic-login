<?php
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

    protected function executeInstall()
    {
        global $db;
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsAutomaticLoginManager.php';
        JnsAutomaticLoginManager::ensureSchema();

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
            $this->addConfigurationKey($key, [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => 'Managed in Configuration > Automatic Login.',
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ]);
        }
        zen_deregister_admin_pages(['configJnsAutomaticLogin']);
        zen_register_admin_page('configJnsAutomaticLogin', 'BOX_CONFIGURATION_JNS_AUTOMATIC_LOGIN',
            'FILENAME_JNS_AUTOMATIC_LOGIN', '', 'configuration', 'Y', 91);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'configJnsAutomaticLogin')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion)
    {
        $this->executeInstall();
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        // Token table kept on uninstall (see README purge SQL); settings and
        // the admin menu entry are removed.
        zen_deregister_admin_pages(['configJnsAutomaticLogin']);
        $this->deleteConfigurationKeys(array_keys(self::settingDefs()));
        parent::executeUninstall();
    }
}
