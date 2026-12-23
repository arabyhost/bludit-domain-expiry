<?php

namespace DomainExpiry;

/**
 * Reads the dates that are due, and says which of them to write about.
 */
class Watch
{
	/** A domain's date this many days away, or closer, is read every day; a later one every week. */
	const SOON = 60;

	/** @var Dates */
	private $dates;

	/** @var array the addresses, and the days before a date on which to write */
	private $settings;

	public function __construct($file, array $settings)
	{
		$this->dates = new Dates($file);
		$this->settings = $settings;
	}

	/**
	 * @param int $seconds how long it may take; the rest is read the next time
	 * @param bool $all read also what is not due yet
	 */
	public function read($seconds, $all = false)
	{
		// Written first, so that two visitors at the same moment do not both read. Where it cannot be written nothing is
		// read either, or every visit would start again.
		if (!$this->dates->save()) {
			return;
		}

		$end = microtime(true) + $seconds;
		$now = time();
		$db = &$this->dates->db;
		$registry = new Registry($db['listed'] > $now - 7 * 86400 ? $db['servers'] : array());

		// First the ones read the longest ago.
		$addresses = $this->settings['addresses'];
		usort($addresses, static function ($a, $b) use ($db) {
			return ($db['addresses'][$a]['checked'] ?? 0) <=> ($db['addresses'][$b]['checked'] ?? 0);
		});
		$fresh = array();

		foreach ($addresses as $address) {
			if (microtime(true) > $end) {
				break;
			}

			$name = Address::name($address);
			$known = $db['addresses'][$address]['domain'] ?? null;
			$domain = self::under($name, $fresh);

			if ($domain === null && $known !== null && !$all && !$this->isDue($db['domains'][$known] ?? array(), $now)) {
				$domain = $known;
			}

			if ($domain === null) {
				$answer = $registry->read($name);

				// A registry that is down for a day does not erase the date it gave before.
				if ($answer['note'] === 'unreachable' && $known !== null) {
					$domain = $known;
				} else {
					$domain = $answer['domain'];
					$db['domains'][$domain ?? $name] = array('expires' => $answer['expires'], 'note' => $answer['note'], 'checked' => $now);
				}
			}

			if ($domain !== null) {
				$fresh[] = $domain;
			}

			$db['addresses'][$address] = Certificate::read($address) + array('domain' => $domain, 'checked' => $now);
		}

		if ($db['listed'] <= $now - 7 * 86400 && $registry->servers() !== array()) {
			$db['servers'] = $registry->servers();
			$db['listed'] = $now;
		}

		$this->forget();
		$this->dates->save();
	}

	private function isDue(array $registered, $now)
	{
		return ($registered['expires'] ?? 0) < $now + self::SOON * 86400 || ($registered['checked'] ?? 0) < $now - 7 * 86400;
	}

	/** The domain, of those just read, that a name belongs to. */
	private static function under($name, array $domains)
	{
		foreach ($domains as $domain) {
			if (substr('.' . $name, -strlen($domain) - 1) === '.' . $domain) {
				return $domain;
			}
		}

		return null;
	}

	/** Drops what belongs to addresses that are no longer watched. */
	private function forget()
	{
		$db = &$this->dates->db;
		$db['addresses'] = array_intersect_key($db['addresses'], array_flip($this->settings['addresses']));
		$domains = array();

		foreach ($this->settings['addresses'] as $address) {
			$domains[$db['addresses'][$address]['domain'] ?? Address::name($address)] = true;
		}

		$db['domains'] = array_intersect_key($db['domains'], $domains);
		$db['told'] = array_intersect_key($db['told'], $this->expiring());
	}

	/** @return array[] what is known about every address, the closest date first */
	public function all()
	{
		$all = array_map(array($this->dates, 'of'), $this->settings['addresses']);
		usort($all, static function ($a, $b) {
			$closest = static function ($known) {
				return min($known['domain_expires'] ?? PHP_INT_MAX, $known['certificate_expires'] ?? PHP_INT_MAX);
			};

			return $closest($a) <=> $closest($b);
		});

		return $all;
	}

	/** @return array[] every date known, a domain once, the closest first */
	private function expiring()
	{
		$items = array();

		foreach ($this->settings['addresses'] as $address) {
			$known = $this->dates->of($address);

			if ($known['domain_expires'] !== null) {
				$items['domain ' . $known['domain']] = array('name' => $known['domain'], 'what' => 'domain', 'expires' => $known['domain_expires']);
			}

			if ($known['certificate_expires'] !== null) {
				$items['certificate ' . $address] = array('name' => $address, 'what' => 'certificate', 'expires' => $known['certificate_expires']);
			}
		}

		uasort($items, static function ($a, $b) {
			return $a['expires'] <=> $b['expires'];
		});

		return $items;
	}

	/** The smallest of the chosen days that an item has reached: 0 once it is over, null when it is still far. */
	private function stage(array $item)
	{
		$left = Dates::left($item['expires']);
		$reached = array_filter($this->settings['days'][$item['what']], static function ($day) use ($left) {
			return $left <= $day;
		});

		return $left < 0 ? 0 : ($reached === array() ? null : min($reached));
	}

	/** @return array|null the first date that is close */
	public function close()
	{
		foreach ($this->expiring() as $item) {
			if ($this->stage($item) !== null) {
				return $item;
			}
		}

		return null;
	}

	/** @return array[] the dates that reached one of the chosen days, each day once */
	public function toTell()
	{
		$lines = array();

		foreach ($this->expiring() as $key => $item) {
			$stage = $this->stage($item);
			$told = $this->dates->db['told'][$key] ?? null;

			if ($stage !== null && ($told === null || $told['expires'] !== $item['expires'] || $stage < $told['stage'])) {
				$lines[$key] = $item + array('stage' => $stage);
			}
		}

		return $lines;
	}

	public function told(array $lines)
	{
		foreach ($lines as $key => $line) {
			$this->dates->db['told'][$key] = array('expires' => $line['expires'], 'stage' => $line['stage']);
		}

		$this->dates->save();
	}
}
