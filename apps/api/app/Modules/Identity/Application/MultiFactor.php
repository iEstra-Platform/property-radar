<?php

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

final class MultiFactor
{
    public function __construct(private Google2FA $totp, private TwoFactorAuthenticationProvider $provider) {}

    /** @return array{secret:string,uri:string} */
    public function enroll(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($locked->two_factor_confirmed_at !== null, 409, 'MFA is already enabled.');
            $secret = $this->provider->generateSecretKey();
            $locked->forceFill(['two_factor_secret' => $secret, 'two_factor_last_step' => null])->save();

            return ['secret' => $secret, 'uri' => $this->provider->qrCodeUrl(config('app.name'), $locked->email, $secret)];
        });
    }

    public function verify(User $user, string $code, bool $recovery = true): void
    {
        DB::transaction(function () use ($user, $code, $recovery) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($recovery && $locked->two_factor_confirmed_at) {
                $hash = hash('sha256', $code);
                $codes = $locked->two_factor_recovery_codes ?? [];
                $index = array_search($hash, $codes, true);
                if ($index !== false) {
                    unset($codes[$index]);
                    $locked->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                    return;
                }
            }
            $step = $locked->two_factor_secret && preg_match('/^[0-9]{6}$/', $code) ? $this->totp->verifyKeyNewer($locked->two_factor_secret, $code, $locked->two_factor_last_step ?? 0, 1) : false;
            if ($step === false) {
                throw ValidationException::withMessages(['code' => ['The authentication code is invalid or has already been used.']]);
            }
            $locked->forceFill(['two_factor_last_step' => (int) $step])->save();
        });
    }

    /** @return list<string> */
    public function recoveryCodes(User $user): array
    {
        $codes = array_map(fn () => bin2hex(random_bytes(10)), range(1, 8));
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($code) => hash('sha256', $code), $codes)])->save();

        return $codes;
    }
}
