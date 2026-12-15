<?php

namespace Modules\Core\Support;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Str;
use Modules\Company\Entities\Company;
use Spatie\Activitylog\Models\Activity;

/**
 * Activity log entries as the admin's activity page shows them: the record's kind in words, the
 * event, who caused it and every changed attribute, old → new.
 *
 * - An entry is shown only to someone who may see its kind of record: each logged model maps to
 *   its module's View List permission. A kind not listed here is shown to nobody.
 * - Only `attribute_changes` reaches the page, never `properties`. A value whose name holds
 *   password, token, secret, recovery, api key, private key, credential or pin is masked at any
 *   depth (a JSON string is decoded first) before it leaves the server.
 * - Companies show by name, and only those the viewer reaches: no id or count of another.
 */
final class ActivityLogRows
{
    public const MASK = '••••••';

    private const SECRET = '/password|token|secret|recovery|api_?key|private_?key|credential|pin\b/i';

    /**
     * The models that keep an activity log: class => [label text, the permission that shows it].
     * Class names as strings: Core does not load the other modules' classes for a label. Each
     * module adds its models here as it starts logging them.
     */
    private const SUBJECTS = [
        'Modules\Core\Entities\User' => ['User', 'User View List'],
        'Spatie\Permission\Models\Role' => ['Role', 'Roles And Permissions View List'],
    ];

    /**
     * Entries about no model (settings are not one): log name => [label text, the permission that
     * shows it].
     */
    private const LOG_NAMES = [
        'Setting' => ['Settings', 'Setting View List'],
    ];

    private const EVENTS = [
        'created' => 'Created',
        'updated' => 'Updated',
        'deleted' => 'Deleted',
        'restored' => 'Restored',
        'password-reset' => 'Password reset by an admin',
        'password-changed' => 'Password changed by its owner',
        'password-reset-by-link' => 'Password reset from an e-mailed link',
        'role-changed' => 'Role changed',
        'companies-changed' => 'Companies changed',
        'renamed' => 'Renamed',
        'permissions-changed' => 'Permissions changed',
        'two-factor-enabled' => 'Two-factor setup started',
        'two-factor-confirmed' => 'Two-factor authentication turned on',
        'two-factor-disabled' => 'Two-factor authentication turned off',
        'recovery-codes-regenerated' => 'Recovery codes replaced',
        'invited' => 'Invited to the employee area',
    ];

    /**
     * The kinds of record whose entries $user may see.
     *
     * @return list<string> class names
     */
    public static function visibleTypes(Authorizable $user): array
    {
        return array_keys(array_filter(self::SUBJECTS, fn (array $subject) => $user->can($subject[1])));
    }

    /**
     * The log names of entries about no model that $user may see.
     *
     * @return list<string>
     */
    public static function visibleLogNames(Authorizable $user): array
    {
        return array_keys(array_filter(self::LOG_NAMES, fn (array $logName) => $user->can($logName[1])));
    }

    /**
     * The log names among the entries $user may see, for the filter.
     *
     * @param  iterable<string>  $logNames
     * @return list<array{value: string, label: string}>
     */
    public static function logNameOptions(iterable $logNames): array
    {
        return collect($logNames)
            ->filter()
            ->map(fn (string $name) => ['value' => $name, 'label' => __($name)])
            ->sortBy('label')
            ->values()
            ->all();
    }

    public static function subjectLabel(?string $type, ?string $logName = null): string
    {
        if ($type === null || $type === '') {
            return isset(self::LOG_NAMES[$logName]) ? __(self::LOG_NAMES[$logName][0]) : '—';
        }

        return isset(self::SUBJECTS[$type]) ? __(self::SUBJECTS[$type][0]) : Str::headline(class_basename($type));
    }

    /**
     * The companies an entry may name to the signed-in user, deleted ones too for a Super Admin
     * (Company's own scope keeps anyone else to theirs).
     *
     * @return array<int, string> id => name
     */
    public static function companyNames(): array
    {
        return Company::query()->withTrashed()->with('translations')->orderBy('id')->get()
            ->mapWithKeys(fn (Company $company) => [$company->id => (string) $company->name])
            ->all();
    }

    /**
     * @param  array<int, string>  $companyNames  companyNames()
     * @return array<string, mixed>
     */
    public static function row(Activity $activity, array $companyNames): array
    {
        $event = (string) $activity->event;

        return [
            'id' => $activity->id,
            'log_name' => $activity->log_name,
            'event' => $event,
            'event_label' => isset(self::EVENTS[$event]) ? __(self::EVENTS[$event]) : Str::headline($event ?: (string) $activity->description),
            'subject' => self::subjectLabel($activity->subject_type, $activity->log_name),
            'subject_id' => $activity->subject_id,
            'causer' => $activity->causer?->getAttribute('name'),
            'created_at' => $activity->created_at?->format('Y-m-d H:i'),
            'changes' => self::changes($activity, $companyNames),
        ];
    }

    /**
     * Every attribute in the entry, its old and new value as text (null when absent).
     *
     * @param  array<int, string>  $companyNames  companyNames()
     * @return list<array{key: string, old: ?string, new: ?string}>
     */
    public static function changes(Activity $activity, array $companyNames): array
    {
        $new = (array) ($activity->attribute_changes?->get('attributes') ?? []);
        $old = (array) ($activity->attribute_changes?->get('old') ?? []);
        $rows = [];

        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $key) {
            $secret = preg_match(self::SECRET, (string) $key) === 1;

            if (in_array($key, ['companies', 'company_id'], true)) {
                $rows[] = [
                    'key' => (string) $key,
                    'old' => self::companies($old[$key] ?? null, $companyNames),
                    'new' => self::companies($new[$key] ?? null, $companyNames),
                ];

                continue;
            }

            $rows[] = [
                'key' => (string) $key,
                'old' => array_key_exists($key, $old) ? ($secret ? self::MASK : self::text($old[$key])) : null,
                'new' => array_key_exists($key, $new) ? ($secret ? self::MASK : self::text($new[$key])) : null,
            ];
        }

        return $rows;
    }

    /**
     * One company id or a list of them as names, leaving out the ones the viewer does not reach.
     *
     * @param  array<int, string>  $names
     */
    private static function companies(mixed $ids, array $names): ?string
    {
        $known = array_intersect_key($names, array_flip(array_map('intval', array_filter((array) $ids, 'is_numeric'))));

        return $known === [] ? null : implode(app()->getLocale() === 'ar' ? '، ' : ', ', $known);
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        // A JSON column logged as its text: read it, so a secret inside is masked too.
        $value = self::decoded($value);

        if (is_array($value) || is_object($value)) {
            return Str::limit((string) json_encode(self::mask((array) $value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 500);
        }

        return Str::limit((string) $value, 500);
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private static function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            $value = self::decoded($value);

            if (is_string($key) && preg_match(self::SECRET, $key) === 1) {
                $values[$key] = self::MASK;
            } elseif (is_array($value) || is_object($value)) {
                $values[$key] = self::mask((array) $value);
            }
        }

        return $values;
    }

    /**
     * A string holding a JSON object or array, decoded; anything else as it is.
     */
    private static function decoded(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $trimmed = ltrim($value);

        if ($trimmed === '' || ! in_array($trimmed[0], ['{', '['], true)) {
            return $value;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : $value;
    }
}
