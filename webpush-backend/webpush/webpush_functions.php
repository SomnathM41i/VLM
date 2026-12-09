<?php
/**
 * Web Push (VAPID) helper in plain PHP — no Firebase, no Composer.
 *
 * Needs PHP 7.3+ with the openssl and curl extensions.
 * Reads from .env (loaded by sys_dbconnection.php):
 *   VAPID_PUBLIC_KEY   base64url, 65-byte uncompressed P-256 public key
 *   VAPID_PRIVATE_KEY  base64url, 32-byte P-256 private key
 *   VAPID_SUBJECT      mailto: address or https URL, e.g. https://vj.digitalji.in/app
 * Generate the keys once with: php generate-vapid-keys.php
 *
 * Main entry point: sendPushToMember($con, $matriId, $title, $body, $url, $type)
 * Encryption follows RFC 8291 (aes128gcm); authentication follows RFC 8292 (VAPID).
 */

// Hosts the browsers' push services use. Subscriptions pointing anywhere else are refused,
// so the server can never be made to post to an arbitrary address.
const WEBPUSH_ALLOWED_HOSTS = [
    'fcm.googleapis.com',           // Chrome, Edge (Chromium), Samsung Internet, Opera
    'push.services.mozilla.com',    // Firefox (updates.push.services.mozilla.com)
    'notify.windows.com',           // Legacy Edge (*.notify.windows.com)
    'push.apple.com',               // Safari (web.push.apple.com)
];

/** True when the endpoint is an https URL on a known push service. */
function webpushIsAllowedEndpoint($endpoint)
{
    if (strlen($endpoint) > 1000 || !filter_var($endpoint, FILTER_VALIDATE_URL)) return false;
    $parts = parse_url($endpoint);
    if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) return false;
    $host = strtolower($parts['host']);
    foreach (WEBPUSH_ALLOWED_HOSTS as $allowed) {
        if ($host === $allowed || substr($host, -strlen('.' . $allowed)) === '.' . $allowed) return true;
    }
    return false;
}

function webpushBase64UrlEncode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function webpushBase64UrlDecode($data)
{
    $decoded = base64_decode(strtr($data, '-_', '+/'), true);
    return $decoded === false ? '' : $decoded;
}

/** True for a base64url string that decodes to exactly $bytes bytes. */
function webpushIsKey($value, $bytes)
{
    return is_string($value)
        && preg_match('/^[A-Za-z0-9_-]+=*$/', $value)
        && strlen(webpushBase64UrlDecode($value)) === $bytes;
}

