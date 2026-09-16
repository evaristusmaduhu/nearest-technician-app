# Testing

## Automated Checks

Run backend tests:

```bash
cd laravel_api
php artisan test
```

Run Flutter checks:

```bash
cd flutter_app
flutter pub get
dart format .
flutter analyze
flutter test
```

Build Android release:

```bash
cd flutter_app
flutter build appbundle --release --dart-define=SERVER_URL=https://nt.vigourtech.net
```

Latest verification in this workspace:

| Check | Result |
| --- | --- |
| `flutter doctor -v` | Passed for Flutter, Android, Xcode, connected devices, and network resources; Chrome missing for web only. |
| `flutter pub get` | Passed. |
| `dart format .` | Passed; no source changes. Warnings were from generated package examples under `build/`. |
| `flutter analyze` | Passed, no issues. |
| `flutter test` | Passed, 1 widget test. |
| `php artisan test` | Passed, 22 tests and 126 assertions. |
| `flutter build appbundle --release --dart-define=SERVER_URL=https://nt.vigourtech.net` | Passed; built `flutter_app/build/app/outputs/bundle/release/app-release.aab`. |
| `flutter build apk --release --dart-define=SERVER_URL=https://nt.vigourtech.net` | Passed; built `flutter_app/build/app/outputs/flutter-apk/app-release.apk`. |
| Android emulator install | Passed on `Pixel_10a` / `emulator-5554`; APK installed and launched as `net.vigourtech.nt`. |
| `flutter run -d B938976D-FEF0-4F3B-AFB1-A46D592015D1 --dart-define=SERVER_URL=https://nt.vigourtech.net` | Passed on iPad Air 13-inch simulator; app launched and exposed the Dart VM service. |

## Covered Backend Marketplace Tests

`laravel_api/tests/Feature/MarketplaceFlowTest.php` covers:

- Nearby matching by service, radius, verification, and availability.
- Service request creation and candidate distribution.
- Customer request listing and Fundi lead listing.
- Quote creation, quote acceptance, and competing quote rejection.
- Controlled job lifecycle transitions.
- Customer completion and review eligibility.
- No-Fundi scenario with `NO_FUNDI_AVAILABLE`.
- Idempotent payment callback handling.
- Attachments, chat, favorites, and service payment linkage.
- Mobile config endpoint.
- Payment status/history reads without exposing provider payloads.

## Manual Acceptance Paths

Customer:

1. Register or sign in.
2. Verify phone and email.
3. Select service.
4. Grant/select location.
5. Describe issue and add photo.
6. Submit request.
7. Receive quote.
8. Accept quote.
9. Chat with Fundi.
10. Track job transitions.
11. Initiate payment and recover status after app restart.
12. Confirm completion.
13. Submit review.

Fundi:

1. Register as Fundi.
2. Submit NIDA and face image.
3. Wait for admin approval.
4. Go online.
5. Receive lead.
6. Submit quote.
7. Get selected.
8. Start journey.
9. Arrive.
10. Start work.
11. Finish work.
12. Receive payment/review updates.

## Current Test Limitations

- No physical Android device is attached in the current workspace.
- The Flutter widget test only validates the entry registration screen.
- End-to-end payment provider, production FCM, and real SMS provider tests require configured external credentials and should be run in staging before Play release.
- Token-auth/current-user startup validation cannot be fully tested until backend token auth is implemented.
