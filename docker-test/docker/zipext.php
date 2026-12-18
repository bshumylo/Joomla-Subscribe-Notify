<?php
// Zips /ext (the mounted extension) into /tmp/ext.zip, skipping docker-logs/ and tests/.
$zip = new ZipArchive();
$zip->open('/tmp/ext.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$base = '/ext';
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
    if (preg_match('#^(docker-logs|tests)(/|$)#', $rel)) {
        continue;
    }
    $zip->addFile($f->getPathname(), $rel);
}
// The manifests list LICENSE (copied in by build.sh); add the repo copy if the folder lacks one.
if (!is_file($base . '/LICENSE') && is_file('/tmp/LICENSE')) {
    $zip->addFile('/tmp/LICENSE', 'LICENSE');
}
$zip->close();
echo "ext.zip created\n";
