<?php

/*
| Checks a release package against its signature and the public key of this project:
|
|   php bin\release-verify.php <zip>        (exit code 0 = it verifies)
*/

require_once __DIR__.'/../modules/Admin/Domain/Updates/ReleaseSignature.php';

use Modules\Admin\Domain\Updates\ReleaseSignature;

$zip = $argv[1] ?? '';
if (! is_file($zip) || ! is_file($zip.'.sig')) {
    fwrite(STDERR, "Package or .sig file not found.\n");
    exit(2);
}
$vouched = ReleaseSignature::fromFile(dirname(__DIR__).DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'release-public-key.pem')->verify($zip, (string) file_get_contents($zip.'.sig'));
if ($vouched === null) {
    fwrite(STDERR, "The signature does NOT verify.\n");
    exit(1);
}
echo "Verified: release {$vouched['id']} ({$vouched['type']}), sha256 {$vouched['sha256']}\n";
