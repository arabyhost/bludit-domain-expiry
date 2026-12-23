"""A signed-in visit to a Bludit site, with nothing but Python."""
import html, http.cookiejar, re, time, urllib.error, urllib.parse, urllib.request

PASSWORD = 'Test-only-1'


class Bludit:
    def __init__(self, base):
        self.base = base
        self.web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def open(self, path, data=None):
        body = None if data is None else urllib.parse.urlencode(data).encode()
        started = time.time()
        try:
            text = self.web.open(self.base + path, body, 90).read().decode('utf-8')
        except urllib.error.HTTPError as e:
            text = f'HTTP {e.code} ' + e.read().decode('utf-8', 'replace')
        self.took = time.time() - started
        return text

    def token(self, path):
        return re.search(r'name="tokenCSRF"[^>]*value="([^"]+)"|value="([^"]+)"[^>]*name="tokenCSRF"', self.open(path)).group(1)

    def install(self):
        self.open('/install.php?language=en', {'password': PASSWORD, 'timezone': 'Africa/Cairo', 'install': ''})
        self.open('/admin/', {'tokenCSRF': self.token('/admin/'), 'username': 'admin', 'password': PASSWORD, 'save': ''})

    def turn(self, on, plugin):
        """Older versions follow a link here, the next one a form. A form works in both."""
        self.open(f'/admin/{"" if on else "un"}install-plugin/{plugin}', {'tokenCSRF': self.token('/admin/settings')})

    def configure(self, plugin, **settings):
        page = f'/admin/configure-plugin/{plugin}'
        self.open(page, {'tokenCSRF': self.token(page), 'save': '', **settings})
        return self.settings(plugin)

    def settings(self, plugin):
        return self.open(f'/admin/configure-plugin/{plugin}')


def words(page):
    """What a person reads on a page, on one line."""
    page = re.sub(r'(?s)<(script|style)\b.*?</\1>', ' ', page)
    return ' '.join(html.unescape(re.sub(r'<[^>]+>', ' ', page)).split())


class Checks:
    bad = 0

    def __call__(self, what, good, shown=''):
        print('ok  ' if good else 'FAIL', what, '' if good else f'\n     {str(shown)[:1500]}', flush=True)
        self.bad += not good
