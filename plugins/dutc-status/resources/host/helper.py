#!/usr/bin/env python3
"""DUTC Status helper: a certificate and an nginx site for each status page domain.

install.sh copies this file where only root can change it and runs it from cron each minute:

    python3 helper.py run         ask the panel, get certificates, write the nginx file
    python3 helper.py uninstall   remove the nginx file, the cron job and everything it kept

Each run asks the panel (as the panel's own user) which domains it serves. A name that points at the panel gets a
Let's Encrypt certificate in a folder of the helper's own, so the server's other certbot hooks never run. All names
share one nginx file; if nginx -t fails, the old file comes back. A name another nginx site already has is left alone.
A failed answer changes nothing, and a name goes only after an hour of being missing from the answers.
"""
import fcntl
import ipaddress
import json
import os
import re
import shutil
import subprocess
import sys
import time
import urllib.parse
import urllib.request

ETC = '/etc/dutc-status'
VAR = '/var/lib/dutc-status'
LIB = '/usr/local/lib/dutc-status'
CRON = '/etc/cron.d/dutc-status'
LE = ETC + '/letsencrypt'
ACME = VAR + '/acme'
STATE = VAR + '/state.json'
NGINX_FILE = '/etc/nginx/conf.d/dutc-status.conf'
GRACE = 3600
DAY = 86400
NAME = re.compile(r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?')


def sh(*args, stdin=None, timeout=300):
    try:
        # A session of its own: no child (above all the panel's PHP, run as the web user) gets root's terminal.
        return subprocess.run(list(args), input=stdin, capture_output=True, text=True, timeout=timeout, start_new_session=True)
    except (OSError, subprocess.TimeoutExpired) as error:
        return subprocess.CompletedProcess(list(args), 1, '', str(error))


def last_line(result):
    lines = [line.strip() for line in (result.stderr + result.stdout).splitlines() if line.strip()]
    return lines[-1][:300] if lines else 'No answer.'


def read(path):
    try:
        with open(path) as file:
            return file.read()
    except FileNotFoundError:
        return None


def write(path, text):
    with open(path + '.new', 'w') as file:
        file.write(text)
    os.replace(path + '.new', path)


def load_conf():
    conf = {}
    for line in (read(ETC + '/helper.conf') or '').splitlines():
        key, sep, value = line.strip().partition('=')
        if sep and not key.startswith('#'):
            conf[key] = value
    return conf


def certbot(conf, *args):
    return sh(conf.get('CERTBOT', 'certbot'), *args, '--non-interactive', '--config-dir', LE,
              '--work-dir', VAR + '/work', '--logs-dir', VAR + '/logs')


def ask_panel(conf, report):
    """The panel's answer, {"target": name, "domains": [names]}, or None when it did not give one."""
    panel = conf['PANEL']
    result = sh('runuser', '-u', conf['WEB_USER'], '--', conf.get('PHP_BIN', 'php'), panel + '/artisan',
                'dutc-status:host', '--report', stdin=json.dumps(report), timeout=120)
    if result.returncode != 0:
        return None
    for line in reversed(result.stdout.splitlines()):
        if line.startswith('{'):
            try:
                answer = json.loads(line)
            except ValueError:
                return None
            if answer.get('v') == 1 and isinstance(answer.get('domains'), list) and isinstance(answer.get('target'), str):
                return answer
            return None
    return None


def resolve(name):
    """The addresses of a name from a public resolver, or None when it did not answer."""
    found = set()
    for kind in ('A', 'AAAA'):
        url = 'https://cloudflare-dns.com/dns-query?' + urllib.parse.urlencode({'name': name, 'type': kind})
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers={'Accept': 'application/dns-json'}), timeout=5) as answer:
                data = json.load(answer)
        except Exception:
            return None
        if data.get('Status') not in (0, 3):
            return None
        for record in data.get('Answer') or []:
            if record.get('type') in (1, 28):
                found.add(str(ipaddress.ip_address(record['data'])))
    return found


