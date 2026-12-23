"""A registry for the tests. The days left of a domain come from DAYS, or from a file days-<domain>."""
import http.server, json, time

DAYS = {'github.com': 5, 'python.org': 200, 'bbc.co.uk': 90}


class Registry(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        name = self.path.rsplit('/', 1)[-1]
        if self.path == '/dns.json':
            code, body = 200, {'services': [[['com', 'org', 'uk'], ['http://127.0.0.1:8099/']]]}
        elif name in DAYS:
            # Slow on purpose: a visitor must not wait for it.
            time.sleep(1)
            try:
                left = int(open('days-' + name).read())
            except OSError:
                left = DAYS[name]
            # The last second of a day, so that the same day always gives the same answer, as a real registry does.
            when = time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime((time.time() // 86400 + left + 1) * 86400 - 1))
            code, body = 200, {'objectClassName': 'domain', 'events': [{'eventAction': 'registration', 'eventDate': '2007-10-09T18:20:50Z'}, {'eventAction': 'expiration', 'eventDate': when}]}
        elif name in ('nodate.com', 'co.uk'):
            code, body = 200, {'objectClassName': 'domain', 'events': []}
        else:
            code, body = 404, {'errorCode': 404}
        data = json.dumps(body).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/rdap+json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, *a):
        pass


http.server.ThreadingHTTPServer(('127.0.0.1', 8099), Registry).serve_forever()
