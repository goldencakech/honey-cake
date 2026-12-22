<?php

// Entry point Vercel (vercel-php): teruskan semua request ke front controller Laravel.
//
// Vercel menjalankan file ini sebagai /api/index.php. Tanpa koreksi, Symfony
// menganggap "/api" sebagai base path aplikasi dan memotongnya dari URL, sehingga
// /api/v1/health dirutekan sebagai /v1/health (404). Samakan dengan front controller
// biasa yang berada di root situs.
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require __DIR__.'/../public/index.php';
