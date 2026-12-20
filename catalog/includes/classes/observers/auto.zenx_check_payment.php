<?php
/**
 * zenX Check Payment observer.
 *
 * After the normal order-confirmation email, emails the customer a
 * printable check authorization form PDF for the order and records
 * the do-not-ship hold on the order history. The order itself is
 * created in the Awaiting Check Payment status by the payment module;
 * this observer is also a safety net that moves a check order back to
 * that status if it somehow landed elsewhere.
 *
 * @license GNU General Public License v2.0
 */
use Zencart\Traits\ObserverManager;

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

class zcObserverZenxCheckPayment
{
    use ObserverManager;

    public function __construct()
    {
        $this->attach($this, ['NOTIFY_CHECKOUT_PROCESS_AFTER_SEND_ORDER_EMAIL']);
    }

    public function notify_checkout_process_after_send_order_email(&$class, string $event, $insertId, $orderObject = null): void
    {
        $orderId = (int)$insertId;
        if ($orderId <= 0) {
            return;
        }
        try {
            $this->handle($orderId);
        } catch (Throwable $e) {
            // Never break checkout completion because the form email
            // failed; the order remains in the hold status and the
            // failure is recorded for staff where possible.
            try {
                $this->recordHistory(
                    $orderId,
                    $this->holdStatusId(),
                    'DO NOT SHIP - Awaiting signed check authorization form and cleared payment. '
                    . 'The automatic form email hit an error; please resend the form to the customer manually.',
                    0
                );
            } catch (Throwable $ignored) {
            }
        }
    }

