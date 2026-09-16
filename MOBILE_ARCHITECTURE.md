# Mobile Architecture

The current Flutter client is the existing `flutter_app` project. It is not a replacement app. The app is small and currently uses a pragmatic layered structure:

- `lib/main.dart` initializes Firebase, FCM background handling, localization, app theme, update checks, and session routing.
- `lib/services/` contains centralized API, Firebase, FCM, update, and location services.
- `lib/widgets/register_page.dart` contains registration/login, phone verification, email verification, Fundi NIDA capture, face capture, and first location capture.
- `lib/features/marketplace/marketplace_home_page.dart` contains the current marketplace workspace for customer and Fundi flows.
- `lib/l10n/app_localizations.dart` contains the current English and Swahili strings.

The app uses the Laravel backend as the authoritative source of truth. Flutter may calculate temporary UI conveniences such as quote totals displayed in forms, but it must wait for backend confirmation before showing final states such as `PAID`, `APPROVED`, `ACCEPTED`, or `COMPLETED`.

## Reuse / Refactor / Migrate / Deprecate / Remove

| Area | Classification | Notes |
| --- | --- | --- |
| `ApiService` | REFACTOR | Keep one central API service. Continue splitting feature methods into repositories only when the feature grows beyond this prototype surface. |
| Registration/login UI | REUSE | Already covers client/Fundi registration, OTP/email verification, NIDA image capture, face capture, and location. Needs secure token/session persistence when backend token auth is added. |
| Marketplace home | REFACTOR | Useful vertical slice for categories, services, nearby Fundis, requests, leads, quotes, job actions, chat, favorites, payment initiation, disputes, and reviews. Needs feature-level pages/controllers as the flow grows. |
| FCM service | REUSE | Device token registration and refresh are present. Notification deep-link mapping needs expansion. |
| Location service | REUSE | Current-location lookup exists. Saved locations and map pin selection still need backend endpoints/UI. |
| Legacy technician search/request endpoints | MIGRATE | `/api/technicians/search`, `/api/requests`, and related legacy endpoints remain for compatibility. New marketplace code should prefer `/api/service-requests`, `/api/fundis/nearby`, and quotes/job endpoints. |
| Legacy Node server | DEPRECATE | The Laravel API is now the mobile source of truth. Keep the Node prototype only for historical comparison until fully retired. |
| Legacy storage permissions | REMOVE | Android blanket external storage permissions were removed from the Flutter manifest. |

## State Management

The app currently uses local `StatefulWidget` state. This is acceptable for the current narrow surface and keeps the analyzer clean, but the next substantial implementation step should introduce one primary state-management layer, preferably repository-backed `ChangeNotifier`/Provider or Riverpod. Do not introduce multiple state frameworks.

## API Layer

All mobile API calls should go through `lib/services/api_service.dart`. It owns:

- API base URL via `--dart-define=SERVER_URL`.
- JSON request and response handling.
- Multipart attachment upload.
- Laravel validation error extraction.
- User-friendly network failure mapping.

No widget should create ad hoc `http.Client`, `http.get`, or `http.post` calls.

## Environment

The production default is `https://nt.vigourtech.net`. Development and staging builds should pass `SERVER_URL` explicitly:

```bash
flutter run --dart-define=SERVER_URL=http://127.0.0.1:8000
flutter build apk --debug --dart-define=SERVER_URL=https://staging-api.example.com
flutter build appbundle --release --dart-define=SERVER_URL=https://nt.vigourtech.net
```

## Known Architecture Gaps

- Auth is still session-in-memory after login/register; secure persisted auth token support requires backend token endpoints/current-user validation.
- Saved customer locations exist in database migrations but do not yet have mobile endpoints or UI.
- The current marketplace UI is a compact vertical slice, not a full multi-page request wizard.
- Notification center reads exist in API service, but the main UI does not yet expose a full notification tab.
- Payment initiation exists, and payment status/history reads now exist, but the mobile UI still needs a dedicated pending-payment recovery surface.
- Flutter localization is implemented manually rather than through generated `.arb` files.
