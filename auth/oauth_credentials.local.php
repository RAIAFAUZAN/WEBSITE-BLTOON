<?php
// Local OAuth config for BLToon.
// Google Identity Services (tombol Google di browser) butuh client_id.
// Client secret tetap dibutuhkan kalau nanti ingin memakai flow OAuth redirect klasik.
// Kosongkan redirect_uri agar BLToon otomatis mengikuti host yang sedang dipakai
// (mis. localhost atau 127.0.0.1).

return [
    'google' => [
    'client_id' => '183122538177-d4j6htduo3hjrsa40fopjtlfh2nsk5ao.apps.googleusercontent.com',
    'client_secret' => '',
    'redirect_uri' => '',
],

];
