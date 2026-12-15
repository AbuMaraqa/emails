<?php

namespace Modules\Signature\Listeners;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Modules\Company\Entities\Company;
use Modules\Company\Entities\CompanyTranslation;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\DepartmentTranslation;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\EmployeeTranslation;
use Modules\Employee\Entities\SocialLink;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Support\PendingSignatures;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Whatever a signature is made of, whoever changes it (a form, an import, a command): the accounts
 * it touches are drawn again. Only the columns a signature reads count, so a daily DNS check or a
 * mailbox size draws nothing.
 */
class RefreshSignatures
{
    private const RECORDS = [
        Account::class => ['account', ['employee_id', 'domain_id', 'company_id', 'email', 'type', 'status', 'signature_locales', 'default_signature_locale']],
        Employee::class => ['employee', ['department_id', 'company_id', 'work_phone', 'mobile_phone', 'extension', 'website', 'status', 'signature_template_id']],
        Department::class => ['department', ['signature_template_id']],
        Domain::class => ['domain', ['signature_template_id', 'company_id']],
        Company::class => ['company', ['website', 'phone', 'primary_color', 'secondary_color', 'status', 'signature_template_id']],
    ];

    /** Rows that belong to one of the records: class => the column that says which. */
    private const PARTS = [
        EmployeeTranslation::class => ['employee', 'employee_id'],
        SocialLink::class => ['employee', 'employee_id'],
        DepartmentTranslation::class => ['department', 'department_id'],
        CompanyTranslation::class => ['company', 'company_id'],
    ];

    private const IMAGES = [
        Employee::class => ['employee', 'photo'],
        Company::class => ['company', 'logo'],
    ];

    public function subscribe(Dispatcher $events): void
    {
        foreach (array_keys(self::RECORDS) as $class) {
            $events->listen("eloquent.updated: {$class}", [self::class, 'updated']);
            $events->listen(["eloquent.deleted: {$class}", "eloquent.restored: {$class}"], [self::class, 'changed']);
        }

        // Of the records only an account is new with something to draw.
        $events->listen('eloquent.created: '.Account::class, [self::class, 'changed']);

        foreach (array_keys(self::PARTS) as $class) {
            $events->listen(["eloquent.created: {$class}", "eloquent.updated: {$class}", "eloquent.deleted: {$class}"], [self::class, 'partChanged']);
        }

        // The event comes once the file is in its place: the logo's size is read from it.
        $events->listen(MediaHasBeenAddedEvent::class, fn (MediaHasBeenAddedEvent $event) => $this->imageChanged($event->media));
        $events->listen('eloquent.deleted: '.Media::class, [self::class, 'imageChanged']);
    }

    public function updated(Model $record): void
    {
        if ($record->wasChanged(self::RECORDS[$record::class][1])) {
            $this->changed($record);
        }
    }

    public function changed(Model $record): void
    {
        $this->refresh(self::RECORDS[$record::class][0], $record->getKey());
    }

    public function partChanged(Model $part): void
    {
        [$kind, $column] = self::PARTS[$part::class];

        $this->refresh($kind, (int) $part->getAttribute($column));
    }

    public function imageChanged(Media $media): void
    {
        foreach (self::IMAGES as $class => [$kind, $collection]) {
            if ($media->model_type === (new $class)->getMorphClass() && $media->collection_name === $collection) {
                $this->refresh($kind, (int) $media->model_id);
            }
        }
    }

    private function refresh(string $kind, int $id): void
    {
        app(PendingSignatures::class)->add($kind, $id);
    }
}
