<?php

namespace Modules\Signature\Traits;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Signature\Support\PublicAddress;

/**
 * An employee or a company whose image appears in signatures. The image has one public address for
 * good, made of a random `signature_token`: a mail already sent keeps loading it after the image
 * changed. SignatureImageController answers it with the image of now.
 */
trait HasSignatureImage
{
    /**
     * The token, made the first time it is needed. Written straight to the row: no audit entry, no
     * event, and of two requests making it at once the first one wins. Read back with a lock: inside
     * a transaction a plain read still shows the row as it was before the other request saved.
     */
    protected function signatureToken(): string
    {
        if ($this->signature_token === null) {
            $row = DB::table($this->getTable())->where('id', $this->getKey());

            (clone $row)->whereNull('signature_token')->update(['signature_token' => Str::random(40)]);

            $this->signature_token = $row->lockForUpdate()->value('signature_token');
            $this->syncOriginalAttribute('signature_token');
        }

        return $this->signature_token;
    }

    /**
     * @param  array<string, string>  $query
     */
    protected function signatureImageUrl(string $kind, array $query = []): string
    {
        return PublicAddress::of(route('signature-images.show', ['kind' => $kind, 'token' => $this->signatureToken(), ...$query], absolute: false));
    }
}
