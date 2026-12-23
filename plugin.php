<?php

/**
 * Domain Expiry: shows when the domain and the SSL certificate of a site expire, and writes an email before they do.
 *
 * Bludit makes a plugin of every class it finds while it loads this file, so the other classes are loaded only when used.
 */
class pluginDomainExpiry extends Plugin
{
	/** Seconds between two readings. A little under a day, so that the hour does not move. */
	const EVERY = 79200;

	public function init()
	{
		$this->dbFields = array(
			'addresses' => '',
			'email' => '',
			'days' => '30, 14, 7, 1',
			'certificateDays' => '7, 1'
		);
	}

	private function file()
	{
		return $this->workspace() . 'dates.php';
	}

	private function watch()
	{
		foreach (array('Address', 'Certificate', 'Registry', 'Dates', 'Watch') as $class) {
			require_once $this->phpPath() . 'classes' . DS . $class . '.php';
		}

		return new \DomainExpiry\Watch($this->file(), array(
			'addresses' => \DomainExpiry\Address::all($this->getValue('addresses', false)) ?: \DomainExpiry\Address::all(DOMAIN),
			'days' => array(
				'domain' => \DomainExpiry\Dates::days($this->getValue('days', false)),
				'certificate' => \DomainExpiry\Dates::days($this->getValue('certificateDays', false))
			)
		));
	}

	// ------------------------------------------------------------------ Once a day

	public function afterSiteLoad()
	{
		// A visitor never waits: the page is sent first, and where the server cannot do that this is left to the admin area.
		if ($this->isDue() && self::sendPageNow()) {
			$this->daily();
		}
	}

	public function afterAdminLoad()
	{
		global $login;

		if ($login->isLogged() && $this->isDue()) {
			self::sendPageNow();
			$this->daily();
		}
	}

	private function isDue()
	{
		return (int) @filemtime($this->file()) < time() - self::EVERY;
	}

	private static function sendPageNow()
	{
		foreach (array('fastcgi_finish_request', 'litespeed_finish_request') as $finish) {
			if (function_exists($finish)) {
				// Closes the session too, or the next page of the same person would wait for this one.
				if (session_status() === PHP_SESSION_ACTIVE) {
					session_write_close();
				}
				$finish();
				return true;
			}
		}

		return false;
	}

	private function daily()
	{
		ignore_user_abort(true);
		$watch = $this->watch();
		$watch->read(40);
		$this->warn($watch);
	}

	private function warn($watch)
	{
		global $site;

		$to = $this->getValue('email', false);
		$lines = $watch->toTell();

		if ($lines === array() || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
			return;
		}

		$list = '';
		foreach ($lines as $line) {
			$list .= '<li>' . self::escape($this->sentence($line)) . '</li>';
		}

		$sent = Email::send(array(
			'from' => $site->emailFrom() ?: $to,
			'fromName' => Sanitize::htmlDecode($site->title()),
			'to' => $to,
			'subject' => $this->sentence(reset($lines)),
			'message' => '<p>' . self::escape($this->text('mail-intro')) . '</p><ul>' . $list . '</ul><p>' . self::escape($this->text('mail-advice')) . '</p>'
		));

		if ($sent) {
			$watch->told($lines);
		} else {
			Log::set('Domain Expiry' . LOG_SEP . 'The email about ' . implode(', ', array_column($lines, 'name')) . ' could not be sent.', LOG_TYPE_ERROR);
		}
	}

	// ------------------------------------------------------------------ Texts

	private function text($key, ...$values)
	{
		global $L;

		// Texts of all plugins share one list in Bludit, so each key starts with the plugin's name.
		return vsprintf($L->get('domain-expiry-' . $key), $values);
	}

	private function when($expires)
	{
		$days = \DomainExpiry\Dates::left($expires);

		if ($days === 0) {
			return $this->text('today');
		}

		return $days > 0 ? $this->text('days-left', $days) : $this->text('days-since', -$days);
	}

	private function sentence(array $line)
	{
		return $this->text('mail-' . $line['what'] . ($line['expires'] < time() ? '-over' : ''), $line['name'], $this->when($line['expires']), gmdate('Y-m-d', $line['expires']));
	}

	private static function escape($text)
	{
		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	// ------------------------------------------------------------------ Admin area

	public function adminSidebar()
	{
		if (!checkRole(array('admin'), false)) {
			return '';
		}

		$close = $this->watch()->close();
		$mark = $close === null ? '' : ' <span class="badge badge-warning bg-warning text-dark" title="' . self::escape($this->sentence($close)) . '">' . max(0, \DomainExpiry\Dates::left($close['expires'])) . '</span>';

		return '<a class="nav-link" href="' . HTML_PATH_ADMIN_ROOT . 'configure-plugin/' . $this->className() . '"><span class="fa fa-calendar"></span>' . self::escape($this->name()) . $mark . '</a>';
	}

	public function form()
	{
		$html = $this->table($this->watch());
		$html .= $this->field('addresses', '<textarea class="form-control" id="jsaddresses" name="addresses" rows="3" dir="ltr" placeholder="' . self::escape(DOMAIN) . '">' . $this->getValue('addresses') . '</textarea>');
		$html .= $this->field('email', '<input class="form-control" id="jsemail" name="email" type="email" dir="ltr" value="' . $this->getValue('email') . '">');
		$html .= $this->field('days', '<input class="form-control" id="jsdays" name="days" type="text" dir="ltr" value="' . $this->getValue('days') . '">');
		$html .= $this->field('certificate-days', '<input class="form-control" id="jscertificate-days" name="certificateDays" type="text" dir="ltr" value="' . $this->getValue('certificateDays') . '">');

		return $html;
	}

	private function field($name, $input)
	{
		return '<div class="mb-3 mt-3"><label class="form-label" for="js' . $name . '">' . self::escape($this->text($name)) . '</label>' . $input
			. '<small class="form-text text-muted">' . self::escape($this->text($name . '-help')) . '</small></div>';
	}

	private function table($watch)
	{
		if (!function_exists('curl_init')) {
			return '<div class="alert alert-danger mt-3">' . self::escape($this->text('no-curl')) . '</div>';
		}

		$rows = '';
		foreach ($watch->all() as $known) {
			$rows .= '<tr><td dir="ltr">' . self::escape($known['address']) . '</td><td>' . $this->cell($known['domain_expires'], $known['domain_note'])
				. '</td><td>' . $this->cell($known['certificate_expires'], $known['certificate_note']) . '</td></tr>';
		}

		$close = $watch->close();
		$html = $close === null ? '' : '<div class="alert alert-warning mt-3">' . self::escape($this->sentence($close)) . '</div>';

		if ($rows === '') {
			return $html . '<div class="alert alert-info mt-3">' . self::escape($this->text('nothing')) . '</div>';
		}

		return $html . '<table class="table mt-3"><thead><tr><th>' . self::escape($this->text('address')) . '</th><th>' . self::escape($this->text('domain'))
			. '</th><th>' . self::escape($this->text('certificate')) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
	}

	private function cell($expires, $note)
	{
		if ($expires === null) {
			return '<span class="text-muted">' . self::escape($this->text('note-' . $note)) . '</span>';
		}

		return '<bdi>' . gmdate('Y-m-d', $expires) . '</bdi><br><small class="text-muted">' . self::escape($this->when($expires)) . '</small>';
	}

	/** Saving the settings also reads every date again. */
	public function post()
	{
		$saved = parent::post();
		$this->watch()->read(20, true);

		return $saved;
	}
}
