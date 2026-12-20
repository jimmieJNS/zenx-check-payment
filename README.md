# zenX Check Payment

Check payment for Zen Cart 2.2.x with a payment-screen logo.

After checkout, the customer is emailed a check form PDF. They sign
it and send it back with a voided check by email, fax, or mail. The
order sits in **Awaiting Check Payment** and ships only after the
form is received and payment clears.

No bank account information is collected online or stored by this
plugin.

## Install

1. Install with Plugin Manager (encapsulated, no core edits).
2. Go to **Modules > Payment > Check**.
3. Confirm **Payee Name**, **Mail Signed Form To**, **Email Signed
   Form To**, and **Fax Signed Form To** (blank = not offered).
4. Set **Enable Check Payment** to **True**.

The payment method starts OFF after plugin installation so it never
appears at checkout before the store has checked the payee and
return details.

## Settings

- **Enable Check Payment** - show Check at checkout.
- **Payee Name** - name on the authorization form.
- **Mail Signed Form To** - postal address for the signed form.
- **Email Signed Form To** - email address for the signed form.
- **Fax Signed Form To** - fax number for the signed form.
- **Email Authorization Form** - automatically email the PDF form
  after checkout.
- **Returned Check Fee** - fee printed on the form.
- **Payment Zone**, **Sort Order of Display**, **Set Order Status** -
  standard Zen Cart payment-module settings. The default order status
  is Awaiting Check Payment.

## Holding shipment

Check orders are created in Awaiting Check Payment. Staff should move
the order to Processing (or the store's normal fulfilment status) only
after the signed form and voided check have been received and payment
has cleared.

## License

GNU General Public License v2.0. See LICENSE.
