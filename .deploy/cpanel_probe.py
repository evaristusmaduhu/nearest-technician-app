import base64
import json
import os
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar

user = os.environ.get('CPANEL_USER', '')
password = sys.stdin.readline().rstrip('\n')
ctx = ssl._create_unverified_context()

hosts = [
    'https://199.79.62.31:2083',
    'https://md-38.webhostbox.net:2083',
    'http://199.79.62.31:2082',
]

def basic_get(base, path, params=None):
    url = base + path
    if params:
        url += '?' + urllib.parse.urlencode(params)
    req = urllib.request.Request(url)
    token = base64.b64encode((user + ':' + password).encode()).decode()
    req.add_header('Authorization', 'Basic ' + token)
    try:
        with urllib.request.urlopen(req, context=ctx, timeout=20) as r:
            raw = r.read(4000).decode('utf-8', errors='replace')
            return {'status': r.status, 'content_type': r.headers.get('content-type'), 'body': raw}
    except urllib.error.HTTPError as e:
        raw = e.read(1000).decode('utf-8', errors='replace')
        return {'error': 'HTTPError', 'status': e.code, 'reason': e.reason, 'body': raw}
    except Exception as e:
        return {'error': type(e).__name__, 'reason': str(e)}

def browser_login(base):
    opener = urllib.request.build_opener(urllib.request.HTTPSHandler(context=ctx), urllib.request.HTTPCookieProcessor(CookieJar()))
    data = urllib.parse.urlencode({'user': user, 'pass': password, 'goto_uri': '/'}).encode()
    req = urllib.request.Request(base + '/login/', data=data)
    try:
        with opener.open(req, timeout=20) as r:
            body = r.read(1200).decode('utf-8', errors='replace')
            return {'status': r.status, 'url': r.geturl(), 'content_type': r.headers.get('content-type'), 'body_sample': body[:500]}
    except urllib.error.HTTPError as e:
        return {'error': 'HTTPError', 'status': e.code, 'reason': e.reason, 'url': getattr(e, 'url', None), 'body_sample': e.read(500).decode('utf-8', errors='replace')}
    except Exception as e:
        return {'error': type(e).__name__, 'reason': str(e)}

results = []
for base in hosts:
    host_result = {'base': base, 'basic': {}, 'login': None}
    host_result['basic']['domains'] = basic_get(base, '/execute/DomainInfo/list_domains')
    host_result['basic']['home_files'] = basic_get(base, '/execute/Fileman/list_files', {'dir': '/home/' + user})
    host_result['basic']['cpanel2_docroots'] = basic_get(base, '/json-api/cpanel', {
        'cpanel_jsonapi_user': user,
        'cpanel_jsonapi_apiversion': '2',
        'cpanel_jsonapi_module': 'DomainLookup',
        'cpanel_jsonapi_func': 'getdocroots',
    })
    host_result['login'] = browser_login(base)
    results.append(host_result)

# Redact bulky HTML. Keep enough to diagnose auth mode.
for host in results:
    for key, val in list(host.get('basic', {}).items()):
        if isinstance(val, dict) and 'body' in val:
            body = val['body']
            try:
                val['json'] = json.loads(body)
                del val['body']
            except Exception:
                val['body_sample'] = body[:500]
                del val['body']
print(json.dumps(results, indent=2))
