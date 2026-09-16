# Payments

Payments use `App\Services\Payments\PaymentGatewayInterface`.

Required adapter methods:

- `initiatePayment(Payment $payment, array $payload)`
- `queryPayment(Payment $payment)`
- `verifyCallback(array $payload)`
- `refund(Payment $payment, int $amount, array $payload)`

The current implementation includes:

- `clickpesa` for real marketplace mobile-money payments through the existing ClickPesa API.
- `mock`/`manual` for automated tests and non-credentialed development.

Flutter calls Laravel with `provider=clickpesa` and a payer phone number. Laravel initiates the ClickPesa USSD push and later refreshes or confirms status through ClickPesa before marking the local payment `PAID`.

It does not mark a payment paid from the mobile client. Payment status changes through the callback processor, which verifies the provider adapter and stores a `payment_events` row for idempotency.

Real Tanzania provider adapters can be added for M-Pesa, Mixx by Yas, Airtel Money, Halopesa, card, or bank channels. Each real adapter must verify callback signatures or provider authentication before returning success from `verifyCallback`.

Never commit:

- API keys
- webhook secrets
- private certificates
- provider usernames/passwords
- production callback samples containing customer data
