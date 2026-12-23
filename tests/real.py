"""The real registries, and pictures for the README: real.py <address of the site> <folder for the pictures>"""
import re, sys, time
from bludit import PASSWORD, Bludit, Checks, words
from playwright.sync_api import sync_playwright

base, out = sys.argv[1:3]
ok, admin, PLUGIN = Checks(), Bludit(base), 'pluginDomainExpiry'
admin.install()
admin.turn(True, PLUGIN)
for _ in range(3):  # Other people's servers: one that does not answer is asked again.
    page = words(admin.configure(PLUGIN, addresses='arabyhost.com www.bludit.com bbc.co.uk expired.badssl.com', email='', days='30', certificateDays='1'))
    if 'did not answer' not in page and 'could be read' not in page:
        break
    time.sleep(5)
ok('real dates', all(re.search(re.escape(n) + r' 20\d\d-\d\d-\d\d days left: \d+ 20\d\d-\d\d-\d\d days left: \d+', page) for n in ('arabyhost.com', 'www.bludit.com', 'bbc.co.uk')), page)
ok('an expired certificate is read', re.search(r'expired.badssl.com .{0,60}days since: \d+', page), page)
admin.configure(PLUGIN, addresses='www.bludit.com\nwww.python.org\ndocs.github.com', email='you@example.com', days='30, 14, 7, 1', certificateDays='7, 1')

with sync_playwright() as p:
    tab = p.chromium.launch().new_page(viewport={'width': 1200, 'height': 900}, device_scale_factor=1.5)
    errors = []
    tab.on('pageerror', lambda e: errors.append(str(e)))
    tab.goto(base + '/admin/')
    tab.fill('input[name=username]', 'admin')
    tab.fill('input[name=password]', PASSWORD)
    tab.press('input[name=password]', 'Enter')
    tab.wait_for_timeout(2500)
    # Bludit 3 has a script error of its own; only what this plugin adds counts.
    tab.goto(base + '/admin/settings')
    tab.wait_for_timeout(1000)
    theirs = set(errors)
    tab.goto(f'{base}/admin/configure-plugin/{PLUGIN}')
    tab.wait_for_timeout(1500)
    tab.screenshot(path=f'{out}/settings.png')
    ok('no script error of its own', set(errors) <= theirs, errors)
sys.exit(1 if ok.bad else 0)
