<?php
/** @license GNU General Public License v2.0 */
return [
    'pluginVersion' => 'v1.0.2',
    'pluginName' => 'zenX Check Payment',
    'pluginDescription' => 'Check payment for Zen Cart 2.2.x with a payment-screen logo. After checkout the customer is automatically emailed a printable check authorization form for the order; they sign it and send it back with a voided check by email, fax, or mail. Orders are placed in an Awaiting Check Payment status and must not ship until the signed form is received and payment clears. No bank account information is collected online.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v220', 'v221', 'v222'],
    'changelog' => 'v1.0.2 2026-12-20: full GPL v2 LICENSE text shipped (the v1.0.1 LICENSE was a short notice naming the wrong product); no code or settings changes. v1.0.1 2026-12-18: shorter customer wording; signed form can be sent back by email, fax, or mail (new Email Signed Form To / Fax Signed Form To settings). v1.0.0 2026-12-18: initial release - Check payment method with logo, automatic order-specific authorization-form PDF email, Awaiting Check Payment order status and do-not-ship history note.',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
