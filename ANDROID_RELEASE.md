# Android Release

The Android package must remain:

```text
net.vigourtech.nt
```

## Build

Run from `flutter_app`:

```bash
flutter clean
flutter pub get
dart format .
flutter analyze
flutter test
flutter build appbundle --release --dart-define=SERVER_URL=https://nt.vigourtech.net
```

For staging:

```bash
flutter build apk --release --dart-define=SERVER_URL=https://staging-api.example.com
```

## Signing

Use `flutter_app/android/key.properties` locally or CI secrets. Do not commit:

- keystore files
- store password
- key password
- private signing material

The repo includes `flutter_app/android/key.properties.example` as the non-secret template.

## Play Store Checklist

- Target SDK verified by Flutter/Android Gradle configuration.
- AAB produced with production `SERVER_URL`.
- Release keystore configured.
- Firebase Android app uses package `net.vigourtech.nt`.
- SHA fingerprints registered in Firebase.
- Privacy policy, terms, and account deletion path are available.
- Data Safety form covers location, photos/camera, identifiers, notifications, payments, and support data.
- Location permission disclosure explains matching nearby Fundis and active job updates.
- Notification permission disclosure explains quotes, job updates, messages, and payments.
- No background location permission is requested.
- No unrestricted map API key is shipped.

## Current Android Permissions

The main manifest currently requests:

- `INTERNET`
- `CAMERA`
- `ACCESS_FINE_LOCATION`
- `ACCESS_COARSE_LOCATION`
- `POST_NOTIFICATIONS`

Legacy broad external storage permissions have been removed.
