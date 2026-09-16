# Maps and Location

Location matching stores latitude and longitude and does not depend on text addresses.

Current backend fields support:

- country
- region
- district
- ward
- address
- landmark
- latitude
- longitude

The mobile app currently uses foreground location through `geolocator` and `permission_handler`. A production map provider still needs to be configured for:

- location picker
- pin placement
- nearby Fundi display
- job location display
- launching navigation apps

Use platform-restricted API keys. Do not commit Google Maps or other provider keys.

Background location should remain disabled unless a clear user-facing and policy-compliant live job tracking feature is introduced.
