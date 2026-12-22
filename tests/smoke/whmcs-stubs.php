<?php

/**
 * The few WHMCS classes and functions the module calls, backed by in-memory
 * tables, so module functions can run outside WHMCS.
 */

declare(strict_types=1);

namespace WHMCS\Database {
    final class Capsule
    {
        /** @var array<string, array<int, object>> */
        public static array $tables = [];

        public static function table(string $name): Query
        {
            return new Query($name);
        }

        public static function raw(string $value): string
        {
            return $value;
        }
    }

    final class Query
    {
        private array $wheres = [];
        private array $whereIns = [];

        public function __construct(private string $table)
        {
        }

        public function where(string $column, mixed $value): self
        {
            $this->wheres[$column] = $value;

            return $this;
        }

        public function whereIn(string $column, array $values): self
        {
            $this->whereIns[$column] = array_map('strval', $values);

            return $this;
        }

        public function get(): array
        {
            return array_values(array_filter(
                Capsule::$tables[$this->table] ?? [],
                fn (object $row) => $this->matches($row),
            ));
        }

        public function find(mixed $id): ?object
        {
            return $this->where('id', $id)->get()[0] ?? null;
        }

        public function update(array $values): int
        {
            $count = 0;
            foreach (Capsule::$tables[$this->table] ?? [] as $row) {
                if ($this->matches($row)) {
                    foreach ($values as $column => $value) {
                        $row->{$column} = $value;
                    }
                    $count++;
                }
            }

            return $count;
        }

        private function matches(object $row): bool
        {
            foreach ($this->wheres as $column => $value) {
                if ((string) ($row->{$column} ?? '') !== (string) $value) {
                    return false;
                }
            }
            foreach ($this->whereIns as $column => $values) {
                if (!in_array((string) ($row->{$column} ?? ''), $values, true)) {
                    return false;
                }
            }

            return true;
        }
    }
}

namespace WHMCS\Service {
    final class Status
    {
        public const PENDING = 'Pending';
        public const ACTIVE = 'Active';
        public const SUSPENDED = 'Suspended';
        public const TERMINATED = 'Terminated';
    }

    final class Properties
    {
        public array $values = [];

        public function get(string $key): mixed
        {
            return $this->values[$key] ?? null;
        }

        public function save(array $data): void
        {
            $this->values = array_merge($this->values, $data);
        }
    }

    final class Service
    {
        public mixed $subscriptionid = null;
        public mixed $password = null;
        public array $customfields = [];
        public Properties $serviceProperties;
        public int $saves = 0;

        public function __construct()
        {
            $this->serviceProperties = new Properties();
        }

        public function save(): void
        {
            $this->saves++;
        }

        public function refresh(): void
        {
        }
    }
}

namespace {
    const WHMCS = true;

    $GLOBALS['moduleLog'] = [];

    function localAPI(string $command, array $values): array
    {
        return match ($command) {
            'DecryptPassword' => ['result' => 'success', 'password' => 'test-api-token'],
            'EncryptPassword' => ['result' => 'success', 'password' => 'encrypted'],
        };
    }

    function logModuleCall(string $module, string $action, mixed $request, mixed $response, mixed $processed = '', array $replace = []): void
    {
        $GLOBALS['moduleLog'][] = compact('module', 'action', 'response', 'processed', 'replace');
    }

    function generate_token(string $type = 'link'): string
    {
        return 'token';
    }
}
