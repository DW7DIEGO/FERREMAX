<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/html/home.html'));
Route::get('/{folder}/{file}', function (string $folder, string $file) {
    $root = realpath(base_path('../'.$folder));
    $filePath = realpath($root.DIRECTORY_SEPARATOR.$file);
    abort_unless($root && $filePath && is_file($filePath)
        && str_starts_with($filePath, $root.DIRECTORY_SEPARATOR), 404);
    $types = [
        'html' => 'text/html; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png', 'avif' => 'image/avif', 'webp' => 'image/webp',
        'woff2' => 'font/woff2', 'woff' => 'font/woff', 'svg' => 'image/svg+xml',
    ];
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    abort_unless(isset($types[$extension]), 404);
    return response()->file($filePath, ['Content-Type' => $types[$extension]]);
})->whereIn('folder', ['html', 'js', 'css', 'img', 'fonts'])->where('file', '[^/]+');
