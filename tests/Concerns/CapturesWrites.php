<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Before/after row capture, for verifying a refactor of code that writes.
 *
 * A read-only probe compares what a screen renders. That is no use for money movement: a status
 * change rewrites wallet balances, withdraw requests and earnings rows, and the page it redirects to
 * says nothing about them. Two slices stalled on this — the disbursement sync half (doc section 110)
 * and the item approval flow (section 111).
 *
 * `captureWrites()` snapshots the named tables, runs the callback, snapshots again, and returns the
 * difference as text. Diff that text across a refactor and an unintended write shows up as a line.
 *
 * Every capture runs inside a transaction that is rolled back, so the rows are left as they were and
 * the cases do not contaminate each other.
 */
trait CapturesWrites
{
    /**
     * @param  array<string, array<string, mixed>>  $tables  table => column filters to scope the snapshot
     * @param  callable  $action  the thing being verified
     * @param  callable|null  $setup  runs inside the transaction but **before** the first snapshot,
     *                                so a case can manufacture the starting state it needs without
     *                                that setup showing up as a write
     */
    protected function captureWrites(array $tables, callable $action, ?callable $setup = null): string
    {
        DB::beginTransaction();

        try {
            if ($setup) {
                $setup();
            }

            $before = $this->snapshotTables($tables);

            $outcome = 'ok';
            try {
                $result = $action();
                if (is_string($result) || is_int($result)) {
                    $outcome = 'ok:'.$result;
                }
            } catch (\Throwable $e) {
                // A refused transition is an outcome worth pinning, not a test failure: the guards
                // are most of what this code does.
                $outcome = 'refused:'.class_basename($e).':'.$this->normalise($e->getMessage());
            }

            $after = $this->snapshotTables($tables);

            return $outcome."\n".$this->diffSnapshots($before, $after);
        } finally {
            DB::rollBack();
        }
    }

    /** @param array<string, array<string, mixed>> $tables */
    private function snapshotTables(array $tables): array
    {
        $out = [];

        foreach ($tables as $table => $filters) {
            $query = DB::table($table);
            foreach ($filters as $column => $value) {
                is_array($value) ? $query->whereIn($column, $value) : $query->where($column, $value);
            }

            foreach ($query->orderBy('id')->get() as $row) {
                $out[$table.'#'.$row->id] = (array) $row;
            }
        }

        return $out;
    }

    /**
     * Only what changed, column by column.
     *
     * Timestamps are dropped: `updated_at` moves on every write and would mask the columns that
     * carry meaning. A row appearing or disappearing is reported whole, since that is the signal for
     * a created withdraw request or a deleted earnings row.
     */
    private function diffSnapshots(array $before, array $after): string
    {
        $lines = [];

        foreach ($after as $key => $row) {
            if (! isset($before[$key])) {
                // Keyed by table, not by id, for the same auto-increment reason.
                $lines[] = '+ '.strtok($key, '#').' '.$this->describe($row);

                continue;
            }

            $changes = [];
            foreach ($row as $column => $value) {
                if (in_array($column, ['created_at', 'updated_at'], true)) {
                    continue;
                }
                $old = $before[$key][$column] ?? null;
                if ((string) $old !== (string) $value) {
                    $changes[] = "{$column}: ".$this->normalise($old).' -> '.$this->normalise($value);
                }
            }

            if ($changes) {
                $lines[] = "~ {$key} ".implode(', ', $changes);
            }
        }

        foreach ($before as $key => $row) {
            if (! isset($after[$key])) {
                $lines[] = '- '.strtok($key, '#').' '.$this->describe($row);
            }
        }

        sort($lines);

        return $lines === [] ? '  (no writes)' : '  '.implode("\n  ", $lines);
    }

    /**
     * A created or deleted row, by its columns.
     *
     * The primary key is dropped: a rolled-back transaction still consumes the auto-increment, so
     * a freshly created row carries a different id on every run and would make the capture unstable
     * without saying anything about behaviour.
     */
    private function describe(array $row): string
    {
        $keep = array_diff_key($row, array_flip(['id', 'created_at', 'updated_at']));

        return json_encode(array_map(fn ($v) => $this->normalise($v), $keep));
    }

    /** Ids and generated text vary between runs; a message is compared by shape, not by content. */
    private function normalise(mixed $value): string
    {
        $value = (string) $value;
        $value = preg_replace('/\s+/', ' ', trim($value));

        return mb_strlen($value) > 60 ? mb_substr($value, 0, 60).'…' : $value;
    }
}
