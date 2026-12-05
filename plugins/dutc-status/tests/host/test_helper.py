"""The helper in resources/host against a real nginx, with a pretend panel, resolver and certbot.

Run in a throwaway container only (it writes /etc/nginx/conf.d): see run.sh next to it.
"""
import importlib.util
import json
import os
import re
import shutil
import subprocess
import sys
import types

HERE = os.path.dirname(os.path.abspath(__file__))
T = '/tmp/dutc-host-test'
shutil.rmtree(T, ignore_errors=True)
os.makedirs(T)

spec = importlib.util.spec_from_file_location('helper', os.path.join(HERE, '../../resources/host/helper.py'))
helper = importlib.util.module_from_spec(spec)
spec.loader.exec_module(helper)
helper.ETC, helper.VAR, helper.LIB, helper.CRON = T + '/etc', T + '/var', T + '/lib', T + '/cron'
helper.LE, helper.ACME, helper.STATE = T + '/etc/letsencrypt', T + '/var/acme', T + '/var/state.json'
os.makedirs(helper.ETC)
with open(helper.ETC + '/helper.conf', 'w') as conf:
    conf.write(f'PANEL=/srv/panel\nWEB_USER=www-data\nPHP=unix:/run/php/php-fpm.sock\nCERTBOT={HERE}/fake-certbot\n')

now = [1_000_000]
helper.time = types.SimpleNamespace(time=lambda: now[0])
panel = {'answer': None, 'reports': []}
helper.ask_panel = lambda conf, report: (panel['reports'].append(report), panel['answer'])[1]
dns = {'panel.example.net': {'192.0.2.10'}}
helper.resolve = lambda name: dns.get(name, set())

failed = 0


def check(name, actual, expected=True):
    global failed
    if actual != expected:
        failed += 1
        print(f'FAIL {name}\n  expected {expected!r}\n  got      {actual!r}')


def answer(*names):
    panel['answer'] = {'v': 1, 'target': 'panel.example.net', 'domains': list(names)}


def site():
    return helper.read(helper.NGINX_FILE) or ''


def served(name):
    return f'server_name {name};' in site()


def certbot_calls(kind):
    log = helper.read(T + '/certbot.log') or ''
    return [line for line in log.splitlines() if line.startswith(kind)]


def states():
    return {name: about.get('state') for name, about in json.loads(helper.read(helper.STATE))['domains'].items()}


with open('/etc/nginx/conf.d/other.conf', 'w') as other:
    other.write('server {\n    listen 80;\n    server_name taken.example.org; # someone else\'s\n    return 204;\n}\n')
subprocess.run(['nginx'], check=True)

# A failed answer changes nothing.
check('no answer, nothing done', [helper.run(), os.path.exists(helper.NGINX_FILE)], [1, False])

for name in ('a.example.org', 'b.example.org'):
    dns[name] = {'192.0.2.10'}
dns['elsewhere.example.org'] = {'198.51.100.7'}
answer('a.example.org', 'b.example.org', 'Bad Name', '../x', 'a.example.org;evil', 'x' * 300 + '.org', 'taken.example.org', 'elsewhere.example.org', 42)
check('first run', helper.run(), 0)
check('certificates for names that point here', states(), {'a.example.org': 'ready', 'b.example.org': 'ready', 'taken.example.org': 'taken', 'elsewhere.example.org': 'dns'})
check('their sites', [served('a.example.org'), served('b.example.org'), served('taken.example.org'), 'elsewhere.example.org' in site()], [True, True, False, True])
check('odd names never reach nginx', [bad in site() for bad in ('Bad', 'evil', '../x', 'xxxx')], [False] * 4)
check('nginx agrees', subprocess.run(['nginx', '-t'], capture_output=True).returncode, 0)
check('the panel hears how it went', [panel['reports'][-1]['domains'] == {}, helper.run(), panel['reports'][-1]['domains']['a.example.org']['state']], [True, 0, 'ready'])
check('no second certificate', len(certbot_calls('certonly')), 2)

# A failure waits before it tries again.
with open(T + '/fail', 'w') as fail:
    fail.write('c.example.org\n')
