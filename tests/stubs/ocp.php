<?php

declare(strict_types=1);
/**
 * Minimal stand-ins for the few OCP types the unit tests touch, so services can be tested without a Nextcloud server.
 * Real behaviour against Nextcloud is covered by tests/e2e.
 */

namespace OCP\Files {
	interface Node {
		public function getId();
		public function getName();
		public function getPath();
		public function getParent();
		public function isReadable();
		public function isEncrypted();
		public function getOwner();
		public function getStorage();
		public function getMimeType();
		public function getSize();
	}
	interface File extends Node {
		public function fopen($mode);
	}
	interface Folder extends Node {
		public function nodeExists($path);
		public function getById($id);
		public function getDirectoryListing();
	}
	interface IRootFolder {
		public function getUserFolder($userId);
	}
	class NotFoundException extends \Exception {
	}
}

namespace OCP\Files\Events\Node {
	class BeforeNodeDeletedEvent extends \OCP\EventDispatcher\Event {
		public function __construct(private \OCP\Files\Node $node) {
		}

		public function getNode(): \OCP\Files\Node {
			return $this->node;
		}
	}
}

namespace OCP\EventDispatcher {
	class Event {
	}
	interface IEventListener {
		public function handle(Event $event): void;
	}
}

namespace OCP\AppFramework {
	class Controller {
		public function __construct(string $appName, $request) {
		}
	}
}

namespace OCP\TaskProcessing {
	class Task {
		public const STATUS_SUCCESSFUL = 3;
		public const STATUS_FAILED = 4;
		public const STATUS_CANCELLED = 5;
		public const STATUS_RUNNING = 2;

		public function __construct(public int $status = 3, public array $output = [], public string $app = 'companybrain') {
		}

		public function getStatus(): int {
			return $this->status;
		}

		public function getOutput(): ?array {
			return $this->output;
		}

		public function getAppId(): string {
			return $this->app;
		}
	}
	interface IManager {
		public function getUserTask(int $id, ?string $userId);
	}
}

namespace OCP {
	interface IConfig {
		public function getAppValue($appName, $key, $default = '');
		public function setAppValue($appName, $key, $value);
	}
	interface IDateTimeZone {
		public function getTimeZone();
	}
}

namespace OCP\AppFramework {
	class App {
		public function __construct(string $appName, array $urlParams = []) {
		}
	}
}

namespace OCP\AppFramework\Bootstrap {
	interface IBootstrap {
	}
	interface IBootContext {
	}
	interface IRegistrationContext {
	}
}
