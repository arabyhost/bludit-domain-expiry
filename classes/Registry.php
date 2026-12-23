<?php

namespace DomainExpiry;

/**
 * Asks a domain's own registry when it expires, over RDAP, the public service that replaced WHOIS.
 */
class Registry
{
	/** The list, kept by IANA, of the registry that answers for each ending. */
	const LIST = 'https://data.iana.org/rdap/dns.json';
	const TIMEOUT = 8;

	/** @var array ending => address; empty when it is not known yet */
	private $servers;

	/** @var bool */
	private $asked = false;

	public function __construct(array $servers)
	{
		$this->servers = $servers;
	}

	/** @return array the list as it is now, to keep */
	public function servers()
	{
		if ($this->servers === array() && !$this->asked) {
			$this->asked = true;
			// Another list is only for tests.
			$answer = self::get(getenv('DOMAIN_EXPIRY_REGISTRIES') ?: self::LIST);

			foreach ((array) ($answer['body']['services'] ?? array()) as $service) {
				$addresses = array_values(array_filter((array) ($service[1] ?? array()), 'is_string'));
				$secure = array_values(preg_grep('~^https://~', $addresses));
				$address = $secure[0] ?? $addresses[0] ?? null;

				foreach ($address === null ? array() : (array) ($service[0] ?? array()) as $ending) {
					$this->servers[strtolower((string) $ending)] = rtrim($address, '/') . '/';
				}
			}
		}

		return $this->servers;
	}

	/**
	 * @param string $name the domain itself, or any name under it
	 * @return array domain, expires and a note, which is empty or the reason there is no date: "unpublished" (the
	 *     registry keeps it private), "unknown" (no such domain) or "unreachable"
	 */
	public function read($name)
	{
		$servers = $this->servers();

		if ($servers === array()) {
			return self::nothing('unreachable');
		}

		$labels = explode('.', $name);
		$server = $servers[end($labels)] ?? null;

		if ($server === null) {
			return self::nothing('unpublished');
		}

		$found = self::nothing('unknown');

		// shop.example.co.uk: first co.uk, which is nobody's domain, then example.co.uk. Some registries answer for co.uk
		// too, without a date, so an answer like that is only taken when no longer name has one.
		for ($take = 2; $take <= min(count($labels), 4); $take++) {
			$domain = implode('.', array_slice($labels, -$take));
			$answer = self::get($server . 'domain/' . $domain);

			if ($answer['status'] === 200 && ($answer['body']['objectClassName'] ?? '') === 'domain') {
				$expires = self::expiry($answer['body']);
				$found = array('domain' => $domain, 'expires' => $expires, 'note' => $expires === null ? 'unpublished' : '');

				if ($expires !== null) {
					return $found;
				}
			} elseif (!in_array($answer['status'], array(200, 400, 404, 422), true)) {
				return self::nothing('unreachable');
			}
		}

		return $found;
	}

	private static function nothing($note)
	{
		return array('domain' => null, 'expires' => null, 'note' => $note);
	}

	private static function expiry(array $body)
	{
		foreach ((array) ($body['events'] ?? array()) as $event) {
			if (is_array($event) && ($event['eventAction'] ?? '') === 'expiration') {
				return strtotime((string) ($event['eventDate'] ?? '')) ?: null;
			}
		}

		return null;
	}

	/** @return array the status, 0 when there was no answer, and the body */
	private static function get($url)
	{
		$request = curl_init($url);
		curl_setopt_array($request, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_USERAGENT => 'Bludit/' . BLUDIT_VERSION,
			CURLOPT_HTTPHEADER => array('Accept: application/rdap+json, application/json')
		));
		$text = curl_exec($request);
		$body = is_string($text) ? json_decode($text, true) : null;

		return array('status' => $text === false ? 0 : (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE), 'body' => is_array($body) ? $body : array());
	}
}
