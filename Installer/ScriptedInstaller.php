<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Check Payment installer.
 *
 * Seeds the payment-module configuration (starting OFF), creates the
 * Awaiting Check Payment order status if needed, creates the form-email
 * audit/dedupe table, and registers zenx_check.php in the installed
 * payment modules list. Existing configuration values are preserved on
 * upgrade/reinstall. Uninstall removes the payment configuration and
 * installed-module entry and drops the email audit table; the order
 * status is kept so existing check orders keep their status name.
 *
 * @license GNU General Public License v2.0
 */
class ScriptedInstaller extends ScriptedInstallBase
{
    private const CONFIG_KEYS = [
        'MODULE_PAYMENT_ZENX_CHECK_STATUS',
        'MODULE_PAYMENT_ZENX_CHECK_PAYTO',
        'MODULE_PAYMENT_ZENX_CHECK_MAIL_ADDRESS',
        'MODULE_PAYMENT_ZENX_CHECK_RETURN_EMAIL',
        'MODULE_PAYMENT_ZENX_CHECK_RETURN_FAX',
        'MODULE_PAYMENT_ZENX_CHECK_EMAIL_FORM',
        'MODULE_PAYMENT_ZENX_CHECK_RETURNED_FEE',
        'MODULE_PAYMENT_ZENX_CHECK_ZONE',
        'MODULE_PAYMENT_ZENX_CHECK_SORT_ORDER',
        'MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID',
    ];