def points_here(name, target):
    """True or False, or None when the resolver could not tell (then certbot is the test)."""
    mine, panel = resolve(name), resolve(target)
    if mine is None or panel is None:
        return None
    return bool(mine) and mine <= panel


def nginx_config():
    """The names other nginx sites serve, and whether nginx listens on IPv6 anywhere."""
    dump = sh('nginx', '-T').stdout
    parts = re.split(r'^# configuration file (.+?):$', dump, flags=re.M)
    taken = set()
    for path, text in zip(parts[1::2], parts[2::2]):
        if path == NGINX_FILE:
            continue
        for names in re.findall(r'^\s*server_name\s+([^;]+);', re.sub(r'#.*', '', text), flags=re.M):
            taken.update(name.lower().rstrip('.') for name in names.split())
    return taken, 'listen [::]' in dump


def has_cert(name):
    return all(os.path.exists(f'{LE}/live/{name}/{file}') for file in ('fullchain.pem', 'privkey.pem'))


def nginx_text(conf, names, ipv6):
    if not names:
        return None
    six = '    listen [::]:{};\n' if ipv6 else ''
    text = ('# Written by the DUTC Status helper each minute. Changes here are lost.\n\n'
            'server {\n    listen 80;\n' + six.format(80) +
            f'    server_name {" ".join(names)};\n'
            f'    location /.well-known/acme-challenge/ {{\n        root {ACME};\n    }}\n'
            '    location / {\n        return 301 https://$host$request_uri;\n    }\n}\n')
    for name in names:
        if not has_cert(name):
            continue
        text += ('\nserver {\n    listen 443 ssl;\n' + six.format('443 ssl') +
                 f'    server_name {name};\n'
                 f'    ssl_certificate {LE}/live/{name}/fullchain.pem;\n'
                 f'    ssl_certificate_key {LE}/live/{name}/privkey.pem;\n'
                 f'    root {conf["PANEL"]}/public;\n'
                 '    client_max_body_size 1m;\n\n'
                 '    location / {\n'
                 '        include fastcgi_params;\n'
                 f'        fastcgi_pass {conf["PHP"]};\n'
                 '        fastcgi_param SCRIPT_FILENAME $document_root/index.php;\n'
                 '        fastcgi_param SCRIPT_NAME /index.php;\n'
                 '        fastcgi_param HTTPS on;\n'
                 '        fastcgi_param HTTP_PROXY "";\n'
                 '        fastcgi_param DUTC_STATUS_SITE 1;\n'
                 '    }\n}\n')
    return text


def apply(text):
    """Puts the nginx file in place and reloads. If nginx -t fails, the old file comes back: returns its complaint."""
    old = read(NGINX_FILE)
    if text == old:
        return None
    if text is None:
        os.remove(NGINX_FILE)
    else:
        write(NGINX_FILE, text)
    test = sh('nginx', '-t')
    if test.returncode != 0:
        if old is None:
            os.remove(NGINX_FILE)
        else:
            write(NGINX_FILE, old)
        # nginx's own reason, not its closing "test failed".
        reasons = [line.strip()[:300] for line in (test.stderr + test.stdout).splitlines() if '[emerg]' in line]
        return 'nginx -t failed: ' + (reasons[0] if reasons else last_line(test))
    sh('nginx', '-s', 'reload')
    return None


