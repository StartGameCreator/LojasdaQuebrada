<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notificação genérica da plataforma: sempre aparece no sino do app e, se o usuário quiser
 * (users.notify_email) e o tipo estiver em config('marketplace.mail_kinds'), também chega por e-mail.
 */
class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param string $kind  ex.: order.new, order.status, question.answered
     * @param string $url   caminho dentro do frontend (ex.: /vendedor/vendas)
     */
    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        public string $url,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable->notify_email && in_array($this->kind, config('marketplace.mail_kinds', []), true)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = explode(' ', trim($notifiable->name))[0];

        return (new MailMessage)
            ->subject($this->title)
            ->greeting("Olá, {$first}!")
            ->line($this->body)
            ->action('Abrir em Lojas da Quebrada', rtrim(config('marketplace.frontend_url'), '/').$this->url)
            ->line('Você pode desativar os e-mails nas preferências de notificação do app.');
    }

    /** @return array{kind: string, title: string, body: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
