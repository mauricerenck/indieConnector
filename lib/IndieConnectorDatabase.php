<?php

namespace mauricerenck\IndieConnector;

use Kirby\Database\Database;
use Exception;
use InvalidArgumentException;

class IndieConnectorDatabase
{
    protected OptionHandler $options;
    private Database  $db;

    public function __construct(
        ?OptionHandler $options = null,
    ) {
        $this->options = $options ?? new OptionHandler();
        $this->db = $this->connect();
    }

    public function connect()
    {
        try {
            $opt_sqlitePath = $this->options->get('sqlitePath'); // default in options.php

            if (!$opt_sqlitePath) {
                return false;
            }

            // Ensure the path ends with a directory separator (/)
            if (substr($opt_sqlitePath, -1) !== '/') {
                $opt_sqlitePath .= '/';
            }

            $db = new Database([
                'type' => 'sqlite',
                'database' => $opt_sqlitePath . 'indieConnector.sqlite',
            ]);

            return $db;
        } catch (Exception $e) {
            return false;
        }
    }

    public function insert(string $table, array $values, bool $ignoreDuplicates = false): bool
    {
        /*
        EXAMPLE:
        $this->db->insert('items', [
            'name'    => 'foo',
            'counter' => 5,
        ])
        */
        try {
            if ($values === []) {
                throw new InvalidArgumentException(
                    'The payload must not be empty.'
                );
            }

            // check for malformed identifiers
            $this->assertIdentifier($table, 'table');
            foreach (array_keys($values) as $field) {
                $this->assertIdentifier($field);
            }


            $fields = array_keys($values);
            $columns = implode(', ', $fields);
            $placeholders = implode(
                ', ',
                array_map(
                    fn(string $field): string => ':' . $field,
                    $fields
                )
            );

            $baseQuery = $ignoreDuplicates ? 'INSERT OR IGNORE INTO %s (%s) VALUES (%s)' : 'INSERT INTO %s (%s) VALUES (%s)';
            $query = sprintf(
                $baseQuery,
                $table,
                $columns,
                $placeholders
            );
            FlowDebug::step('indieDB', 'indieDB', 'insert', 'info', '', [$query, $values]);
            $result = $this->db->query($query, $values);

            if ($result === false) {
                FlowDebug::step('indieDB', 'indieDB', 'insert', 'error', '', [$this->db->lastError()]);
                return false;
            }

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function upsert(
        string $table,
        array $values,
        string $uniqueField
    ): bool {

        try {
            if ($values === []) {
                throw new InvalidArgumentException(
                    'The payload must not be empty.'
                );
            }

            $this->assertIdentifier($table, 'table');
            $this->assertIdentifier($uniqueField);

            foreach (array_keys($values) as $field) {
                $this->assertIdentifier($field);
            }

            if (!array_key_exists($uniqueField, $values)) {
                throw new InvalidArgumentException(
                    "The unique field {$uniqueField} must be present in the payload."
                );
            }

            $fields = array_keys($values);

            $columns = implode(', ', $fields);

            $placeholders = implode(
                ', ',
                array_map(
                    static fn(string $field): string => ':' . $field,
                    $fields
                )
            );

            $updateFields = array_filter(
                $fields,
                static fn(string $field): bool => $field !== $uniqueField
            );

            if ($updateFields === []) {
                $updateQuery = "{$uniqueField} = excluded.{$uniqueField}";
            } else {
                $updateQuery = implode(
                    ', ',
                    array_map(
                        static fn(string $field): string =>
                        "{$field} = excluded.{$field}",
                        $updateFields
                    )
                );
            }

            $query = sprintf(
                'INSERT INTO %s (%s) VALUES (%s)
             ON CONFLICT (%s) DO UPDATE SET %s',
                $table,
                $columns,
                $placeholders,
                $uniqueField,
                $updateQuery
            );

            $result = $this->db->query($query, $values);

            if ($result === false) {
                FlowDebug::step('indieDB', 'indieDB', 'upsert', 'error', '', [$this->db->lastError()]);
            }

            return true;
        } catch (Exception $e) {
            return false;
        }
    }


    public function update(
        string $table,
        array $values,
        string $where = '',
        array $bindings = []
    ): bool {
        try {
            if ($values === []) {
                throw new InvalidArgumentException(
                    'You have to provide values to update.'
                );
            }

            if ($where === '') {
                throw new InvalidArgumentException(
                    'UPDATE without conditions is not allowed.'
                );
            }

            $this->assertIdentifier($table, 'table');


            $tmpBindings = [];
            foreach ($bindings as $key => $value) {
                $key = ':' . ltrim((string) $key, ':');

                if (str_starts_with($key, ':set_')) {
                    throw new InvalidArgumentException(
                        "Binding names starting with 'set_' are reserved: {$key}"
                    );
                }

                $tmpBindings[$key] = $value;
            }

            $bindings = $tmpBindings;

            $setParts = [];
            foreach ($values as $field => $value) {
                $this->assertIdentifier($field);

                $parameter = ':set_' . $field;

                if ($value === null) {
                    $setParts[] = "{$field} = NULL";
                } else {
                    $setParts[] = "{$field} = {$parameter}";
                    $bindings[$parameter] = $value;
                }
            }

            $query = sprintf(
                'UPDATE %s SET %s WHERE %s',
                $table,
                implode(', ', $setParts),
                $where,
            );

            FlowDebug::step('db', '', 'update', 'info', '', [$query, $bindings]);

            $result = $this->db->query($query, $bindings);
            if ($result === false) {
                FlowDebug::step('indieDB', 'indieDB', 'update', 'error', '', [$this->db->lastError()]);
            }

            return $result !== false;
        } catch (Exception $e) {
            return false;
        }
    }

    public function select(
        string $table,
        array $fields,
        string $where = '',
        ?int $limit = null,
        ?string $order = '',
        array $bindings = []
    ): mixed {

        try {
            $this->assertIdentifier($table, 'table');

            foreach ($fields as $field) {
                $this->assertIdentifier($field);
            }

            if ($limit !== null && $limit < 0) {
                throw new InvalidArgumentException(
                    'LIMIT must be a non-negative integer'
                );
            }

            $limitSql = $limit !== null
                ? ' LIMIT ' . $limit
                : '';

            $columns = implode(', ', $fields);

            $query = sprintf(
                'SELECT %s FROM %s %s%s',
                $columns,
                $table,
                $where !== '' ? 'WHERE ' . $where : '',
                $order,
                $limitSql
            );

            $result =  $this->db->query($query, $bindings);

            if ($result === false) {
                FlowDebug::step('indieDB', 'indieDB', 'select', 'error', '', [$query, $bindings, $this->db->lastError()]);
            }

            return $result;
        } catch (Exception $e) {
            return false;
        }
    }


    public function delete(string $table, array $where): bool
    {
        /*
        EXAMPLE:
        $this->db->delete('items', [
            'name'    => 'foo',
            'counter' => 5,
        ]);
        */
        try {
            if ($where === []) {
                throw new InvalidArgumentException(
                    'DELETE without conditions is not allowed.'
                );
            }

            $this->assertIdentifier($table, 'table');

            $conditions = [];
            $bindings = [];

            foreach ($where as $field => $value) {
                $this->assertIdentifier($field);

                $parameter = ':' . $field;

                if ($value === null) {
                    $conditions[] = "{$field} IS NULL";
                } else {
                    $conditions[] = "{$field} = {$parameter}";
                    $bindings[$parameter] = $value;
                }
            }

            $query = sprintf(
                'DELETE FROM %s WHERE %s',
                $table,
                implode(' AND ', $conditions)
            );

            $result = $this->db->query($query, $bindings);

            if ($result === false) {
                FlowDebug::step('indieDB', 'indieDB', 'delete', 'error', '', [$this->db->lastError()]);
            }

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public function truncate(string $table): bool
    {
        /*
        EXAMPLE:
        $this->db->truncate('items');
        */
        try {
            $this->assertIdentifier($table);
            $result = $this->db->query("DELETE FROM {$table}");

            if ($result === false) {
                FlowDebug::step('indieDB', 'indieDB', 'truncate', 'error', '', [$this->db->lastError()]);
            }

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * use this to build an in clause
     *
     * @example [$in, $bindings] = $this->indieDb->inClause('field', ['value1','value2']);
     * @param  string $name
     * @param  array $values
     * @return array{0: string, 1: array<string, scalar>} [placeholders, bindings]
     */
    public function inClause(string $name, array $values): array
    {
        if ($values === []) {
            throw new InvalidArgumentException('IN needs at least one value.');
        }

        $placeholders = [];
        $bindings = [];

        foreach (array_values($values) as $i => $value) {
            $key = "{$name}_{$i}";
            $placeholders[] = ':' . $key;
            $bindings[$key] = $value instanceof \BackedEnum ? $value->value : $value;
        }

        return [implode(', ', $placeholders), $bindings];
    }

    public function execute(string $query): mixed
    {
        FlowDebug::step('indieDB', 'indieDB', 'execute', 'info', '', $query);
        try {
            return $this->db->execute($query);
        } catch (Exception $e) {
            FlowDebug::step('indieDB', 'indieDB', 'execute', 'error', '', $e);
            return false;
        }
    }





    // FIXME: DEPRECATED?
    public function query(string $query): mixed
    {
        try {
            return $this->db->query($query);
        } catch (Exception $e) {
            return false;
        }
    }

    // FIXME: DEPRECATED
    public function convertValuesToSaveDbString(array $values): array
    {
        return array_map(function ($value) {
            return $this->convertToSaveDbString($value);
        }, $values);
    }
    // FIXME: DEPRECATED
    public function convertToSaveDbString(string $string): string
    {
        return $this->db->escape($string);
    }


    public function getFormattedDate(): string
    {
        return $this->formatDate(time());
    }

    public function formatDate(int $timestamp): string
    {
        return date('Y-m-d', $timestamp);
    }

    public function assertIdentifier(string $identifier, string $type = 'field'): void
    {
        if ($type !== 'field' && $identifier === '*') {
            throw new InvalidArgumentException(
                "Invalid identifier: {$identifier}"
            );
        }

        if (str_contains($identifier, 'GROUP_CONCAT')) {
            $identifier = preg_replace(
                '/GROUP_CONCAT\(\s*([^,]+)(?:,[^)]*)?\)\s*(?:AS\s+\w+)?/i',
                '$1',
                $identifier
            );
        }

        if (str_contains($identifier, 'COUNT')) {
            $identifier = trim(preg_replace('/COUNT\(\s*([^)]*)\)\s*(?:AS\s+\w+)?/i', '$1', $identifier));
        }

        if ($identifier !== '*' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new InvalidArgumentException(
                "Invalid identifier: {$identifier}"
            );
        }
    }
}