    private function table(): string
    {
        return (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'zenx_check_payment_emails';
    }

    private function ensureAwaitingStatus(): int
    {
        global $db;
        $existing = $db->Execute(
            "SELECT orders_status_id FROM " . TABLE_ORDERS_STATUS
            . " WHERE orders_status_name = 'Awaiting Check Payment' ORDER BY language_id, orders_status_id LIMIT 1"
        );
        if (!$existing->EOF) {
            return (int)$existing->fields['orders_status_id'];
        }
        $max = $db->Execute("SELECT COALESCE(MAX(orders_status_id), 0) AS mx FROM " . TABLE_ORDERS_STATUS);
        $statusId = (int)$max->fields['mx'] + 1;
        $languages = $db->Execute("SELECT languages_id FROM " . TABLE_LANGUAGES . " ORDER BY languages_id");
        $inserted = false;
        foreach ($languages as $language) {
            zen_db_perform(TABLE_ORDERS_STATUS, [
                'orders_status_id' => $statusId,
                'language_id' => (int)$language['languages_id'],
                'orders_status_name' => 'Awaiting Check Payment',
                'sort_order' => $statusId,
                'orders_status_color_code' => '#b45309',
            ]);
            $inserted = true;
        }
        if (!$inserted) {
            zen_db_perform(TABLE_ORDERS_STATUS, [
                'orders_status_id' => $statusId,
                'language_id' => 1,
                'orders_status_name' => 'Awaiting Check Payment',
                'sort_order' => $statusId,
                'orders_status_color_code' => '#b45309',
            ]);
        }
        return $statusId;
    }

    private function installSettings(): void
    {
        global $db;
        $statusId = $this->ensureAwaitingStatus();
        $payee = defined('STORE_NAME') ? (string)STORE_NAME : '';
        $mailAddress = defined('STORE_NAME_ADDRESS') ? (string)STORE_NAME_ADDRESS : $payee;
        $returnEmail = defined('STORE_OWNER_EMAIL_ADDRESS') ? (string)STORE_OWNER_EMAIL_ADDRESS : '';
        $defs = [
            'MODULE_PAYMENT_ZENX_CHECK_STATUS' => [
                'Enable Check Payment', 'False',
                'Accept check payments? Starts OFF until configured. Customers are emailed a form to sign and send back with a voided check by email, fax, or mail; orders are held until received and payment clears.',
                "zen_cfg_select_option(['True', 'False'], ", null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_PAYTO' => [
                'Payee Name', $payee,
                'Name the check authorization is made out to / authorizes to debit the account.', null, null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_MAIL_ADDRESS' => [
                'Mail Signed Form To', $mailAddress,
                'Postal address for mailing the signed form and voided check back.', null, null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_RETURN_EMAIL' => [
                'Email Signed Form To', $returnEmail,
                'Email address customers can send the signed form and voided check back to. Leave blank to not offer email return.', null, null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_RETURN_FAX' => [
                'Fax Signed Form To', '',
                'Fax number customers can fax the signed form and voided check back to. Leave blank to not offer fax return.', null, null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_EMAIL_FORM' => [
                'Email Authorization Form', 'True',
                'Automatically email the customer a printable, order-specific check authorization form PDF after checkout?',
                "zen_cfg_select_option(['True', 'False'], ", null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_RETURNED_FEE' => [
                'Returned Check Fee', '35.00',
                'Returned check fee shown on the authorization form.', null, null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_ZONE' => [
                'Payment Zone', '0',
                'If a zone is selected, only enable this payment method for that zone.',
                'zen_cfg_pull_down_zone_classes(', 'zen_get_zone_class_title',
            ],
            'MODULE_PAYMENT_ZENX_CHECK_SORT_ORDER' => [
                'Sort Order of Display', '2',
                'Sort order of display. Lowest is displayed first.', null, null,
            ],
            'MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID' => [
                'Set Order Status', (string)$statusId,
                'Status for check orders while waiting for the signed form and cleared payment. Do not ship orders in this status.',
                'zen_cfg_pull_down_order_statuses(', 'zen_get_order_status_name',
            ],
        ];
        $sort = 1;
        foreach ($defs as $key => [$title, $value, $description, $setFunction, $useFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $value,
                'configuration_description' => $description,
                'configuration_group_id' => 6,
                'sort_order' => $sort,
            ];
            if ($setFunction !== null) {
                $properties['set_function'] = $setFunction;
            }
            if ($useFunction !== null) {
                $properties['use_function'] = $useFunction;
            }
            $this->addConfigurationKey($key, $properties);
            $sort++;
        }

        $db->Execute(
            "CREATE TABLE IF NOT EXISTS " . $this->table() . " ("
            . "orders_id INT NOT NULL, "
            . "status VARCHAR(32) NOT NULL DEFAULT 'sending', "
            . "created_at DATETIME NOT NULL, "
            . "updated_at DATETIME NULL, "
            . "PRIMARY KEY (orders_id)"
            . ") ENGINE=MyISAM DEFAULT CHARSET=utf8mb4"
        );

        // Register in the installed payment modules list (idempotent).
        $installed = $db->Execute(
            "SELECT configuration_value FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = 'MODULE_PAYMENT_INSTALLED' LIMIT 1"
        );
        if (!$installed->EOF) {
            $modules = array_filter(array_map('trim', explode(';', (string)$installed->fields['configuration_value'])));
            if (!in_array('zenx_check.php', $modules, true)) {
                $modules[] = 'zenx_check.php';
                $db->Execute(
                    "UPDATE " . TABLE_CONFIGURATION
                    . " SET configuration_value = '" . zen_db_input(implode(';', $modules)) . "'"
                    . " WHERE configuration_key = 'MODULE_PAYMENT_INSTALLED'"
                );
            }
        }
    }

    protected function executeInstall()
    {
        $this->installSettings();
        return parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion)
    {
        $this->installSettings();
        return parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        global $db;
        $installed = $db->Execute(
            "SELECT configuration_value FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = 'MODULE_PAYMENT_INSTALLED' LIMIT 1"
        );
        if (!$installed->EOF) {
            $modules = array_filter(array_map('trim', explode(';', (string)$installed->fields['configuration_value'])));
            $modules = array_values(array_diff($modules, ['zenx_check.php']));
            $db->Execute(
                "UPDATE " . TABLE_CONFIGURATION
                . " SET configuration_value = '" . zen_db_input(implode(';', $modules)) . "'"
                . " WHERE configuration_key = 'MODULE_PAYMENT_INSTALLED'"
            );
        }
        $this->deleteConfigurationKeys(self::CONFIG_KEYS);
        $db->Execute("DROP TABLE IF EXISTS " . $this->table());
        return parent::executeUninstall();
    }
}
