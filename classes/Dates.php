<?php

namespace DomainExpiry;

/**
 * The dates last read, kept in the plugin's workspace as Bludit keeps its own databases.
 */
class Dates extends \dbJSON
{
	public function __construct($file)
	{
		parent::__construct($file);
		$this->db += array('addresses' => array(), 'domains' => array(), 'told' => array(), 'servers' => array(), 'listed' => 0);
	}

	/** "30, 14, 7" as numbers */
	public static function days($text)
	{
		return array_values(array_unique(array_filter(array_map('intval', preg_split('/\D+/', (string) $text) ?: array()), static function ($days) {
			return $days > 0 && $days <= 400;
		})));
	}

	/** @return int whole days left, negative once it is over */
	public static function left($expires)
	{
		return (int) floor(($expires - time()) / 86400);
	}

	/** What is known about an address. A date is null when there is none, and the note says why. */
	public function of($address)
	{
		$read = $this->db['addresses'][$address] ?? array();
		$domain = $read['domain'] ?? null;
		$registered = $this->db['domains'][$domain ?? Address::name($address)] ?? array();

		return array(
			'address' => $address,
			'domain' => $domain,
			'domain_expires' => $registered['expires'] ?? null,
			'domain_note' => $registered['note'] ?? 'waiting',
			'certificate_expires' => $read['expires'] ?? null,
			'certificate_note' => $read['note'] ?? 'waiting'
		);
	}
}
