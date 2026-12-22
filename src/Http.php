<?php
declare(strict_types=1);

/** Kesalahan yang aman ditampilkan ke klien (status + kode + pesan). */
final class ApiException extends RuntimeException
{
    /**
     * @param array<int,array<string,string>> $details
     * @param array<string,string> $headers
     */
    public function __construct(
        public int $status,
        public string $errorCode,
        string $message,
        public array $details = [],
        public array $headers = []
    ) {
        parent::__construct($message);
    }
}

/** Konteks per request: dipakai untuk audit_log. */
final class Ctx
{
    public string $requestId;
    public string $method = '';
    public string $path = '';
    public string $ip = '';
    public string $actor = 'anonymous';
    public ?string $fingerprint = null;
    public ?string $role = null;
    public string $action = 'READ';
    public ?string $resource = null;
    public ?int $resourceId = null;
    public ?int $pathResourceId = null; // id dari URL (dipakai untuk audit kegagalan)

    public function __construct()
    {
        $this->requestId = bin2hex(random_bytes(8));
    }
}

final class Response
{
    /**
     * @param array<string,mixed>|null $body
     * @param array<string,string> $headers
     */
    public function __construct(
        public int $status,
        public ?array $body,
        public array $headers = []
    ) {
    }

    /** @param array<string,mixed> $meta */
    public static function ok(mixed $data, array $meta = [], int $status = 200, array $headers = []): self
    {
        $body = ['status' => 'success', 'data' => $data];
        if ($meta) {
            $body['meta'] = $meta;
        }
        return new self($status, $body, $headers);
    }
}

final class Request
{
    /** @var array<string,string> */
    public array $headers = [];
    public string $method;
    public string $path;
    /** @var array<string,mixed> */
    public array $query = [];
    public string $rawBody = '';
    /** @var array<string,mixed> */
    public array $json = [];

    public static function fromGlobals(): self
    {
        $r = new self();
        $r->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $r->path = $path === '/' ? '/' : rtrim($path, '/');
        $r->query = $_GET;
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $r->headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $k => $h) {
            if (isset($_SERVER[$k]) && $_SERVER[$k] !== '') {
                $r->headers[$h] = (string) $_SERVER[$k];
            }
        }
        if (in_array($r->method, ['POST', 'PUT', 'PATCH'], true)) {
            $r->rawBody = (string) file_get_contents('php://input');
        }
        return $r;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
