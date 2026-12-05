<?php

/*
| Makes the key pair that signs the releases (run ONCE, on your own computer).
|
|   php bin\release-keys.php [--force]
|
| The PRIVATE key is written outside the project (default: %USERPROFILE%\.xiahdeh\release-signing-key.pem, or the file
| named by XIAHDEH_SIGNING_KEY) and never printed. Back it up somewhere safe and private (password manager, encrypted
| drive): whoever holds it can make packages every site accepts, and without it no further update can be signed.
| The PUBLIC key goes to config/release-public-key.pem and ships with every release: it is what the sites trust.
|
| Needs OpenSSL (on Windows' portable PHP: set OPENSSL_CONF to its openssl.cnf first, see CLAUDE.md).
*/

require_once __DIR__.'/../modules/Admin/Domain/Updates/ReleaseSignature.php';

use Modules\Admin\Domain\Updates\ReleaseSignature;

$home = getenv('USERPROFILE') ?: getenv('HOME');
$privatePath = getenv('XIAHDEH_SIGNING_KEY') ?: $home.DIRECTORY_SEPARATOR.'.xiahdeh'.DIRECTORY_SEPARATOR.'release-signing-key.pem';
$publicPath = dirname(__DIR__).DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'release-public-key.pem';
$force = in_array('--force', $argv, true);

if (is_file($privatePath) && ! $force) {
    fwrite(STDERR, "A signing key already exists: {$privatePath}\nKeeping it (use --force only if you really want a NEW key: every site would then need the new public key installed by hand).\n");
    exit(1);
}

try {
    [$private, $public] = ReleaseSignature::generateKeyPair(4096);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}

if (! is_dir(dirname($privatePath)) && ! mkdir(dirname($privatePath), 0700, true)) {
    fwrite(STDERR, 'Cannot create '.dirname($privatePath)."\n");
    exit(1);
}
file_put_contents($privatePath, $private);
@chmod($privatePath, 0600);
file_put_contents($publicPath, $public);

echo "Private key: {$privatePath}\n";
echo "  -> keep it secret and BACK IT UP (it is not in the project and cannot be recovered).\n";
echo "Public key:  {$publicPath}\n";
echo "  -> ships with every release; installed sites trust only packages signed by the private key.\n";
