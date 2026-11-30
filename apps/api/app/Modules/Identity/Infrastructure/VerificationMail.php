<?php

namespace App\Modules\Identity\Infrastructure;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

final class VerificationMail extends VerifyEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
}
