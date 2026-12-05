<?php

/*
| Signs a release package. Called by bin\release.ps1:
|
|   php bin\release-sign.php <zip> <id> <type> <private-key-file>
|
| Writes <zip>.sig next to the package (JSON: id, type, sha256 of the zip, signature). See ReleaseSignature for what exactly is signed.
*/

require_once __DIR__.'/../modules/Admin/Domain/Updates/ReleaseSignature.php';

use Modules\Admin\Domain\Updates\ReleaseSignature;

if ($argc < 5) {
    fwrite(STDERR, "Usage: php bin\\release-sign.php <zip> <id> <type> <private-key-file>\n");
    exit(2);
}
[, $zip, $id, $type, $keyFile] = $argv;

try {
    if (! is_file($zip) || ! is_file($keyFile)) {
        throw new RuntimeException('The package or the key file does not exist.');
    }
    $signature = ReleaseSignature::sign($zip, $id, $type, (string) file_get_contents($keyFile));
    file_put_contents($zip.'.sig', $signature);

    // Never publish a signature that does not verify: check it with the public key that ships in the same release.
    $public = dirname(__DIR__).DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'release-public-key.pem';
    if (ReleaseSignature::fromFile($public)->verify($zip, $signature) === null) {
        @unlink($zip.'.sig');
        throw new RuntimeException('The signature does not verify against config/release-public-key.pem: is the private key the one that matches it?');
    }
    echo "Signed: {$zip}.sig\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
