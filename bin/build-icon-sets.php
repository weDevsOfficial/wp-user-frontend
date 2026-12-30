<?php
/**
 * Writes the Lucide and Hugeicons sets of the icon pickers: in assets/css/icons/ the
 * list (icons.json) and one stylesheet a set.
 *
 * Usage: php bin/build-icon-sets.php <weDocs plugin folder>
 *
 * weDocs holds the drawings (its bin/build-icons.mjs), so both plugins offer the
 * same icons. An icon that is gone from there disappears from the forms that use
 * it, so add and do not remove.
 */

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
    exit( "Name the weDocs plugin folder.\n" );
}

define( 'ABSPATH', __DIR__ );

$root  = dirname( __DIR__ );
$from  = rtrim( $argv[1], '/' ) . '/includes/Frontend/';
$words = require $from . 'icon-list.php';
$sets  = [
    'lucide'    => [
        array_map(
            function ( $icon ) {
                return $icon[1];
            }, $words
        ),
        $from . 'icon-list.php',
    ],
    'hugeicons' => [ require $from . 'icon-list-hugeicons.php', $from . 'icon-list-hugeicons.php' ],
];

$list = [];

foreach ( $sets as $set => [ $icons, $file ] ) {
    // The first comment of the list has the version, the license and the copyright.
    preg_match( '/\* ((?:Lucide|Hugeicons) \d.*?)\n \*\n/s', file_get_contents( $file ), $license );

    $css = "/*!\n * " . $license[1] . "\n * Written by bin/build-icon-sets.php, do not edit.\n */\n"
        . "[class*=\"wpuf-icon-$set-\"] {\n"
        . "    display: inline-block;\n    width: 1em;\n    height: 1em;\n    vertical-align: -0.125em;\n"
        . "    background: currentColor;\n    -webkit-mask: var(--wpuf-icon) center / contain no-repeat;\n    mask: var(--wpuf-icon) center / contain no-repeat;\n}\n"
        . "@media (forced-colors: active) {\n    [class*=\"wpuf-icon-$set-\"] {\n        forced-color-adjust: none;\n        background: CanvasText;\n    }\n}\n";

    foreach ( $icons as $name => $shapes ) {
        $svg = '';

        foreach ( $shapes as [ $shape, $attributes ] ) {
            $svg .= "<$shape";

            foreach ( $attributes as $key => $value ) {
                $svg .= " $key='$value'";
            }

            $svg .= '/>';
        }

        if ( ! preg_match( '/^[a-z0-9-]+$/', $name ) || preg_match( '/["\\\\]|<(?!path|circle|rect|line|ellipse|polyline|polygon)/', $svg ) ) {
            exit( "Unexpected drawing: $set $name\n" );
        }

        $svg  = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='#000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'>$svg</svg>";
        $css .= ".wpuf-icon-$set-$name{--wpuf-icon:url(\"data:image/svg+xml," . strtr( $svg, [ '%' => '%25', '#' => '%23', '<' => '%3C', '>' => '%3E' ] ) . "\")}\n";

        $list[] = [
            'class'    => "wpuf-icon-$set-$name",
            'name'     => ucfirst( str_replace( '-', ' ', $name ) ),
            'keywords' => $words[ $name ][0],
        ];
    }

    file_put_contents( "$root/assets/css/icons/$set.css", $css );
    echo $set, ' ', count( $icons ), ' icons, ', strlen( $css ), ' bytes, ', strlen( gzencode( $css ) ), " zipped\n";
}

file_put_contents( $root . '/assets/css/icons/icons.json', '{"icons":[' . "\n" . implode( ",\n", array_map( 'json_encode', $list ) ) . "\n]}\n" );
