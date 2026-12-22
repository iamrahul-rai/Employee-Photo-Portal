# Employee Photo Portal

## Requirements
PHP 8.1+ with pdo_sqlite, gd, fileinfo and zip (exif recommended). No separate database server.

## Try it on your own computer
Open a terminal in this folder and run:

    php -d upload_max_filesize=8M -d post_max_size=10M -S localhost:8000 -t public

Then open http://localhost:8000

## Put it on your website (cPanel / shared hosting)
1. Upload this whole folder outside public_html.
2. Point a subdomain (for example photos.yourcompany.com) at the `public` folder.
   The `app` and `storage` folders must never be reachable from the web.
3. Make `storage` writable by PHP.
4. Turn on HTTPS (SSL) before anyone signs in.
5. Open the site at once and create the admin account, using the key in storage/setup_key.txt.

## Logins
- Admin: you choose the user ID and password on first run.
- Employees: user ID = employee ID. A temporary password is generated and must be changed at first login.
- Download the login list right after importing. It cannot be downloaded again (use Reset password).

## Bulk upload
1. Go to Add / Bulk upload and import your CSV (see samples/employees-sample.csv).
2. Name each photo by employee ID (EMP001.jpg) and select them all together.
   JPG or PNG, up to 5 MB, at least 200 x 200 pixels.

Photos uploaded by the admin are marked approved. Photos uploaded by employees wait for approval.

## Backup
Copy the `storage` folder regularly. It holds the database and the photos.
