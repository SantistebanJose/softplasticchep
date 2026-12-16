<?php
declare(strict_types=1);

$opciones = [
    'private_key_type' => OPENSSL_KEYTYPE_EC,
    'curve_name' => 'prime256v1',
];
$configOpenSsl = trim((string)getenv('OPENSSL_CONF'));
if ($configOpenSsl === '') {
    $candidatos = [
        dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf',
        '/etc/ssl/openssl.cnf',
    ];
    foreach ($candidatos as $candidato) {
        if (is_file($candidato)) { $configOpenSsl = $candidato; break; }
    }
}
if ($configOpenSsl !== '' && is_file($configOpenSsl)) {
    $opciones['config'] = $configOpenSsl;
}
$par = openssl_pkey_new($opciones);
if ($par === false) {
    fwrite(STDERR, "OpenSSL no pudo generar una clave EC prime256v1.\n");
    exit(1);
}
$detalle = openssl_pkey_get_details($par);
$ec = $detalle['ec'] ?? null;
if (!is_array($ec) || empty($ec['x']) || empty($ec['y']) || empty($ec['d'])) {
    fwrite(STDERR, "OpenSSL no devolvió las partes necesarias para VAPID.\n");
    exit(1);
}
$base64url = static fn(string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
$publicKey = $base64url("\x04" . $ec['x'] . $ec['y']);
$privateKey = $base64url($ec['d']);

fwrite(STDOUT, "Guarda la clave privada como secreto. No la subas al repositorio.\n\n");
fwrite(STDOUT, "VAPID_PUBLIC_KEY={$publicKey}\n");
fwrite(STDOUT, "VAPID_PRIVATE_KEY={$privateKey}\n");
fwrite(STDOUT, "VAPID_SUBJECT=https://plasticos-chepito.onrender.com\n");
