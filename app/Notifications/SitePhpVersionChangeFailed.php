<?php

namespace App\Notifications;

use App\Models\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SitePhpVersionChangeFailed extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /** Drop the email quietly if its record was deleted before it was sent. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Site $site,
        public string $attemptedPhpVersion,
        public ?string $restoredPhpVersion,
        public string $errorMessage,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $server = $this->site->server;

        return (new MailMessage)
            ->error()
            ->subject("PHP version not changed: {$this->site->domain}")
            ->line("Flitops couldn't move **{$this->site->domain}** on **{$server->name}** to PHP {$this->attemptedPhpVersion}.".($this->restoredPhpVersion !== null
                ? " Its PHP version has been set back to {$this->restoredPhpVersion}."
                : ''))
            ->line("**Error:** {$this->errorMessage}")
            ->action('View Site Settings', route('servers.sites.edit', [$server->team, $server, $this->site]))
            ->line('Once the cause is fixed, change the PHP version again to retry.');
    }
}
