<?php

namespace App\Modules\Identity\Infrastructure;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

final class PasswordResetMail extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
}
