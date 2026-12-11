<?php

declare(strict_types=1);

namespace OCP\Files;

interface File extends Node {
	public function getContent(): string;
	public function putContent(string $content): void;
	public function getMtime(): int;
}