/** Wraps a raw 65-byte P-256 public key in PEM so openssl can read it. */
function webpushPublicKeyPem($rawPublicKey)
{
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $rawPublicKey;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Wraps a raw 32-byte P-256 private key (and its public key) in PEM. */
function webpushPrivateKeyPem($rawPrivateKey, $rawPublicKey)
{
    $der = hex2bin('30770201010420') . $rawPrivateKey
         . hex2bin('a00a06082a8648ce3d030107a144034200') . $rawPublicKey;
    return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
}

/** Raw 65-byte public key (0x04 || X || Y) from openssl key details. */
function webpushRawPublicKey($details)
{
    return "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
                  . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
}

/** Converts openssl's DER ECDSA signature to the 64-byte R || S form JWT needs. */
function webpushDerToRaw($der)
{
    $offset = 2;                                   // SEQUENCE tag + length
    if (ord($der[1]) & 0x80) $offset += ord($der[1]) & 0x7f;
    $raw = '';
    for ($i = 0; $i < 2; $i++) {
        $length = ord($der[$offset + 1]);          // INTEGER tag, then length
        $int = substr($der, $offset + 2, $length);
        $raw .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
        $offset += 2 + $length;
    }
    return $raw;
}

/**
 * Reads one setting from .env, or from vapid_keys.php next to this file when .env
 * does not have it. .env loaders differ: some fill $_ENV, some $_SERVER, some only
 * getenv(), so all three are tried. Surrounding quotes are removed.
 */
function webpushEnv($name)
{
    static $fileKeys = null;
    if ($fileKeys === null) {
        $path = __DIR__ . '/vapid_keys.php';
        $fileKeys = is_file($path) ? include $path : [];
        if (!is_array($fileKeys)) $fileKeys = [];
    }

    $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
    if (!is_string($value) || trim($value) === '') $value = $fileKeys[$name] ?? '';
    return is_string($value) ? trim($value, " \t\n\r\0\x0B\"'") : '';
}

/**
 * Says what is wrong with the VAPID settings, without revealing them.
 * Returns null when all three are present and valid.
 */
function webpushVapidProblem()
{
    $problems = [];
    $public  = webpushEnv('VAPID_PUBLIC_KEY');
    $private = webpushEnv('VAPID_PRIVATE_KEY');
    $subject = webpushEnv('VAPID_SUBJECT');

    if ($public === '')                      $problems[] = 'VAPID_PUBLIC_KEY is missing';
    elseif (!webpushIsKey($public, 65))      $problems[] = 'VAPID_PUBLIC_KEY is not valid (expected 87 characters, got ' . strlen($public) . ')';
    if ($private === '')                     $problems[] = 'VAPID_PRIVATE_KEY is missing';
    elseif (!webpushIsKey($private, 32))     $problems[] = 'VAPID_PRIVATE_KEY is not valid (expected 43 characters, got ' . strlen($private) . ')';
    if ($subject === '')                     $problems[] = 'VAPID_SUBJECT is missing';
    elseif (strpos($subject, 'mailto:') !== 0 && strpos($subject, 'https://') !== 0)
                                             $problems[] = 'VAPID_SUBJECT must start with mailto: or https://';

    return $problems ? implode(', ', $problems) : null;
}

/** Reads and checks the VAPID keys from .env. Returns null when missing or malformed. */
function webpushVapidKeys()
{
    if (webpushVapidProblem() !== null) return null;
    return [
        'public'  => webpushEnv('VAPID_PUBLIC_KEY'),
        'private' => webpushEnv('VAPID_PRIVATE_KEY'),
        'subject' => webpushEnv('VAPID_SUBJECT'),
    ];
}

/** Builds the VAPID Authorization header for one push service. */
function webpushVapidHeader($endpoint, $vapid)
{
    $parts    = parse_url($endpoint);
    $audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

    $header = webpushBase64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = webpushBase64UrlEncode(json_encode([
        'aud' => $audience,
        'exp' => time() + 12 * 3600,
        'sub' => $vapid['subject'],
    ]));
    $signingInput = $header . '.' . $claims;

    $publicRaw = webpushBase64UrlDecode($vapid['public']);
    $key = openssl_pkey_get_private(webpushPrivateKeyPem(webpushBase64UrlDecode($vapid['private']), $publicRaw));
    if (!$key || !openssl_sign($signingInput, $der, $key, OPENSSL_ALGO_SHA256)) {
        throw new Exception('VAPID signing failed');
    }
    $jwt = $signingInput . '.' . webpushBase64UrlEncode(webpushDerToRaw($der));
    return 'vapid t=' . $jwt . ', k=' . $vapid['public'];
}

/**
 * Encrypts a payload for one subscription (RFC 8291, aes128gcm, single record).
 * $p256dh and $auth are the base64url keys the browser gave with the subscription.
 */
function webpushEncrypt($payload, $p256dh, $auth)
{
    $uaPublic   = webpushBase64UrlDecode($p256dh);
    $authSecret = webpushBase64UrlDecode($auth);

    // One-off key pair for this message
    $config = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
    if (getenv('OPENSSL_CONF')) $config['config'] = getenv('OPENSSL_CONF');
    $asKey = openssl_pkey_new($config);
    if (!$asKey) throw new Exception('Could not create a key pair: ' . openssl_error_string());
    $asPublic = webpushRawPublicKey(openssl_pkey_get_details($asKey));

    $ecdhSecret = openssl_pkey_derive(openssl_pkey_get_public(webpushPublicKeyPem($uaPublic)), $asKey, 32);
    if ($ecdhSecret === false) throw new Exception('Key agreement failed');

    $ikm   = hash_hkdf('sha256', $ecdhSecret, 32, "WebPush: info\0" . $uaPublic . $asPublic, $authSecret);
    $salt  = random_bytes(16);
    $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

    // 0x02 marks the last (and only) record
    $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($cipher === false) throw new Exception('Encryption failed');

    return $salt . pack('N', 4096) . chr(strlen($asPublic)) . $asPublic . $cipher . $tag;
}

/**
 * Sends one push message. Returns ['status' => HTTP code, 'error' => string|null].
 * 404 or 410 means the subscription is gone and should be deleted.
 */
function webpushSend($subscription, $payload, $vapid, $ttl = 86400)
{
    if (!webpushIsAllowedEndpoint($subscription['endpoint'])) {
        return ['status' => 0, 'error' => 'Endpoint is not a known push service'];
    }

    $body = webpushEncrypt($payload, $subscription['p256dh'], $subscription['auth']);
    $ch = curl_init($subscription['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Authorization: ' . webpushVapidHeader($subscription['endpoint'], $vapid),
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'Content-Length: ' . strlen($body),
            'TTL: ' . (int)$ttl,
            'Urgency: normal',
        ],
    ]);
    $response = curl_exec($ch);
    $status   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = $response === false ? curl_error($ch) : null;
    curl_close($ch);

    if ($error === null && ($status < 200 || $status >= 300)) {
        $error = 'Push service answered ' . $status . ': ' . substr((string)$response, 0, 200);
    }
    return ['status' => $status, 'error' => $error];
}

