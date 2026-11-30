<?php

namespace App\Modules\Marketplace\Infrastructure;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PropertyInquiryReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $listingTitle, private string $organizationId)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('New property inquiry')->line('A buyer sent an inquiry about '.$this->listingTitle.'.')->action('Open business portal', config('app.url').'/account/business?organization='.urlencode($this->organizationId))->line('Buyer contact details are available in the portal because the buyer consented to share them for this inquiry.');
    }
}
