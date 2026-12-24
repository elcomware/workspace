<?php

// Local profile only: Flysystem otherwise creates public-disk directories as private.
$path = __DIR__.'/../../bootstrap/cache/config.php';
$config = require $path;
$config['filesystems']['disks']['public']['directory_visibility'] = 'public';

if (file_put_contents($path, "<?php\n\nreturn ".var_export($config, true).";\n") === false) {
    throw new RuntimeException('Could not cache local review filesystem configuration.');
}
