#!/usr/bin/env bash
# Deploys one add-on from plugins/ to a Pelican panel installed on the host (not in Docker) over SSH,
# installing it the first time. Docker panels: import the zip in Admin, Plugins instead (see README).
#
#   PELICAN_HOST=user@host bash deploy.sh <plugin-id>
#
# Optional: PELICAN_DIR (default /var/www/pelican), PELICAN_BACKUP_DIR (default /var/backups/pelican).
# The SSH user needs passwordless sudo and the host needs PHP (Pelican's own). The checks in tests/ run
# first and stop the deploy if one fails. Before a migration runs, the database is saved to PELICAN_BACKUP_DIR:
# a consistent copy of SQLite, or a pg_dump of PostgreSQL (needs pg_dump on the panel host).
# shortcut: MySQL/MariaDB panels get no automatic backup here; take one yourself before deploying.
set -euo pipefail

ID="${1:?usage: PELICAN_HOST=user@host bash deploy.sh <plugin-id>}"
HOST="${PELICAN_HOST:?set PELICAN_HOST, for example admin@panel.example.com}"
DIR="${PELICAN_DIR:-/var/www/pelican}"
BACKUPS="${PELICAN_BACKUP_DIR:-/var/backups/pelican}"
ROOT="$(cd "$(dirname "$0")" && pwd)"
SRC="$ROOT/plugins/$ID"

[ -f "$SRC/plugin.json" ] || { echo "no plugin called $ID in plugins/"; exit 1; }

# Checks run on the panel host against Pelican's own autoloader, using this copy of the code: the shared ones, then
# the add-on's own (plugins/<id>/tests/checks.php) if it has any. Only tests/run.php goes: anything else in tests/ stays here.
tar -C "$ROOT" -czf - tests/run.php plugins | ssh -o BatchMode=yes "$HOST" \
  "d=\$(mktemp -d) && tar -xzf - -C \"\$d\" && php \"\$d/tests/run.php\" '$DIR' && { [ ! -f \"\$d/plugins/$ID/tests/checks.php\" ] || php \"\$d/plugins/$ID/tests/checks.php\" '$DIR'; }; s=\$?; rm -rf \"\$d\"; exit \$s"

tar -C "$SRC" -czf - . | ssh -o BatchMode=yes "$HOST" "rm -rf /tmp/deploy-$ID && mkdir -p /tmp/deploy-$ID && tar -xzf - -C /tmp/deploy-$ID"

ssh -o BatchMode=yes "$HOST" ID="$ID" DIR="$DIR" BACKUPS="$BACKUPS" 'bash -s' <<'REMOTE'
set -eo pipefail
cd "$DIR"
P="plugins/$ID"
# The web server's user owns storage/ (www-data on Debian, nginx or apache elsewhere).
U="$(stat -c %U storage)"
T=$(sudo -u "$U" mktemp -d)
art() { sudo -u "$U" env HOME="$T" XDG_CONFIG_HOME="$T" php artisan "$@"; }

while IFS= read -r f; do php -l "$f" >/dev/null || { echo "syntax error in $f"; exit 1; }; done < <(find "/tmp/deploy-$ID" -type f -name '*.php')

