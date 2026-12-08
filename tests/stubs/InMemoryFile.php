<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\Files\File;
use OCP\Files\NotFoundException;

class InMemoryFile implements File {

	public function __construct(
		private string $name,
		private string $path,
		private InMemoryFolder $parent,
		private string $content = '',
	) {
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
	}

	public function delete(): void {
		$this->parent->removeChild($this->name);
	}
}