# Web Push backend (core PHP, no Firebase)

Push notifications for the Vivaah Journey PWA, using the browsers' own Web Push
standard with VAPID keys. No Firebase account, SDK or Composer package is needed.

The APIs follow the same pattern as `accept-interest.php`: `POST` only, form-data body
(`$_POST`), and a JSON response of `{ status, message, data }`. Errors are always
`{ "status": "error", "message": "..." }` with HTTP 200, so the app checks `status`.

## Folder layout

| In this folder | Copy to the server | What it is |
|---|---|---|
| `apis/*.php` | the `apis/` folder, next to `accept-interest.php` | The endpoints |
| `webpush/webpush_functions.php` | `webpush/` at the site root, next to `firebase/` | Shared helper: encryption, VAPID signing, sending |
| `webpush/generate-vapid-keys.php` | same `webpush/` folder | Prints a key pair. Command line only |
| `webpush/.htaccess` | same `webpush/` folder | Blocks direct web access to the helper |
| `sql/push_subscriptions.sql` | run once in phpMyAdmin | Creates the `push_subscriptions` table |

The APIs include `../sys_dbconnection.php` and `../webpush/webpush_functions.php`,
the same way the existing APIs include `../firebase/fcm_functions.php`.

## Setup

1. **Requirements:** PHP 7.3 or later with the `openssl` and `curl` extensions. The site
   must be served over HTTPS; browsers only allow push on secure sites.
2. **Create the table:** run `sql/push_subscriptions.sql`.
3. **Generate the keys once:**

   ```
   php webpush/generate-vapid-keys.php
   ```

   It prints three lines. On Windows XAMPP, run `set OPENSSL_CONF=C:\xampp\php\extras\ssl\openssl.cnf`
   first. Linux hosting does not need this.
4. **Add the three lines to `.env`**, the file that already holds `BASE_URL`:

   ```
   VAPID_PUBLIC_KEY=B...        (87 characters)
   VAPID_PRIVATE_KEY=...        (43 characters, keep secret)
   VAPID_SUBJECT=https://vj.digitalji.in/app
   ```

   Never put the private key in the React app, in Git or in chat. If you change the
   keys later, every device is disconnected and members have to turn notifications on again.
5. **Upload** the files as in the table above. Then open the app, go to Notifications,
   tap **Turn on notifications**, and tap **Send test notification**.

## APIs

### vapid-public-key.php

Returns the public key the browser needs to subscribe. No fields.

```json
{ "status": "success", "message": "VAPID public key", "data": { "PublicKey": "B..." } }
```

| Error message | Cause |
|---|---|
| `Notifications are not set up on the server yet` | VAPID keys missing or malformed in `.env` |

### save-push-subscription.php

Saves this device for the member. The app calls it when the member turns notifications
on, and again on each app start, so the device stays linked to whoever is signed in.

| Field | Required | Notes |
|---|---|---|
| `MatriID` | Yes | Member turning notifications on |
| `Endpoint` | Yes | `PushSubscription.endpoint`. Must be HTTPS on a known push service (Google, Mozilla, Apple, Microsoft) |
| `P256dh` | Yes | `keys.p256dh`, base64url, 65 bytes |
| `Auth` | Yes | `keys.auth`, base64url, 16 bytes |
| `UserAgent` | No | Browser description, for admins |

The same browser always has the same endpoint, so saving it again updates the row, and if
another member signs in on that browser the device moves to them. Each member keeps at most
10 devices; the oldest are dropped.

| Error message | Cause |
|---|---|
| `MatriID is required` (and the others) | Field missing; several are joined with commas |
| `Endpoint is not a supported push service` | Not HTTPS, or not a known push service |
| `P256dh is not a valid key`, `Auth is not a valid key` | Wrong length or characters |
| `Member profile not found` | No such MatriID |
| `Your account has been Blocked.` | Member status is Banned |
| `Could not save the subscription` | Database error (details go to the PHP error log) |

### remove-push-subscription.php

Forgets this device. Called when the member turns notifications off and on logout.
Removing a device that is already gone still succeeds.

| Field | Required |
|---|---|
| `MatriID` | Yes |
| `Endpoint` | Yes |

```json
{ "status": "success", "message": "Notifications turned off for this device", "data": { "MatriID": "SM1001", "Removed": 1 } }
```

### send-test-push.php

Sends "Notifications are working" to this one device. It only works for a device saved
for that MatriID, and the endpoint is known only to that browser, so it cannot be used to
message other members.

| Field | Required |
|---|---|
| `MatriID` | Yes |
| `Endpoint` | Yes |

| Error message | Cause |
|---|---|
| `Notifications are not turned on for this device` | Device not saved for this member |
| `This device is no longer subscribed. Turn notifications on again.` | The push service said the subscription is gone; it was deleted |
| `Could not send the test notification. Please try again later.` | Keys not set, or the push service refused (see the PHP error log) |

## Sending notifications from other APIs

Include the helper and call `sendPushToMember()` after the main work succeeds:

```php
require_once('../webpush/webpush_functions.php');

sendPushToMember(
    $con,
    $senderId,                              // who receives the notification
    'Interest Accepted 🎉',                 // title
    "$receiverName has accepted your interest 💖", // body
    '/profiles/' . rawurlencode($matriId),  // app page opened on tap (same-site path only)
    'INTEREST_ACCEPTED'                     // type, for your own use
);
```

- It sends to every device the member turned notifications on for, and deletes
  subscriptions the push service reports as gone (HTTP 404 or 410).
- It never throws and never stops the calling API. Failures go to the PHP error log.
- It returns `['sent' => n, 'failed' => n, 'removed' => n]`.
- The tap target must start with `/`. Anything else opens `/notifications`.

`apis/accept-interest.php` is your file with the Firebase step replaced this way. Other
good places: `send-interest.php` (new interest), `verify-payment.php` (membership
activated), contact or profile views, and admin announcements.

`saveNotification()` was defined in `../firebase/fcm_functions.php`. Move it to a shared
file and include that; until then `accept-interest.php` skips it, because it checks
`function_exists('saveNotification')` first.

## Security notes

- **Keep notification text generic.** These APIs trust the `MatriID` they are sent, like
  the rest of the API. Someone could register their own browser under another member's
  ID and receive that member's notifications. So do not put phone numbers, addresses
  or other private details in a notification; let the app show them after login.
- The private key stays in `.env`. The helper refuses to send to anything other than the
  known push services, so a stored subscription cannot make the server call other addresses.
- The endpoint and keys are validated strictly instead of going through `setfilter`,
  because escaping would break them. All queries use prepared statements.

## iPhone and iPad

Push works only after the member adds the app to the Home Screen and opens it from there
(iOS 16.4 or later). The app explains this on the Notifications page. Android and desktop
Chrome, Edge, Firefox and Safari work normally.
