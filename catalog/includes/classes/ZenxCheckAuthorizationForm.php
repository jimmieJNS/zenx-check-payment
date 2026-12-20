<?php
/**
 * Generates a one-page, order-specific check authorization form PDF.
 *
 * No bank account information is collected online or stored by this
 * plugin. The customer completes and signs the form, attaches a
 * voided check, and sends it back by email, fax, or mail.
 *
 * @license GNU General Public License v2.0
 */
class ZenxCheckAuthorizationForm
{
    /** @var string[] PDF content-stream commands. */
    private array $commands = [];

    /**
     * @param array $data store_name, payee, mail_address, return_email,
     *                    return_fax, order_id,
     *                    customer_name, customer_email, customer_phone,
     *                    billing_address, amount, returned_fee
     */
    public static function pdf(array $data): string
    {
        $form = new self();
        return $form->render($data);
    }

    private function render(array $data): string
    {
        $store = $this->clean((string)($data['store_name'] ?? 'Store'));
        $payee = $this->clean((string)($data['payee'] ?? $store));
        $mailAddress = $this->clean((string)($data['mail_address'] ?? ''));
        $returnEmail = $this->clean((string)($data['return_email'] ?? ''));
        $returnFax = $this->clean((string)($data['return_fax'] ?? ''));
        $orderId = (int)($data['order_id'] ?? 0);
        $customer = $this->clean((string)($data['customer_name'] ?? ''));
        $email = $this->clean((string)($data['customer_email'] ?? ''));
        $phone = $this->clean((string)($data['customer_phone'] ?? ''));
        $billing = $this->clean((string)($data['billing_address'] ?? ''));
        $amount = $this->clean((string)($data['amount'] ?? ''));
        $returnedFee = (float)($data['returned_fee'] ?? 35);
        $feeText = '$' . number_format($returnedFee, 2);

        // Header
        $this->text(48, 748, 17, true, $store, '0.09 0.21 0.36');
        $this->text(390, 748, 15, true, 'CHECK AUTHORIZATION', '0.09 0.21 0.36');
        $this->text(390, 730, 9, false, 'Sign and send back.', '0.35 0.35 0.35');
        $y = 730;
        foreach (preg_split('/\R/', $mailAddress) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $this->text(48, $y, 9.5, false, $line, '0.25 0.25 0.25');
            $y -= 12;
        }
        if ($returnEmail !== '') {
            $this->text(48, $y, 9.5, false, 'Email: ' . $returnEmail, '0.25 0.25 0.25');
            $y -= 12;
        }
        if ($returnFax !== '') {
            $this->text(48, $y, 9.5, false, 'Fax: ' . $returnFax, '0.25 0.25 0.25');
            $y -= 12;
        }
        $ruleY = min(700, $y + 4);
        $this->line(48, $ruleY, 564, $ruleY, 2.2, '0.09 0.21 0.36');

        $intro = 'Authorize ' . $payee . ' to debit your bank account for the order below. '
            . 'Attach a voided check and send the signed form back by email, fax, or mail (details above).';
        $y = $this->wrapped(48, $ruleY - 16, 516, 10, false, $intro, 13);

        $y -= 8;
        $y = $this->section($y, '1. Customer and order information');
        $y = $this->field($y, 'Customer / business name', $customer, 48, 330);
        $this->fieldAt($y + 30, 'Phone', $phone, 392, 172);
        $y = $this->field($y, 'Billing address', $billing, 48, 330);
        $this->fieldAt($y + 30, 'Email', $email, 392, 172);
        $y = $this->field($y, 'Order number', $orderId > 0 ? (string)$orderId : '', 48, 150);
        $this->fieldAt($y + 30, 'Amount authorized', $amount, 212, 150);
        $this->fieldAt($y + 30, 'Date', '', 376, 188);

        $y -= 8;
        $y = $this->section($y, '2. Bank account information');
        $y = $this->field($y, 'Name on account', '', 48, 250);
        $this->fieldAt($y + 30, 'Bank name', '', 312, 252);
        $this->text(48, $y, 10, true, 'Account type:');
        $this->checkbox(132, $y - 1);
        $this->text(150, $y, 10, false, 'Checking');
        $this->checkbox(222, $y - 1);
        $this->text(240, $y, 10, false, 'Savings');
        $y -= 22;
        $y = $this->field($y, 'Routing number (9 digits)', '', 48, 160);
        $this->fieldAt($y + 30, 'Account number', '', 222, 190);
        $this->fieldAt($y + 30, 'Check number', '', 426, 138);

        // Voided-check box
        $boxTop = $y + 4;
        $this->rect(48, $boxTop - 42, 516, 42, '0.45 0.45 0.45', true);
        $this->text(154, $boxTop - 27, 10, false, 'Attach voided check here (write "VOID" across the check)', '0.35 0.35 0.35');
        $y = $boxTop - 58;

        $y = $this->section($y, '3. Authorization and signature');
        $auth = 'I authorize ' . $payee . ' to debit the bank account listed above, by ACH debit or check draft, '
            . 'for the amount shown for this order, and to debit the account again if a payment is returned unpaid. '
            . 'If a check or ACH debit is returned unpaid, a ' . $feeText . ' returned check fee will be charged. '
            . 'I confirm that I am an authorized signer on this account and that the information above is correct.';
        $y = $this->wrapped(48, $y, 516, 9.5, false, $auth, 12.5);
        $revoke = 'I understand I may revoke this authorization by giving ' . $payee
            . ' written notice at least three (3) business days before a scheduled debit date. '
            . 'Revoking this authorization does not cancel any amount I owe.';
        $y = $this->wrapped(48, $y - 2, 516, 9.5, false, $revoke, 12.5);
        $hold = 'Ships after the signed form is received and payment clears.';
        $y = $this->wrapped(48, $y - 4, 516, 10, true, $hold, 13);

        $y -= 12;
        $y = $this->field($y, 'Signature', '', 48, 330);
        $this->fieldAt($y + 30, 'Date', '', 392, 172);
        $y = $this->field($y, 'Printed name', '', 48, 330);
        $this->fieldAt($y + 30, 'Title (if business account)', '', 392, 172);

        // Office use
        $this->rect(48, 42, 516, 54, '0.55 0.55 0.55', false);
        $this->text(58, 82, 9, true, 'OFFICE USE ONLY', '0.3 0.3 0.3');
        $this->text(58, 60, 8.5, false, 'Received by / date: __________________    Processed by / date: __________________', '0.35 0.35 0.35');
        $this->text(58, 48, 8.5, false, 'Notes: ________________________________________________________________________', '0.35 0.35 0.35');

        return $this->buildPdf(implode("\n", $this->commands));
    }

