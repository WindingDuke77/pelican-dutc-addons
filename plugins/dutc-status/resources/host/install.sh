#!/bin/bash
# DUTC Status helper: certificates and nginx sites for status page domains, so people's own domains work by themselves.
#
#   sudo bash install.sh                 install, or update after the add-on was updated
#   sudo bash install.sh --php VALUE     the same, naming the panel's PHP (as its fastcgi_pass) when there are several
#   sudo bash install.sh uninstall       remove it, its nginx file and its certificates
#
# It copies helper.py to /usr/local/lib/dutc-status, where only root can change it (the panel's user can change this
# folder), and runs it from /etc/cron.d each minute. Needs nginx, certbot and python3.
set -euo pipefail

lib=/usr/local/lib/dutc-status
etc=/etc/dutc-status
var=/var/lib/dutc-status

[ "$(id -u)" = 0 ] || { echo "Run it as root: sudo bash $0 $*"; exit 1; }
here=$(cd "$(dirname "$0")" && pwd)

if [ "${1:-}" = uninstall ]; then
    if [ -f "$lib/helper.py" ]; then python3 "$lib/helper.py" uninstall; else python3 "$here/helper.py" uninstall; fi
    exit 0
fi

php_pass=
if [ "${1:-}" = --php ]; then php_pass=${2:?"Name the PHP address, such as unix:/run/php/php8.4-fpm.sock"}; fi

panel=$(cd "$here/../../../.." && pwd)
[ -f "$panel/artisan" ] || { echo "The panel was expected at $panel, but it is not there."; exit 1; }
for tool in nginx certbot python3 runuser; do
    command -v "$tool" >/dev/null || { echo "$tool is not installed. On Debian or Ubuntu: apt install $tool"; exit 1; }
done
[ -d /etc/cron.d ] || { echo "cron is not installed. On Debian or Ubuntu: apt install cron"; exit 1; }
grep -Eqs '^[[:space:]]*include[[:space:]]+/etc/nginx/conf\.d/\*\.conf' /etc/nginx/nginx.conf \
    || { echo "nginx does not read /etc/nginx/conf.d/*.conf, so the helper's sites would not be used."; exit 1; }

web_user=$(stat -c %U "$panel/storage")
[ "$web_user" != root ] || { echo "The panel's storage folder belongs to root; the helper only runs the panel as its own user."; exit 1; }
php_bin=$(command -v php) || { echo "php is not installed."; exit 1; }

if [ -z "$php_pass" ]; then
    mapfile -t passes < <(nginx -T 2>/dev/null | sed -nE 's/^[[:space:]]*fastcgi_pass[[:space:]]+([^;]+);.*/\1/p' | sort -u)
    if [ "${#passes[@]}" != 1 ]; then
        echo "Which PHP does the panel use? nginx has: ${passes[*]:-none}"
        echo "Run again with it, for example: sudo bash $0 --php unix:/run/php/php8.4-fpm.sock"
        exit 1
    fi
    php_pass=${passes[0]}
fi
[[ "$php_pass" =~ ^[A-Za-z0-9_./:-]+$ ]] || { echo "That PHP address has odd characters: $php_pass"; exit 1; }

install -d -m 755 "$lib"
install -m 755 "$here/helper.py" "$lib/helper.py"
install -d -m 700 "$etc"
# Readable, because nginx serves the Let's Encrypt challenge from here.
install -d -m 755 "$var" "$var/acme"
cat > "$etc/helper.conf" <<CONF
# Written by install.sh. Run it again to change these.
PANEL=$panel
WEB_USER=$web_user
PHP_BIN=$php_bin
CERTBOT=$(command -v certbot)
PHP=$php_pass
CONF

# Let's Encrypt asks you to agree to its terms once. The certificates stay in $etc, away from your other ones.
if [ ! -d "$etc/letsencrypt/accounts" ]; then
    echo "Let's Encrypt asks for an e-mail address (optional) and for you to agree to its terms."
    certbot register --config-dir "$etc/letsencrypt" --work-dir "$var/work" --logs-dir "$var/logs"
fi

# cron's own PATH has no /usr/sbin, where nginx and runuser live.
printf 'PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/snap/bin\n* * * * * root python3 %s/helper.py run >/dev/null 2>&1\n' "$lib" > /etc/cron.d/dutc-status
chmod 644 /etc/cron.d/dutc-status

echo "Installed. It runs each minute; this is its first run:"
python3 "$lib/helper.py" run || true
