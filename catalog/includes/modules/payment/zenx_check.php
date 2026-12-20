<?php
/**
 * zenX Check Payment module.
 *
 * The customer chooses Check at checkout, is automatically emailed a
 * printable authorization form for the order, then signs it and sends
 * it back with a voided check by email, fax, or mail. The order is held in the
 * configured Awaiting Check Payment status until the store receives
 * the form and payment clears. No bank details are collected online.
 *
 * @license GNU General Public License v2.0
 */
class zenx_check extends base
{
    public $code;
    public $title;
    public $description;
    public $enabled;
    public $sort_order;
    public $order_status;
    public $email_footer;
    public $zone;
    protected $_check;

    public function __construct()
    {
        global $order;

        $this->code = 'zenx_check';
        $this->title = defined('MODULE_PAYMENT_ZENX_CHECK_TEXT_TITLE')
            ? MODULE_PAYMENT_ZENX_CHECK_TEXT_TITLE : 'Check';
        $this->description = (defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true
            && defined('MODULE_PAYMENT_ZENX_CHECK_TEXT_DESCRIPTION_ADMIN'))
            ? MODULE_PAYMENT_ZENX_CHECK_TEXT_DESCRIPTION_ADMIN
            : (defined('MODULE_PAYMENT_ZENX_CHECK_TEXT_DESCRIPTION')
                ? MODULE_PAYMENT_ZENX_CHECK_TEXT_DESCRIPTION
                : "We'll email you a form to sign. Send it back with a voided check by email, fax, or mail. Ships after payment clears.");
        $this->sort_order = defined('MODULE_PAYMENT_ZENX_CHECK_SORT_ORDER')
            ? (int)MODULE_PAYMENT_ZENX_CHECK_SORT_ORDER : null;
        if ($this->sort_order === null) {
            return;
        }

        $payee = defined('MODULE_PAYMENT_ZENX_CHECK_PAYTO')
            ? trim((string)MODULE_PAYMENT_ZENX_CHECK_PAYTO) : '';
        $mailAddress = defined('MODULE_PAYMENT_ZENX_CHECK_MAIL_ADDRESS')
            ? trim((string)MODULE_PAYMENT_ZENX_CHECK_MAIL_ADDRESS) : '';
        $this->enabled = defined('MODULE_PAYMENT_ZENX_CHECK_STATUS')
            && MODULE_PAYMENT_ZENX_CHECK_STATUS === 'True'
            && $payee !== '' && $mailAddress !== '';
        if (defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true && ($payee === '' || $mailAddress === '')) {
            $this->title .= '<span class="alert"> (not configured - needs payee and mail-back address)</span>';
        }

        $this->order_status = defined('MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID')
            ? (int)MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID : 0;
        if ($this->order_status <= 0) {
            $this->order_status = self::findAwaitingStatusId();
        }
        $this->zone = defined('MODULE_PAYMENT_ZENX_CHECK_ZONE')
            ? (int)MODULE_PAYMENT_ZENX_CHECK_ZONE : 0;
        $returnEmail = defined('MODULE_PAYMENT_ZENX_CHECK_RETURN_EMAIL')
            ? trim((string)MODULE_PAYMENT_ZENX_CHECK_RETURN_EMAIL) : '';
        $returnFax = defined('MODULE_PAYMENT_ZENX_CHECK_RETURN_FAX')
            ? trim((string)MODULE_PAYMENT_ZENX_CHECK_RETURN_FAX) : '';
        $footer = defined('MODULE_PAYMENT_ZENX_CHECK_TEXT_EMAIL_FOOTER')
            ? MODULE_PAYMENT_ZENX_CHECK_TEXT_EMAIL_FOOTER
            : "CHECK PAYMENT - ACTION REQUIRED\n\nSign the form we emailed you, attach a voided check, and send it back:\n\n%s\n\nWrite your order number on the form. Ships after payment clears.";
        $this->email_footer = sprintf($footer, self::returnBlock($returnEmail, $returnFax, $mailAddress));

        if (isset($order) && is_object($order)) {
            $this->update_status();
        }
    }

    /** Where to send the signed form back: email, fax and/or mail lines. */
    public static function returnBlock(string $email, string $fax, string $mailAddress): string
    {
        $lines = [];
        if ($email !== '') {
            $lines[] = 'Email: ' . $email;
        }
        if ($fax !== '') {
            $lines[] = 'Fax: ' . $fax;
        }
        if ($mailAddress !== '') {
            $lines[] = 'Mail: ' . $mailAddress;
        }
        return implode("\n", $lines);
    }

    public static function findAwaitingStatusId(): int
    {
        global $db;
        if (!isset($db) || !is_object($db) || !defined('TABLE_ORDERS_STATUS')) {
            return 0;
        }
        try {
            $result = $db->Execute(
                "SELECT orders_status_id FROM " . TABLE_ORDERS_STATUS
                . " WHERE orders_status_name = 'Awaiting Check Payment' ORDER BY language_id, orders_status_id LIMIT 1"
            );
            return $result->EOF ? 0 : (int)$result->fields['orders_status_id'];
        } catch (Throwable $e) {
            return 0;
        }
    }

    public function update_status()
    {
        global $order, $db;
        if ($this->enabled && $this->zone > 0 && isset($order->billing['country']['id'])) {
            $checkFlag = false;
            $check = $db->Execute(
                "SELECT zone_id FROM " . TABLE_ZONES_TO_GEO_ZONES
                . " WHERE geo_zone_id = " . (int)$this->zone
                . " AND zone_country_id = " . (int)$order->billing['country']['id']
                . " ORDER BY zone_id"
            );
            foreach ($check as $zone) {
                if ((int)$zone['zone_id'] < 1
                    || (int)$zone['zone_id'] === (int)($order->billing['zone_id'] ?? 0)) {
                    $checkFlag = true;
                    break;
                }
            }
            if (!$checkFlag) {
                $this->enabled = false;
            }
        }
    }

