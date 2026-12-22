# Dipakai bersama oleh server customer dan admin.
location /api/v1/ {
    rewrite ^ /index.php last;
}

# Dokumentasi Swagger: halaman, spesifikasi, lalu asetnya.
location = /api/documentation {
    rewrite ^ /index.php last;
}
location = /docs {
    rewrite ^ /index.php last;
}
location /docs/asset/ {
    rewrite ^ /index.php last;
}

# Rute lain di /api tidak dibuka ke publik.
location /api/ {
    return 404;
}

location = /index.php {
    internal;
    set $api api:9000;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /app/public/index.php;
    fastcgi_pass $api;
}

location /assets/ {
    try_files $uri =404;
    add_header Cache-Control "public, max-age=31536000, immutable";
}

# SPA + service worker: selalu cek versi terbaru.
location / {
    try_files $uri /index.html;
    add_header Cache-Control "no-cache";
}
