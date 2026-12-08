<?php

declare(strict_types=1);

namespace Tests\Stub;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;

/**
 * Minimal in-memory filesystem for unit tests (no Nextcloud server needed).
 * Mirrors the OCP\Files\Folder public API used by the app.
 */
class InMemoryFolder implements Folder {

	/** @var array<string, Node> */
	private array $children = [];

	public function __construct(
		private string $name,
		private string $path,
		private ?InMemoryFolder $parent = null,
	) {
	}

	public function getName(): string {
		return $this->name;
	}

	public function getPath(): string {
		return $this->path;
	}

	public function delete(): void {
		if ($this->parent !== null) {
			$this->parent->removeChild($this->name);
		}
	}

	public function get(string $path): Node {
		return $this->resolve($path);
	}

	public function nodeExists(string $path): bool {
		try {
			$this->resolve($path);
			return true;
		} catch (NotFoundException) {
			return false;
		}
	}

	public function getDirectoryListing(?string $mimetypeFilter = null): array {
		return array_values($this->children);
	}

	public function newFolder(string $path): Folder {
		$folder = $this;
		foreach ($this->segments($path) as $segment) {
			$child = $folder->children[$segment] ?? null;
			if ($child === null) {
				$child = new InMemoryFolder($segment, $this->join($folder->getPath(), $segment), $folder);
				$folder->children[$segment] = $child;
			} elseif (!$child instanceof Folder) {
				throw new NotFoundException("Not a folder: $segment");
			}
			$folder = $child;
		}
		return $folder;
	}

	public function getOrCreateFolder(string $path, int $maxRetries = 5): Folder {
		$normalized = trim($path, '/');
		if ($normalized !== '' && $this->nodeExists($normalized)) {
			$node = $this->resolve($normalized);
			if ($node instanceof Folder) {
				return $node;
			}
			throw new NotFoundException("Not a folder: $normalized");
		}
		return $this->newFolder($path);
	}

	public function newFile(string $path, ?string $content = null): File {
		$segments = $this->segments($path);
		$name = array_pop($segments);
		$parentPath = implode('/', $segments);
		$parent = $parentPath === '' ? $this : $this->newFolder($parentPath);
		if (isset($parent->children[$name])) {
			throw new NotFoundException("File already exists: $path");
		}
		$file = new InMemoryFile($name, $this->join($parent->getPath(), $name), $parent, $content ?? '');
		$parent->children[$name] = $file;
		return $file;
	}

	public function removeChild(string $name): void {
		unset($this->children[$name]);
	}

	private function resolve(string $path): Node {
		$node = $this;
		$current = '';
		foreach ($this->segments($path) as $segment) {
			$child = $node instanceof Folder ? ($node->children[$segment] ?? null) : null;
			if ($child === null) {
				$current .= '/' . $segment;
				throw new NotFoundException("Not found: $current");
			}
			$node = $child;
		}
		return $node;
	}

	/** @return array<int, string> */
	private function segments(string $path): array {
		return array_values(array_filter(explode('/', trim($path, '/')), static fn ($s) => $s !== ''));
	}

	private function join(string $base, string $name): string {
		return rtrim($base, '/') . '/' . $name;
	}
}