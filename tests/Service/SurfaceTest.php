<?php

declare(strict_types=1);

namespace OCA\CompanyBrain\Tests\Service;

use OCA\CompanyBrain\Tests\TestCase;

/** Static audit of the HTTP surface: every route, who may call it, CSRF and rate limits. A new route that forgets an attribute fails here. */
final class SurfaceTest extends TestCase {
	private const ATT = 'OCP\\AppFramework\\Http\\Attribute\\';

	/** @return array<int,array{name:string,url:string,verb:string}> */
	private function routes(): array {
		return (require dirname(__DIR__, 2) . '/appinfo/routes.php')['routes'];
	}

	private function method(string $name): \ReflectionMethod {
		[$c, $m] = explode('#', $name);
		$class = 'OCA\\CompanyBrain\\Controller\\' . ucfirst($c) . 'Controller';
		return new \ReflectionMethod($class, $m);
	}

	/** @return string[] */
	private function attrs(\ReflectionMethod $m): array {
		return array_map(static fn ($a) => $a->getName(), $m->getAttributes());
	}

	public function testEveryRouteHasAnExplicitPolicy(): void {
		$seen = 0;
		foreach ($this->routes() as $r) {
			$a = $this->attrs($this->method($r['name']));
			$admin = str_starts_with($r['name'], 'admin#');
			$seen++;
			if ($admin) {
				$this->ok(!in_array(self::ATT . 'NoAdminRequired', $a, true), $r['name'] . ': admin routes must not allow normal users');
				$this->ok(!in_array(self::ATT . 'PublicPage', $a, true), $r['name'] . ': never public');
			} else {
				$this->ok(in_array(self::ATT . 'NoAdminRequired', $a, true), $r['name'] . ': normal users must be allowed (own data only)');
			}
			$this->ok(!in_array(self::ATT . 'PublicPage', $a, true), $r['name'] . ': no anonymous access');
			$this->ok(!in_array(self::ATT . 'NoCSRFRequired', $a, true) || $r['name'] === 'page#index', $r['name'] . ': only the HTML page may skip CSRF');
			if ($r['name'] === 'page#index') {
				$this->eq('GET', $r['verb']);
			}
		}
		$this->ok($seen >= 15, 'all routes inspected');
	}

	public function testStateChangingRoutesArePostAndGetsAreReadOnly(): void {
		foreach ($this->routes() as $r) {
			if (in_array($r['name'], ['api#index', 'api#ask', 'api#ai', 'api#dismiss', 'api#handoverSave', 'api#storyline', 'api#storylineSave', 'api#ripple', 'api#rippleSave', 'api#crashCourse', 'api#crashCourseSave', 'admin#save', 'admin#reindex'], true)) {
				$this->eq('POST', $r['verb'], $r['name']);
			}
		}
		// the GET handover only builds the text, it never writes
		$src = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/Controller/ApiController.php');
		$this->ok(preg_match('/function handover\(.*?\{(.*?)\n\t\}/s', $src, $m) === 1 && !str_contains($m[1], '->save('), 'GET /api/handover does not save');
	}

	public function testExpensiveRoutesAreRateLimited(): void {
		foreach (['api#index', 'api#ask', 'api#ai', 'api#aiResult', 'api#handoverSave', 'api#blackoutPeople', 'api#blackoutSimulate', 'api#storyline', 'api#storylineTopics', 'api#storylineSave', 'api#ripple', 'api#rippleSave', 'api#crashCourse', 'api#crashCourseSave'] as $n) {
			$this->ok(in_array(self::ATT . 'UserRateLimit', $this->attrs($this->method($n)), true), $n . ' has a user rate limit');
		}
	}

	public function testControllersNeverTakeAUserIdFromTheRequest(): void {
		foreach (glob(dirname(__DIR__, 2) . '/lib/Controller/ApiController.php') as $f) {
			$src = (string)file_get_contents($f);
			$this->ok(!preg_match('/function \w+\([^)]*\$(uid|user|userId|owner)\b/', $src), 'no public action accepts a uid/user parameter');
			$this->ok(substr_count($src, '$this->uid()') >= 10, 'actions use the session user');
		}
	}

	public function testNoRawSqlWithUserInput(): void {
		// raw SQL is only allowed in Db.php, with ? placeholders and constant column lists
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/lib', \FilesystemIterator::SKIP_DOTS)) as $f) {
			if (!str_ends_with($f->getFilename(), '.php')) {
				continue;
			}
			$src = (string)file_get_contents($f->getPathname());
			if (preg_match_all('/executeStatement\(|executeQuery\(\s*[\'"]|->query\(|->exec\(/', $src, $m) && !str_ends_with($f->getFilename(), 'Db.php')) {
				foreach ($m[0] as $call) {
					$this->ok(str_contains($call, 'executeStatement()') || str_contains($call, 'executeQuery()') || $call === 'executeStatement(' && preg_match('/executeStatement\(\)/', $src) === 1, $f->getFilename() . ' uses only the query builder');
				}
			}
		}
		$this->ok(true);
	}

	public function testNoExternalNetworkCalls(): void {
		$bad = '/\b(curl_init|file_get_contents\(\s*[\'"]https?:|fsockopen|stream_socket_client|IClientService|SoapClient|mail\()/';
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/lib', \FilesystemIterator::SKIP_DOTS)) as $f) {
			if (str_ends_with($f->getFilename(), '.php')) {
				$this->ok(preg_match($bad, (string)file_get_contents($f->getPathname())) !== 1, $f->getFilename() . ' makes no network call');
			}
		}
		foreach (glob(dirname(__DIR__, 2) . '/js/*.js') as $f) {
			$src = (string)file_get_contents($f);
			// every fetch() goes through the app's own URL helper
			$this->ok(!preg_match('/fetch\(\s*[\'"]https?:/', $src), basename($f) . ' fetches nothing external');
			$this->ok(!preg_match('/<script[^>]+src=|importScripts|WebSocket\(|EventSource\(|sendBeacon/', $src), basename($f) . ' loads no remote code');
		}
	}

	public function testBlackoutRoutesAreReadOnlyAndAdminToggleIsAdminOnly(): void {
		$seen = [];
		foreach ($this->routes() as $r) {
			if (str_contains($r['url'], 'blackout')) {
				$seen[$r['name']] = $r['verb'];
			}
		}
		$this->eq(['api#blackoutPeople' => 'GET', 'api#blackoutSimulate' => 'GET', 'api#blackoutSettings' => 'GET', 'admin#blackout' => 'PUT', 'admin#blackoutAlias' => 'PUT'], $seen);
		foreach (['admin#blackout', 'admin#blackoutAlias'] as $n) {
			$this->ok(!in_array(self::ATT . 'NoAdminRequired', $this->attrs($this->method($n)), true), $n . ' is admin only');
		}
		// the simulation never writes: no insert/update/delete/file write in the service
		$src = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/Service/Blackout.php') . (string)file_get_contents(dirname(__DIR__, 2) . '/lib/Domain/Blackout.php');
		$this->ok(preg_match('/->(insert|update|delete)\(|setUserValue|setAppValue|newFile|file_put_contents|->put\(/', $src) !== 1, 'Blackout stores nothing');
		$ctl = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/Controller/ApiController.php');
		$this->ok(preg_match('/function blackoutSimulate\(string \$person/', $ctl) === 1 && !preg_match('/function blackout\w+\([^)]*\$(uid|user|userId)\b/', $ctl), 'the person id is a plain parameter, the viewer is always the session user');
	}
}
