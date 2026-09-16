# Fundi / Nearest Technician Marketplace

This repository contains the Laravel marketplace API and the existing Flutter mobile application for the Fundi / Nearest Technician product. The current upgrade path keeps the original Flutter app and makes it consume the Laravel backend as the source of truth for categories, matching, requests, quotes, job status, payments, reviews, notifications, and Fundi availability.

Primary paths:

- `flutter_app/` - Flutter mobile client for customers and Fundis.
- `laravel_api/` - Laravel REST API and marketplace workflow logic.
- `portal/` - lightweight operational portal assets.
- `server/` - legacy Node prototype, retained for reference only.

Mobile delivery docs:

- [MOBILE_ARCHITECTURE.md](MOBILE_ARCHITECTURE.md)
- [API_INTEGRATION.md](API_INTEGRATION.md)
- [FIREBASE_SETUP.md](FIREBASE_SETUP.md)
- [ANDROID_RELEASE.md](ANDROID_RELEASE.md)
- [TESTING.md](TESTING.md)

Existing backend/support docs:

- [ARCHITECTURE.md](ARCHITECTURE.md)
- [API.md](API.md)
- [MARKETPLACE_RULES.md](MARKETPLACE_RULES.md)
- [PAYMENTS.md](PAYMENTS.md)
- [FIREBASE.md](FIREBASE.md)
- [MAPS.md](MAPS.md)
- [CPANEL_INSTALL.md](CPANEL_INSTALL.md)

Local setup:

```bash
cd laravel_api
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=0.0.0.0 --port=8000
```

```bash
cd flutter_app
flutter pub get
flutter run --dart-define=SERVER_URL=http://127.0.0.1:8000
```

Production mobile builds should pass an explicit production API URL:

```bash
cd flutter_app
flutter build appbundle --release --dart-define=SERVER_URL=https://nt.vigourtech.net
```

Do not commit Firebase service account JSON, Android keystores, signing passwords, payment credentials, OTP provider credentials, or production API secrets.
