# Firebase Setup

Firebase is used by the Flutter app for client-side Firebase initialization and FCM device tokens. Laravel sends push notifications; Flutter must never contain Firebase service-account credentials.

## Android

The Android application id is:

```text
net.vigourtech.nt
```

Register that package in Firebase and add the debug/release SHA fingerprints used by development, CI, and Play release signing. Replace:

```text
flutter_app/android/app/google-services.json
```

with the production Firebase project file for `net.vigourtech.nt`.

## iOS

If iOS is shipped, register the Runner bundle id in Firebase and replace:

```text
flutter_app/ios/Runner/GoogleService-Info.plist
```

with the matching production file.

## FlutterFire

Run from `flutter_app` after installing FlutterFire CLI:

```bash
dart pub global activate flutterfire_cli
flutterfire configure --project nearest-technician-app
```

Review the generated `lib/firebase_options.dart` before committing. It may contain public client identifiers, but never commit service-account private keys.

## Laravel Push

Laravel owns server-side push delivery. Configure only in `laravel_api/.env` or deployment secrets:

```text
FCM_SERVER_KEY=
```

If a service-account based HTTP v1 sender is added later, keep the JSON outside git and load it from secure storage or the hosting secret manager.

## Notification Contract

The current backend emits marketplace data such as `requestId`, `quoteId`, `conversationId`, `status`, and type values including service request, quote, chat, job status, review, and payment events. Flutter should route notification taps to the relevant request, job, conversation, payment, or profile screen and must validate access by fetching the backend object.
