# API Reference

All new marketplace endpoints return:

```json
{
  "success": true,
  "message": "Human readable message.",
  "data": {}
}
```

Errors return:

```json
{
  "success": false,
  "message": "Human readable error.",
  "code": "ERROR_CODE",
  "errors": {}
}
```

## Health

`GET /api/health`

Returns application health without server internals:

```json
{
  "ok": true,
  "status": "ok",
  "database": "ok",
  "version": "1.0.0"
}
```

## Service Catalog

`GET /api/categories`

Returns active categories, subcategories, and services.

`GET /api/services?q=plumber&categoryId=1`

Returns active services filtered by search text or category.

## Fundi Discovery

`GET /api/fundis/nearby?serviceId=1&lat=-6.7247&lon=39.2198&urgency=NORMAL&customerId=1`

Returns eligible Fundis ranked by distance, rating, completed jobs, and recent activity. If nobody is found, the response uses code `NO_FUNDI_AVAILABLE` and returns an empty list.

`GET /api/fundis/{id}`

Returns a public Fundi profile without private identity documents or exact private home details.

## Service Requests

`POST /api/service-requests`

Body:

```json
{
  "customerId": 1,
  "serviceId": 1,
  "title": "Kitchen sink leak",
  "description": "Pipe under kitchen sink is leaking.",
  "lat": -6.7247,
  "lon": 39.2198,
  "address": "Mbezi Beach",
  "region": "Dar es Salaam",
  "district": "Kinondoni",
  "urgency": "NORMAL"
}
```

Creates a request such as `SR-000123`, finds eligible Fundis, stores candidate rows, and stores/sends notifications where tokens are available.

`GET /api/service-requests/{id}`

Returns request status, candidates, attachments, quotes, selected Fundi, conversation ID, payment state, disputes, and lifecycle timestamps.

`POST /api/service-requests/{id}/attachments`

Multipart body:

- `uploadedByRole`: `customer` or `fundi`
- `userId`: required when uploaded by customer
- `fundiId`: required when uploaded by Fundi
- `attachments[]`: jpg, png, webp, heic, pdf, mp4, or mov up to 10 MB each

Stores request evidence on the private filesystem disk and returns attachment metadata.

## Quotes

`POST /api/service-requests/{id}/quotes`

Body:

```json
{
  "fundiId": 2,
  "laborAmount": 25000,
  "materialsAmount": 0,
  "transportAmount": 0,
  "otherAmount": 0,
  "description": "Labor and transport included.",
  "estimatedDuration": "2 hours"
}
```

`GET /api/service-requests/{id}/quotes`

Lists request quotes.

`POST /api/quotes/{id}/accept`

Body:

```json
{
  "customerId": 1
}
```

Accepts one quote in a transaction, assigns the Fundi, rejects competing pending quotes, and moves the request to `CONFIRMED`.
It also creates the marketplace conversation for the customer and selected Fundi.

## Conversations

`GET /api/conversations?userId=1`

`GET /api/conversations?fundiId=2`

Lists conversations where the user or Fundi is a participant.

`GET /api/conversations/{id}/messages?userId=1`

`POST /api/conversations/{id}/messages`

Body:

```json
{
  "senderRole": "customer",
  "userId": 1,
  "type": "text",
  "body": "Please bring pipe sealant."
}
```

Only conversation participants can read or send messages.

## Job Lifecycle

`PATCH /api/jobs/{serviceRequest}/status`

Body for Fundi updates:

```json
{
  "status": "FUNDI_ON_THE_WAY",
  "actorRole": "fundi",
  "fundiId": 2
}
```

Allowed Fundi statuses: `FUNDI_ON_THE_WAY`, `ARRIVED`, `IN_PROGRESS`, `AWAITING_COMPLETION_CONFIRMATION`.

Body for customer completion:

```json
{
  "status": "COMPLETED",
  "actorRole": "customer",
  "customerId": 1
}
```

## Reviews

`POST /api/reviews`

Body:

```json
{
  "serviceRequestId": 1,
  "customerId": 1,
  "rating": 5,
  "comment": "Fast and professional."
}
```

Only completed marketplace requests can be reviewed, and duplicate reviews are rejected.

## Favorites

`GET /api/favorites?customerId=1`

`POST /api/favorites`

Body:

```json
{
  "customerId": 1,
  "fundiId": 2
}
```

`DELETE /api/favorites/{fundiId}?customerId=1`

Allows customers to save Fundis for repeat business and later rebooking flows.

## Disputes

`POST /api/disputes`

Body:

```json
{
  "serviceRequestId": 1,
  "openedBy": 1,
  "reason": "Work not completed",
  "description": "The leak returned after the Fundi left."
}
```

Creates an admin-reviewable dispute. Job status transitions to `DISPUTED` for active jobs.

## Payments

`POST /api/payments`

Body:

```json
{
  "userId": 1,
  "fundiId": 2,
  "provider": "mock",
  "purpose": "SERVICE_PAYMENT",
  "payableType": "service_request",
  "payableId": 1,
  "amount": 25000,
  "currency": "TZS"
}
```

`POST /api/payments/callback`

Body:

```json
{
  "provider": "mock",
  "reference": "PAY-...",
  "providerTransactionId": "MOCK-TXN-1",
  "eventId": "MOCK-EVENT-1",
  "status": "PAID"
}
```

Callbacks are idempotent by provider event ID. For service payments whose payable is a service request, a verified `PAID` callback updates the request payment state server-side.

## Notifications

`GET /api/notifications?userId=1`

Returns stored notifications for the user.
