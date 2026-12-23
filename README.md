# Domain Expiry for Bludit

A site whose domain or SSL certificate has run out is offline, or behind a browser warning, for every visitor. This plugin reads both dates, shows them in the admin area and emails you before they arrive.

There is nothing to register for and no key to enter.

![The dates and the settings of the plugin in the admin area of Bludit](https://raw.githubusercontent.com/arabyhost/bludit-domain-expiry/main/.github/settings.png)

## Install

1. Download [domain-expiry.zip](https://github.com/arabyhost/bludit-domain-expiry/releases/latest/download/domain-expiry.zip) and unpack it.
2. Upload the folder `domain-expiry` to `bl-plugins`.
3. Turn it on in **Plugins**, and write your email address in its settings.

It watches your own site until you write other addresses. Works with Bludit 3.16 to 3.22 and PHP 7.4 or later, with the `curl` and `openssl` extensions. It also runs on the coming version 4.

## Settings

| Setting | What it is |
| --- | --- |
| Addresses to watch | One in each line, up to 25: `example.com`, `shop.example.com` or `example.com:8443`. Empty means this site |
| Email | Where to write. Empty means no emails |
| Days before a domain expires | You get one email on each of these days: `30, 14, 7, 1` |
| Days before a certificate expires | `7, 1`. Most certificates renew by themselves about a month before, so a large number would worry you for nothing |

Saving the settings reads every date again. A date that is close also shows as a number in the menu of the admin area.

## How it reads the dates

- **The domain's** comes from its own registry, over [RDAP](https://about.rdap.org/), the public service that replaced WHOIS. Some registries, such as those of `.de` and `.eu`, do not publish the date, and the plugin says so.
- **The certificate's** comes from the site itself, as a visitor's browser sees it.

Only the domain's name is sent, to its registry. Nothing about your site or your visitors goes to us or to anyone else.

## When it reads them

Once a day, after a page has been sent to a visitor, so no one waits for it. That needs PHP-FPM or LiteSpeed, which most web hosts use. On another server the dates are read when you open the admin area, and the emails are sent then too.

The emails leave through PHP's `mail()`, as Bludit's own do, from the sender address in Bludit's general settings. If they do not arrive, ask your web host whether `mail()` is on.

## Tests

Each change runs on real installations of Bludit 3.16, 3.22 and the coming 4, with PHP 7.4 to 8.5. See [tests](https://github.com/arabyhost/bludit-domain-expiry/tree/main/tests).

## License

MIT. Made by [ArabyHost](https://arabyhost.com/en/), a web host and domain seller from Cairo.
