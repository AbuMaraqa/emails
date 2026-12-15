<?php

namespace Modules\Signature\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Employee;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The employee photos and company logos inside signatures, loaded by whoever receives the mail: no
 * sign-in, no session, no cookie. The token is the only key; whatever is wrong with an address gets
 * the same empty 404. When the image was removed, or its employee or company deleted, the address
 * answers with a transparent pixel: an old mail shows nothing, not a broken image.
 */
class SignatureImageController extends Controller
{
    public const SHAPES = ['round', 'square'];

    /** A 1×1 transparent PNG. */
    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQI12NgAAIAAAUAAeImBZsAAAAASUVORK5CYII=';

    private const HEADERS = [
        'Content-Type' => 'image/png',
        'Cache-Control' => 'public, max-age=3600',
        'X-Content-Type-Options' => 'nosniff',
    ];

    public function show(Request $request, string $kind, string $token): Response|BinaryFileResponse
    {
        $shape = $request->query('shape', 'round');
        $owner = $kind === 'logo' ? $this->company($token) : $this->employee($token);

        // The column compares without case; the address does not.
        if ($owner === null || ! hash_equals((string) $owner->signature_token, $token) || ! in_array($shape, self::SHAPES, true)) {
            return response('', 404);
        }

        $path = match (true) {
            $owner->trashed() => null,
            $owner instanceof Employee => $owner->signaturePhotoPath($shape),
            default => $owner->signatureLogoPath(),
        };

        if ($path === null) {
            return response(base64_decode(self::PIXEL), 200, self::HEADERS);
        }

        $response = response()->file($path, self::HEADERS);
        $response->isNotModified($request);

        return $response;
    }

    private function employee(string $token): ?Employee
    {
        return Employee::withoutCompanyScope()->withTrashed()->where('signature_token', $token)->first();
    }

    private function company(string $token): ?Company
    {
        return Company::withoutGlobalScope('allowed')->withTrashed()->where('signature_token', $token)->first();
    }
}
