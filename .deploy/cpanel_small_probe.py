import json, os, re, ssl, sys, urllib.error, urllib.parse, urllib.request
from http.cookiejar import CookieJar
user=os.environ['CPANEL_USER']; password=sys.stdin.readline().rstrip('\n'); base='https://md-38.webhostbox.net:2083'; ctx=ssl._create_unverified_context(); jar=CookieJar(); opener=urllib.request.build_opener(urllib.request.HTTPSHandler(context=ctx), urllib.request.HTTPCookieProcessor(jar))
def call(path, params=None, method='GET'):
    url=base+path; data=None
    if params and method=='GET': url += '?' + urllib.parse.urlencode(params)
    elif params: data=urllib.parse.urlencode(params).encode()
    try:
        with opener.open(urllib.request.Request(url, data=data), timeout=25) as r:
            raw=r.read(40000).decode('utf-8','replace')
            try: return json.loads(raw)
            except Exception: return {'body': raw[:1000], 'status': getattr(r,'status',None)}
    except urllib.error.HTTPError as e:
        raw=e.read(4000).decode('utf-8','replace')
        try: body=json.loads(raw)
        except Exception: body={'body':raw[:1000]}
        return {'error': e.code, 'reason': e.reason, 'body': body}
login=call('/login/', {'user':user,'pass':password,'goto_uri':'/'}, 'POST')
body=login.get('body','') if isinstance(login,dict) else ''
cp=re.search(r'(/cpsess\d+)', body).group(1)
for path in ['/nt.vigourtech.net/laravel','/nt.vigourtech.net/laravel/app','/nt.vigourtech.net/laravel/routes','/nt.vigourtech.net/laravel/database/migrations','/nt.vigourtech.net/laravel/vendor']:
    res=call(cp+'/execute/Fileman/list_files', {'dir':path})
    items=[]
    if res.get('status')==1 and isinstance(res.get('data'),list):
        for row in res['data'][:80]:
            items.append({'file':row.get('file'), 'type':row.get('type'), 'size':row.get('size'), 'mtime':row.get('mtime')})
    else:
        items=res
    print(path, json.dumps(items, indent=2)[:6000])
