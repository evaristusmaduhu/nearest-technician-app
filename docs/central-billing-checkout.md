# Central billing checkout

Nearest Technician starts service payments through `https://billing.vigourtech.net`. Provider credentials stay on the central billing server; the mobile app receives only the selected method, operator, pending state, or hosted checkout URL.

Customers can choose card or mobile money. Mobile money lists Vodacom M-Pesa, Airtel Money, Mixx by Yas, and HaloPesa. Flutterwave availability and the selected merchant account still determine which provider methods can complete successfully.

## Laravel environment

Set these values in the Laravel server environment. Do not add live keys to source control or the Flutter app.

```env
CENTRAL_BILLING_BASE_URL=https://billing.vigourtech.net
CENTRAL_BILLING_API_KEY=<application API key>
CENTRAL_BILLING_APPLICATION_ID=FUNDI_MKONONI
CENTRAL_BILLING_WEBHOOK_SECRET=<application webhook signing secret>
CENTRAL_BILLING_SERVICE_PRODUCT_CODE=SERVICE_PAYMENT
```

Use the exact application code and credentials registered in the central billing admin. Configure a central product for this application with code `SERVICE_PAYMENT`, type `SERVICE`, currency `TZS`, and both card and mobile money enabled.

## Application callback

Register this exact callback URL for the application in central billing:

```text
https://nt.vigourtech.net/api/payments/central-billing/webhook
```

Set `CENTRAL_BILLING_WEBHOOK_SECRET` to the signing secret issued when the application was registered. The central server must also include this exact callback URL in `APPROVED_WEBHOOKS`. Webhooks use the central application's `X-Time` and `X-Signature` HMAC headers; payment state changes only after signature, application, amount, currency, and local payment reference checks pass.

## Payment flow

The mobile app sends its selection to the existing `/api/payments` endpoint. Laravel resolves customer contact information, checks service payments against the accepted quote, and calls the central checkout API with a stable idempotency key. A payment is marked paid only after a verified central billing event or a successful central status verification.

Paddle checkout is limited by central billing to eligible Vigour-owned SaaS and digital products. Nearest Technician service payments use an eligible regional provider such as Flutterwave. Mobile money is never marked paid just because a prompt was initiated.
