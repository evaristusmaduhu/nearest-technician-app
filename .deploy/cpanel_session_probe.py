import json
import os
import re
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar

user = os.environ.get('CPANEL_USER', '')
password = sys.stdin.readline().rstrip('\n')
base = os.environ.get('CPANEL_BASE', 'https://md-38.webhostbox.net:2083')
ctx = ssl._create_unverified_context()
jar = CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPSHandler(context=ctx), urllib.request.HTTPCookieProcessor(jar))

def read_response(resp, limit=12000):
    raw = resp.read(limit).decode('utf-8', errors='replace')
    try:
        return {'status': resp.status, 'url': resp.geturl(), 'json': json.loads(raw)}
    except Exception:
        return {'status': resp.status, 'url': resp.geturl(), 'body_sample': raw[:1000]}

def open_path(path, params=None, method='GET'):
    url = base + path
    data = None
    if params and method == 'GET':
        url += '?' + urllib.parse.urlencode(params)
    elif params:
        data = urllib.parse.urlencode(params).encode()
    req = urllib.request.Request(url, data=data)
    try:
        with opener.open(req, timeout=25) as resp:
            return read_response(resp)
    except urllib.error.HTTPError as e:
        raw = e.read(1200).decode('utf-8', errors='replace')
        out = {'error': 'HTTPError', 'status': e.code, 'reason': e.reason, 'url': getattr(e, 'url', None)}
        try:
            out['json'] = json.loads(raw)
        except Exception:
            out['body_sample'] = raw[:1000]
        return out
    except Exception as e:
        return {'error': type(e).__name__, 'reason': str(e), 'url': url}

login = open_path('/login/', {'user': user, 'pass': password, 'goto_uri': '/'}, method='POST')
body = login.get('body_sample', '')
match = re.search(r'URL=([^"<>]+)', body)
redirect = match.group(1).replace('&amp;', '&') if match else login.get('url', '')
cpsess_match = re.search(r'(/cpsess\d+)', redirect)
if not cpsess_match:
    print(json.dumps({'login': login, 'error': 'No cpsess token found'}, indent=2))
    sys.exit(1)
cp = cpsess_match.group(1)

checks = {
    'landing': open_path(cp + '/frontend/jupiter/index.html'),
    'domains': open_path(cp + '/execute/DomainInfo/list_domains'),
    'php_versions': open_path(cp + '/execute/LangPHP/php_get_vhost_versions'),
    'mysql_dbs': open_path(cp + '/execute/Mysql/list_databases'),
    'home_files': open_path(cp + '/execute/Fileman/list_files', {'dir': '/home/' + user}),
    'repositories': open_path(cp + '/execute/VersionControl/list_repositories'),
}
print(json.dumps({'base': base, 'login': {'status': login.get('status'), 'redirect': redirect, 'cpsess_found': True}, 'checks': checks}, indent=2))