/**
 * Builds the JSON the service worker reads. Only same-site paths are allowed as the
 * click target, so a notification can never open another website.
 */
function webpushPayload($title, $body, $url = '/notifications', $type = 'GENERAL')
{
    if (!is_string($url) || $url === '' || $url[0] !== '/' || strpos($url, '//') === 0) $url = '/notifications';
    return json_encode([
        'title' => mb_substr($title, 0, 120),
        'body'  => mb_substr($body, 0, 300),
        'url'   => $url,
        'type'  => $type,
    ],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * Sends a notification to every device a member has turned notifications on for.
 * Dead subscriptions are removed. Never throws: a push failure must not break the
 * API that called it. Returns ['sent' => n, 'failed' => n, 'removed' => n].
 *
 * Keep $title and $body generic (no phone numbers or other private details):
 * the APIs trust the MatriID they are given, so a subscription is only as private
 * as that check.
 */
function sendPushToMember($con, $matriId, $title, $body, $url = '/notifications', $type = 'GENERAL', $onlyEndpointHash = null)
{
    $result = ['sent' => 0, 'failed' => 0, 'removed' => 0];
    try {
        $vapid = webpushVapidKeys();
        if (!$vapid) {
            error_log('Web push skipped: VAPID keys are not set in .env');
            return $result;
        }

        if ($onlyEndpointHash) {
            $stmt = $con->prepare("SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE MatriID = ? AND endpoint_hash = ?");
            $stmt->bind_param("ss", $matriId, $onlyEndpointHash);
        } else {
            $stmt = $con->prepare("SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE MatriID = ?");
            $stmt->bind_param("s", $matriId);
        }
        $stmt->execute();
        $subscriptions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $payload = webpushPayload($title, $body, $url, $type);
        foreach ($subscriptions as $subscription) {
            try {
                $send = webpushSend($subscription, $payload, $vapid);
            } catch (Exception $e) {
                $send = ['status' => 0, 'error' => $e->getMessage()];
            }

            if ($send['error'] === null) {
                $result['sent']++;
            } elseif (in_array($send['status'], [404, 410], true)) {
                $deleteStmt = $con->prepare("DELETE FROM push_subscriptions WHERE id = ?");
                $deleteStmt->bind_param("i", $subscription['id']);
                $deleteStmt->execute();
                $deleteStmt->close();
                $result['removed']++;
            } else {
                $result['failed']++;
                error_log('Web push failed for ' . $matriId . ': ' . $send['error']);
            }
        }
    } catch (Throwable $e) {
        error_log('Web push error for ' . $matriId . ': ' . $e->getMessage());
    }
    return $result;
}
?>