    public function javascript_validation()
    {
        return false;
    }

    public function selection()
    {
        $logo = '';
        if (defined('DIR_FS_CATALOG')) {
            $files = glob(DIR_FS_CATALOG . 'zc_plugins/ZenxCheckPayment/*/catalog/includes/templates/default/images/check-badge.svg') ?: [];
            sort($files, SORT_NATURAL);
            if ($files !== []) {
                $relative = substr((string)end($files), strlen(DIR_FS_CATALOG));
                $logo = '<img src="' . htmlspecialchars($relative, ENT_QUOTES, 'UTF-8')
                    . '" alt="Check" style="height:28px;width:auto;vertical-align:middle"> ';
            }
        }
        return [
            'id' => $this->code,
            'module' => $logo . $this->title,
            'text' => htmlspecialchars($this->description, ENT_QUOTES, 'UTF-8'),
        ];
    }

    public function pre_confirmation_check()
    {
        return false;
    }

    public function confirmation()
    {
        return ['title' => $this->description];
    }

    public function process_button()
    {
        return false;
    }

    public function before_process()
    {
        return false;
    }

    public function after_process()
    {
        return false;
    }

    public function get_error()
    {
        return false;
    }

    public function check()
    {
        global $db;
        if (!isset($this->_check)) {
            $result = $db->Execute(
                "SELECT configuration_value FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = 'MODULE_PAYMENT_ZENX_CHECK_STATUS' LIMIT 1"
            );
            $this->_check = $result->RecordCount();
        }
        return $this->_check;
    }

    public function install()
    {
        global $db;
        $statusId = self::ensureAwaitingStatus();
        $payee = defined('STORE_NAME') ? (string)STORE_NAME : '';
        $mailAddress = defined('STORE_NAME_ADDRESS') ? (string)STORE_NAME_ADDRESS : $payee;
        $returnEmail = defined('STORE_OWNER_EMAIL_ADDRESS') ? (string)STORE_OWNER_EMAIL_ADDRESS : '';
        $defs = [
            ['Enable Check Payment', 'MODULE_PAYMENT_ZENX_CHECK_STATUS', 'False',
                'Accept check payments? Starts OFF until configured. Customers are emailed a form to sign and send back with a voided check by email, fax, or mail; orders are held until received and payment clears.',
                "zen_cfg_select_option(['True', 'False'], "],
            ['Payee Name', 'MODULE_PAYMENT_ZENX_CHECK_PAYTO', $payee,
                'Name the check authorization is made out to / authorizes to debit the account.', null],
            ['Mail Signed Form To', 'MODULE_PAYMENT_ZENX_CHECK_MAIL_ADDRESS', $mailAddress,
                'Postal address for mailing the signed form and voided check back.', null],
            ['Email Signed Form To', 'MODULE_PAYMENT_ZENX_CHECK_RETURN_EMAIL', $returnEmail,
                'Email address customers can send the signed form and voided check back to. Leave blank to not offer email return.', null],
            ['Fax Signed Form To', 'MODULE_PAYMENT_ZENX_CHECK_RETURN_FAX', '',
                'Fax number customers can fax the signed form and voided check back to. Leave blank to not offer fax return.', null],
            ['Email Authorization Form', 'MODULE_PAYMENT_ZENX_CHECK_EMAIL_FORM', 'True',
                'Automatically email the customer a printable, order-specific check authorization form PDF after checkout?',
                "zen_cfg_select_option(['True', 'False'], "],
            ['Returned Check Fee', 'MODULE_PAYMENT_ZENX_CHECK_RETURNED_FEE', '35.00',
                'Returned check fee shown on the authorization form.', null],
            ['Payment Zone', 'MODULE_PAYMENT_ZENX_CHECK_ZONE', '0',
                'If a zone is selected, only enable this payment method for that zone.',
                'zen_cfg_pull_down_zone_classes('],
            ['Sort Order of Display', 'MODULE_PAYMENT_ZENX_CHECK_SORT_ORDER', '2',
                'Sort order of display. Lowest is displayed first.', null],
            ['Set Order Status', 'MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID', (string)$statusId,
                'Status for check orders while waiting for the signed form and cleared payment. Do not ship orders in this status.',
                'zen_cfg_pull_down_order_statuses('],
        ];
        $sort = 1;
        foreach ($defs as [$title, $key, $value, $description, $setFunction]) {
            $exists = $db->Execute(
                "SELECT configuration_id FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1"
            );
            if ($exists->EOF) {
                $data = [
                    'configuration_title' => $title,
                    'configuration_key' => $key,
                    'configuration_value' => $value,
                    'configuration_description' => $description,
                    'configuration_group_id' => 6,
                    'sort_order' => $sort,
                    'date_added' => 'now()',
                ];
                if ($key === 'MODULE_PAYMENT_ZENX_CHECK_ZONE') {
                    $data['use_function'] = 'zen_get_zone_class_title';
                }
                if ($key === 'MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID') {
                    $data['use_function'] = 'zen_get_order_status_name';
                }
                if ($setFunction !== null) {
                    $data['set_function'] = $setFunction;
                }
                zen_db_perform(TABLE_CONFIGURATION, $data);
            }
            $sort++;
        }
    }

    public static function ensureAwaitingStatus(): int
    {
        global $db;
        $existing = self::findAwaitingStatusId();
        if ($existing > 0) {
            return $existing;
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

    public function remove()
    {
        global $db;
        $db->Execute(
            "DELETE FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key IN ('" . implode("', '", $this->keys()) . "')"
        );
    }

    public function keys()
    {
        return [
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
    }
}