dns['c.example.org'] = {'192.0.2.10'}
answer('a.example.org', 'b.example.org', 'c.example.org')
helper.run()
retry = json.loads(helper.read(helper.STATE))['domains']['c.example.org']['retry']
check('a failed certificate', [states()['c.example.org'], retry - now[0]], ['failed', 3600])
helper.run()
check('not tried again at once', len([c for c in certbot_calls('certonly') if 'c.example.org' in c]), 1)
now[0] += 3601
helper.run()
check('tried again later, waiting longer', [len([c for c in certbot_calls('certonly') if 'c.example.org' in c]), json.loads(helper.read(helper.STATE))['domains']['c.example.org']['retry'] - now[0]], [2, 7200])

# Someone else's broken nginx file: the helper's change is undone.
before = site()
with open('/etc/nginx/conf.d/broken.conf', 'w') as broken:
    broken.write('this is not nginx;\n')
dns['d.example.org'] = {'192.0.2.10'}
answer('a.example.org', 'b.example.org', 'c.example.org', 'd.example.org')
check('a broken nginx stops the run', helper.run(), 1)
check('and the old file is back', site(), before)
check('the panel hears why', [states()['d.example.org'], 'nginx -t failed' in json.loads(helper.read(helper.STATE))['domains']['d.example.org']['note']], ['nginx', True])
os.remove('/etc/nginx/conf.d/broken.conf')
helper.run()
check('fixed, it carries on', [states()['d.example.org'], served('d.example.org'), states()['c.example.org']], ['ready', True, 'failed'])

# A name nginx refuses (longer than its name table allows) waits alone; the others still get theirs.
long = 'status.' + 'l' * 60 + '.example.org'
dns[long] = dns['e.example.org'] = {'192.0.2.10'}
answer('a.example.org', 'b.example.org', 'c.example.org', 'd.example.org', long, 'e.example.org')
check('a name nginx refuses', [helper.run(), states()[long], long in site(), served('e.example.org'), served('d.example.org')], [1, 'nginx', False, True, True])
check('the panel hears why', 'server_names_hash' in json.loads(helper.read(helper.STATE))['domains'][long]['note'])
check('nginx agrees with the rest', subprocess.run(['nginx', '-t'], capture_output=True).returncode, 0)
# Just after an update the helper has not noted a good file yet: the names in the file in place stay served.
saved = json.loads(helper.read(helper.STATE))
del saved['good']
helper.write(helper.STATE, json.dumps(saved))
check('after an update, the same', [helper.run(), states()[long], served('e.example.org'), served('a.example.org')], [1, 'nginx', True, True])

# A name goes only after an hour of missing.
answer('a.example.org', 'c.example.org', 'd.example.org')
helper.run()
check('missing for a moment, kept', [served('b.example.org'), os.path.exists(helper.LE + '/live/b.example.org')], [True, True])
now[0] += 3601
helper.run()
check('missing for an hour, gone', [served('b.example.org'), os.path.exists(helper.LE + '/live/b.example.org'), 'b.example.org' in states()], [False, False, False])
panel['answer'] = None
now[0] += 7200
helper.run()
check('a failed answer still removes nothing', served('a.example.org'))
answer()
helper.run()
now[0] += 3601
helper.run()
check('none left, no file', os.path.exists(helper.NGINX_FILE), False)
check('nginx still agrees', subprocess.run(['nginx', '-t'], capture_output=True).returncode, 0)
check('renewed once a day', [len(certbot_calls('renew')) >= 1, all('--config-dir ' + helper.LE in c for c in certbot_calls('renew'))], [True, True])

answer('a.example.org')
helper.run()
with open(helper.CRON, 'w') as cron:
    cron.write('* * * * * root true\n')
helper.uninstall()
check('uninstall removes it all', [os.path.exists(p) for p in (helper.NGINX_FILE, helper.CRON, helper.ETC, helper.VAR)], [False] * 4)
check('and leaves other sites', os.path.exists('/etc/nginx/conf.d/other.conf'))

print(f'{failed} helper check(s) failed' if failed else 'all helper checks passed')
sys.exit(1 if failed else 0)