    private function handle(int $orderId): void
    {
        global $db, $currencies;

        if (!defined('MODULE_PAYMENT_ZENX_CHECK_STATUS')
            || MODULE_PAYMENT_ZENX_CHECK_STATUS !== 'True') {
            return;
        }
        $result = $db->Execute(
            "SELECT orders_id, customers_name, customers_email_address, customers_telephone, "
            . "billing_name, billing_company, billing_street_address, billing_suburb, billing_city, "
            . "billing_state, billing_postcode, billing_country, payment_module_code, orders_status, "
            . "order_total, currency, currency_value FROM " . TABLE_ORDERS
            . " WHERE orders_id = " . $orderId . " LIMIT 1"
        );
        if ($result->EOF || (string)$result->fields['payment_module_code'] !== 'zenx_check') {
            return;
        }
        $order = $result->fields;
        $holdStatusId = $this->holdStatusId();

        // Safety net: a check order must sit in the hold status.
        if ($holdStatusId > 0 && (int)$order['orders_status'] !== $holdStatusId) {
            $db->Execute(
                "UPDATE " . TABLE_ORDERS . " SET orders_status = " . $holdStatusId
                . " WHERE orders_id = " . $orderId
            );
            $order['orders_status'] = $holdStatusId;
        }

        if (!$this->claim($orderId)) {
            return; // Already handled for this order.
        }

        $mailAddress = defined('MODULE_PAYMENT_ZENX_CHECK_MAIL_ADDRESS')
            ? trim((string)MODULE_PAYMENT_ZENX_CHECK_MAIL_ADDRESS) : '';
        $returnEmail = defined('MODULE_PAYMENT_ZENX_CHECK_RETURN_EMAIL')
            ? trim((string)MODULE_PAYMENT_ZENX_CHECK_RETURN_EMAIL) : '';
        $returnFax = defined('MODULE_PAYMENT_ZENX_CHECK_RETURN_FAX')
            ? trim((string)MODULE_PAYMENT_ZENX_CHECK_RETURN_FAX) : '';
        $emailForm = !defined('MODULE_PAYMENT_ZENX_CHECK_EMAIL_FORM')
            || MODULE_PAYMENT_ZENX_CHECK_EMAIL_FORM === 'True';
        if (!$emailForm) {
            $this->finishClaim($orderId, 'skipped_disabled');
            $this->recordHistory(
                $orderId,
                $holdStatusId,
                'DO NOT SHIP - Awaiting signed check authorization form and cleared payment. '
                . 'Automatic form email is turned off; send the customer the form manually.',
                0
            );
            return;
        }
        if (!defined('SEND_EMAILS') || SEND_EMAILS !== 'true') {
            $this->finishClaim($orderId, 'skipped_email_disabled');
            $this->recordHistory(
                $orderId,
                $holdStatusId,
                'DO NOT SHIP - Awaiting signed check authorization form and cleared payment. '
                . 'Store email is disabled, so the form was not emailed automatically.',
                0
            );
            return;
        }

        $amount = isset($currencies) && is_object($currencies)
            ? $currencies->format((float)$order['order_total'], false, (string)$order['currency'], (float)$order['currency_value'])
            : number_format((float)$order['order_total'], 2) . ' ' . (string)$order['currency'];
        $amount = html_entity_decode(strip_tags((string)$amount), ENT_QUOTES, 'UTF-8');

        $formFile = dirname(__DIR__) . '/ZenxCheckAuthorizationForm.php';
        if (!is_file($formFile)) {
            throw new RuntimeException('Check authorization form generator missing.');
        }
        require_once $formFile;
        $pdf = ZenxCheckAuthorizationForm::pdf([
            'store_name' => defined('STORE_NAME') ? STORE_NAME : '',
            'payee' => defined('MODULE_PAYMENT_ZENX_CHECK_PAYTO') ? MODULE_PAYMENT_ZENX_CHECK_PAYTO : (defined('STORE_NAME') ? STORE_NAME : ''),
            'mail_address' => $mailAddress,
            'return_email' => $returnEmail,
            'return_fax' => $returnFax,
            'order_id' => $orderId,
            'customer_name' => (string)($order['billing_name'] ?: $order['customers_name']),
            'customer_email' => (string)$order['customers_email_address'],
            'customer_phone' => (string)$order['customers_telephone'],
            'billing_address' => $this->billingAddress($order),
            'amount' => $amount,
            'returned_fee' => defined('MODULE_PAYMENT_ZENX_CHECK_RETURNED_FEE')
                ? (float)MODULE_PAYMENT_ZENX_CHECK_RETURNED_FEE : 35.0,
        ]);

        $returnLines = [];
        if ($returnEmail !== '') {
            $returnLines[] = 'Email: ' . $returnEmail;
        }
        if ($returnFax !== '') {
            $returnLines[] = 'Fax: ' . $returnFax;
        }
        if ($mailAddress !== '') {
            $returnLines[] = 'Mail: ' . $mailAddress;
        }
        $subject = 'Check form for order #' . $orderId . ' - sign and send back';
        $body = "Thank you for your order.\n\n"
            . "Attached is the check form for order #" . $orderId . " (" . $amount . ").\n\n"
            . "1. Complete and sign it.\n"
            . "2. Attach a voided check (write VOID across it).\n"
            . "3. Send it back by email, fax, or mail:\n\n"
            . implode("\n", $returnLines) . "\n\n"
            . "Write your order number on the form. Ships after payment clears.\n";
        $html = '<p>' . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</p>';
        $fromName = defined('STORE_NAME') ? (string)STORE_NAME : 'Store';
        $fromAddress = defined('EMAIL_FROM') && trim((string)EMAIL_FROM) !== ''
            ? (string)EMAIL_FROM
            : (defined('STORE_OWNER_EMAIL_ADDRESS') ? (string)STORE_OWNER_EMAIL_ADDRESS : '');

        $sendResult = zen_mail(
            (string)$order['customers_name'],
            (string)$order['customers_email_address'],
            $subject,
            $body,
            $fromName,
            $fromAddress,
            ['EMAIL_MESSAGE_HTML' => $html],
            'zenx_check_payment',
            [[
                'raw_data' => $pdf,
                'name' => 'check-authorization-order-' . $orderId . '.pdf',
                'mime_type' => 'application/pdf',
            ]],
            $fromName,
            $fromAddress
        );
        $sent = ($sendResult === '' || $sendResult === true);
        $this->finishClaim($orderId, $sent ? 'sent' : 'failed');
        $this->recordHistory(
            $orderId,
            $holdStatusId,
            $sent
                ? 'DO NOT SHIP - Awaiting signed check authorization form and cleared payment. '
                    . 'Authorization form PDF was emailed to the customer to sign and send back (email, fax, or mail) with a voided check.'
                : 'DO NOT SHIP - Awaiting signed check authorization form and cleared payment. '
                    . 'The automatic form email failed; please resend the form to the customer manually.',
            $sent ? 1 : 0
        );
    }

