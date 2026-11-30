<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    // Link mengarah ke halaman DompetKu, yang lalu menampilkan form password baru.
    public function toMail($notifiable): MailMessage
    {
        $url = url('/').'?'.http_build_query([
            'reset_token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)
            ->subject('Atur ulang password DompetKu')
            ->greeting('Halo, '.$notifiable->name)
            ->line('Kami menerima permintaan untuk mengatur ulang password akun DompetKu kamu.')
            ->action('Atur password baru', $url)
            ->line('Link ini berlaku '.config('auth.passwords.users.expire').' menit.')
            ->line('Abaikan email ini jika kamu tidak memintanya.')
            ->salutation('Salam, DompetKu');
    }
}
