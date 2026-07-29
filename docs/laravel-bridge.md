# Laravel Bridge BLToon

Project BLToon masih berjalan sebagai PHP/XAMPP biasa, tetapi dependency `laravel/framework` sudah ditambahkan lewat Composer.

## Cara cek

Buka:

```text
http://localhost:8080/website%20pkl/laravel.php
```

Kalau halaman "Laravel Bridge Aktif" muncul, berarti framework Laravel sudah siap dipakai.

## Kenapa dibuat bertahap

File lama seperti `home.html`, `manga.php`, `chapter.php`, dan folder `auth/` masih dipakai langsung oleh XAMPP. Supaya tidak rusak, Laravel disiapkan sebagai bridge dulu. Setelah itu halaman bisa dipindahkan satu per satu ke routes, controller, model, dan Blade.

## Langkah lanjutan yang aman

1. Buat route Laravel untuk halaman baru.
2. Pindahkan logika database ke controller.
3. Buat model Eloquent untuk `mangas`, `manga_chapters`, dan `manga_chapter_pages`.
4. Setelah stabil, baru rapikan routing Apache atau pindahkan ke folder `public/`.
