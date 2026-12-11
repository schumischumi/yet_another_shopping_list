<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\Files\File;
use OCP\Files\NotFoundException;

class InMemoryFile implements File {

	private int $mtime;

	public function __construct(
		private string $name,
		private string $path,
		private InMemoryFolder $parent,
		private string $content = '',
		?int $mtime = null,
	) {
		$this->mtime = $mtime ?? time();
	}

	public function getName(): string {
		return $this->name;
	}

	public function getPath(): string {
		return $this->path;
	}

	public function getContent(): string {
		return $this->content;
	}

	public function putContent(string $content): void {
		$this->content = $content;
		$this->mtime = time();
	}

	public function getMtime(): int {
		return $this->mtime;
	}

	public function delete(): void {
		$this->parent->removeChild($this->name);
	}
}