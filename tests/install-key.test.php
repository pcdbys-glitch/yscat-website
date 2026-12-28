<?php
require __DIR__ . '/../admin/includes/file-store.php';

$originalEnv = getenv('YSCAT_INSTALL_KEY');
putenv('YSCAT_INSTALL_KEY');
$paths = yscat_store_paths();
$keyFile = dirname($paths[0]) . '/install.key';
@unlink($keyFile);

if (yscat_install_key() !== '') {
    throw new RuntimeException('Installer must remain locked without a setup key');
}

$fileKey = bin2hex(random_bytes(24));
if (file_put_contents($keyFile, $fileKey) === false || yscat_install_key() !== $fileKey) {
    throw new RuntimeException('File-based install key was not read correctly');
}
@unlink($keyFile);

$envKey = bin2hex(random_bytes(24));
putenv('YSCAT_INSTALL_KEY=' . $envKey);
if (yscat_install_key() !== $envKey) {
    throw new RuntimeException('Environment install key was not read correctly');
}

putenv('YSCAT_INSTALL_KEY' . ($originalEnv === false ? '' : '=' . $originalEnv));
fwrite(STDOUT, "Install key tests passed.\\n");
