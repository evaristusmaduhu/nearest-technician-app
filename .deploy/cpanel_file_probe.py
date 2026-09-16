import json
import os
import re
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar

user = os.environ['CPANEL_USER']
password = sys.stdin.readline().rstrip('\n')
base = os.environ.get('CPANEL_BASE', 'https://md-38.webhostbox.net:2083')
ctx = ssl._create_unverified_context()
jar = CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPSHandler(context=ctx), urllib.request.HTTPCookieProcessor(jar))

def req(path, params=None, method='GET'):
    url = base + path
    data = None
    if params and method == 'GET':
        url += '?' + urllib.parse.urlencode(params)
    elif params:
        data = urllib.parse.urlencode(params).encode()
    request = urllib.request.Request(url, data=data)
    try:
        with opener.open(request, timeout=25) as resp:
            raw = resp.read(20000).decode('utf-8', errors='replace')
            try:
                return {'status': resp.status, 'json': json.loads(raw)}
            except Exception:
                return {'status': resp.status, 'body_sample': raw[:1200]}
    except urllib.error.HTTPError as e:
        raw = e.read(2000).decode('utf-8', errors='replace')
        return {'error': 'HTTPError', 'status': e.code, 'reason': e.reason, 'body_sample': raw[:1200]}
    except Exception as e:
        return {'error': type(e).__name__, 'reason': str(e)}

login = req('/login/', {'user': user, 'pass': password, 'goto_uri': '/'}, 'POST')
body = login.get('body_sample', '')
match = re.search(r'URL=([^"<>]+)', body)
redirect = match.group(1).replace('&amp;', '&') if match else ''
cp = re.search(r'(/cpsess\d+)', redirect).group(1)
paths = ['/', '/public_html', '/nt.vigourtech.net', '/nt.vigourtech.net/public', '/laravel_api', '/nearest-technician-app']
checks = {p: req(cp + '/execute/Fileman/list_files', {'dir': p}) for p in paths}
print(json.dumps({'base': base, 'cpsess_found': bool(cp), 'files': checks}, indent=2))
