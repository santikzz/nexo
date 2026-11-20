<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;

class GenerateTypes extends Command
{
    protected $signature = 'types:generate
                            {--path=resources/js/types/generated.d.ts : Output file path}';

    protected $description = 'Generate TypeScript interfaces from migrations (no DB connection required)';

    // Blueprint method → TypeScript type
    private const TYPE_MAP = [
        'id' => 'number',
        'bigIncrements' => 'number',
        'increments' => 'number',
        'tinyIncrements' => 'number',
        'smallIncrements' => 'number',
        'mediumIncrements' => 'number',
        'integer' => 'number',
        'bigInteger' => 'number',
        'tinyInteger' => 'number',
        'smallInteger' => 'number',
        'mediumInteger' => 'number',
        'unsignedInteger' => 'number',
        'unsignedBigInteger' => 'number',
        'unsignedTinyInteger' => 'number',
        'decimal' => 'number',
        'float' => 'number',
        'double' => 'number',
        'year' => 'number',
        'foreignId' => 'number',
        'string' => 'string',
        'char' => 'string',
        'text' => 'string',
        'tinyText' => 'string',
        'mediumText' => 'string',
        'longText' => 'string',
        'uuid' => 'string',
        'ulid' => 'string',
        'ipAddress' => 'string',
        'macAddress' => 'string',
        'foreignUuid' => 'string',
        'boolean' => 'boolean',
        'json' => 'Record<string, unknown>',
        'jsonb' => 'Record<string, unknown>',
        'timestamp' => 'string',
        'timestampTz' => 'string',
        'dateTime' => 'string',
        'dateTimeTz' => 'string',
        'date' => 'string',
        'time' => 'string',
        'timeTz' => 'string',
        'binary' => 'string',
    ];

    // cast value → TypeScript type (overrides migration type)
    private const CAST_MAP = [
        'int' => 'number',
        'integer' => 'number',
        'float' => 'number',
        'double' => 'number',
        'real' => 'number',
        'decimal' => 'number',
        'string' => 'string',
        'bool' => 'boolean',
        'boolean' => 'boolean',
        'array' => 'unknown[]',
        'json' => 'Record<string, unknown>',
        'object' => 'Record<string, unknown>',
        'collection' => 'unknown[]',
        'date' => 'string',
        'datetime' => 'string',
        'immutable_date' => 'string',
        'immutable_datetime' => 'string',
        'timestamp' => 'number',
        'encrypted' => 'string',
    ];

    // casts that mean the field should be excluded entirely
    private const SKIP_CASTS = ['hashed'];

    public function handle(): int
    {
        $outputPath = base_path($this->option('path'));
        $migrationPath = database_path('migrations');
        $modelsPath = app_path('Models');

        $tableMap = $this->buildTableMap($migrationPath);
        $models = $this->discoverModels($modelsPath);

        if (empty($models)) {
            $this->warn('No models found.');

            return Command::FAILURE;
        }

        $interfaces = [];

        foreach ($models as $class) {
            $model = new $class;
            $tableName = $model->getTable();
            $casts = $this->normalizeCasts($model->getCasts());
            $hidden = $model->getHidden();

            if (! isset($tableMap[$tableName])) {
                $this->warn(class_basename($class).": no migration found for table '{$tableName}', skipping.");

                continue;
            }

            $columns = $tableMap[$tableName];
            $fields = [];

            foreach ($columns as $col) {
                if (in_array($col['name'], $hidden)) {
                    continue;
                }

                $castKey = $casts[$col['name']] ?? null;

                if (in_array($castKey, self::SKIP_CASTS)) {
                    continue;
                }

                $tsType = isset($castKey) && isset(self::CAST_MAP[$castKey])
                    ? self::CAST_MAP[$castKey]
                    : ($col['type'] ?? 'unknown');

                $nullable = $col['nullable'] ? ' | null' : '';
                $fields[] = "  {$col['name']}: {$tsType}{$nullable};";
            }

            $name = class_basename($class);
            $interfaces[$name] = "export interface {$name} {\n".implode("\n", $fields)."\n}";
            $this->info("Generated: {$name}");
        }

        file_put_contents($outputPath, $this->buildOutput($interfaces));
        $this->info('Written to: '.$this->option('path'));

        return Command::SUCCESS;
    }

    /**
     * Parse all migration files and return a map of table → columns.
     * Handles Schema::create and Schema::table (add columns).
     */
    private function buildTableMap(string $path): array
    {
        $tableMap = [];
        $files = glob($path.'/*.php');
        sort($files); // chronological order matters for alter migrations

        foreach ($files as $file) {
            $content = file_get_contents($file);
            $this->parseMigration($content, $tableMap);
        }

        return $tableMap;
    }

