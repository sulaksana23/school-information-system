<?php

return [
    /*
     | Alamat reverse proxy (HTTPS) di depan aplikasi, dipisah koma; boleh CIDR.
     | Tanpa ini, tautan yang dibuat aplikasi di balik HTTPS memakai http://.
     | Kosong = tidak ada proxy yang dipercaya.
     */
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
