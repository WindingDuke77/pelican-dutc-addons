#!/bin/sh
# Tests the helper in resources/host inside a throwaway nginx container: test_helper.py, then install.sh with a
# pretend panel and certbot. Needs Docker; run from the add-on's folder: sh tests/host/run.sh
docker run --rm -i -v "$(pwd):/plugin:ro" nginx:stable bash -s <<'TEST'
set -u
apt-get -qq update >/dev/null && apt-get -qq install -y python3 openssl >/dev/null 2>&1 || { echo "could not install python3"; exit 1; }
cp -r /plugin /work && chmod +x /work/tests/host/fake-certbot
python3 /work/tests/host/test_helper.py || exit 1

failed=0
check() { if [ "$2" != "$3" ]; then failed=$((failed + 1)); printf 'FAIL %s\n  expected %s\n  got      %s\n' "$1" "$3" "$2"; fi; }
mkdir -p /srv/panel/storage /srv/panel/plugins /etc/cron.d /tmp/dutc-host-test && touch /srv/panel/artisan
chown www-data /srv/panel/storage
cp -r /work /srv/panel/plugins/dutc-status
cp /work/tests/host/fake-certbot /usr/local/bin/certbot
printf '#!/bin/sh\nid -un > /tmp/ran-as\ncat > /tmp/report.json\necho "{\\"v\\":1,\\"target\\":\\"panel.example.net\\",\\"domains\\":[\\"a.example.org\\"]}"\n' > /usr/local/bin/php
chmod +x /usr/local/bin/php
install=/srv/panel/plugins/dutc-status/resources/host/install.sh

out=$(bash $install 2>&1); check 'asks which PHP when nginx has none' "$?:$(echo "$out" | grep -c 'Which PHP')" '1:1'
check 'refuses odd PHP' "$(bash $install --php 'x; rm -rf /' >/dev/null 2>&1; echo $?)" 1
bash $install --php unix:/run/php/php-fpm.sock > /tmp/install.log 2>&1; check 'installs' "$?" 0
check 'helper copied, root only' "$(stat -c '%U %a' /usr/local/lib/dutc-status/helper.py)" 'root 755'
check 'settings' "$(grep -c -e '^PANEL=/srv/panel$' -e '^WEB_USER=www-data$' -e '^PHP=unix:/run/php/php-fpm.sock$' /etc/dutc-status/helper.conf)" 3
check 'agreed to the terms once' "$(grep -c '^register' /tmp/dutc-host-test/certbot.log)" 1
check 'runs each minute with a PATH' "$(grep -c -e '^PATH=.*/usr/sbin' -e '^\* \* \* \* \* root python3 /usr/local/lib/dutc-status/helper.py run' /etc/cron.d/dutc-status)" 2
check 'asked the panel as its own user' "$(cat /tmp/ran-as)" www-data
check 'its first run' "$(grep -c 'a.example.org' /tmp/install.log)" 1
bash $install --php unix:/run/php/php-fpm.sock >/dev/null 2>&1
check 'a second install does not ask again' "$(grep -c '^register' /tmp/dutc-host-test/certbot.log)" 1
bash $install uninstall >/dev/null 2>&1; check 'uninstall' "$?:$(ls /usr/local/lib/dutc-status /etc/dutc-status /var/lib/dutc-status /etc/cron.d/dutc-status /etc/nginx/conf.d/dutc-status.conf 2>/dev/null | wc -l)" '0:0'
check 'nginx still fine' "$(nginx -t >/dev/null 2>&1; echo $?)" 0

[ $failed = 0 ] && echo 'all install checks passed' || { echo "$failed install check(s) failed"; exit 1; }
TEST
