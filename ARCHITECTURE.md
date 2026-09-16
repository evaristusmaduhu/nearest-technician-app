# Fundi Marketplace Architecture

This repository contains three application surfaces:

- `laravel_api/`: current primary REST API and portal backend.
- `flutter_app/`: Android-focused Flutter mobile app.
- `server/` and `portal/`: older Node/Mongo and static portal code retained for reference/legacy compatibility.

The Laravel API is now the marketplace system of record. Existing mobile endpoints such as `/api/technicians/search` and `/api/requests` remain for backward compatibility, while the production marketplace flow uses `/api/categories`, `/api/services`, `/api/fundis/nearby`, `/api/service-requests`, `/api/quotes/*`, `/api/jobs/*`, `/api/payments`, and `/api/reviews`.

## Current Foundation

Existing reusable pieces:

- User registration/login with client and technician roles.
- Phone/email verification abstractions.
- Technician admin review.
- FCM push notification service with HTTP v1 support when service-account credentials are configured.
- ClickPesa registration payment service.
- Laravel portal for admin/dispatcher/technician operations.
- Audit log table for sensitive actions.

Marketplace additions:

- Backend-managed category -> subcategory -> service hierarchy.
- Fundi service capability pivot table.
- Customer saved locations.
- Nearby matching service using SQL coordinate filtering and deterministic ranking.
- Distributed service request candidates.
- Quote submission and exclusive quote acceptance.
- Private service-request attachments for photos, videos, and documents.
- Marketplace conversations and participant-scoped messaging after quote acceptance.
- Controlled job state transitions.
- Completion confirmation before review.
- Server-side review/rating recalculation.
- Favorite Fundis for repeat business.
- Dispute records for customer/Fundi problem reports.
- Stored notifications.
- Payment provider interface with a mock/manual adapter for tests and non-credentialed environments.
- Payment callback idempotency through `payment_events`.
- Verified service-payment callbacks update service request payment state.
- Feature flags table for staged monetization rollout.

## Legacy Cleanup Notes

- `server/` is a legacy Node/Mongo prototype. Classify as `DEPRECATE`; do not use for new production marketplace work.
- `portal/` static files are legacy/admin support. Classify as `REUSE/DEPRECATE` depending on deployment target because Laravel now owns the operational portal.
- No active eShop product/cart/order/coupon domain was found in Laravel migrations. No destructive cleanup was performed.

## Roles

Existing mobile-compatible roles remain `client` and `technician`. Portal/admin code now also recognizes `super_admin`, `admin`, `support`, and `dispatcher`. Future aliases such as `customer` and `fundi` are allowed in portal user management, but mobile registration still submits `client` or `technician` for compatibility.

## Production Gaps

The new marketplace flow is backend-complete for the tested MVP path, but a full production release still needs:

- Token-based API authentication for all marketplace write endpoints.
- Full Flutter UI migration from legacy technician-pick flow to service/request/quote/chat/favorites flow.
- Real payment provider adapters and signed webhook verification per provider.
- Google Maps or alternative map key configuration.
- Production Firebase service account credentials.
- SMS/OTP provider credentials.
- cPanel deployment verification against the target PHP/MySQL versions.
