# Mobile API Integration

Base URL is configured in Flutter with `--dart-define=SERVER_URL`. The production default in `ApiService` is `https://nt.vigourtech.net`.

All responses from the marketplace controller use:

```json
{
  "success": true,
  "message": "...",
  "code": "OPTIONAL_CODE",
  "data": {}
}
```

Laravel validation failures return HTTP 422 with an `errors` object. Flutter extracts the first field message and shows it instead of a raw exception.

## Contract Map

| Flutter feature | Endpoint | Request | Response model | Error states |
| --- | --- | --- | --- | --- |
| Mobile config/feature flags | `GET /api/mobile/config` | none | `config`, `featureFlags` | server error |
| Register | `POST /api/register` | role, name, phone, OTP token, email/code, password, location, Fundi docs where needed | `user`, optional `technician`, registration payment | validation, blocked account, invalid OTP/email code |
| Login | `POST /api/login` | email, password, FCM token | `user`, optional `technician`, registration payment | invalid credentials, blocked account |
| Forgot password | `POST /api/forgot-password` | email | message | validation |
| Phone provider | `GET /api/phone-verification/provider` | none | provider/options | provider not configured |
| Send phone OTP | `POST /api/phone-verification/send` | phone | verification id, expiry | invalid phone, provider not configured, rate limit |
| Verify phone OTP | `POST /api/phone-verification/verify` | phone, verification id, code | registration token | invalid/expired code |
| Send email code | `POST /api/email-verification/send` | email | message | blocked account, validation |
| Verify email code | `POST /api/email-verification/verify` | email, code | message | invalid/expired code |
| Categories | `GET /api/categories` | none | `categories[]` with subcategories/services | server error |
| Services/search | `GET /api/services` | `q`, `categoryId` | `services[]` | validation |
| Nearby Fundis | `GET /api/fundis/nearby` | `serviceId`, `lat`, `lon`, `urgency`, optional radius/customer | `fundis[]` | `NO_FUNDI_AVAILABLE`, validation |
| Fundi leads | `GET /api/fundis/{id}/leads` | Fundi id | `leads[]` | validation/not found |
| Fundi profile | `GET /api/fundis/{id}` | Fundi id | public `fundi` | `FUNDI_NOT_AVAILABLE` |
| Customer/Fundi requests | `GET /api/service-requests` | `customerId` or `fundiId`, optional status/activeOnly | `requests[]` | validation |
| Create service request | `POST /api/service-requests` | customerId, serviceId, title, description, lat/lon, address, urgency, timing/budget optional | `request`, `matchedFundis[]` | validation, blocked account, `NO_FUNDI_AVAILABLE` |
| Upload attachments | `POST /api/service-requests/{id}/attachments` | multipart `attachments[]`, role, user/fundi id | `attachments[]` | forbidden, validation |
| Quotes for request | `GET /api/service-requests/{id}/quotes` | request id | `quotes[]` | not found |
| Submit quote | `POST /api/service-requests/{id}/quotes` | fundiId, labor/materials/transport/other, description, duration, validity | `quote` | duplicate quote, not eligible, invalid request state |
| Accept quote | `POST /api/quotes/{id}/accept` | customerId | updated `request` | quote expired, quote already accepted, forbidden |
| Job transition | `PATCH /api/jobs/{request}/status` | status, actorRole, customerId/fundiId | updated `request` | invalid transition, forbidden |
| Conversations | `GET /api/conversations` | userId or fundiId | `conversations[]` | validation |
| Messages | `GET /api/conversations/{id}/messages` | userId or fundiId | `messages[]` | forbidden |
| Send message | `POST /api/conversations/{id}/messages` | senderRole, userId/fundiId, type, body/data | `message` | forbidden, validation |
| Favorites | `GET /api/favorites` | customerId | `favorites[]` | validation |
| Add favorite | `POST /api/favorites` | customerId, fundiId | `favorite` | unavailable Fundi, blocked account |
| Remove favorite | `DELETE /api/favorites/{fundi}` | customerId query | message | validation |
| Initiate payment | `POST /api/payments` | userId, fundiId, provider (`clickpesa` for production), phoneNumber, purpose, payable type/id, amount, currency | `payment` | provider not configured, ClickPesa initiation failure, validation |
| Payment status | `GET /api/payments/{id}` | userId or fundiId query | `payment` | `PAYMENT_FORBIDDEN`, validation |
| Payment history | `GET /api/payments` | userId/fundiId, optional purpose/status/payable filters | `payments[]` | validation |
| Payment callback | `POST /api/payments/callback` | provider callback payload | `payment` | callback verification failed |
| Create dispute | `POST /api/disputes` | serviceRequestId, openedBy, reason, description | `dispute` | forbidden, validation |
| Create review | `POST /api/reviews` | serviceRequestId, customerId, rating, optional category ratings/comment | `review`, `fundi` | ineligible job, duplicate review |
| Notifications | `GET /api/notifications` | userId | `notifications[]` | validation |

Marketplace service checkout can select `provider: central_billing`, plus `paymentMethod: CARD` or `MOBILE_MONEY`. Mobile money requests also send `network` (`VODAFONE`, `AIRTEL`, `TIGO`, or `HALOPESA`) and the customer's phone. Laravel sends the request server-to-server to `https://billing.vigourtech.net`; the mobile client never receives central provider credentials. Configure the billing API key and signed callback as described in [Central billing checkout](docs/central-billing-checkout.md).

## Status Rules

Flutter must expose only backend-valid job actions:

- `CONFIRMED` -> Fundi may start journey.
- `FUNDI_ON_THE_WAY` -> Fundi may mark arrived.
- `ARRIVED` -> Fundi may start work.
- `IN_PROGRESS` -> Fundi may finish work.
- `AWAITING_COMPLETION_CONFIRMATION` -> customer may complete or dispute.

Quote acceptance, job completion, payment success, verification approval, and review eligibility are backend decisions.

## Current Backend Dependencies

- Token-based auth/current-user endpoint is not implemented yet; the mobile app currently relies on returned login/register session data.
- Saved locations require controller endpoints for `customer_locations`.
- Subscription, lead credits, wallet, promotions, portfolio, and verification document management need dedicated backend endpoints before production UI should expose them.
- Notification read/mark-all-read endpoints are not yet implemented.