    private function parseMigration(string $content, array &$tableMap): void
    {
        // match Schema::create or Schema::table blocks
        $pattern = '/Schema::(create|table)\s*\(\s*[\'"](\w+)[\'"]\s*,\s*function[^{]*\{(.*?)\}\s*\)/s';

        if (! preg_match_all($pattern, $content, $blocks, PREG_SET_ORDER)) {
            return;
        }

        foreach ($blocks as $block) {
            $operation = $block[1]; // 'create' or 'table'
            $tableName = $block[2];
            $body = $block[3];

            if ($operation === 'create') {
                $tableMap[$tableName] = [];
            }

            if (! isset($tableMap[$tableName])) {
                continue;
            }

            $this->parseColumns($body, $tableMap[$tableName]);
        }
    }

    private function parseColumns(string $body, array &$columns): void
    {
        $lines = explode("\n", $body);

        foreach ($lines as $line) {
            $line = trim($line);

            if (! str_starts_with($line, '$table->')) {
                continue;
            }

            $isNullable = str_contains($line, '->nullable()');

            // special no-arg helpers
            if (preg_match('/\$table->(id)\s*\(/', $line)) {
                $columns[] = ['name' => 'id', 'type' => 'number', 'nullable' => false];

                continue;
            }

            if (preg_match('/\$table->timestamps\b/', $line)) {
                $columns[] = ['name' => 'created_at', 'type' => 'string', 'nullable' => true];
                $columns[] = ['name' => 'updated_at', 'type' => 'string', 'nullable' => true];

                continue;
            }

            if (preg_match('/\$table->softDeletes\b/', $line)) {
                $columns[] = ['name' => 'deleted_at', 'type' => 'string', 'nullable' => true];

                continue;
            }

            if (preg_match('/\$table->rememberToken\b/', $line)) {
                // typically hidden; still add . model's $hidden will filter it
                $columns[] = ['name' => 'remember_token', 'type' => 'string', 'nullable' => true];

                continue;
            }

            // enum: $table->enum('col', ['a', 'b'])
            if (preg_match('/\$table->enum\s*\(\s*[\'"](\w+)[\'"]\s*,\s*\[([^\]]+)\]/', $line, $m)) {
                $values = preg_replace('/[\'"\s]/', '', $m[2]);
                $union = implode(' | ', array_map(fn ($v) => "'{$v}'", explode(',', $values)));
                $columns[] = ['name' => $m[1], 'type' => $union, 'nullable' => $isNullable];

                continue;
            }

            // standard: $table->method('column_name', ...)
            if (preg_match('/\$table->(\w+)\s*\(\s*[\'"](\w+)[\'"]/', $line, $m)) {
                $method = $m[1];
                $colName = $m[2];

                if (! isset(self::TYPE_MAP[$method])) {
                    continue;
                }

                $columns[] = ['name' => $colName, 'type' => self::TYPE_MAP[$method], 'nullable' => $isNullable];
            }
        }
    }

    private function discoverModels(string $path): array
    {
        $classes = [];

        foreach (glob($path.'/*.php') as $file) {
            $relative = str_replace([app_path().DIRECTORY_SEPARATOR, app_path().'/', '.php'], ['', '', ''], $file);
            $class = 'App\\'.str_replace(['/', '\\'], '\\', $relative);

            if (! class_exists($class)) {
                continue;
            }

            $ref = new ReflectionClass($class);
            if ($ref->isAbstract() || ! $ref->isSubclassOf(Model::class)) {
                continue;
            }

            $classes[] = $class;
        }

        return $classes;
    }

    private function normalizeCasts(array $casts): array
    {
        $normalized = [];
        foreach ($casts as $key => $value) {
            // strip parameterized casts like "decimal:2"
            $normalized[$key] = strtolower(explode(':', $value)[0]);
        }

        return $normalized;
    }

    private function buildOutput(array $interfaces): string
    {
        $timestamp = now()->toDateTimeString();
        $count = count($interfaces);

        $header = <<<TS
        // =============================================================================
        // AUTO-GENERATED . DO NOT EDIT
        // Generated: {$timestamp} via `php artisan types:generate`
        // {$count} model(s) . custom types go in separate *.d.ts files
        // =============================================================================

        TS;

        return $header.implode("\n\n", array_values($interfaces))."\n";
    }
}
