<?php

declare(strict_types=1);

// The part of YOOtheme's request, response and container the public routes and the elements use.

namespace YOOtheme\Http {
    final class Request
    {
        /** @param array<string, string> $headers */
        public function __construct(private array $headers = [], private mixed $body = [], private array $query = []) {}

        public function getHeaderLine(string $name): string
        {
            return $this->headers[$name] ?? '';
        }

        public function getParsedBody(): mixed
        {
            return $this->body;
        }

        public function getQueryParams(): array
        {
            return $this->query;
        }

        public function getServerParams(): array
        {
            return ['REMOTE_ADDR' => '203.0.113.9'];
        }

        public function getUri(): object
        {
            return new class {
                public function getHost(): string
                {
                    return 'example.com';
                }
            };
        }
    }

    final class Response
    {
        /** @var array<string, string> */
        public array $headers = [];

        public int $status = 200;

        public mixed $data = null;

        public function withHeader(string $name, string $value): static
        {
            $this->headers[$name] = $value;

            return $this;
        }

        public function withJson(mixed $data, ?int $status = null): static
        {
            $this->data = $data;
            $this->status = $status ?? $this->status;

            return $this;
        }

        public function withRedirect(string $url, int $status = 302): static
        {
            $this->headers['Location'] = $url;
            $this->status = $status;

            return $this;
        }
    }
}

namespace YOOtheme {
    final class Config
    {
        public static bool $customizer = false;

        public function get(string $index, mixed $default = null): mixed
        {
            return $index === 'app.isCustomizer' ? self::$customizer : $default;
        }
    }

    final class Services
    {
        /** @var array<string, object> what app() returns instead of a new object */
        public static array $set = [];
    }

    function app(string $id): object
    {
        return Services::$set[$id] ?? new $id();
    }
}
