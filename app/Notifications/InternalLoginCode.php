<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

class InternalLoginCode extends Notification
{
    public function __construct(#[SensitiveParameter] public string $code) {}

    /** @return list<'mail'> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Código de acceso')
            ->greeting('Verifica tu acceso')
            ->line('Introduce este código en la ventana donde has iniciado sesión:')
            ->line($this->code)
            ->line('El código caduca en 2 minutos y solo puede utilizarse una vez.')
            ->line('Si no has intentado acceder, no compartas este código.');
    }
}
