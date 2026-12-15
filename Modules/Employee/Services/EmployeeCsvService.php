<?php

namespace Modules\Employee\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Support\ImportResult;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Employees as CSV, UTF-8 with a BOM so Excel shows Arabic. The import works inside one company:
 * it adds or updates employees by their number and lists the lines it left out; a line is saved
 * whole or not at all. The export never hands a spreadsheet a formula.
 */
class EmployeeCsvService
{
    /** The template's columns, in order. */
    public const COLUMNS = [
        'employee_number',
        'first_name_ar',
        'last_name_ar',
        'first_name_en',
        'last_name_en',
        'job_title_ar',
        'job_title_en',
        'department_ar',
        'work_phone',
        'mobile_phone',
        'extension',
        'status',
    ];

    /** The most data rows one import reads. */
    public const MAX_ROWS = 2000;

    /** The file size the import accepts, in kilobytes. */
    public const MAX_KILOBYTES = 2048;

    /** The uploaded file. The dialog checks a chosen file with the same limits (UploadLimits). */
    public const FILE_RULES = ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'mimes:csv,txt', 'extensions:csv,txt'];

    private const BOM = "\xEF\xBB\xBF";

    /** A cell starting with one of these is read as a formula by spreadsheets. */
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Every employee the query reaches (it carries the company scope), oldest first.
     */
    public function export(Builder $query): StreamedResponse
    {
        $query->with(['translations', 'department.translations']);

        return $this->download('employees-'.now()->format('Y-m-d').'.csv', function ($out) use ($query): void {
            foreach ($query->lazyById(500) as $employee) {
                fputcsv($out, array_map(self::neutralise(...), $this->row($employee)), escape: '');
            }
        });
    }

    /**
     * The empty template: the header row only.
     */
    public function template(): StreamedResponse
    {
        return $this->download('employees-template.csv', fn () => null);
    }

    /**
     * A cell made safe for a spreadsheet: one that would start a formula gets a leading `'`.
     */
    public static function neutralise(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], self::FORMULA_STARTS, true) ? "'".$value : $value;
    }

    /**
     * Adds or updates the file's employees in the given company, matched by employee number.
     * A wrong file (not UTF-8, another header, too many rows) is refused whole with a validation
     * error on `file`; a wrong line is listed and skipped.
     */
    public function import(UploadedFile $file, int $companyId): ImportResult
    {
        $rows = $this->read($file);
        $result = new ImportResult;
        $departments = $this->departments($companyId);
        $seen = [];

        foreach ($rows as $line => $values) {
            $validator = Validator::make($values, $this->rules(), [], $this->attributes());

            if ($validator->fails()) {
                $result->error($line, $validator->errors()->first());

                continue;
            }

            $number = Str::upper($values['employee_number']);

            if (isset($seen[$number])) {
                $result->error($line, __('This employee number is already on line :line.', ['line' => $seen[$number]]));

                continue;
            }

            $seen[$number] = $line;
            $departmentId = null;

            if ($values['department_ar'] !== null) {
                $departmentId = $departments[$this->key($values['department_ar'])] ?? null;

                if ($departmentId === null) {
                    $result->error($line, __('This company has no department named ":name".', ['name' => $values['department_ar']]));

                    continue;
                }
            }

            $employee = Employee::forCompany($companyId)->withTrashed()->where('employee_number', $number)->first();

            if ($employee?->trashed()) {
                $result->error($line, __('This employee number belongs to a deleted employee. Show the deleted ones in the list to restore them.'));

                continue;
            }

            try {
                DB::transaction(fn () => $this->save($employee, $companyId, $number, $departmentId, $values));
            } catch (ValidationException $exception) {
                $result->error($line, (string) collect($exception->errors())->flatten()->first());

                continue;
            }

            $employee === null ? $result->created++ : $result->updated++;
        }

        return $result;
    }

    /**
     * One employee, saved with both languages' names.
     *
     * @param  array<string, string|null>  $values
     */
    private function save(?Employee $employee, int $companyId, string $number, ?int $departmentId, array $values): void
    {
        $employee ??= new Employee([
            'company_id' => $companyId,
            'employee_number' => $number,
            'created_by' => auth()->id(),
        ]);

        $employee->fill([
            'department_id' => $departmentId,
            'work_phone' => $values['work_phone'],
            'mobile_phone' => $values['mobile_phone'],
            'extension' => $values['extension'],
        ]);

        if ($values['status'] !== null) {
            $employee->status = $this->status($values['status']);
        }

        foreach (['ar', 'en'] as $locale) {
            $employee->translateOrNew($locale)->fill([
                'first_name' => $values["first_name_{$locale}"],
                'last_name' => $values["last_name_{$locale}"],
                'job_title' => $values["job_title_{$locale}"],
            ]);
        }

        $employee->save();
    }

    /**
     * The file's data rows by line number (the header is line 1), each keyed by column, trimmed,
     * empty cells as null and the export's `'` taken off again. Blank lines are skipped.
     *
     * @return array<int, array<string, string|null>>
     */
    private function read(UploadedFile $file): array
    {
        $content = (string) file_get_contents($file->getRealPath());

        if (str_starts_with($content, self::BOM)) {
            $content = substr($content, 3);
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => __('Save the file as "CSV UTF-8" and try again.')]);
        }

        // Excel in some languages separates with semicolons.
        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $header = fgetcsv($handle, null, $delimiter, '"', '');
        $columns = array_map(fn ($name) => Str::lower(trim((string) $name)), $header === false ? [] : $header);

        if (array_diff(self::COLUMNS, $columns) !== []) {
            fclose($handle);

            throw ValidationException::withMessages(['file' => __('The first row must be the template\'s header. Download the template and fill it in.')]);
        }

        $positions = array_flip($columns);
        $rows = [];

        for ($line = 2; ($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false; $line++) {
            if (trim(implode('', array_map('strval', $row))) === '') {
                continue;
            }

            if (count($rows) === self::MAX_ROWS) {
                fclose($handle);

                throw ValidationException::withMessages(['file' => __('The file has more than :max rows. Split it into smaller files.', ['max' => number_format(self::MAX_ROWS)])]);
            }

            $values = collect(self::COLUMNS)
                ->mapWithKeys(fn (string $column) => [$column => $this->cell($row[$positions[$column]] ?? null)])
                ->all();
            $values['status'] = $values['status'] === null ? null : Str::lower($values['status']);
            $rows[$line] = $values;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * A cell as typed: trimmed, null when empty, without the `'` the export put before a formula.
     */
    private function cell(?string $value): ?string
    {
        $value = trim((string) $value);

        if (strlen($value) > 1 && $value[0] === "'" && in_array($value[1], self::FORMULA_STARTS, true)) {
            $value = substr($value, 1);
        }

        return $value === '' ? null : $value;
    }

    /**
     * The company's departments by Arabic name, compared without case or surrounding spaces.
     *
     * @return array<string, int>
     */
    private function departments(int $companyId): array
    {
        return Department::forCompany($companyId)->with('translations')->get()
            ->mapWithKeys(fn (Department $department) => [$this->key((string) $department->translate('ar', false)?->name) => $department->id])
            ->all();
    }

    private function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * `active`, `inactive`, `left` (as the export writes) or the numbers 1, 0, 2.
     */
    private function status(string $value): EmployeeStatus
    {
        return is_numeric($value) ? EmployeeStatus::from((int) $value) : constant(EmployeeStatus::class.'::'.Str::upper($value));
    }

    /**
     * @return list<string|null>
     */
    private function row(Employee $employee): array
    {
        $ar = $employee->translate('ar', false);
        $en = $employee->translate('en', false);

        return [
            $employee->employee_number,
            $ar?->first_name,
            $ar?->last_name,
            $en?->first_name,
            $en?->last_name,
            $ar?->job_title,
            $en?->job_title,
            $employee->department?->translate('ar', false)?->name,
            $employee->work_phone,
            $employee->mobile_phone,
            $employee->extension,
            Str::lower($employee->status->name),
        ];
    }

    /**
     * @param  callable(resource): void  $rows
     */
    private function download(string $name, callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, self::BOM);
            fputcsv($out, self::COLUMNS, escape: '');
            $rows($out);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $phone = ['nullable', 'string', 'regex:/^[0-9+\-\s()]{6,20}$/'];
        $name = ['required', 'string', 'max:255'];
        $text = ['nullable', 'string', 'max:255'];

        return [
            'employee_number' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'first_name_ar' => $name,
            'last_name_ar' => $name,
            'first_name_en' => $name,
            'last_name_en' => $name,
            'job_title_ar' => $text,
            'job_title_en' => $text,
            'department_ar' => $text,
            'work_phone' => $phone,
            'mobile_phone' => $phone,
            'extension' => ['nullable', 'string', 'regex:/^[0-9]{1,10}$/'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'left', '1', '0', '2'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        $attributes = [
            'employee_number' => __('Employee number'),
            'department_ar' => __('Department'),
            'work_phone' => __('Work phone'),
            'mobile_phone' => __('Mobile phone'),
            'extension' => __('Extension'),
            'status' => __('Status'),
        ];

        foreach (['ar', 'en'] as $locale) {
            $native = config("app.locales.{$locale}.native", $locale);
            $attributes["first_name_{$locale}"] = __('First name').' ('.$native.')';
            $attributes["last_name_{$locale}"] = __('Last name').' ('.$native.')';
            $attributes["job_title_{$locale}"] = __('Job title').' ('.$native.')';
        }

        return $attributes;
    }
}