# A consistent copy of an SQLite database before anything can migrate. The panel's own config says which
# database it uses, so this also works when DB_CONNECTION comes from the environment rather than .env.
if [ -d "/tmp/deploy-$ID/database" ]; then
  read -r DRIVER DB < <(art tinker --execute='$c = config("database.default"); echo config("database.connections.$c.driver"), " ", config("database.connections.$c.database"), PHP_EOL;' 2>/dev/null) || true
  if [ "${DRIVER:-}" = sqlite ] && [ -f "${DB:-}" ]; then
    sudo mkdir -p "$BACKUPS" && sudo chmod 700 "$BACKUPS"
    sudo php -r '$s = new SQLite3($argv[1], SQLITE3_OPEN_READONLY); $d = new SQLite3($argv[2]); $s->backup($d);' "$DB" "$BACKUPS/database-before-$ID-$(date +%Y%m%d-%H%M%S).sqlite"
    sudo sh -c "chmod 600 $BACKUPS/*.sqlite"
  elif [ "${DRIVER:-}" = pgsql ]; then
    command -v pg_dump >/dev/null || { echo "pg_dump is not installed; install postgresql-client or back up the database yourself"; exit 1; }
    sudo mkdir -p "$BACKUPS" && sudo chmod 700 "$BACKUPS"
    # The panel's own connection settings go to pg_dump on stdin and in its environment, never on a command line.
    art tinker --execute='$c = config("database.connections." . config("database.default")); echo base64_encode(json_encode([$c["host"], (string) $c["port"], $c["database"], $c["username"], (string) $c["password"]]));' 2>/dev/null | tail -1 \
      | sudo php -r '[$h, $p, $d, $u, $w] = json_decode(base64_decode(trim(stream_get_contents(STDIN))), true); putenv("PGPASSWORD=$w"); $out = $argv[1]; $cmd = sprintf("pg_dump -Fc -h %s -p %s -U %s -f %s %s", escapeshellarg($h), escapeshellarg($p), escapeshellarg($u), escapeshellarg("$out.part"), escapeshellarg($d)); $status = 1; passthru($cmd, $status); if ($status === 0) { rename("$out.part", $out); chmod($out, 0600); } exit($status);' "$BACKUPS/database-before-$ID-$(date +%Y%m%d-%H%M%S).dump"
  fi
fi

if [ -f "$P/plugin.json" ]; then
  # Update: the new copy is built beside plugins/ (same disk, but outside it so Pelican never loads it) and swapped
  # in with two renames, so a page loading mid-deploy never sees half the files. The old copy is kept until the new
  # one has migrated and built, and put back on any failure.
  STAGE="$DIR/storage/framework/deploy-$ID"
  PREV="$DIR/storage/framework/deploy-$ID.prev"
  sudo rm -rf "$STAGE" "$PREV" && sudo cp -a "$P" "$STAGE"
  for d in src resources database lang config; do
    sudo rm -rf "${STAGE:?}/$d"
    if [ -e "/tmp/deploy-$ID/$d" ]; then sudo cp -r "/tmp/deploy-$ID/$d" "$STAGE/"; fi
  done
  # plugin.json takes the new details but keeps the panel's "meta" (status).
  sudo php -r '$old = json_decode(file_get_contents($argv[1]), true); $new = json_decode(file_get_contents($argv[2]), true); $new["meta"] = $old["meta"] ?? null; file_put_contents($argv[1], json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");' "$STAGE/plugin.json" "/tmp/deploy-$ID/plugin.json"
  sudo chown -R "$U:$U" "$STAGE"

  trap 'echo "deploy failed, restoring the previous $ID"; if [ -d "$PREV" ]; then sudo rm -rf "$P" && sudo mv "$PREV" "$P"; fi; sudo rm -rf "$STAGE"; art view:clear >/dev/null 2>&1 || true' ERR
  sudo mv "$P" "$PREV" && sudo mv "$STAGE" "$P"
  art migrate --force | tail -2
  if [ -d "$P/resources/css" ]; then sudo -u "$U" env HOME="$T" yarn build 2>&1 | tail -1; fi
  # Boot the panel once with the new code; a missing class shows up here, not in php -l.
  art about --only=environment >/dev/null
  trap - ERR
  sudo rm -rf "$PREV"
else
  sudo cp -r "/tmp/deploy-$ID" "$P"
  sudo chown -R "$U:$U" "$P"
  art p:plugin:install "$ID" | tail -2
fi

art view:clear >/dev/null
# New pages stay hidden while Filament's component cache (filament:optimize) holds the old list.
art filament:clear-cached-components >/dev/null 2>&1 || true
FPM=$(systemctl list-units --type=service --no-legend 'php*-fpm.service' 2>/dev/null | awk '{print $1}' || true)
for unit in $FPM; do sudo systemctl reload "$unit"; done
# Whatever runs the queue worker (systemd, supervisor) starts it again with the new code, as Pelican's updater does.
art queue:restart >/dev/null
art p:plugin:list | grep -F "$(sudo php -r 'echo json_decode(file_get_contents($argv[1]), true)["name"];' "$P/plugin.json")" || true
REMOTE
