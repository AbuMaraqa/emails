<?php

namespace Modules\Signature\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Signature\Http\Requests\RoundcubeIdentityRequest;
use Modules\Signature\Services\RoundcubeIdentityService;

/**
 * What the Roundcube plugin asks the platform. No session: VerifyRoundcubeSignature is the sign-in.
 */
class RoundcubeController extends Controller
{
    /**
     * The name and signatures of one mailbox. The contract is docs/roundcube-api.md.
     */
    public function identity(RoundcubeIdentityRequest $request, RoundcubeIdentityService $identities): JsonResponse
    {
        return response()->json($identities->pull(RoundcubeIdentityRequest::mailboxOf($request)));
    }
}
