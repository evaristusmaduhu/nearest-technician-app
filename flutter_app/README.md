# Fundi / Nearest Technician Flutter App

This is the existing Flutter client for the Fundi marketplace. It consumes the Laravel API in `../laravel_api` and should not be replaced with a separate app.

Run locally:

```bash
flutter pub get
flutter run --dart-define=SERVER_URL=http://127.0.0.1:8000
```

Analyze and test:

```bash
dart format .
flutter analyze
flutter test
```

Build production Android:

```bash
flutter build appbundle --release --dart-define=SERVER_URL=https://nt.vigourtech.net
```

The default production server URL is `https://nt.vigourtech.net`, but release and staging builds should pass the intended `SERVER_URL` explicitly.
