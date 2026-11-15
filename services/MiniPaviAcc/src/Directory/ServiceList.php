<?php

namespace MiniPaviService\Directory;

/**
 * Services listed by the home page, in the order of the directory
 *
 * @implements \IteratorAggregate<int,ExternalService>
 */
final readonly class ServiceList implements \Countable, \IteratorAggregate {

	/** @var ExternalService[] */
	private array $services;

	public function __construct(ExternalService ...$services) {
		$codes = array();
		foreach ($services as $service) {
			if (isset($codes[$service->code]))
				throw new \InvalidArgumentException("Service code $service->code is listed twice");
			$codes[$service->code] = true;
		}
		$this->services = array_values($services);
	}

	/*****************
	*** Service whose code is the one typed by the user (case-insensitive), or null
	******************/

	public function find(string $code): ?ExternalService {
		$code = strtoupper(trim($code));
		foreach ($this->services as $service)
			if ($service->code === $code)
				return $service;
		return null;
	}

	/*****************
	*** Service at a position of the directory, from 0
	******************/

	public function at(int $index): ExternalService {
		return $this->services[$index] ?? throw new \OutOfRangeException("No service at position $index");
	}

	public function count(): int {
		return count($this->services);
	}

	public function getIterator(): \ArrayIterator {
		return new \ArrayIterator($this->services);
	}
}
