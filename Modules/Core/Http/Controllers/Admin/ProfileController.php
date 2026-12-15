<?php

namespace Modules\Core\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Modules\Core\Entities\User;
use Modules\Core\Http\Requests\Admin\ProfilePasswordRequest;
use Modules\Core\Http\Requests\Admin\ProfileRequest;
use Modules\Core\Support\UploadLimits;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ProfileController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user()->load('media');

        return Inertia::render('Core/Profile/Index', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'locale' => $user->locale,
                'avatar_url' => $user->avatar_url,
                'avatar' => $this->image($user->getFirstMedia('avatar')),
                'roles' => $user->getRoleNames()->map(fn (string $role) => __($role))->values(),
            ],
            'localeOptions' => collect(config('app.locales'))
                ->map(fn (array $locale, string $code) => ['value' => $code, 'label' => $locale['native']])
                ->values(),
            'avatarLimits' => UploadLimits::from(ProfileRequest::AVATAR_RULES),
            'twoFactor' => Features::canManageTwoFactorAuthentication() ? $this->twoFactor($request, $user) : null,
        ]);
    }

    /**
     * The page opens again in the language just chosen.
     */
    public function update(ProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data, $request): void {
            $user->update(['name' => $data['name'], 'locale' => $data['locale']]);

            if ($request->hasFile('avatar')) {
                $user->addAvatar($request->file('avatar'));
            } elseif ($data['remove_avatar'] ?? false) {
                $user->clearMediaCollection('avatar');
            }
        });

        return to_route('profile.index', ['locale' => $user->locale])->with('success', __('Profile saved.'));
    }

    public function password(ProfilePasswordRequest $request): RedirectResponse
    {
        $request->user()->changePassword((string) $request->validated('password'), $request->session()->getId());

        return to_route('profile.index')->with('success', __('Password changed. Your other devices are signed out.'));
    }

    /**
     * The setup QR code is the secret itself: only sent after the password was confirmed. Recovery
     * codes are only sent right after they were generated.
     *
     * @return array<string, mixed>
     */
    private function twoFactor(Request $request, User $user): array
    {
        $confirmed = $user->hasEnabledTwoFactorAuthentication();
        $inSetup = ! $confirmed && $user->two_factor_secret !== null && $this->passwordRecentlyConfirmed($request);

        return [
            'enabled' => $confirmed,
            'qrCodeSvg' => $inSetup ? $user->twoFactorQrCodeSvg() : null,
            'secretKey' => $inSetup ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null,
            'recoveryCodes' => $confirmed && $request->session()->get('two_factor_show_recovery_codes') ? $user->recoveryCodes() : null,
        ];
    }

    private function passwordRecentlyConfirmed(Request $request): bool
    {
        return time() - (int) $request->session()->get('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }

    /**
     * @return list<array{id: int, url: string}>
     */
    private function image(?Media $media): array
    {
        return $media ? [['id' => $media->id, 'url' => $media->getUrl()]] : [];
    }
}
