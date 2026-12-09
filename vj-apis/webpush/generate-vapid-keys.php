<?php
/**
 * Prints a new VAPID key pair for .env. Run once from the command line:
 *   php generate-vapid-keys.php
 *
 * Generating new keys later disconnects every device: members must turn
 * notifications on again. Keep the private key secret.
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

require_once(__DIR__ . '/webpush_functions.php');

$config = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
if (getenv('OPENSSL_CONF')) $config['config'] = getenv('OPENSSL_CONF');
$key = openssl_pkey_new($config);
if (!$key) {
    fwrite(STDERR, "Could not create a key: " . openssl_error_string() . "\n"
        . "On Windows, set OPENSSL_CONF to the path of openssl.cnf and try again.\n");
    exit(1);
}
$details = openssl_pkey_get_details($key);

echo "VAPID_PUBLIC_KEY=" . webpushBase64UrlEncode(webpushRawPublicKey($details)) . "\n";
echo "VAPID_PRIVATE_KEY=" . webpushBase64UrlEncode(str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT)) . "\n";
echo "VAPID_SUBJECT=https://vj.digitalji.in/app\n";
