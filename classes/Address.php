<?php

namespace DomainExpiry;

/**
 * The addresses to watch, as they are written in the settings.
 */
class Address
{
	/** More than these would not fit in one reading. */
	const MOST = 25;

	/** @return string[] */
	public static function all($text)
	{
		$found = array_filter(array_map(array(self::class, 'one'), preg_split('/[\s,;،]+/u', (string) $text) ?: array()));

		return array_slice(array_values(array_unique($found)), 0, self::MOST);
	}

	/**
	 * "https://Example.org/page" as "example.org", or null for what has no domain: an IP address, "localhost", a name
	 * inside a network. Another port than 443 stays: "example.org:8443".
	 */
	public static function one($url)
	{
		if (trim((string) $url) === '') {
			return null;
		}

		$parts = parse_url(strpos($url, '://') === false ? 'https://' . $url : $url) ?: array();
		$host = mb_strtolower(rtrim($parts['host'] ?? '', '.'), 'UTF-8');

		if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
			$host = (string) idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
		}

		$label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

		if (strlen($host) > 253 || !preg_match("/^(?:$label\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/", $host)) {
			return null;
		}

		if (preg_match('/\.(?:local|localhost|test|example|invalid|internal|intranet|lan|home|corp|onion|arpa)$/', $host)) {
			return null;
		}

		$port = ($parts['scheme'] ?? '') === 'https' ? (int) ($parts['port'] ?? 443) : 443;

		return $port === 443 ? $host : $host . ':' . $port;
	}

	/** "example.org:8443" as "example.org" */
	public static function name($address)
	{
		return explode(':', $address)[0];
	}
}
