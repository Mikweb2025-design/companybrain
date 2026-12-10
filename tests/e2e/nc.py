"""Tiny helpers to drive a Nextcloud test container (occ via docker exec, WebDAV/OCS/app API over HTTP). Test containers only."""
import base64, json, subprocess, time, urllib.request, urllib.error, urllib.parse


class NC:
    def __init__(self, container, port):
        self.c, self.base = container, 'http://localhost:%d' % port
        self.pw = {'admin': 'Adm1n-Brain-pw'}

    # ---- occ / shell -------------------------------------------------------
    def occ(self, *args, user='www-data', env=None, check=True):
        cmd = ['docker', 'exec', '-u', user]
        for k, v in (env or {}).items():
            cmd += ['-e', '%s=%s' % (k, v)]
        cmd += [self.c, 'php', 'occ'] + list(args)
        r = subprocess.run(cmd, capture_output=True, text=True)
        if check and r.returncode != 0:
            raise RuntimeError('occ %s failed: %s %s' % (args, r.stdout, r.stderr))
        return r.stdout + r.stderr

    def sh(self, script):
        return subprocess.run(['docker', 'exec', self.c, 'sh', '-c', script], capture_output=True, text=True).stdout

    def sql(self, query):
        r = subprocess.run(['docker', 'exec', '-u', 'www-data', self.c, 'php', '-r',
                            '$d=new PDO("sqlite:/var/www/html/data/nc.db");$s=$d->query(' + json.dumps(query) + ');'
                            'if($s){foreach($s->fetchAll(PDO::FETCH_NUM) as $r)echo implode("\\t",$r),"\\n";}'], capture_output=True, text=True)
        return r.stdout

    def add_user(self, uid):
        if uid not in self.pw:
            self.occ('user:add', '--password-from-env', '--display-name=' + uid.capitalize(), uid, env={'OC_PASS': 'Pw-%s-Brain-9x' % uid}, check=False)
            self.pw[uid] = 'Pw-%s-Brain-9x' % uid

    # ---- HTTP --------------------------------------------------------------
    def http(self, method, path, user, body=None, headers=None, raw=False):
        h = {'OCS-APIRequest': 'true', 'Accept': 'application/json'}
        if user:
            h['Authorization'] = 'Basic ' + base64.b64encode(('%s:%s' % (user, self.pw[user])).encode()).decode()
        h.update(headers or {})
        data = None
        if body is not None:
            if isinstance(body, (dict, list)):
                data = json.dumps(body).encode()
                h.setdefault('Content-Type', 'application/json')
            else:
                data = body if isinstance(body, bytes) else str(body).encode()
        req = urllib.request.Request(self.base + path, data=data, method=method, headers=h)
        try:
            with urllib.request.urlopen(req, timeout=120) as r:
                out = r.read()
                return (r.status, out) if raw else (r.status, _j(out))
        except urllib.error.HTTPError as e:
            out = e.read()
            return (e.code, out) if raw else (e.code, _j(out))

    def dav(self, method, user, path, body=None, headers=None):
        p = '/remote.php/dav/files/%s/%s' % (user, urllib.parse.quote(path.strip('/')))
        return self.http(method, p, user, body, headers, raw=True)[0]

    def put(self, user, path, text):
        parts = path.strip('/').split('/')
        for i in range(1, len(parts)):
            self.dav('MKCOL', user, '/'.join(parts[:i]))
        return self.dav('PUT', user, path, text.encode() if isinstance(text, str) else text)

    def mkdir(self, user, path):
        return self.dav('MKCOL', user, path)

    def delete(self, user, path):
        return self.dav('DELETE', user, path)

    def move(self, user, src, dst):
        return self.dav('MOVE', user, src, headers={'Destination': '%s/remote.php/dav/files/%s/%s' % (self.base, user, urllib.parse.quote(dst.strip('/')))})

    def share(self, user, path, typ, with_=None, perms=31, attrs=None, expire=None):
        form = {'path': '/' + path.strip('/'), 'shareType': typ, 'permissions': perms}
        if with_:
            form['shareWith'] = with_
        if attrs is not None:
            form['attributes'] = json.dumps(attrs)
        if expire:
            form['expireDate'] = expire
        st, j = self.http('POST', '/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json', user, urllib.parse.urlencode(form),
                          {'Content-Type': 'application/x-www-form-urlencoded'})
        if st != 200:
            raise RuntimeError('share failed %s %s' % (st, j))
        return j['ocs']['data']

    def unshare(self, user, share_id):
        return self.http('DELETE', '/ocs/v2.php/apps/files_sharing/api/v1/shares/%s?format=json' % share_id, user)[0]

    # ---- app API -----------------------------------------------------------
    def api(self, user, method, path, body=None):
        return self.http(method, '/index.php/apps/companybrain' + path, user, body)

    def index(self, user):
        return self.occ('companybrain:index', user)

    def ask(self, user, q):
        return self.api(user, 'POST', '/api/ask', {'q': q})


def _j(b):
    try:
        return json.loads(b)
    except Exception:
        return b.decode('utf-8', 'replace')


def dump(x):
    return json.dumps(x, ensure_ascii=False).lower()
