<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCA\CompanyBrain\AppInfo\Application;
use OCP\IConfig;

/** Admin-controlled behaviour, stored as app values. Every value is validated and clamped on the way in and out. */
class Settings {
	public const LOOKS = ['nora', 'marco', 'cyber', 'elena', 'orb'];
	public const DEFAULTS = [
		'assistant_name' => 'Neural Assist',
		'assistant_look' => 'nora',
		'chat' => true,
		'ai' => false, // opt-in: passages are handed to the Nextcloud AI provider only when the admin switches this on
		'max_mb' => 0,
		'exclude' => '',
		'off_types' => '',
		'stale_months' => 24,
		'horizon_days' => 180,
		'interval_min' => 20,
		'blackout_enabled' => true, // knowledge-loss simulator; admins can switch it off (works councils)
	];

	public function __construct(private IConfig $config) {
	}

	/** @return array<string,mixed> */
	public function all(): array {
		$o = [];
		foreach (self::DEFAULTS as $k => $d) {
			$raw = $this->config->getAppValue(Application::APP_ID, $k, is_bool($d) ? ($d ? '1' : '0') : (string)$d);
			$o[$k] = $this->clean($k, $raw);
		}
		return $o;
	}

	/** @param array<string,mixed> $in @return array<string,mixed> */
	public function save(array $in): array {
		foreach (self::DEFAULTS as $k => $d) {
			if (!array_key_exists($k, $in)) {
				continue;
			}
			$v = $this->clean($k, $in[$k]);
			$this->config->setAppValue(Application::APP_ID, $k, is_bool($v) ? ($v ? '1' : '0') : (string)$v);
		}
		return $this->all();
	}

	/** Bumped by the admin to make every file be read again. */
	public function epoch(): string {
		return (string)(int)$this->config->getAppValue(Application::APP_ID, 'epoch', '0');
	}

	public function bumpEpoch(): void {
		$this->config->setAppValue(Application::APP_ID, 'epoch', (string)((int)$this->epoch() + 1));
	}

	public function blackoutEnabled(): bool {
		return (bool)$this->all()['blackout_enabled'];
	}

	public function aiEnabled(): bool {
		return (bool)$this->all()['ai'];
	}

	/** @return string[] lower-case folder name patterns (* allowed) */
	public function excluded(): array {
		return array_values(array_filter(array_map(static fn ($l) => mb_strtolower(trim($l)), explode("\n", (string)$this->all()['exclude']))));
	}

	/** @return string[] */
	public function offTypes(): array {
		return array_values(array_filter(explode(',', (string)$this->all()['off_types'])));
	}

	private function clean(string $k, mixed $v): mixed {
		switch ($k) {
			case 'assistant_name':
				$s = trim(strip_tags((string)$v));
				$s = mb_substr($s, 0, 24);
				return $s === '' ? self::DEFAULTS[$k] : $s;
			case 'assistant_look':
				return in_array((string)$v, self::LOOKS, true) ? (string)$v : self::DEFAULTS[$k];
			case 'chat':
			case 'ai':
			case 'blackout_enabled':
				return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'yes';
			case 'max_mb':
				return max(0, min(500, (int)$v));
			case 'stale_months':
				return max(6, min(120, (int)$v));
			case 'horizon_days':
				return max(30, min(730, (int)$v));
			case 'interval_min':
				return max(5, min(1440, (int)$v));
			case 'exclude':
				$lines = [];
				foreach (explode("\n", str_replace("\r", '', (string)$v)) as $l) {
					$l = trim(strip_tags($l));
					if ($l !== '' && mb_strlen($l) <= 80) {
						$lines[] = $l;
					}
				}
				return implode("\n", array_slice(array_values(array_unique($lines)), 0, 60));
			case 'off_types':
				$t = [];
				foreach (preg_split('/[\s,;]+/', mb_strtolower((string)$v)) ?: [] as $x) {
					$x = ltrim($x, '.');
					if ($x !== '' && preg_match('/^[a-z0-9]{1,6}$/', $x) === 1) {
						$t[] = $x;
					}
				}
				return implode(',', array_slice(array_values(array_unique($t)), 0, 30));
		}
		return $v;
	}
}
