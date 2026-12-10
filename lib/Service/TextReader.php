<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Service;

use OCP\Files\File;

/** Turns a Nextcloud file into plain text. Returns null when the type is not supported. No external service is called. */
class TextReader {
	private const TEXT_EXT = ['txt', 'md', 'markdown', 'csv', 'tsv', 'json', 'xml', 'html', 'htm', 'log', 'rst', 'org', 'yaml', 'yml', 'ini', 'tex', 'srt', 'vtt', 'eml'];
	private const ZIP_EXT = ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'];
	public const MAX_TEXT = 120000;

	public function supports(string $name, string $mime): bool {
		$e = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		return in_array($e, self::TEXT_EXT, true) || in_array($e, self::ZIP_EXT, true) || $e === 'pdf'
			|| str_starts_with($mime, 'text/') || $mime === 'application/pdf';
	}

	public function maxBytes(string $name): int {
		$e = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		return in_array($e, self::TEXT_EXT, true) ? 3 * 1024 * 1024 : 25 * 1024 * 1024;
	}

	public function read(File $file): ?string {
		$name = $file->getName();
		$e = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		try {
			if ($e === 'pdf' || $file->getMimeType() === 'application/pdf') {
				$t = $this->pdf($file);
			} elseif (in_array($e, self::ZIP_EXT, true)) {
				$t = $this->zip($file, $e);
			} else {
				$h = $file->fopen('r');
				$t = $h ? (string)stream_get_contents($h, 600000) : '';
				if (is_resource($h)) {
					fclose($h);
				}
				if (in_array($e, ['html', 'htm', 'xml'], true)) {
					$t = self::stripTags($t);
				}
			}
		} catch (\Throwable) {
			return null;
		}
		if ($t === null) {
			return null;
		}
		$t = self::clean($t);
		return mb_substr($t, 0, self::MAX_TEXT);
	}

	public static function clean(string $t): string {
		if (!mb_check_encoding($t, 'UTF-8')) {
			$t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
		}
		$t = preg_replace('/[^\P{C}\n\t]+/u', ' ', $t) ?? $t;
		$t = preg_replace("/[ \t]+/u", ' ', $t) ?? $t;
		return trim(preg_replace("/\n{3,}/", "\n\n", $t) ?? $t);
	}

	public static function stripTags(string $x): string {
		$x = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $x) ?? $x;
		$x = preg_replace('#</(p|div|li|tr|h[1-6]|text:p|text:h|a:p|w:p|si)>|<br\s*/?>#i', "\n", $x) ?? $x;
		return html_entity_decode(strip_tags($x), ENT_QUOTES | ENT_XML1, 'UTF-8');
	}

	private function tmp(File $file): ?string {
		$tmp = tempnam(sys_get_temp_dir(), 'cbr');
		if ($tmp === false) {
			return null;
		}
		$in = $file->fopen('r');
		$out = fopen($tmp, 'w');
		if (!$in || !$out) {
			@unlink($tmp);
			return null;
		}
		stream_copy_to_stream($in, $out, 64 * 1048576);
		fclose($in);
		fclose($out);
		return $tmp;
	}

	/** seconds pdftotext may run before it is killed (public so tests can shorten it) */
	public static int $pdfTimeout = 40;
	/** test hook: path of a pdftotext replacement */
	public static ?string $pdfBinary = null;

	private function pdf(File $file): ?string {
		$bin = self::$pdfBinary ?? self::binary('pdftotext');
		if ($bin === null) {
			return null;
		}
		$tmp = $this->tmp($file);
		if ($tmp === null) {
			return null;
		}
		try {
			return self::runLimited([$bin, '-enc', 'UTF-8', '-l', '80', '-q', $tmp, '-'], self::$pdfTimeout, 800000);
		} finally {
			@unlink($tmp);
		}
	}

	/** Runs a helper with a hard wall-clock limit, a memory ceiling (ulimit) and an output cap; the process is killed when it overruns. */
	public static function runLimited(array $cmd, int $seconds, int $maxOut): ?string {
		$wrapped = array_merge(['/bin/sh', '-c', 'ulimit -v 3000000 2>/dev/null; exec "$0" "$@"'], $cmd);
		$p = @proc_open($wrapped, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
		if (!is_resource($p)) {
			return null;
		}
		stream_set_blocking($pipes[1], false);
		$out = '';
		$deadline = microtime(true) + $seconds;
		$timedOut = false;
		while (true) {
			$chunk = fread($pipes[1], 65536);
			if ($chunk !== false && $chunk !== '') {
				$out .= $chunk;
				if (strlen($out) >= $maxOut) {
					break;
				}
				continue;
			}
			if (!proc_get_status($p)['running']) {
				$out .= (string)stream_get_contents($pipes[1]);
				break;
			}
			if (microtime(true) > $deadline) {
				$timedOut = true;
				break;
			}
			usleep(20000);
		}
		fclose($pipes[1]);
		$status = proc_get_status($p);
		if ($status['running']) {
			proc_terminate($p, 9);
			if ($status['pid'] > 0 && function_exists('posix_kill')) {
				@posix_kill($status['pid'], 9);
			}
		}
		proc_close($p);
		return $timedOut ? null : substr($out, 0, $maxOut);
	}

	/** One entry of a zip, inflated at most $max bytes (a zip bomb costs us $max bytes, never more). */
	private static function entry(\ZipArchive $z, string $name, int $max): ?string {
		$h = $z->getStream($name);
		if (!is_resource($h)) {
			return null;
		}
		$d = stream_get_contents($h, $max);
		fclose($h);
		return $d === false ? null : $d;
	}

	private function zip(File $file, string $e): ?string {
		if (!class_exists(\ZipArchive::class)) {
			return null;
		}
		$tmp = $this->tmp($file);
		if ($tmp === null) {
			return null;
		}
		try {
			$z = new \ZipArchive();
			if ($z->open($tmp) !== true) {
				return null;
			}
			if ($z->numFiles > 20000) {
				$z->close();
				return null; // not a normal office document
			}
			$parts = [];
			if ($e === 'docx') {
				$parts = ['word/document.xml'];
			} elseif ($e === 'xlsx') {
				$parts = ['xl/sharedStrings.xml'];
			} elseif ($e === 'pptx') {
				for ($i = 1; $i <= 80; $i++) {
					if ($z->locateName("ppt/slides/slide$i.xml") !== false) {
						$parts[] = "ppt/slides/slide$i.xml";
					}
				}
			} else {
				$parts = ['content.xml'];
			}
			$text = '';
			foreach ($parts as $p) {
				$x = self::entry($z, $p, 6 * 1048576);
				if ($x !== null) {
					$text .= self::stripTags($x) . "\n";
				}
				if (strlen($text) > 600000) {
					break;
				}
			}
			$z->close();
			return $text;
		} finally {
			@unlink($tmp);
		}
	}

	public static function binary(string $name): ?string {
		static $cache = [];
		if (array_key_exists($name, $cache)) {
			return $cache[$name];
		}
		foreach (['/usr/bin/', '/usr/local/bin/', '/bin/', '/opt/homebrew/bin/'] as $dir) {
			if (is_executable($dir . $name)) {
				return $cache[$name] = $dir . $name;
			}
		}
		return $cache[$name] = null;
	}
}