def run():
    conf = load_conf()
    os.makedirs(ACME, exist_ok=True)
    with open(VAR + '/lock', 'w') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return 0
        state = json.loads(read(STATE) or '{}')
        domains = state.setdefault('domains', {})
        report = {name: {k: about.get(k) for k in ('state', 'note', 'retry')} for name, about in domains.items() if 'state' in about}
        answer = ask_panel(conf, {'v': 1, 'domains': report})
        if answer is None:
            print('The panel did not answer, so nothing changes.')
            return 1

        now = int(time.time())
        wanted = sorted({name for name in answer['domains'][:500] if isinstance(name, str) and len(name) <= 253 and NAME.fullmatch(name)})
        for name in wanted:
            domains.setdefault(name, {})['seen'] = now
        leaving = [name for name, about in domains.items() if name not in wanted and now - about.get('seen', 0) > GRACE]
        taken, ipv6 = nginx_config()
        ours = [name for name in sorted(domains) if name not in taken and name not in leaving]
        for name in wanted:
            if name in taken:
                domains[name].update(state='taken', note='Another nginx site already has this name, so the helper leaves it alone.')

        # Port 80 first: Let's Encrypt asks there for the challenge.
        problem = apply(nginx_text(conf, ours, ipv6))
        if problem:
            # One name nginx refuses (a very long one, say) must not hold up the others: start from the names of the
            # last good file and add the rest one at a time.
            # Before the first good file was noted (just after an update), the names in the file in place count.
            known = state.get('good') or re.findall(r'[^\s;]+', read(NGINX_FILE) or '')
            good = [name for name in ours if name in known]
            problem = apply(nginx_text(conf, good, ipv6))
            if not problem:
                for name in ours:
                    if name not in good:
                        refused = apply(nginx_text(conf, sorted(good + [name]), ipv6))
                        if refused:
                            domains[name].update(state='nginx', note=refused)
                        else:
                            good.append(name)
                ours = sorted(good)
        if problem:
            # nginx refuses even the last good names: nothing changes, but the renewal below still runs.
            for name in ours:
                if not has_cert(name) and domains[name].get('state') != 'failed':
                    domains[name].update(state='nginx', note=problem)
            print(problem)
        else:
            state['good'] = ours
            for name in ours:
                if domains[name].get('state') == 'nginx':
                    domains[name].update(state='waiting', note='')
            for name in leaving:
                certbot(conf, 'delete', '--cert-name', name)
                del domains[name]

        issued = False
        for name in (name for name in ours if name in wanted and not problem):
            about = domains[name]
            if has_cert(name):
                about.update(state='ready', note='', fails=0, retry=0)
                continue
            if about.get('retry', 0) > now:
                continue
            if points_here(name, answer['target']) is False:
                about.update(state='dns', note=f'Does not point at {answer["target"]} yet.', retry=now + 300)
                continue
            result = certbot(conf, 'certonly', '--webroot', '-w', ACME, '--cert-name', name, '-d', name)
            if result.returncode == 0 and has_cert(name):
                about.update(state='ready', note='', fails=0, retry=0)
                issued = True
            else:
                fails = about.get('fails', 0) + 1
                about.update(state='failed', note=last_line(result), fails=fails, retry=now + min(DAY, 3600 * 2 ** (fails - 1)))

        if issued:
            problem = apply(nginx_text(conf, ours, ipv6))
            if problem:
                for name in ours:
                    domains[name].update(state='nginx', note=problem)

        # Its own renewal, once a day, so only these certificates are touched.
        if now - state.get('renewed', 0) > DAY:
            certbot(conf, 'renew')
            sh('nginx', '-s', 'reload')
            state['renewed'] = now

        write(STATE, json.dumps(state))
        for name in sorted(domains):
            about = domains[name]
            print(f'{name}: {about.get("state", "waiting")}' + (f' ({about["note"]})' if about.get('note') else ''))
        return 1 if problem or any(about.get('state') == 'nginx' for about in domains.values()) else 0


def uninstall():
    for path in (CRON, NGINX_FILE):
        if os.path.exists(path):
            os.remove(path)
    if sh('nginx', '-t').returncode == 0:
        sh('nginx', '-s', 'reload')
    for path in (ETC, VAR, LIB):
        shutil.rmtree(path, ignore_errors=True)
    print('Removed the helper, its nginx file and its certificates.')
    return 0


if __name__ == '__main__':
    if os.geteuid() != 0:
        sys.exit('Run it as root.')
    command = sys.argv[1] if len(sys.argv) > 1 else ''
    if command == 'run':
        sys.exit(run())
    if command == 'uninstall':
        sys.exit(uninstall())
    sys.exit('Usage: helper.py run | uninstall')
