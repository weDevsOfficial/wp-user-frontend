<?php
/**
 * Composer post-install / post-update step: make implicitly nullable
 * parameters explicit (`Type $x = null` to `?Type $x = null`) in bundled
 * vendor libraries that have no PHP 8.0-compatible release without the
 * PHP 8.4 deprecation (bacon/bacon-qr-code 2.x: its 3.x needs PHP 8.1).
 * Same meaning on every PHP version; safe to run again.
 *
 * Shortcut: a regex patch, drop it once the minimum PHP is 8.1 and the
 * library moves to a release that declares its nullable types.
 */

// Optional argument: the plugin folder to patch (bin/zip.mjs passes its staging copy).
$base = isset( $argv[1] ) && '' !== $argv[1] ? rtrim( $argv[1], '/' ) : dirname( __DIR__ );
$root = $base . '/vendor/bacon/bacon-qr-code/src';

if ( ! is_dir( $root ) ) {
    exit( 0 );
}

$files   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
$changed = 0;

foreach ( $files as $file ) {
    if ( 'php' !== $file->getExtension() ) {
        continue;
    }

    $file_path = $file->getPathname();
    $code = file_get_contents( $file_path );
    $new  = preg_replace( '/([(,]\s*)(?<![?|])\b([A-Za-z_\\\\][\w\\\\]*)(\s+\$\w+\s*=\s*null\b)/', '$1?$2$3', $code );

    if ( null !== $new && $new !== $code ) {
        file_put_contents( $file_path, $new );
        ++$changed;
    }
}

echo "patch-vendor-nullable: {$changed} file(s) updated\n";
