<?php

namespace Modules\Employee\Support;

/**
 * What a CSV import did: how many employees it added and updated, and the lines it left out with
 * the reason. Line 1 is the header, so line numbers match the spreadsheet's rows.
 */
final class ImportResult
{
    public int $created = 0;

    public int $updated = 0;

    /** @var list<array{line: int, message: string}> */
    public array $errors = [];

    public function error(int $line, string $message): void
    {
        $this->errors[] = ['line' => $line, 'message' => $message];
    }

    /**
     * @return array{created: int, updated: int, errors: list<array{line: int, message: string}>}
     */
    public function toArray(): array
    {
        return [
            'created' => $this->created,
            'updated' => $this->updated,
            'errors' => $this->errors,
        ];
    }
}
