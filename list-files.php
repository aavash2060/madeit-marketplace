<?php
// Simple script to display all files and folders
$directory = __DIR__;

function listFiles($dir, $prefix = '') {
    $files = scandir($dir);
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        echo $prefix . $file . "\n";
        if (is_dir($path)) {
            listFiles($path, $prefix . '   ');
        }
    }
}

// Show current directory structure
header("Content-Type: text/plain");
echo "File structure of: $directory\n\n";
listFiles($directory);
?>
