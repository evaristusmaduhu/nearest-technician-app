# Marketplace Rules

## Matching

Eligible Fundis must:

- support the requested service
- be approved by admin review
- have `verification_status = APPROVED`
- be available and online or away
- be within the search radius
- have the customer within their service radius
- not be blocked by the customer and not have blocked the customer
- not be blocked by admin

Urgent requests prefer `ONLINE` Fundis.

## Request Statuses

New marketplace statuses:

- `SEARCHING`
- `OPEN`
- `QUOTING`
- `CONFIRMED`
- `FUNDI_ON_THE_WAY`
- `ARRIVED`
- `IN_PROGRESS`
- `AWAITING_COMPLETION_CONFIRMATION`
- `COMPLETED`
- `CANCELLED`
- `DISPUTED`

## Quote Acceptance

Accepting a quote:

- locks the quote and service request rows
- rejects other pending quotes
- marks the selected candidate `SELECTED`
- assigns exactly one Fundi
- moves the request to `CONFIRMED`

This prevents two Fundis from winning the same exclusive request.

## Completion and Reviews

The Fundi can mark work finished, which moves the job to `AWAITING_COMPLETION_CONFIRMATION`.

Only the customer can mark the job `COMPLETED` or `DISPUTED` from that state.

Only completed jobs can be reviewed. Duplicate reviews are rejected. Fundi rating and completed-job counts are recalculated server-side.

## Payments

Mobile clients can initiate payments but cannot mark payments as paid. Paid status must come from a verified, idempotent provider callback.
