# Channel

A classic-style imageboard engine you can build your own board on. PHP with SQLite
or MySQL/MariaDB. No framework, no packages to download, no build step.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Pick your platform](#pick-your-platform)
- [Get the files](#get-the-files)
- [Docker (Windows, macOS, Linux)](#docker-windows-macos-linux)
- [Linux](#linux): [Debian, Ubuntu, Raspberry Pi OS, WSL](#debian-ubuntu-raspberry-pi-os-and-wsl) ·
  [Fedora](#fedora) · [RHEL, Rocky, AlmaLinux](#rhel-rocky-linux-and-almalinux) ·
  [Arch](#arch-linux) · [openSUSE](#opensuse) · [Alpine](#alpine-linux)
- [Web servers](#web-servers): [nginx](#nginx) · [Caddy](#caddy) · [Apache](#apache)
- [MySQL or MariaDB](#mysql-or-mariadb)
- [HTTPS and firewall](#https-and-firewall)
- [macOS](#macos-homebrew)
- [Windows without Docker](#windows-without-docker): [PHP](#windows-with-php) · [XAMPP](#xampp) · [IIS](#iis)
- [FreeBSD](#freebsd)
- [Shared hosting](#shared-hosting-cpanel-plesk-and-others)
- [NAS devices](#nas-devices)
- [Proxies and CDNs](#behind-a-proxy-or-cdn)
- [First-run setup](#first-run-setup) · [Check your install](#check-your-install)
- [Scheduled task](#scheduled-task) · [Backups](#backup-and-restore) ·
  [Updating](#updating) · [Uninstalling](#uninstalling) · [Troubleshooting](#troubleshooting)
- [Running your board](#running-your-board) · [Importing](#importing-from-another-engine)
- [Security](#security) · [Development](#development) · [Licence](#licence)

## Features

- Front page, board pages, catalog, threads and a read-only archive
- Images, optional WebM and MP4, thumbnails, spoilers, metadata removal
- Tripcodes (`name#pw`) and secure tripcodes (`name##pw`), sage, poster IDs
- Greentext, `>>123`, `>>>/board/123`, `[spoiler]`, `[code]`
- Quick reply, quote previews, backlinks, image expanding and hover, thread and
  post hiding, thread watcher, auto-update, keyboard shortcuts
- Peach, Blue, Grey and Dark themes, and a phone layout
- Janitor, Moderator and Admin roles, reports, bans and range bans, warnings,
  appeals, word filters, file blocking, post search, thread moving and an action
  log
- Country flags
- Oekaki (a built-in painting tool) and maths notation, per board
- English, Spanish, French and German
- Built-in verification code, Cloudflare Turnstile, hCaptcha, reCAPTCHA, or your own
- Importers for vichan, Tinyboard and TinyIB
- Read-only JSON feed

Pages work without JavaScript (Oekaki, quick reply and other extras need it).

## Requirements

| Needed | Details |
|---|---|
| PHP | **8.2 or newer** |
| PHP extensions | `pdo` with `pdo_sqlite` **or** `pdo_mysql`, `gd` (with JPEG, PNG, GIF and WebP), `mbstring`, `fileinfo`, `session`, `ctype`, `filter` |
| Recommended | `exif` (rotates phone photos correctly), `curl` (talks to verification services; without it `allow_url_fopen` must be on and `openssl` loaded) |
| Web server | Apache, nginx, Caddy or IIS. PHP's built-in server is for trying things out only |
| Database | SQLite (built into PHP, nothing to run) or MySQL / MariaDB |
| Optional | FFmpeg and FFprobe, only for WebM and MP4 uploads (PHP's `proc_open` must be allowed) |
| Space | The program is a few megabytes; uploads are what grow |

The setup page checks the main requirements. This command lists anything missing:

```sh
php -r 'foreach (["pdo_sqlite","gd","mbstring","fileinfo","session","ctype","filter","exif","curl"] as $e) if (!extension_loaded($e)) echo "missing: $e\n";'
```

## Pick your platform

"Tested" means the automated tests passed on 29 November 2026. Everything else is
written from each platform's usual conventions and **has not been tried**; please
report mistakes.

| Platform | Status |
|---|---|
| Docker (image based on Debian, Apache, PHP 8.3) | Tested |
| Debian 13 (PHP 8.4), Ubuntu 24.04 (PHP 8.3) | Tested in containers |
| Fedora (PHP 8.5), Rocky Linux 9 (PHP 8.2) | Tested in containers, without SELinux |
| Arch Linux (PHP 8.5), openSUSE Tumbleweed (PHP 8.5) | Tested in containers |
| Alpine 3.21 (PHP 8.3) | Tested in a container |
| Windows 11 with PHP 8.3 | Engine tests without FFmpeg; website checked briefly with the built-in server |
| MariaDB 11 | Engine tests |
| nginx, Caddy and Apache configurations below | Tested on Debian 13 over plain HTTP |
| Whole folder inside an Apache web root (shared-hosting style) | Tested |
| macOS, FreeBSD, IIS, XAMPP, hosting control panels, NAS, ARM boards | Not tested |

**Not sure?** Use Docker to try it, and Debian or Ubuntu with Caddy for a public site.

## Get the files

With Git:

```sh
git clone https://github.com/mortally4634/Channel.git
cd Channel
```

Or download the ZIP from the GitHub page (**Code > Download ZIP**) and unpack it.

Install Git if you need it:

| System | Command |
|---|---|
| Debian, Ubuntu | `sudo apt install git` |
| Fedora, RHEL family | `sudo dnf install git` |
| Arch | `sudo pacman -S git` |
| openSUSE | `sudo zypper install git` |
| Alpine | `apk add git` |
| macOS | `brew install git` |
| Windows | `winget install --id Git.Git -e` |
| FreeBSD | `pkg install git` |

## Docker (Windows, macOS, Linux)

The easiest route. Everything is inside the container.

### 1. Install Docker

**Windows** (PowerShell, then restart if asked, then start Docker Desktop):

```powershell
winget install --id Docker.DockerDesktop -e
```

**macOS** (with [Homebrew](https://brew.sh)), then open Docker from Applications:

```sh
brew install --cask docker
```

**Linux.** Follow [Docker's instructions](https://docs.docker.com/engine/install/)
for your distribution. Their convenience script covers several common ones (read
it before running it):

```sh
curl -fsSL https://get.docker.com -o get-docker.sh
sudo sh get-docker.sh
sudo usermod -aG docker "$USER"   # then log out and in; this grants root-level access
```

On Arch: `sudo pacman -S docker docker-compose && sudo systemctl enable --now docker`.
On Alpine: `apk add docker docker-cli-compose && rc-update add docker && rc-service docker start`.

### 2. Start Channel

In the Channel folder:

```sh
docker compose up --build -d
```

Open <http://localhost:8137>, then read the setup key:

```sh
docker compose exec channel cat data/setup-key.txt
```

Finish [first-run setup](#first-run-setup).

### Everyday commands

| Task | Command |
|---|---|
| Status | `docker compose ps` |
| Logs | `docker compose logs -f channel` |
| Stop / start | `docker compose stop` / `docker compose start` |
| Run the tests | `docker compose exec channel php tests/run.php` |
| Run scheduled work now | `docker compose exec -u www-data channel php cron.php` |
| Remove the container, keep data | `docker compose down` |
| **Delete everything, including all posts** | `docker compose down -v` |

The container restarts by itself whenever Docker is running. Settings and the
database are in the `data` volume; files are in the `uploads` volume. Uploads are
limited to 8 MB by the image (`Dockerfile`).

### Using a different port

Change `127.0.0.1:8137:80` in `compose.yml`, for example to `127.0.0.1:9000:80`,
and run `docker compose up -d`.

### Putting Docker on the internet

`compose.yml` only listens on your own computer. Keep it that way and put an HTTPS
proxy on the same machine in front of it. With Caddy this is the whole file:

```
board.example.com {
    reverse_proxy 127.0.0.1:8137
}
```

With nginx (then add HTTPS, see [below](#https-and-firewall)):

```nginx
server {
    listen 80;
    server_name board.example.com;
    client_max_body_size 10m;
    location / {
        proxy_pass http://127.0.0.1:8137;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

**Then do this, or every visitor will appear to have the same address and one ban
will block everyone.** Create `proxy.conf` in the Channel folder:

```apache
LoadModule remoteip_module /usr/lib/apache2/modules/mod_remoteip.so
RemoteIPHeader X-Forwarded-For
RemoteIPInternalProxy 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16
SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on
```

and `compose.override.yml`:

```yaml
services:
  channel:
    volumes:
      - ./proxy.conf:/etc/apache2/conf-enabled/proxy.conf:ro
```

Run `docker compose up -d`. Only use this while the port is bound to `127.0.0.1`;
otherwise visitors can fake their address.

## Linux

All distributions follow the same five steps:

1. Install PHP and a web server (below).
2. Put the files in `/var/www/channel`.
3. Give the web server's user ownership of `data/` and `public/uploads/` only.
4. Raise PHP's upload limit (the default is only 2 MB).
5. Configure the [web server](#web-servers), then open the site.

Steps 2 and 3, replacing `WEBUSER` with your distribution's user:

```sh
sudo mkdir -p /var/www
sudo git clone https://github.com/mortally4634/Channel.git /var/www/channel
sudo chown -R WEBUSER /var/www/channel/data /var/www/channel/public/uploads
```

| Distribution | `WEBUSER` | PHP settings file to create | PHP-FPM address | PHP service |
|---|---|---|---|---|
| Debian, Ubuntu | `www-data` | `/etc/php/8.x/fpm/conf.d/99-channel.ini` | `unix:/run/php/php-fpm.sock` | `php8.x-fpm` |
| Fedora, RHEL family | `apache` | `/etc/php.d/99-channel.ini` | `unix:/run/php-fpm/www.sock` | `php-fpm` |
| Arch | `http` | `/etc/php/conf.d/99-channel.ini` | `unix:/run/php-fpm/php-fpm.sock` | `php-fpm` |
| openSUSE | `wwwrun` | `/etc/php8/conf.d/99-channel.ini` | `127.0.0.1:9000` | `php-fpm` |
| Alpine | `nobody` | `/etc/php83/conf.d/99-channel.ini` | `127.0.0.1:9000` | `php-fpm83` |

Replace `8.x` with your version (`php -v`). These are the usual defaults; check
your PHP-FPM pool file (`www.conf`) if one does not match. Step 4: put this in the
settings file, then restart the PHP service.

```ini
upload_max_filesize = 8M
post_max_size = 10M
display_errors = Off
expose_php = Off
```

### Debian, Ubuntu, Raspberry Pi OS and WSL

You need Debian 12 or newer, Ubuntu 24.04 or newer, or Raspberry Pi OS based on
Debian 12 or newer.

```sh
sudo apt update
sudo apt install php-fpm php-cli php-sqlite3 php-mysql php-gd php-mbstring php-curl git
sudo apt install ffmpeg        # optional, for video
```

`exif` and `fileinfo` are included. Then **one** web server:

```sh
sudo apt install nginx
sudo apt install caddy
sudo apt install apache2 libapache2-mod-php
```

Restart PHP: `sudo systemctl restart php8.x-fpm`.

**Ubuntu 22.04** ships PHP 8.1, which is too old. Upgrade Ubuntu, use Docker, or
add the widely used third-party repository `ppa:ondrej/php` and install the
`php8.3-` versions of the packages (not tested).

**Windows Subsystem for Linux:** run `wsl --install` in an administrator
PowerShell, restart, open Ubuntu and follow these steps. If services do not start,
enable systemd in `/etc/wsl.conf` (`[boot]` then `systemd=true`) and run
`wsl --shutdown`.

**Raspberry Pi:** the same commands. A USB drive lasts better than an SD card, and
keep backups.

### Fedora

```sh
sudo dnf install php-cli php-fpm php-pdo php-mysqlnd php-gd php-mbstring git nginx
sudo dnf install ffmpeg-free   # optional, for video
sudo systemctl enable --now php-fpm nginx
```

Then see [SELinux](#selinux-fedora-and-rhel-family) and the
[firewall](#https-and-firewall).

### RHEL, Rocky Linux and AlmaLinux

Version 9 defaults to an older PHP, so choose 8.2 first:

```sh
sudo dnf module reset php
sudo dnf module enable php:8.2
sudo dnf install php-cli php-fpm php-pdo php-mysqlnd php-gd php-mbstring git nginx
sudo systemctl enable --now php-fpm nginx
```

On version 10, skip the two `module` lines (not tested). FFmpeg is not in the
standard repositories; it needs EPEL and RPM Fusion. Channel works without it.

### SELinux (Fedora and RHEL family)

SELinux stops the web server writing files until you allow it (not tested):

```sh
sudo dnf install policycoreutils-python-utils
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/channel/data(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/channel/public/uploads(/.*)?"
sudo restorecon -Rv /var/www/channel
# Only if you use a verification service or a database on another machine:
sudo setsebool -P httpd_can_network_connect on
```

### Arch Linux

```sh
sudo pacman -Syu php php-fpm php-gd php-sqlite git nginx
sudo pacman -S ffmpeg          # optional, for video
```

Arch ships extensions switched off. Turn them on:

```sh
sudo sed -i -E 's/^;(extension=(curl|exif|gd|mysqli|pdo_mysql|pdo_sqlite))$/\1/' /etc/php/php.ini
sudo systemctl enable --now php-fpm nginx
```

### openSUSE

```sh
sudo zypper install php8 php8-cli php8-fpm php8-pdo php8-sqlite php8-mysql php8-gd \
  php8-mbstring php8-fileinfo php8-exif php8-ctype php8-curl git nginx
sudo zypper install ffmpeg     # optional, for video
```

If PHP-FPM has no configuration yet, copy the examples (not tested), then start
the services:

```sh
sudo cp /etc/php8/fpm/php-fpm.conf.default /etc/php8/fpm/php-fpm.conf
sudo cp /etc/php8/fpm/php-fpm.d/www.conf.default /etc/php8/fpm/php-fpm.d/www.conf
sudo systemctl enable --now php-fpm nginx
```

### Alpine Linux

As root:

```sh
apk add php83 php83-fpm php83-pdo_sqlite php83-pdo_mysql php83-gd php83-mbstring \
  php83-fileinfo php83-session php83-ctype php83-exif php83-curl git nginx
apk add ffmpeg                 # optional, for video
rc-update add php-fpm83
rc-update add nginx
rc-service php-fpm83 start
rc-service nginx start
```

On a newer Alpine, replace `83` with the PHP version offered (`apk search php8`).
Put nginx site files in `/etc/nginx/http.d/`.

## Web servers

The web root must be the **`public/`** folder. Never serve the whole project
unless you are on [shared hosting](#shared-hosting-cpanel-plesk-and-others) using
the provided `.htaccess`. Replace `board.example.com` with your name.

### nginx

Use [`nginx.conf.example`](nginx.conf.example):

```sh
sudo cp /var/www/channel/nginx.conf.example /etc/nginx/conf.d/channel.conf
sudo nano /etc/nginx/conf.d/channel.conf   # set server_name and fastcgi_pass
sudo nginx -t && sudo systemctl reload nginx
```

- Set `fastcgi_pass` to your PHP-FPM address from the table above. For a port use
  `fastcgi_pass 127.0.0.1:9000;`. If a socket is missing, look in `/run/php/` or
  `/run/php-fpm/` for its real name.
- Debian and Ubuntu: if the placeholder page appears, remove it with
  `sudo rm /etc/nginx/sites-enabled/default`.
- The block for `/uploads/` is a security control. Keep it.

### Caddy

Caddy gets HTTPS certificates by itself. `/etc/caddy/Caddyfile`:

```
board.example.com {
	root * /var/www/channel/public

	request_body {
		max_size 10MB
	}

	# Only pictures and videos may be fetched from the uploads folder.
	@badupload {
		path /uploads/*
		not path *.jpg *.png *.gif *.webp *.webm *.mp4
	}
	respond @badupload 403

	@hidden path */.*
	respond @hidden 403

	header /uploads/* {
		X-Content-Type-Options nosniff
		Content-Security-Policy "default-src 'none'; img-src 'self'; media-src 'self'; sandbox"
	}

	php_fastcgi unix//run/php/php-fpm.sock
	file_server
}
```

Allow Caddy to use the PHP socket, then restart it (Debian and Ubuntu):

```sh
sudo usermod -aG www-data caddy
sudo systemctl restart caddy
```

For a TCP address use `php_fastcgi 127.0.0.1:9000`.

### Apache

`/etc/apache2/sites-available/channel.conf` (Debian family; elsewhere, add it to
your Apache configuration):

```apache
<VirtualHost *:80>
    ServerName board.example.com
    DocumentRoot /var/www/channel/public

    <Directory /var/www/channel/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

```sh
sudo a2enmod rewrite headers
sudo a2dissite 000-default
sudo a2ensite channel
sudo apachectl configtest && sudo systemctl restart apache2
```

`AllowOverride All` and both modules matter: the `.htaccess` files provide clean
addresses and protect the uploads folder. With `libapache2-mod-php`, put the PHP
settings in `/etc/php/8.x/apache2/conf.d/99-channel.ini`.

## MySQL or MariaDB

SQLite suits small and medium sites. To use a database server instead (these
install commands are not tested):

| System | Install and start |
|---|---|
| Debian, Ubuntu | `sudo apt install mariadb-server` |
| Fedora, RHEL family | `sudo dnf install mariadb-server && sudo systemctl enable --now mariadb` |
| Arch | `sudo pacman -S mariadb && sudo mariadb-install-db --user=mysql --basedir=/usr --datadir=/var/lib/mysql && sudo systemctl enable --now mariadb` |
| openSUSE | `sudo zypper install mariadb && sudo systemctl enable --now mariadb` |
| Alpine | `apk add mariadb mariadb-client && /etc/init.d/mariadb setup && rc-update add mariadb && rc-service mariadb start` |
| macOS | `brew install mariadb && brew services start mariadb` |
| Windows | `winget install --id MariaDB.Server -e` |
| FreeBSD | Install a `mariadb…-server` package, `sysrc mysql_enable=YES`, `service mysql-server start` |

Then create a database and user (`sudo mariadb`, or `mysql -u root -p`):

```sql
CREATE DATABASE channel CHARACTER SET utf8mb4;
CREATE USER 'channel'@'localhost' IDENTIFIED BY 'use-a-long-random-password';
GRANT ALL PRIVILEGES ON channel.* TO 'channel'@'localhost';
```

On the setup page choose **MySQL / MariaDB** and enter host `localhost`, database
`channel` and that user. Channel creates the tables.

## HTTPS and firewall

Use HTTPS for any public site: without it staff passwords travel in the clear.

- **Caddy:** automatic once your domain points at the server and ports 80 and 443
  are open.
- **nginx or Apache** (Debian family; others have equivalent packages):

```sh
sudo apt install certbot python3-certbot-nginx     # or python3-certbot-apache
sudo certbot --nginx -d board.example.com          # or --apache
```

Firewall:

```sh
# Ubuntu, Debian (ufw). Allow SSH first so you are not locked out.
sudo ufw allow OpenSSH
sudo ufw allow 80,443/tcp
sudo ufw enable

# Fedora, RHEL family, openSUSE (firewalld)
sudo firewall-cmd --permanent --add-service=http --add-service=https
sudo firewall-cmd --reload
```

## macOS (Homebrew)

Not tested. Install [Homebrew](https://brew.sh), then:

```sh
brew install php git
brew install ffmpeg            # optional, for video
git clone https://github.com/mortally4634/Channel.git
cd Channel
php -d upload_max_filesize=8M -d post_max_size=10M -S 127.0.0.1:8137 -t public public/index.php
```

Open <http://localhost:8137>. The key is in `data/setup-key.txt`. This built-in
server is for trying Channel on your own machine.

For a permanent install, run `brew install nginx`, then
`brew services start php` and `brew services start nginx`. Copy
`nginx.conf.example` into `$(brew --prefix)/etc/nginx/servers/`, set `root` to
your `public` folder, use `fastcgi_pass 127.0.0.1:9000;` and `listen 8080;`. PHP
settings go in `$(brew --prefix)/etc/php/<version>/conf.d/99-channel.ini`.

## Windows without Docker

### Windows with PHP

1. Install the Visual C++ runtime and PHP (PowerShell), then open a new window:

```powershell
winget install --id Microsoft.VCRedist.2015+.x64 -e
winget install --id PHP.PHP.NTS.8.3 -e
winget install --id Gyan.FFmpeg -e      # optional, for video
```

2. Switch on the extensions and raise the upload limit. This replaces `php.ini`,
   so back it up first if you already have one:

```powershell
$php = Get-Item (Get-Command php).Source
$dir = Split-Path $(if ($php.Target) { $php.Target } else { $php.FullName })
$ini = Join-Path $dir 'php.ini'
Copy-Item (Join-Path $dir 'php.ini-production') $ini
$text = Get-Content $ini -Raw
$text = $text -replace '(?m)^;\s*(extension_dir = "ext")', '$1'
foreach ($name in 'curl', 'exif', 'fileinfo', 'gd', 'mbstring', 'openssl', 'pdo_mysql', 'pdo_sqlite') {
    $text = $text -replace "(?m)^;(extension=$name)\b", '$1'
}
$text = $text -replace '(?m)^upload_max_filesize\s*=.*$', 'upload_max_filesize = 8M'
$text = $text -replace '(?m)^post_max_size\s*=.*$', 'post_max_size = 10M'
Set-Content $ini $text -Encoding ascii
php -m
```

`php -m` should list `gd`, `mbstring`, `pdo_sqlite` and `fileinfo`. If it does
not, run `php --ini` to see which folder PHP reads its settings from.

3. Start it from the Channel folder:

```powershell
php -S 127.0.0.1:8137 -t public public/index.php
```

Open <http://localhost:8137>; the key is in `data\setup-key.txt`. Press Ctrl+C to
stop. For a public site on Windows use Docker or IIS, not the built-in server.

### XAMPP

Not tested. XAMPP bundles Apache, PHP and MariaDB (also for macOS and Linux).

1. Install [XAMPP](https://www.apachefriends.org/) with PHP 8.2 or newer.
2. In `php\php.ini` make sure `extension=gd` has no `;` in front, and set the
   upload limits shown under [Linux](#linux).
3. Copy the whole Channel folder to `htdocs\channel`.
4. Start Apache in the control panel and open <http://localhost/channel/>.

### IIS

Not tested.

1. Enable IIS with CGI (administrator PowerShell):
   `Enable-WindowsOptionalFeature -Online -FeatureName IIS-WebServerRole,IIS-CGI -All`
2. Install the **non-thread-safe** PHP as above and the
   [URL Rewrite](https://www.iis.net/downloads/microsoft/url-rewrite) module.
3. In IIS Manager, under **Handler Mappings**, add a module mapping: path `*.php`,
   module `FastCgiModule`, executable `php-cgi.exe`.
4. Create a site whose physical path is Channel's `public` folder.
5. Give the application pool user (`IIS AppPool\<name>`) Modify rights on `data`
   and `public\uploads`.
6. Add `public\web.config`:

```xml
<?xml version="1.0" encoding="utf-8"?>
<configuration>
  <system.webServer>
    <defaultDocument><files><clear /><add value="index.php" /></files></defaultDocument>
    <rewrite>
      <rules>
        <rule name="Channel" stopProcessing="true">
          <match url="^" />
          <conditions logicalGrouping="MatchAll">
            <add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true" />
            <add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true" />
          </conditions>
          <action type="Rewrite" url="index.php" />
        </rule>
      </rules>
    </rewrite>
  </system.webServer>
</configuration>
```

7. **Required for safety:** add `public\uploads\web.config` so nothing there can
   run:

```xml
<?xml version="1.0" encoding="utf-8"?>
<configuration>
  <system.webServer>
    <handlers>
      <clear />
      <add name="FilesOnly" path="*" verb="GET,HEAD" modules="StaticFileModule" resourceType="File" requireAccess="Read" />
    </handlers>
  </system.webServer>
</configuration>
```

Check it: create `public\uploads\test.php`, confirm that opening it never runs it,
then delete it.

## FreeBSD

Not tested. As root (replace `83` with a current version if needed):

```sh
pkg install php83 php83-pdo_sqlite php83-pdo_mysql php83-gd php83-mbstring \
  php83-fileinfo php83-session php83-ctype php83-filter php83-exif php83-curl nginx git
pkg install ffmpeg             # optional, for video
git clone https://github.com/mortally4634/Channel.git /usr/local/www/channel
chown -R www /usr/local/www/channel/data /usr/local/www/channel/public/uploads
cp /usr/local/etc/php.ini-production /usr/local/etc/php.ini
sysrc php_fpm_enable=YES nginx_enable=YES
service php_fpm start
service nginx start
```

Put the upload limits in `/usr/local/etc/php/99-channel.ini`. Add the contents of
`nginx.conf.example` inside the `http` block of `/usr/local/etc/nginx/nginx.conf`,
with `root /usr/local/www/channel/public;` and `fastcgi_pass 127.0.0.1:9000;`,
then `service nginx reload`.

Other systems (OpenBSD, NetBSD, illumos) should work wherever the
[requirements](#requirements) are met, but there are no instructions for them.

## Shared hosting (cPanel, Plesk and others)

Control panels vary and none has been tested. The folder layout has been.

1. **Check** that the host offers PHP 8.2 or newer. In cPanel look for *Select PHP
   Version* or *MultiPHP Manager*; in Plesk, *PHP Settings*. Enable `gd`,
   `mbstring`, `fileinfo`, `pdo_sqlite` or `pdo_mysql`, and `exif`.
2. **Upload** the project (File Manager can unpack a ZIP; or use SFTP). Include the
   hidden `.htaccess` files.
3. **Best:** point the domain's *document root* at the `public` folder.
   **Otherwise:** upload the whole project into `public_html` (or a subfolder).
   The top-level `.htaccess` serves only `public/`. This needs Apache or a
   compatible server with rewriting.
4. **Permissions:** folders `755`, files `644`. `data` and `public/uploads` must be
   writable by PHP.
5. **Database:** use SQLite, or create a MySQL database and user in the panel and
   give the user all privileges on it.
6. **Upload limit:** set `upload_max_filesize` 8M and `post_max_size` 10M in the
   panel's PHP settings.
7. Open the site. Read `data/setup-key.txt` in the file manager.
8. **Verify privacy:** `https://your-site/data/config.php` must not show anything.

If clean addresses give "not found", open `https://your-site/index.php?/install`
instead; Channel then uses that style everywhere.

## NAS devices

Not tested. On Synology, QNAP, Unraid, TrueNAS and similar, use their Docker or
container feature with this project's `compose.yml`. Synology: install *Container
Manager*, upload the folder and create a **Project** from it. To reach it from
other devices change `127.0.0.1:8137:80` to `8137:80`, **only on a trusted home
network**, and do not forward it to the internet without a proxy and HTTPS.

## Behind a proxy or CDN

Channel uses the address of whoever connects to the web server. Behind Cloudflare,
a load balancer or a reverse proxy, configure the web server to restore the real
one:

- **nginx:** `set_real_ip_from <proxy range>;` and `real_ip_header X-Forwarded-For;`
  (or `CF-Connecting-IP`).
- **Apache:** `mod_remoteip` with `RemoteIPHeader` and `RemoteIPTrustedProxy`.
- **Caddy:** the global `trusted_proxies` server option.
- **Docker:** see [above](#putting-docker-on-the-internet).

Trust only your proxy's own address ranges. The proxy must pass the original
`Host` header, or posting is refused as coming from another site. Tell PHP that
the visitor used HTTPS so cookies are marked secure.

## First-run setup

1. Open the site. You are sent to the setup page.
2. Paste the key from `data/setup-key.txt`.
3. Choose a site name, an admin username and a password of at least 10 characters.
4. Choose the database. Leave **Create some starter boards** ticked if you like.
5. Press **Install**, then log in at `/admin`.

Setup then locks itself. To start again from nothing, delete `data/config.php` and
the database (this does not delete uploaded files).

## Check your install

- [ ] Start a thread with a picture; the thumbnail appears.
- [ ] `/data/config.php` and `/src/App.php` show nothing.
- [ ] A file named `test.php` placed in `public/uploads/` is refused, not run.
      Delete it afterwards.
- [ ] The staff area shows your visitors' real addresses, not the proxy's.
- [ ] The browser shows a secure (HTTPS) connection.
- [ ] A backup restores.

## Scheduled task

Channel expires old threads, bans and addresses during normal visits. On a quiet
site also run `cron.php` every ten minutes, **as the web server's user**.

Linux, macOS, FreeBSD (`sudo crontab -u www-data -e`, using your web user):

```
*/10 * * * * php /var/www/channel/cron.php
```

Or a systemd timer. `/etc/systemd/system/channel-cron.service`:

```ini
[Unit]
Description=Channel scheduled work

[Service]
Type=oneshot
User=www-data
ExecStart=/usr/bin/php /var/www/channel/cron.php
```

`/etc/systemd/system/channel-cron.timer`:

```ini
[Unit]
Description=Run Channel scheduled work every 10 minutes

[Timer]
OnCalendar=*:0/10
Persistent=true

[Install]
WantedBy=timers.target
```

Then `sudo systemctl enable --now channel-cron.timer`.

Windows (adjust both paths):

```powershell
schtasks /Create /TN "Channel cron" /SC MINUTE /MO 10 /F /TR "'C:\path\to\php.exe' 'C:\path\to\Channel\cron.php'"
```

Shared hosting: add a cron job in the control panel. Docker:
`docker compose exec -u www-data channel php cron.php`.

## Backup and restore

Back up `data/` (settings, secret key and the SQLite database), `public/uploads/`,
and your own files in `captcha/` and `public/img/banners/`. Backups contain
addresses and password hashes, so keep them private.

**SQLite** keeps recent changes in extra files, so either stop the web server while
copying `data/`, or use `sqlite3 data/channel.sqlite ".backup backup.sqlite"`.

**MySQL / MariaDB:** `mariadb-dump channel > channel.sql` (or `mysqldump`), plus
`data/config.php` and the uploads.

**Docker:**

```sh
docker compose stop
docker compose cp channel:/var/www/channel/data ./backup-data
docker compose cp channel:/var/www/channel/public/uploads ./backup-uploads
docker compose start
```

Restore into a running container:

```sh
docker compose cp ./backup-data/. channel:/var/www/channel/data
docker compose cp ./backup-uploads/. channel:/var/www/channel/public/uploads
docker compose exec channel chown -R www-data:www-data data public/uploads
docker compose restart
```

## Updating

1. [Back up](#backup-and-restore).
2. Replace the program files, keeping `data/`, `public/uploads/` and your own
   files in `captcha/` and `public/img/banners/`.
   - Git: `git pull`
   - Docker: `git pull`, then `docker compose up --build -d`
   - ZIP: upload `src/`, `public/`, `lang/` and the top-level files over the old ones.
3. Open the site once. Database changes apply themselves.

Also keep the system, PHP, GD and FFmpeg updated. For Docker:
`docker compose build --pull`, then `docker compose up -d`.

## Uninstalling

- **Docker:** `docker compose down -v --rmi local` deletes all data and the image.
- **Server:** remove the site's web server configuration and cron job, delete the
  folder, and drop the database. Remember your backups still hold user data.

## Troubleshooting

| Problem | Likely cause and fix |
|---|---|
| 502 Bad Gateway | PHP-FPM is not running or `fastcgi_pass` is wrong. Check the service and socket name |
| nginx or Caddy cannot open the socket | Add the web server to PHP's group, or set `listen.owner` / `listen.acl_users` in the pool |
| PHP code is downloaded or shown as text | The web server is not passing files to PHP. Fix the handler before going further |
| Front page works, boards say "not found" | Rewriting is off. Apache: `a2enmod rewrite` and `AllowOverride All`. Or use `index.php?/install` |
| "must be writable by the web server" | Fix ownership of `data` and `public/uploads`; on Fedora and RHEL see SELinux |
| "Something went wrong on the server" | Read the PHP or web server error log; look for `Channel:` |
| "Nothing was received" or large files refused | Raise `upload_max_filesize`, `post_max_size`, the web server limit and the board's file size |
| "That file type is not supported" for video | Install FFmpeg, allow `proc_open`, and enable video on the board |
| Broken verification image | The `gd` extension is missing |
| "That request came from another site" | Your proxy changes the `Host` header. Pass the original |
| One ban blocks everyone | Real addresses are not restored; see [proxies](#behind-a-proxy-or-cdn) |
| No flags | Add the country database and turn flags on. Local addresses have none |
| Docker: "port is already allocated" | Change the port in `compose.yml` |
| Forgotten admin password | See below |

**Reset or create an admin** from the command line, in the Channel folder. Replace
the name and password; the password needs at least 10 characters.

```sh
php -r 'require "src/bootstrap.php"; $c = require "data/config.php"; $app = new App(new Db($c["dsn"], $c["db_user"] ?? null, $c["db_password"] ?? null), $c); $app->mod->saveStaff("admin", "a-new-long-password", "admin", "*"); echo "done\n";'
```

With Docker, put `docker compose exec -u www-data channel` in front. On a server,
use `sudo -u www-data`. Your shell may remember the command, including the
password, so change it afterwards under **Manage > My password**.

## Running your board

Visitors type `sage` in the **Email** field to reply without bumping. Channel
never stores or shows what is typed there. Staff can tick **Post with my capcode**.

Log in at `/admin`. A **Getting started** list shows new owners what to do first,
and **My password** changes your own password. **Boards** adds boards and sets their limits and features.
**Staff** adds accounts. **Site text** edits the name, news, rules and FAQ.
**Settings** sets the language, verification service and country header. While
logged in, each post has a **Mod** link.

### Oekaki and maths

Turn them on per board under **Manage > Boards**.

- **Oekaki** adds a row to the post form with a canvas size, Draw and Clear: pen, eraser, fill, colour
  picker, line, rectangle, ellipse, opacity, undo and redo, with stylus pressure.
  The picture is attached as a PNG. If a picture is already chosen, drawing starts
  from it. Needs JavaScript.
- **Maths** typesets LaTeX written as `[math]x^2[/math]` or `[eqn]x^2[/eqn]`.
  Without JavaScript the source is shown.

### Country flags

1. Put a MaxMind-format country database at `data/geoip.mmdb`. Free ones are
   MaxMind GeoLite2 Country (account needed) and DB-IP IP to Country Lite
   (attribution required). Check the licence of the one you pick, and update it
   regularly.
2. Under **Manage > Boards**, turn on **Show country flags** for each board.

With Docker: `docker compose cp country.mmdb channel:/var/www/channel/data/geoip.mmdb`

Behind Cloudflare or a similar proxy you can instead name its country header under
**Manage > Settings**. Do this only if every visitor comes through the proxy.
Flags are saved when a post is made. Private and local addresses have none.

### Verification services

Choose one under **Manage > Settings** and enter its keys. Turn verification on or
off per board under **Boards**. To add another service see
[captcha/README.md](captcha/README.md).

### Languages

Visitors pick a language in the footer; the default is set under **Manage >
Settings**. To add one, copy `lang/es.php` to `lang/<code>.php` and translate the
right-hand side. Keep `{placeholders}` as they are. The shipped translations have
not been reviewed by native speakers. Board names and the text you write are not
translated.

### Banners and themes

Board pages show a plain placeholder with the engine's name and version. To use
your own banners, create `public/img/banners/` and put pictures in it (ideally
300x100); one is shown at random. With Docker, rebuild after adding them.

Each theme in `public/css/channel.css` is a block of colour variables. Copy one,
rename it, and add the name to `styleSelector()` in `src/View.php`.

### Your responsibilities

If you host an imageboard you are responsible for what is on it. Have rules, have
enough moderators, know the law where you and your server are, and know how to
report illegal material to the authorities before you open to the public.

## Importing from another engine

Import one board at a time into a new or empty board. Back up first. Post numbers,
files, tripcodes, sticky and closed state are kept. Deletion passwords, bans,
staff accounts and all but the first file of a post are not.

```sh
# vichan or Tinyboard
IMPORT_DB_PASSWORD=secret php import.php vichan \
  --source="mysql:host=localhost;dbname=vichan;charset=utf8mb4" --user=vichan \
  --files=/var/www/vichan --board=b

# TinyIB using SQLite
php import.php tinyib --source=sqlite:/var/www/tinyib/tinyib.db \
  --files=/var/www/tinyib --board=b --table=b_posts
```

Run it as the web server's user. With Docker, copy the old files in with
`docker compose cp`, then run the command with
`docker compose exec -u www-data channel php import.php ...`. TinyIB's flat file
mode is not supported.

## Security

Read [SECURITY.md](SECURITY.md) before opening a site to the public. It covers how
to report a vulnerability, what is protected, what is **not**, and a hardening
checklist.

## Development

```
public/   web root: entry point, styles, scripts, artwork, uploads
src/      the engine
lang/     translations
captcha/  extra verification services
data/     configuration and database (private)
tests/    automated tests
```

```sh
php tests/run.php   # engine tests
php tests/web.php   # end-to-end over HTTP (Linux; needs the curl extension)
```

Set `CHANNEL_TEST_DSN`, `CHANNEL_TEST_USER` and `CHANNEL_TEST_PASS` to run the
engine tests against MySQL. **Use an empty throwaway database: the tests delete
Channel's tables.**

The version is `App::VERSION` in `src/App.php` and goes up by 0.0.1 with every
change. It is shown in the footer.

Not included: paid passes and advertising.

## Licence

GNU General Public License v3. See `LICENSE`.

Flag artwork and country names are from [flag-icons](https://github.com/lipis/flag-icons)
(MIT, see `public/img/flags/LICENSE`). Maths is typeset by
[KaTeX](https://katex.org) (MIT, see `public/vendor/katex/LICENSE`).

Channel is an independent project and is not affiliated with any other imageboard.
