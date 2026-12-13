<?php

namespace App\Notifications;

use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServerDefaultPhpChangeFailed extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /** Drop the email quietly if its record was deleted before it was sent. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Server $server,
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
        return (new MailMessage)
            ->error()
            ->subject("Default PHP version not changed: {$this->server->name}")
            ->line("Flitops couldn't make PHP {$this->attemptedPhpVersion} the default `php` command on **{$this->server->name}**.".($this->restoredPhpVersion !== null
                ? " The default has been set back to PHP {$this->restoredPhpVersion}."
                : ''))
            ->line("**Error:** {$this->errorMessage}")
            ->action('View PHP', route('servers.php.index', [$this->server->team, $this->server]))
            ->line('Once the cause is fixed, set the default version again to retry.');
    }
}
