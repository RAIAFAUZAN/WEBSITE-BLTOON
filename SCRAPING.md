Tujuan

- Mengambil data aplikasi novel/novel online dari Google Play menggunakan Python.

Prasyarat

- Python 3.9+
- pip dengan akses internet.

Instalasi

1. cd "c:\xampp\htdocs\website pkl\scripts"
2. python -m pip install -r requirements.txt

Menjalankan

- Ambil 30 aplikasi dengan kata kunci "novel" dan simpan ke folder data:
  python scrape_play_store.py -q novel -n 30 -o ..\\data

Opsi

- --lang: default id
- --country: default id
- --num: jumlah hasil
- --query: kata kunci

Output

- File CSV dan JSON di folder data dengan nama playstore*{query}*{country}\_TIMESTAMP.\*

Catatan Penggunaan

- Ikuti ketentuan layanan Google Play. Batasi frekuensi permintaan, gunakan data untuk tujuan yang diizinkan.
