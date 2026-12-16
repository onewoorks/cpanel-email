# Portal Email (HR self-service untuk cPanel)

Portal ringan supaya HR client boleh urus akaun email domain mereka sendiri:
cipta email, aktif/nyahaktif, reset kata laluan, tukar quota, dan lihat
penggunaan storage berbanding had domain. Snapshot harian disimpan sebagai
bukti untuk invois (export CSV).

- PHP 8.1+ (pdo_sqlite, curl), tiada Composer, tiada framework
- Bercakap dengan cPanel melalui **UAPI + API token** (module `Email`)
- SQLite untuk data portal (HR user, audit log, snapshot)

## Struktur

```
email-portal/
├── app/                ← LUAR public_html (kod, config + token)
│   ├── bin/manage.php  ← CLI admin (domain, akaun HR)
│   ├── bin/snapshot.php← cron harian
│   ├── src/            ← class (CpanelClient, EmailService, Auth, ...)
│   ├── views/
│   ├── schema.sql
│   └── config.example.php
├── storage/            ← LUAR public_html (SQLite, lock)
├── public/             ← SATU-SATUNYA folder yang masuk public_html
│   ├── index.php
│   └── assets/
└── tests/run.php
```

## Deploy atas cPanel (server yang sama)

1. **API token**: cPanel → Security → *Manage API Tokens* → Create.
   Simpan token (ia dipapar sekali sahaja).
2. **Upload**: letak folder `email-portal/` di `/home/USER/email-portal/`
   (sebelah `public_html`, bukan di dalamnya).
3. **Public**: salin isi `email-portal/public/` ke `public_html/portal/`
   (atau jadikan docroot subdomain seperti `portal.domainawak.com`).
   `index.php` akan cari `/home/USER/email-portal/app` secara automatik.
   Kalau layout lain, set path dalam `index.php` (`$appDir`).
4. **Config**:
   ```bash
   cd ~/email-portal/app
   cp config.example.php config.php
   chmod 600 config.php
   ```
   Isi `cpanel.host` (hostname server dengan SSL sah, port 2083),
   `cpanel.user` dan `cpanel.token`.
5. **Setup data** (cPanel → Terminal):
   ```bash
   cd ~/email-portal/app/bin
   php manage.php init
   php manage.php domain:add client.com 10240          # had 10 GB
   php manage.php hr:add hr@client.com client.com "Puan HR"   # password dijana & dipapar
   ```
6. **Cron** (cPanel → Cron Jobs, sekali sehari):
   ```
   15 23 * * * /usr/local/bin/php /home/USER/email-portal/app/bin/snapshot.php >/dev/null 2>&1
   ```
   Semak path PHP dengan `which php` dalam Terminal.
7. Aktifkan SSL untuk domain portal, kemudian buka komen blok *Force HTTPS*
   dalam `public/.htaccess`.

## Peraturan storage

| Istilah | Maksud |
|---|---|
| Had domain | Nilai yang awak set (`domain:set-max`). Asas invois. |
| Diperuntukkan | Jumlah quota semua mailbox. Tidak boleh melebihi had. |
| Sebenar digunakan | Jumlah disk sebenar dari cPanel (cPanel kemas kini secara berkala, bukan real-time). |

- Cipta email / naik quota ditolak jika `diperuntukkan + quota baru > had`.
- Quota tidak boleh diturunkan bawah storage yang sedang digunakan.
- Akaun *unlimited* (dibuat terus di cPanel) dipapar sebagai amaran dan tidak dikira dalam "Diperuntukkan".
- Nyahaktif = `suspend_login` + `suspend_incoming` + `suspend_outgoing` (tidak boleh log masuk, terima atau hantar email).
  Data mailbox kekal dan masih guna storage.
- HR **tidak boleh delete** email. Itu sengaja, sebab delete tak boleh diundur. Delete dibuat oleh admin di cPanel.

## Keselamatan

- Token cPanel hanya di server (`config.php` di luar `public_html`, `chmod 600`).
- Domain sentiasa diambil dari akaun HR yang login, bukan dari input form. Setiap
  tindakan disemak semula sama ada email itu milik domain tersebut.
- CSRF token pada semua POST, session cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` bila HTTPS),
  idle timeout 30 minit, rate limit login.
- Password HR di-hash (`password_hash`). Password email **tidak disimpan**; jika dijana,
  ia dipapar sekali sahaja.
- Audit log untuk setiap tindakan (siapa, apa, bila, IP).
- CSP ketat (`default-src 'self'`), `X-Frame-Options: DENY`.
- `.htaccess` `Require all denied` dalam `app/` dan `storage/` sebagai jaring keselamatan.

## Demo / dev lokal (tanpa cPanel)

```bash
cp app/config.example.php app/config.php
# tukar 'mail_driver' => 'fake'
php app/bin/manage.php domain:add client.com 10240
php app/bin/manage.php hr:add hr@client.com client.com "Puan HR"
php app/bin/manage.php demo:seed client.com
php -S 127.0.0.1:8000 -t public
```

## Test

```bash
php tests/run.php
```

## Arahan CLI

```
php manage.php domain:set-max client.com 20480   # naik pakej ke 20 GB
php manage.php domain:list
php manage.php hr:list
php manage.php hr:reset-password hr@client.com
php manage.php hr:disable hr@client.com
```
