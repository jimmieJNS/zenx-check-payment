# zenX Check Payment - Instructions

## What the customer sees

At checkout the payment list shows a **Check** logo. Under it:

> We'll email you a form to sign. Send it back with a voided check
> by email, fax, or mail. Ships after payment clears.

After placing the order the customer receives the normal order
confirmation plus a separate email with
`check-authorization-order-<order number>.pdf` attached. The form is
prefilled with the store, order number, amount, and customer/billing
details. Bank fields are blank for the customer to complete by hand.

## What staff do

1. Watch for orders in **Awaiting Check Payment**. Do not ship them.
2. When the signed form and voided check arrive, process the payment.
3. Only after payment clears, change the order status to Processing
   (or your normal fulfilment status) and ship.

If the form email fails, the order history says so and the order stays
on hold. Send the customer a form manually; do not ship on a promise.

## Configuration

**Modules > Payment > Check**

- Confirm the payee and return email/fax/mail details before enabling.
  Leave fax (or email) blank if you do not offer that return method.
- The returned-check fee printed on the form defaults to $35.00.
- Keep the order status set to Awaiting Check Payment unless you have
  another hold status your staff and shipping tools recognize.

## Uninstall

Plugin Manager uninstall removes the Check payment configuration,
removes `zenx_check.php` from the installed payment modules, and drops
the form-email audit table. The Awaiting Check Payment order status is
kept so existing check orders keep their status name.