    private function section(float $y, string $title): float
    {
        $this->text(48, $y, 10.5, true, strtoupper($title), '0.09 0.21 0.36');
        $this->line(48, $y - 5, 564, $y - 5, 0.7, '0.72 0.78 0.85');
        return $y - 20;
    }

    /** Draw a labelled field and return the y below it. */
    private function field(float $y, string $label, string $value, float $x, float $width): float
    {
        $this->fieldAt($y, $label, $value, $x, $width);
        return $y - 30;
    }

    private function fieldAt(float $y, string $label, string $value, float $x, float $width): void
    {
        $this->text($x, $y, 7.5, true, strtoupper($label), '0.3 0.3 0.3');
        if ($value !== '') {
            $this->text($x + 2, $y - 14, 9.5, false, $this->truncate($value, $width), '0.05 0.05 0.05');
        }
        $this->line($x, $y - 18, $x + $width, $y - 18, 0.7, '0.45 0.45 0.45');
    }

    private function checkbox(float $x, float $y): void
    {
        $this->rect($x, $y - 2, 11, 11, '0.15 0.15 0.15', false);
    }

    private function wrapped(float $x, float $y, float $width, float $size, bool $bold, string $text, float $leading): float
    {
        $maxChars = max(20, (int)floor($width / ($size * 0.52)));
        foreach (explode("\n", wordwrap($text, $maxChars, "\n", true)) as $line) {
            $this->text($x, $y, $size, $bold, $line);
            $y -= $leading;
        }
        return $y;
    }

    private function text(float $x, float $y, float $size, bool $bold, string $text, string $color = '0.08 0.08 0.08'): void
    {
        $font = $bold ? 'F2' : 'F1';
        $this->commands[] = sprintf(
            'BT /%s %.1F Tf %s rg %.1F %.1F Td (%s) Tj ET',
            $font,
            $size,
            $color,
            $x,
            $y,
            $this->escape($text)
        );
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $width, string $color): void
    {
        $this->commands[] = sprintf('%.1F w %s RG %.1F %.1F m %.1F %.1F l S', $width, $color, $x1, $y1, $x2, $y2);
    }

    private function rect(float $x, float $y, float $width, float $height, string $color, bool $dashed): void
    {
        $dash = $dashed ? '[4 3] 0 d' : '[] 0 d';
        $this->commands[] = sprintf('%s 0.8 w %s RG %.1F %.1F %.1F %.1F re S [] 0 d', $dash, $color, $x, $y, $width, $height);
    }

    private function truncate(string $text, float $width): string
    {
        $max = max(8, (int)floor($width / 5.2));
        return strlen($text) > $max ? substr($text, 0, $max - 3) . '...' : $text;
    }

    private function clean(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted !== false) {
            $text = $converted;
        }
        return trim(preg_replace('/[^\x09\x0A\x0D\x20-\x7E\xA0-\xFF]/', '', $text) ?? '');
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $text);
    }

    private function buildPdf(string $content): string
    {
        $objects = [];
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] '
            . '/Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>';
        $objects[] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= 'trailer' . "\n<< /Size " . (count($objects) + 1) . ' /Root 1 0 R >>' . "\n";
        $pdf .= "startxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }
}
