<?php

declare(strict_types=1);

namespace OCP\Files;

interface Folder extends Node {
	/**
	 * Get the node at the specified relative path in this folder.
	 * @throws NotFoundException
	 */
	public function get(string $path);

	/**
	 * Check if a file or folder exists in this folder.
	 */
	public function nodeExists(string $path);

	/**
	 * Create a new folder in this folder.
	 */
	public function newFolder(string $path);

	/**
	 * Create a new file in this folder.
	 */
	public function newFile(string $path, ?string $content = null);

	/**
	 * Get or create the folder at the specified relative path (since 33.0.0).
	 */
	public function getOrCreateFolder(string $path, int $maxRetries = 5): Folder;

	/**
	 * Get the contents of this folder.
	 * @return array<int, Node>
	 */
	public function getDirectoryListing(?string $mimetypeFilter = null): array;
}