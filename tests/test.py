"""test.py <address of the site> <its folder>, run in the folder above the site, with fake.py running."""
import email, email.policy, glob, os, re, subprocess, sys, time
from bludit import Bludit, Checks, words

base, site = sys.argv[1:3]
ok, admin, visitor = Checks(), Bludit(base), Bludit(base)
PLUGIN = 'pluginDomainExpiry'
SET = dict(email='owner@example.org', days='30, 14, 7, 3, 1', certificateDays='1')


def mails():
    if not os.path.exists('mails.txt'):
        return []
    return [email.message_from_string(m, policy=email.policy.default) for m in open('mails.txt', encoding='utf-8').read().split('\n=====\n') if m.strip()]


def a_day_later(expected):
    """Makes the last reading a day old, visits the site, and waits for the emails."""
    file, = glob.glob(f'{site}/bl-content/workspaces/*/dates.php')
    os.utime(file, (time.time() - 90000,) * 2)
    old = os.path.getmtime(file)
    page = visitor.open('/')
    ok('a visitor does not wait: %.2f s' % visitor.took, visitor.took < 0.9 and '</html>' in page.lower(), page)
    end = time.time() + 40
    while time.time() < end and (os.path.getmtime(file) == old or len(mails()) < expected):
        time.sleep(0.5)
    time.sleep(3)
    return len(mails()) == expected


admin.install()
admin.turn(True, PLUGIN)
page = words(admin.settings(PLUGIN))
ok('it has its settings, with their texts', 'Addresses to watch' in page and 'domain-expiry-' not in page, page)
ok('a site without a domain: it says so', 'There is no address to watch' in page, page)

page = admin.configure(PLUGIN, addresses='https://docs.github.com/en\nwww.python.org, www.nodate.com\nwww.bbc.co.uk no-such-name-here.com 127.0.0.1 localhost <b>x</b>', **SET)
table = words(re.search(r'(?s)<tbody>.*?</tbody>', page).group(0))
print(table)
ok('the closest is first', table.startswith('docs.github.com 20') and 'days left: 5' in table[:60], table)
ok('a far date', re.search(r'www.python.org \S+ days left: 200 ', table), table)
ok('a private date', 'www.nodate.com the registry does not publish the date' in table, table)
ok('a name under co.uk', re.search(r'www.bbc.co.uk \S+ days left: 90 ', table), table)
ok('an unknown name', 'no-such-name-here.com no such domain no certificate could be read' in table, table)
ok('nothing without a domain', not re.search(r'127\.0\.0\.1|localhost|<b>x', re.search(r'(?s)<tbody>.*?</tbody>', page).group(0)), table)
ok('a warning about the closest', 'The domain github.com expires soon, days left: 5' in words(page), words(page))
ok('and a mark in the menu', re.search(r'Domain Expiry\s*<span class="badge[^>]*>5</span>', admin.open('/admin/')))
ok('the settings are kept as they were written', 'https://docs.github.com/en\nwww.python.org' in page.replace('\r', '') and '&lt;b&gt;x&lt;/b&gt;' in page and '<b>x</b>' not in page, page)
ok('no email while the settings are saved', mails() == [])

ok('one email the next day', a_day_later(1), mails())
if mails():
    first, text = mails()[0], mails()[0].get_body(('html',)).get_content()
    ok('about the close domain, to the owner', first['subject'].startswith('The domain github.com expires soon, days left: 5 (') and first['to'] == 'owner@example.org', first)
    ok('and only about it', text.count('<li>') == 1, text)
ok('not again the day after', a_day_later(1), mails())
open('days-github.com', 'w').write('2')
ok('again at the next stage', a_day_later(2), mails())
open('days-github.com', 'w').write('-1')
ok('and when it is over', a_day_later(3) and 'github.com has expired, days since: ' in mails()[-1]['subject'], [m['subject'] for m in mails()])
open('days-github.com', 'w').write('365')
ok('silent after the renewal', a_day_later(3), mails())
open('days-github.com', 'w').write('6')
admin.configure(PLUGIN, addresses='docs.github.com', **SET)
ok('and it starts again in its time', a_day_later(4), mails())

subprocess.run(['pkill', '-f', 'fake.py'])
page = words(admin.configure(PLUGIN, addresses='docs.github.com', **SET))
ok('a registry that is down does not erase the date', 'days left: 6' in page, page)
file, = glob.glob(f'{site}/bl-content/workspaces/*/dates.php')
ok('the dates are not readable from outside', 'HTTP 404' in visitor.open('/' + os.path.relpath(file, site)))
admin.turn(False, PLUGIN)
ok('turned off, it leaves nothing', not glob.glob(f'{site}/bl-content/workspaces/domain-expiry*') and 'Domain Expiry <span' not in admin.open('/admin/'))

log = open('php.log', encoding='utf-8').read() if os.path.exists('php.log') else ''
ours = [l for l in log.splitlines() if re.search(r'domain-?expiry', l, re.I)]
ok('no complaint from PHP about it', ours == [], '\n'.join(ours))
sys.exit(1 if ok.bad else 0)
