<?php

namespace App\Notifications;

use App\Models\Site;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SiteEnvironmentSyncFailed extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /** Drop the email quietly if its record was deleted before it was sent. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Site $site,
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
            ->subject("Environment not applied: {$this->site->domain}")
            ->line("Flitops saved the new environment variables for **{$this->site->domain}**, but couldn't write them to the .env file on **{$server->name}**. The site is still running with its old .env.")
            ->line("**Error:** {$this->errorMessage}")
            ->action('View Environment', route('servers.sites.environment.show', [$server->team, $server, $this->site]))
            ->line('Once the cause is fixed, save the environment again to retry.');
    }
}