    private function holdStatusId(): int
    {
        if (defined('MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID')
            && (int)MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID > 0) {
            return (int)MODULE_PAYMENT_ZENX_CHECK_ORDER_STATUS_ID;
        }
        global $db;
        if (!isset($db) || !is_object($db)) {
            return 0;
        }
        $result = $db->Execute(
            "SELECT orders_status_id FROM " . TABLE_ORDERS_STATUS
            . " WHERE orders_status_name = 'Awaiting Check Payment' ORDER BY language_id, orders_status_id LIMIT 1"
        );
        return $result->EOF ? 0 : (int)$result->fields['orders_status_id'];
    }

    private function billingAddress(array $order): string
    {
        $parts = array_filter([
            trim((string)($order['billing_company'] ?? '')),
            trim((string)($order['billing_street_address'] ?? '')),
            trim((string)($order['billing_suburb'] ?? '')),
            trim(implode(' ', array_filter([
                trim((string)($order['billing_city'] ?? '')),
                trim((string)($order['billing_state'] ?? '')),
                trim((string)($order['billing_postcode'] ?? '')),
            ]))),
            trim((string)($order['billing_country'] ?? '')),
        ]);
        return implode(', ', $parts);
    }

    private function table(): string
    {
        return (defined('DB_PREFIX') ? (string)DB_PREFIX : '') . 'zenx_check_payment_emails';
    }

    private function ensureTable(): void
    {
        global $db;
        $db->Execute(
            "CREATE TABLE IF NOT EXISTS " . $this->table() . " ("
            . "orders_id INT NOT NULL, "
            . "status VARCHAR(32) NOT NULL DEFAULT 'sending', "
            . "created_at DATETIME NOT NULL, "
            . "updated_at DATETIME NULL, "
            . "PRIMARY KEY (orders_id)"
            . ") ENGINE=MyISAM DEFAULT CHARSET=utf8mb4"
        );
    }

    private function claim(int $orderId): bool
    {
        global $db;
        $this->ensureTable();
        $existing = $db->Execute(
            "SELECT orders_id FROM " . $this->table() . " WHERE orders_id = " . $orderId . " LIMIT 1"
        );
        if (!$existing->EOF) {
            return false;
        }
        $db->Execute(
            "INSERT INTO " . $this->table()
            . " (orders_id, status, created_at) VALUES (" . $orderId . ", 'sending', NOW())"
        );
        return true;
    }

    private function finishClaim(int $orderId, string $status): void
    {
        global $db;
        $db->Execute(
            "UPDATE " . $this->table() . " SET status = '" . zen_db_input($status)
            . "', updated_at = NOW() WHERE orders_id = " . $orderId
        );
    }

    private function recordHistory(int $orderId, int $statusId, string $comment, int $customerNotified): void
    {
        global $db;
        if ($orderId <= 0 || $statusId <= 0) {
            return;
        }
        $existing = $db->Execute(
            "SELECT orders_status_history_id FROM " . TABLE_ORDERS_STATUS_HISTORY
            . " WHERE orders_id = " . $orderId
            . " AND comments LIKE 'DO NOT SHIP - Awaiting signed check authorization form%' LIMIT 1"
        );
        if (!$existing->EOF) {
            return;
        }
        zen_db_perform(TABLE_ORDERS_STATUS_HISTORY, [
            'orders_id' => $orderId,
            'orders_status_id' => $statusId,
            'date_added' => 'now()',
            'customer_notified' => $customerNotified,
            'comments' => $comment,
        ]);
    }
}
